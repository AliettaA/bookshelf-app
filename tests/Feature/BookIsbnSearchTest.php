<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * ISBN 検索（GET /books/isbn/{isbn}、BookIsbnController）のテスト（ケースID I1〜I7）。
 *
 * 実際の Google Books API には接続せず、Http::fake() でレスポンスを差し替える。
 * API キーは config() で仮の値を設定し、本物のキーは使わない。
 */
class BookIsbnSearchTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_ISBN = '9784000000001';

    private const FAKE_API_KEY = 'test-api-key';

    private const INVALID_ISBN_MESSAGE = 'ISBNは13桁で入力してください。';

    private const NOT_FOUND_MESSAGE = '書籍が見つかりませんでした。';

    private const API_ERROR_MESSAGE = 'API通信エラーが発生しました。';

    /**
     * 各テストの前に、本物のキーが使われないよう仮の API キーを設定し、
     * Http::fake() で差し替えていない通信が起きたらテストが失敗するようにする。
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config(['services.google_books.key' => self::FAKE_API_KEY]);
    }

    // ------------------------------------------------------------------
    // 見つかった場合
    // ------------------------------------------------------------------

    /**
     * I1【正常】該当する書籍があれば 200 で、画面用の項目（タイトル・著者など）が返る
     *
     * 著者の複数名は「、」で連結され、画像 URL の http:// は https:// に置き換わる。
     */
    public function test_i1_found_book_returns_200_with_book_information(): void
    {
        Http::fake([
            $this->googleBooksUrl() => Http::response([
                'items' => [
                    [
                        'volumeInfo' => [
                            'title' => 'テスト駆動の書籍',
                            'authors' => ['山田 太郎', '鈴木 花子'],
                            'description' => 'テスト用の説明文です。',
                            'publishedDate' => '2013-06-01',
                            'imageLinks' => ['thumbnail' => 'http://example.com/cover.jpg'],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn', self::VALID_ISBN))
            ->assertOk()
            ->assertExactJson([
                'title' => 'テスト駆動の書籍',
                'author' => '山田 太郎、鈴木 花子',
                'description' => 'テスト用の説明文です。',
                'image_url' => 'https://example.com/cover.jpg',
                'published_date' => '2013-06-01',
            ]);
    }

    // ------------------------------------------------------------------
    // ISBN の形式エラー
    // ------------------------------------------------------------------

    /**
     * I2【形式エラー】ISBN が半角数字13桁でなければ 422 とエラーメッセージを返し、Google Books API は呼ばれない
     *
     * @param  string  $isbn  形式が正しくない ISBN
     */
    #[DataProvider('invalidIsbnProvider')]
    public function test_i2_invalid_isbn_format_returns_422_and_does_not_call_api(string $isbn): void
    {
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn', $isbn))
            ->assertStatus(422)
            ->assertExactJson(['error' => self::INVALID_ISBN_MESSAGE]);

        Http::assertNothingSent();
    }

    /**
     * 形式エラーになる ISBN のパターン。
     *
     * URL の一部になるため、完全な空文字は渡せない。空白だけの値を「空」の代わりに確かめる。
     *
     * @return array<string, array{0: string}>
     */
    public static function invalidIsbnProvider(): array
    {
        return [
            '空白のみ（空の代わり）' => [' '],
            '12桁' => ['978400000000'],
            '14桁' => ['97840000000012'],
            '数字以外を含む' => ['978400000000X'],
            '数字がない' => ['abcdefghijklm'],
            'ハイフン入り' => ['978-4-00-000000-1'],
            '全角数字' => ['９７８４０００００００００１'],
        ];
    }

    // ------------------------------------------------------------------
    // 該当なし
    // ------------------------------------------------------------------

    /**
     * I3【該当なし】検索結果が0件なら 404 とエラーメッセージを返す
     *
     * @param  array<string, mixed>  $responseBody  Google Books API が返す JSON
     */
    #[DataProvider('notFoundResponseProvider')]
    public function test_i3_book_not_found_returns_404(array $responseBody): void
    {
        Http::fake([
            $this->googleBooksUrl() => Http::response($responseBody),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn', self::VALID_ISBN))
            ->assertNotFound()
            ->assertExactJson(['error' => self::NOT_FOUND_MESSAGE]);
    }

    /**
     * 該当なしを表す Google Books API の応答のパターン。
     *
     * 0件のとき API は items を含めずに totalItems: 0 だけを返す。
     *
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function notFoundResponseProvider(): array
    {
        return [
            'items がない（totalItems が 0）' => [['kind' => 'books#volumes', 'totalItems' => 0]],
            'items が空配列' => [['kind' => 'books#volumes', 'totalItems' => 0, 'items' => []]],
        ];
    }

    // ------------------------------------------------------------------
    // 通信失敗
    // ------------------------------------------------------------------

    /**
     * I4【通信失敗】Google Books API がエラー応答（500・429 など）を返したら 502 とエラーメッセージを返す
     *
     * @param  int  $status  Google Books API が返す HTTP ステータス
     */
    #[DataProvider('errorStatusProvider')]
    public function test_i4_api_error_response_returns_502(int $status): void
    {
        Http::fake([
            $this->googleBooksUrl() => Http::response(['error' => ['message' => 'エラー']], $status),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn', self::VALID_ISBN))
            ->assertStatus(502)
            ->assertExactJson(['error' => self::API_ERROR_MESSAGE]);
    }

    /**
     * 通信失敗として扱う HTTP ステータスのパターン。
     *
     * @return array<string, array{0: int}>
     */
    public static function errorStatusProvider(): array
    {
        return [
            '500（サーバーエラー）' => [500],
            '429（回数制限）' => [429],
            '503（一時的に利用不可）' => [503],
        ];
    }

    /**
     * I5【通信失敗】Google Books API に接続できなかったら 502 とエラーメッセージを返す
     */
    public function test_i5_connection_failure_returns_502(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('接続できませんでした。');
        });

        $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn', self::VALID_ISBN))
            ->assertStatus(502)
            ->assertExactJson(['error' => self::API_ERROR_MESSAGE]);
    }

    // ------------------------------------------------------------------
    // 認証
    // ------------------------------------------------------------------

    /**
     * I6【認証】未ログインでは使えず、/login へリダイレクトされる。Google Books API も呼ばれない
     */
    public function test_i6_guest_cannot_search_by_isbn(): void
    {
        Http::fake();

        $this->get(route('books.isbn', self::VALID_ISBN))
            ->assertRedirect('/login');

        Http::assertNothingSent();
    }

    // ------------------------------------------------------------------
    // API キー
    // ------------------------------------------------------------------

    /**
     * I7【API キー】Google Books API へのリクエストに、設定した API キーと ISBN の検索条件が含まれる
     */
    public function test_i7_request_to_google_books_includes_api_key(): void
    {
        Http::fake([
            $this->googleBooksUrl() => Http::response(['totalItems' => 0]),
        ]);

        $this->actingAs(User::factory()->create())
            ->getJson(route('books.isbn', self::VALID_ISBN));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->method() === 'GET'
                && str_starts_with($request->url(), config('services.google_books.endpoint'))
                && ($query['key'] ?? null) === self::FAKE_API_KEY
                && ($query['q'] ?? null) === 'isbn:'.self::VALID_ISBN;
        });
    }

    /**
     * Http::fake() に渡す、Google Books API の URL パターンを返す。
     *
     * @return string クエリ文字列を含む URL に一致するパターン
     */
    private function googleBooksUrl(): string
    {
        return config('services.google_books.endpoint').'*';
    }
}
