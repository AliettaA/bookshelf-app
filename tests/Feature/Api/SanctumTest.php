<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Genre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 公開API の Sanctum 認証のテスト（ケースID SA1〜SA19）。
 *
 * BookApiTest（X12〜X19）は Sanctum::actingAs で書き込みの中身を確認している。
 * こちらは、トークンの発行・回数制限・401/403・判定順など、認証と認可の入り口を確認する。
 *
 * 回数制限はキャッシュに保存される。phpunit.xml の CACHE_DRIVER=array はテストごとに作り直されるため、
 * 回数がほかのテストに持ち越されることはない（setUp で設定を確認する）。
 *
 * 1つのテストの中でトークンを切り替えると、前のリクエストの認証済みユーザーが残ることがある。
 * そのため、1つのテストでは1ユーザーのトークンだけを使う。
 */
class SanctumTest extends TestCase
{
    use RefreshDatabase;

    /** テスト用ユーザーのパスワード（UserFactory の既定値） */
    private const PASSWORD = 'password';

    /** 存在しない書籍の ID */
    private const MISSING_BOOK_ID = 999999;

    /**
     * 回数制限のカウンターが、ほかのテストや開発環境に影響しないことを確認する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('array', config('cache.default'));
    }

    // ------------------------------------------------------------------
    // トークン発行
    // ------------------------------------------------------------------

    /**
     * SA1【発行】正しいログイン情報で 201 とトークンが返る（DB にはハッシュだけを保存する）
     */
    public function test_sa1_token_is_issued_with_201_for_valid_credentials(): void
    {
        $user = User::factory()->create(['email' => 'yamada@example.com']);

        $response = $this->postJson(route('api.v1.tokens.store'), [
            'email' => 'yamada@example.com',
            'password' => self::PASSWORD,
        ]);

        $response->assertCreated()->assertJsonStructure(['token']);

        $plainTextToken = $response->json('token');
        $this->assertMatchesRegularExpression('/^\d+\|.+$/', $plainTextToken);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $savedToken = PersonalAccessToken::firstOrFail();
        $this->assertSame($user->id, $savedToken->tokenable_id);
        $this->assertSame(User::class, $savedToken->tokenable_type);
        $this->assertNotSame($plainTextToken, $savedToken->token);
        $this->assertStringNotContainsString($savedToken->token, $plainTextToken);
    }

    /**
     * SA2【発行】ログイン情報が違う場合は 422 で、トークンは作られない（どちらが誤りでも同じメッセージ）
     */
    #[DataProvider('invalidCredentialsProvider')]
    public function test_sa2_token_is_rejected_with_422_for_wrong_credentials(string $email, string $password): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        $this->postJson(route('api.v1.tokens.store'), ['email' => $email, 'password' => $password])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email' => 'ログイン情報が登録されていません。']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * SA2 のデータ（パスワード違い／存在しないメールアドレス）
     *
     * @return array<string, array{string, string}> 名前をキー、[メールアドレス, パスワード] を値にした配列
     */
    public static function invalidCredentialsProvider(): array
    {
        return [
            'パスワードが違う' => ['yamada@example.com', 'wrong-password'],
            '存在しないメールアドレス' => ['nobody@example.com', self::PASSWORD],
        ];
    }

    /**
     * SA3【発行】入力が不正な場合は 422 と日本語メッセージ（email が配列でも 500 にならない）
     *
     * @param  array<string, mixed>  $payload  送信する内容
     * @param  array<string, string>  $errors  期待するエラー（項目名 => メッセージ）
     */
    #[DataProvider('invalidTokenInputProvider')]
    public function test_sa3_token_request_validates_input(array $payload, array $errors): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        $this->postJson(route('api.v1.tokens.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors($errors);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * SA3 のデータ（空／email のみ／password のみ／email が配列）
     *
     * @return array<string, array{array<string, mixed>, array<string, string>}> 名前をキー、[送信内容, 期待するエラー] を値にした配列
     */
    public static function invalidTokenInputProvider(): array
    {
        return [
            '空' => [
                [],
                ['email' => 'メールアドレスは必須です。', 'password' => 'パスワードは必須です。'],
            ],
            'email のみ' => [
                ['email' => 'yamada@example.com'],
                ['password' => 'パスワードは必須です。'],
            ],
            'password のみ' => [
                ['password' => self::PASSWORD],
                ['email' => 'メールアドレスは必須です。'],
            ],
            'email が配列' => [
                ['email' => ['yamada@example.com'], 'password' => self::PASSWORD],
                ['email' => 'メールアドレスは文字列で入力してください。'],
            ],
        ];
    }

    /**
     * SA4【回数制限】同じメールアドレスと IP から、5回目までは 201、6回目は 429（成功も数える）
     */
    public function test_sa4_sixth_request_from_same_email_and_ip_returns_429(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        collect(range(1, 5))->each(function (int $attempt): void {
            $this->issueToken('yamada@example.com', self::PASSWORD)->assertCreated();
        });

        $this->issueToken('yamada@example.com', self::PASSWORD)
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertDatabaseCount('personal_access_tokens', 5);
    }

    /**
     * SA5【回数制限】失敗した試行も数える（5回失敗すると、正しい情報でも 6回目は 429）
     */
    public function test_sa5_failed_attempts_also_count_toward_the_limit(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        collect(range(1, 5))->each(function (int $attempt): void {
            $this->issueToken('yamada@example.com', 'wrong-password')->assertStatus(422);
        });

        $this->issueToken('yamada@example.com', self::PASSWORD)->assertStatus(429);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * SA6【回数制限】メールアドレスと IP の組み合わせごとに数える（別のメールアドレス・別の IP は影響を受けない）
     */
    public function test_sa6_limit_is_per_email_and_ip_combination(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);
        User::factory()->create(['email' => 'suzuki@example.com']);

        collect(range(1, 5))->each(function (int $attempt): void {
            $this->issueToken('yamada@example.com', self::PASSWORD)->assertCreated();
        });
        $this->issueToken('yamada@example.com', self::PASSWORD)->assertStatus(429);

        // 同じ IP でも、別のメールアドレスは制限されない
        $this->issueToken('suzuki@example.com', self::PASSWORD)->assertCreated();

        // 同じメールアドレスでも、別の IP は制限されない
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5']);
        $this->issueToken('yamada@example.com', self::PASSWORD)->assertCreated();
    }

    /**
     * SA7【回数制限】メールアドレスの大文字・小文字を変えても、同じ枠で数える
     */
    public function test_sa7_email_case_variation_shares_the_same_limit(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        collect(range(1, 5))->each(function (int $attempt): void {
            $this->issueToken('yamada@example.com', 'wrong-password')->assertStatus(422);
        });

        $this->issueToken('YAMADA@Example.com', self::PASSWORD)->assertStatus(429);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    /**
     * SA8【回数制限】1分たつと、制限が解除される
     */
    public function test_sa8_limit_is_released_after_one_minute(): void
    {
        User::factory()->create(['email' => 'yamada@example.com']);

        collect(range(1, 5))->each(function (int $attempt): void {
            $this->issueToken('yamada@example.com', self::PASSWORD)->assertCreated();
        });
        $this->issueToken('yamada@example.com', self::PASSWORD)->assertStatus(429);

        $this->travel(61)->seconds();

        $this->issueToken('yamada@example.com', self::PASSWORD)->assertCreated();
    }

    // ------------------------------------------------------------------
    // 認証（401）
    // ------------------------------------------------------------------

    /**
     * SA9【401】トークンなしの登録・更新・削除は 401 で、DB は変わらない
     */
    #[DataProvider('writeOperationProvider')]
    public function test_sa9_write_endpoints_return_401_without_token(string $operation): void
    {
        [$genre, $book] = $this->createBookWithGenre();
        $before = $this->snapshot($book);

        $this->callWrite($operation, null, $book->id, $this->validPayload($genre))
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertSame($before, $this->snapshot($book));
    }

    /**
     * SA10【401】でたらめ・存在しない・削除済みのトークンでも 401 で、DB は変わらない
     */
    #[DataProvider('invalidTokenProvider')]
    public function test_sa10_write_endpoints_return_401_with_invalid_token(string $tokenKind, string $operation): void
    {
        [$genre, $book] = $this->createBookWithGenre();
        $before = $this->snapshot($book);

        $token = match ($tokenKind) {
            'garbage' => 'garbage-token',
            'nonexistent' => '99999|abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMN',
            'revoked' => $this->createRevokedToken(),
        };

        $this->callWrite($operation, $token, $book->id, $this->validPayload($genre))
            ->assertStatus(401)
            ->assertExactJson(['message' => 'Unauthenticated.']);

        $this->assertSame($before, $this->snapshot($book));
    }

    /**
     * SA9 のデータ（登録・更新・削除）
     *
     * @return array<string, array{string}> 名前をキー、[操作] を値にした配列
     */
    public static function writeOperationProvider(): array
    {
        return [
            '登録' => ['store'],
            '更新' => ['update'],
            '削除' => ['destroy'],
        ];
    }

    /**
     * SA10 のデータ（トークンの種類 × 操作）
     *
     * @return array<string, array{string, string}> 名前をキー、[トークンの種類, 操作] を値にした配列
     */
    public static function invalidTokenProvider(): array
    {
        $tokenKinds = [
            'でたらめな文字列' => 'garbage',
            '形式は正しいが存在しない' => 'nonexistent',
            '削除済み' => 'revoked',
        ];
        $operations = ['登録' => 'store', '更新' => 'update', '削除' => 'destroy'];

        return collect($tokenKinds)
            ->flatMap(fn (string $tokenKind, string $tokenLabel) => collect($operations)
                ->mapWithKeys(fn (string $operation, string $operationLabel) => [
                    "{$tokenLabel}／{$operationLabel}" => [$tokenKind, $operation],
                ]))
            ->all();
    }

    /**
     * SA11【GET】一覧・詳細はトークンなしでも、でたらめなトークンを付けても 200
     */
    #[DataProvider('publicReadProvider')]
    public function test_sa11_read_endpoints_are_public(string $endpoint, ?string $token): void
    {
        $book = Book::factory()->create();
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        $url = $endpoint === 'index'
            ? route('api.v1.books.index')
            : route('api.v1.books.show', $book);

        $this->getJson($url, $headers)->assertOk();
    }

    /**
     * SA11 のデータ（一覧・詳細 × トークンなし・でたらめなトークン）
     *
     * @return array<string, array{string, string|null}> 名前をキー、[エンドポイント, トークン] を値にした配列
     */
    public static function publicReadProvider(): array
    {
        return [
            '一覧／トークンなし' => ['index', null],
            '詳細／トークンなし' => ['show', null],
            '一覧／でたらめなトークン' => ['index', 'garbage-token'],
            '詳細／でたらめなトークン' => ['show', 'garbage-token'],
        ];
    }

    // ------------------------------------------------------------------
    // 本物のトークンを使う流れ
    // ------------------------------------------------------------------

    /**
     * SA12【流れ】発行したトークンを Bearer で送って書籍を登録できる（actingAs は使わない）
     */
    public function test_sa12_book_can_be_created_with_issued_bearer_token(): void
    {
        $user = User::factory()->create(['email' => 'yamada@example.com']);
        $genre = Genre::factory()->create();

        $token = $this->issueToken('yamada@example.com', self::PASSWORD)
            ->assertCreated()
            ->json('token');

        $response = $this->postJson(
            route('api.v1.books.store'),
            $this->validPayload($genre, ['title' => 'トークンで登録した本']),
            ['Authorization' => 'Bearer '.$token],
        );

        $response->assertCreated()->assertJsonPath('data.title', 'トークンで登録した本');

        $bookId = $response->json('data.id');
        $this->assertDatabaseHas('books', ['id' => $bookId, 'user_id' => $user->id]);

        // 詳細は認証なしで取得できる
        $this->getJson(route('api.v1.books.show', $bookId))
            ->assertOk()
            ->assertJsonPath('data.title', 'トークンで登録した本');
    }

    /**
     * SA13【流れ】登録者は、リクエストの user_id ではなくトークンのユーザーになる
     */
    public function test_sa13_registrant_is_the_token_user_not_request_value(): void
    {
        $tokenUser = User::factory()->create();
        $otherUser = User::factory()->create();
        $genre = Genre::factory()->create();

        $response = $this->callWrite(
            'store',
            $tokenUser->createToken('test')->plainTextToken,
            0,
            $this->validPayload($genre, ['user_id' => $otherUser->id]),
        );

        $response->assertCreated()->assertJsonMissingPath('data.user');

        $this->assertDatabaseHas('books', ['id' => $response->json('data.id'), 'user_id' => $tokenUser->id]);
        $this->assertDatabaseMissing('books', ['user_id' => $otherUser->id]);
    }

    // ------------------------------------------------------------------
    // 認可（403）
    // ------------------------------------------------------------------

    /**
     * SA14【403】他のユーザーの書籍の更新・削除は 403 で、DB は変わらない
     */
    #[DataProvider('updateOrDestroyProvider')]
    public function test_sa14_other_users_book_cannot_be_updated_or_deleted(string $operation): void
    {
        [$genre, $book] = $this->createBookWithGenre();
        $before = $this->snapshot($book);
        $token = User::factory()->create()->createToken('test')->plainTextToken;

        $this->callWrite($operation, $token, $book->id, $this->validPayload($genre, ['title' => '乗っ取りタイトル']))
            ->assertStatus(403)
            ->assertExactJson(['message' => 'この操作を実行する権限がありません。']);

        $this->assertSame($before, $this->snapshot($book));
    }

    /**
     * SA14 のデータ（更新・削除）
     *
     * @return array<string, array{string}> 名前をキー、[操作] を値にした配列
     */
    public static function updateOrDestroyProvider(): array
    {
        return [
            '更新' => ['update'],
            '削除' => ['destroy'],
        ];
    }

    // ------------------------------------------------------------------
    // PUT と PATCH
    // ------------------------------------------------------------------

    /**
     * SA15【PUT】任意項目（出版日・説明・画像URL）を送らなければ null になる
     */
    public function test_sa15_put_without_optional_fields_sets_them_to_null(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->for($user)->create([
            'published_date' => '2024-05-01',
            'description' => '元の説明',
            'image_url' => 'https://example.com/old.jpg',
        ]);
        $book->genres()->attach($genre->id);

        $this->callWrite('update', $user->createToken('test')->plainTextToken, $book->id, [
            'title' => '更新後のタイトル',
            'author' => '更新 太郎',
            'isbn' => $book->isbn,
            'genres' => [$genre->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.title', '更新後のタイトル')
            ->assertJsonPath('data.published_date', null)
            ->assertJsonPath('data.description', null)
            ->assertJsonPath('data.image_url', null);

        $book->refresh();
        $this->assertSame('更新後のタイトル', $book->title);
        $this->assertNull($book->published_date);
        $this->assertNull($book->description);
        $this->assertNull($book->image_url);
    }

    /**
     * SA16【PUT】ISBN を送らなければ 422「ISBNは必須です。」で、DB は変わらない
     */
    public function test_sa16_put_without_isbn_returns_422_and_keeps_data(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->for($user)->create();
        $book->genres()->attach($genre->id);
        $before = $this->snapshot($book);

        $this->callWrite('update', $user->createToken('test')->plainTextToken, $book->id, [
            'title' => '更新後のタイトル',
            'author' => '更新 太郎',
            'genres' => [$genre->id],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['isbn' => 'ISBNは必須です。']);

        $this->assertSame($before, $this->snapshot($book));
    }

    /**
     * SA17【PATCH】PATCH は 405 の JSON で返る。ルートを探す段階で判定するため、トークンがなくても 401 ではなく 405
     */
    #[DataProvider('patchTokenProvider')]
    public function test_sa17_patch_returns_405_json(bool $hasToken): void
    {
        [$genre, $book] = $this->createBookWithGenre();
        $before = $this->snapshot($book);
        $headers = $hasToken
            ? ['Authorization' => 'Bearer '.$book->user->createToken('test')->plainTextToken]
            : [];

        // Accept: application/json を付けずに送る
        $response = $this->patch(
            route('api.v1.books.show', $book),
            $this->validPayload($genre, ['title' => 'PATCHで更新したタイトル']),
            $headers,
        );

        $response->assertStatus(405)->assertHeader('Content-Type', 'application/json');
        $this->assertNotNull($response->json('message'));

        $allowedMethods = (string) $response->headers->get('Allow');
        $this->assertStringContainsString('PUT', $allowedMethods);
        $this->assertStringNotContainsString('PATCH', $allowedMethods);

        $this->assertSame($before, $this->snapshot($book));
    }

    /**
     * SA17 のデータ（トークンあり・トークンなし）
     *
     * @return array<string, array{bool}> 名前をキー、[トークンを付けるか] を値にした配列
     */
    public static function patchTokenProvider(): array
    {
        return [
            'トークンあり' => [true],
            'トークンなし（401 ではなく 405）' => [false],
        ];
    }

    // ------------------------------------------------------------------
    // エラーの判定順・JSON
    // ------------------------------------------------------------------

    /**
     * SA18【判定順】認証（401）→ 書籍の存在（404）→ 入力内容（422）→ 権限（403）の順に判定する
     */
    #[DataProvider('errorPrecedenceProvider')]
    public function test_sa18_error_precedence_is_401_404_422_403(
        string $operation,
        bool $hasToken,
        string $target,
        string $body,
        int $expectedStatus,
    ): void {
        [$genre, $othersBook] = $this->createBookWithGenre();
        $before = $this->snapshot($othersBook);
        $token = $hasToken ? User::factory()->create()->createToken('test')->plainTextToken : null;

        $bookId = $target === 'missing' ? self::MISSING_BOOK_ID : $othersBook->id;
        $payload = $body === 'valid' ? $this->validPayload($genre) : [];

        $response = $this->callWrite($operation, $token, $bookId, $payload)->assertStatus($expectedStatus);

        match ($expectedStatus) {
            401 => $response->assertExactJson(['message' => 'Unauthenticated.']),
            404 => $response->assertExactJson(['message' => '書籍が見つかりませんでした。']),
            422 => $response->assertJsonValidationErrors(['title' => 'タイトルは必須です。']),
            403 => $response->assertExactJson(['message' => 'この操作を実行する権限がありません。']),
        };

        // どのエラーでも、他人の書籍は変わらない
        $this->assertSame($before, $this->snapshot($othersBook));
    }

    /**
     * SA18 のデータ（操作・トークンの有無・対象・入力内容 → 期待するステータス）
     *
     * @return array<string, array{string, bool, string, string, int}> 名前をキー、[操作, トークンの有無, 対象, 入力内容, ステータス] を値にした配列
     */
    public static function errorPrecedenceProvider(): array
    {
        return [
            '更新：トークンなし＋存在しない書籍＋不正な入力 → 401' => ['update', false, 'missing', 'invalid', 401],
            '更新：トークンなし＋他人の書籍＋正しい入力 → 401（403 ではない）' => ['update', false, 'others', 'valid', 401],
            '更新：トークンあり＋存在しない書籍＋不正な入力 → 404（422 ではない）' => ['update', true, 'missing', 'invalid', 404],
            '更新：トークンあり＋他人の書籍＋不正な入力 → 422（403 ではない）' => ['update', true, 'others', 'invalid', 422],
            '更新：トークンあり＋他人の書籍＋正しい入力 → 403' => ['update', true, 'others', 'valid', 403],
            '削除：トークンなし＋存在しない書籍 → 401（404 ではない）' => ['destroy', false, 'missing', 'valid', 401],
        ];
    }

    /**
     * SA19【JSON】Accept ヘッダーがなくても、api/* のエラーは JSON で返る（302 にならない）
     */
    #[DataProvider('errorWithoutAcceptProvider')]
    public function test_sa19_api_errors_are_json_without_accept_header(string $case, int $expectedStatus): void
    {
        [$genre, $book] = $this->createBookWithGenre();
        $token = User::factory()->create()->createToken('test')->plainTextToken;
        $headers = ['Authorization' => 'Bearer '.$token];

        // postJson などではなく post などで送る（Accept: application/json を付けない）
        $response = match ($case) {
            '401' => $this->post(route('api.v1.books.store'), []),
            '403' => $this->put(route('api.v1.books.update', $book), $this->validPayload($genre), $headers),
            '404書籍' => $this->put(route('api.v1.books.update', self::MISSING_BOOK_ID), $this->validPayload($genre), $headers),
            '404URL' => $this->get('/api/v1/not-found-path'),
            '405' => $this->patch(route('api.v1.books.show', $book), $this->validPayload($genre), $headers),
            '422' => $this->post(route('api.v1.tokens.store'), []),
        };

        $response->assertStatus($expectedStatus)->assertHeader('Content-Type', 'application/json');
        $this->assertNotNull($response->json('message'));
    }

    /**
     * SA19 のデータ（エラーの種類 → ステータス）
     *
     * @return array<string, array{string, int}> 名前をキー、[エラーの種類, ステータス] を値にした配列
     */
    public static function errorWithoutAcceptProvider(): array
    {
        return [
            '401（トークンなし）' => ['401', 401],
            '403（他人の書籍）' => ['403', 403],
            '404（存在しない書籍）' => ['404書籍', 404],
            '404（存在しない URL）' => ['404URL', 404],
            '405（PATCH）' => ['405', 405],
            '422（トークン発行の入力が空）' => ['422', 422],
        ];
    }

    // ------------------------------------------------------------------
    // 補助メソッド
    // ------------------------------------------------------------------

    /**
     * トークン発行 API を呼ぶ。
     *
     * @param  string  $email  メールアドレス
     * @param  string  $password  パスワード
     * @return TestResponse 発行 API のレスポンス
     */
    private function issueToken(string $email, string $password): TestResponse
    {
        return $this->postJson(route('api.v1.tokens.store'), ['email' => $email, 'password' => $password]);
    }

    /**
     * 登録・更新・削除のいずれかを、トークンを付けて（または付けずに）呼ぶ。
     *
     * @param  string  $operation  操作（store・update・destroy）
     * @param  string|null  $token  平文のトークン。null ならトークンを付けない
     * @param  int  $bookId  更新・削除する書籍の ID（登録では使わない）
     * @param  array<string, mixed>  $payload  送信する内容
     * @return TestResponse 書き込み API のレスポンス
     */
    private function callWrite(string $operation, ?string $token, int $bookId, array $payload): TestResponse
    {
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return match ($operation) {
            'store' => $this->postJson(route('api.v1.books.store'), $payload, $headers),
            'update' => $this->putJson(route('api.v1.books.update', $bookId), $payload, $headers),
            'destroy' => $this->deleteJson(route('api.v1.books.destroy', $bookId), [], $headers),
        };
    }

    /**
     * 書籍の登録・更新で送る、正しい入力内容を返す。
     *
     * @param  Genre  $genre  紐付けるジャンル
     * @param  array<string, mixed>  $overrides  上書きする項目
     * @return array<string, mixed> 送信する内容
     */
    private function validPayload(Genre $genre, array $overrides = []): array
    {
        return array_merge([
            'title' => 'テスト用の本',
            'author' => 'テスト 太郎',
            'isbn' => '9784999999990',
            'published_date' => '2024-05-01',
            'description' => 'テスト用の説明です。',
            'image_url' => 'https://example.com/image.jpg',
            'genres' => [$genre->id],
        ], $overrides);
    }

    /**
     * ジャンルを1つ紐付けた書籍（登録者は別のユーザー）を作る。
     *
     * @return array{Genre, Book} ジャンルと書籍
     */
    private function createBookWithGenre(): array
    {
        $genre = Genre::factory()->create();
        $book = Book::factory()->create();
        $book->genres()->attach($genre->id);

        return [$genre, $book];
    }

    /**
     * 発行後に削除したトークン（失効済み）の平文を返す。
     *
     * @return string 平文のトークン
     */
    private function createRevokedToken(): string
    {
        $newToken = User::factory()->create()->createToken('test');
        $newToken->accessToken->delete();

        return $newToken->plainTextToken;
    }

    /**
     * 書籍の現在の状態（全項目・ジャンルの紐付け・書籍の総数）を取得する。変更されていないことの確認に使う。
     *
     * @param  Book  $book  確認する書籍
     * @return array{attributes: array<string, mixed>|null, genre_ids: array<int, int>, book_count: int} 書籍の状態
     */
    private function snapshot(Book $book): array
    {
        return [
            'attributes' => Book::find($book->id)?->getAttributes(),
            'genre_ids' => $book->genres()->pluck('genres.id')->sort()->values()->all(),
            'book_count' => Book::count(),
        ];
    }
}
