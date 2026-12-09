<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * マイ読書レポート画面のテスト（ケースID RP19〜RP28）。
 *
 * 集計ロジックは tests/Unit/Services/ReadingReportServiceTest（RP1〜RP18）で確認しているので、
 * ここでは認証・画面への表示・Blade での丸め方を確認する。
 * 日時は travelTo() で固定し、レビューの created_at は固定日時からの日数差で明示する。
 */
class ReportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 現在日時を固定する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
    }

    /**
     * RP19【認証】未ログインではレポート画面を見られず、ログイン画面へ移動する
     */
    public function test_rp19_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.index'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /**
     * RP20【表示】ログインユーザーはレポート画面を表示でき、4つの見出しが表示される
     */
    public function test_rp20_logged_in_user_can_see_report(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewIs('reports.index')
            ->assertViewHas('stats')
            ->assertSeeText('マイ読書レポート')
            ->assertSeeText('基本統計')
            ->assertSeeText('評価分布')
            ->assertSeeText('高評価書籍 TOP5')
            ->assertSeeText('ジャンル別評価傾向 TOP5');
    }

    /**
     * RP21【0件】レビューが0件のユーザーはエラーにならず、空の表示になる
     */
    public function test_rp21_report_with_no_data_shows_empty_state(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('reports.index'))
            ->assertOk();

        // 総レビュー数・読了冊数は 0（値の直後のラベルまで含めて確認する）
        $response->assertSeeInOrder([
            'text-blue-600 mb-2">0</div>', '総レビュー数',
            'text-green-600 mb-2">0</div>', '読了冊数',
        ], false);
        // 平均評価は「-」。「-」は class 名にも含まれるので、前後の HTML まで含めて確認する
        $this->assertMatchesRegularExpression(
            '/text-yellow-500 mb-2">\s*-\s*<\/div>\s*<div class="text-sm text-gray-600">平均評価/u',
            $response->getContent()
        );
        // 評価分布は5段階すべて 0件・幅0%
        $response->assertSeeInOrder(
            collect(range(1, 5))->flatMap(fn () => ['width: 0%', '0件'])->all(),
            false
        );
        $response->assertSeeText('4星以上の書籍がありません')
            ->assertSeeText('ジャンルが設定された書籍のレビューがありません');
    }

    /**
     * RP22【他ユーザー】他のユーザーのレビュー・書籍・ジャンルは画面に表示されない
     */
    public function test_rp22_report_does_not_show_other_users_data(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownGenre = Genre::factory()->create(['name' => 'わたしのジャンル']);
        $otherGenre = Genre::factory()->create(['name' => 'ほかのジャンル']);
        $ownBook = $this->createBook('わたしの書籍', [$ownGenre]);
        $otherBook = $this->createBook('ほかの書籍', [$otherGenre]);

        $this->createReview($user, $ownBook, 5);
        $this->createReview($otherUser, $ownBook, 5);
        $this->createReview($otherUser, $otherBook, 5);
        $this->createReview($otherUser, $otherBook, 4);

        $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'text-blue-600 mb-2">1</div>', '総レビュー数',
                'text-green-600 mb-2">1</div>', '読了冊数',
            ], false)
            ->assertSeeText('わたしの書籍')
            ->assertSeeText('わたしのジャンル')
            ->assertDontSeeText('ほかの書籍')
            ->assertDontSeeText('ほかのジャンル');
    }

    /**
     * RP23【端数】平均評価は Blade の number_format で小数第1位に丸めて表示される
     *
     * number_format は PHP の round() と同じ四捨五入（0.5 は切り上げ）。
     * 2.25 は2進数で正確に表せる値なので、浮動小数点の誤差なく 2.3 になる。
     *
     * @param  array<int, int>  $ratings  レビューの評価（1冊につき1件）
     * @param  string  $expected  表示されるはずの平均評価
     * @param  string  $unexpected  表示されてはいけない値（丸め方の違いを見分ける）
     */
    #[DataProvider('averageRatingProvider')]
    public function test_rp23_average_rating_is_displayed_with_one_decimal(array $ratings, string $expected, string $unexpected): void
    {
        $user = User::factory()->create();
        collect($ratings)->each(
            fn (int $rating, int $index) => $this->createReview($user, $this->createBook('平均確認用'.($index + 1)), $rating)
        );

        $response = $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder(['基本統計', $expected, '平均評価']);

        // ページ全体にはロゴ SVG の座標などの数字があるので、否定は基本統計のブロックの中だけで確認する
        $summaryHtml = Str::between($response->getContent(), '基本統計', '評価分布');
        $this->assertStringNotContainsString($unexpected, $summaryHtml);
    }

    /**
     * RP23 のデータプロバイダ。ジャンルのない書籍だけを使い、ジャンル側の平均が画面に出ないようにする。
     *
     * @return array<string, array{0: array<int, int>, 1: string, 2: string}> 評価の組・表示される値・表示されてはいけない値
     */
    public static function averageRatingProvider(): array
    {
        return [
            '4・4・5（4.333…）は 4.3 に丸める' => [[4, 4, 5], '4.3', '4.33'],
            '2・2・2・3（2.25）は四捨五入で 2.3' => [[2, 2, 2, 3], '2.3', '2.2'],
            '4・5（4.5）は丸めずに 4.5' => [[4, 5], '4.5', '4.50'],
        ];
    }

    /**
     * RP24【端数】ジャンル別の平均評価も小数第1位で表示され、レビュー件数が表示される
     */
    public function test_rp24_genre_average_is_displayed_with_one_decimal(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '歴史']);
        $book = $this->createBook('ジャンル平均確認用', [$genre]);

        // 4・4・5 の平均は 4.333…
        $this->createReview($user, $book, 4);
        $this->createReview($user, $book, 4);
        $this->createReview($user, $book, 5);

        $response = $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder(['ジャンル別評価傾向 TOP5', '歴史', '3件のレビュー', '4.3', '平均評価']);

        // 否定はジャンル別評価傾向のブロックの中だけで確認する（ロゴ SVG の座標などを避ける）
        $genreHtml = Str::after($response->getContent(), 'ジャンル別評価傾向 TOP5');
        $this->assertStringNotContainsString('4.33', $genreHtml);
    }

    /**
     * RP25【評価分布】★ごとの件数と、最大件数を基準にした棒の幅（%）が表示される
     */
    public function test_rp25_rating_distribution_is_displayed(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook('評価分布の書籍');

        // ★1が1件、★3が2件、★5が4件（最大4件なので 25%・50%・100%。★2・★4 は 0件）
        collect([1, 3, 3, 5, 5, 5, 5])->each(fn (int $rating) => $this->createReview($user, $book, $rating));

        $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'width: 25%', '1件',
                'width: 0%', '0件',
                'width: 50%', '2件',
                'width: 0%', '0件',
                'width: 100%', '4件',
            ], false);
    }

    /**
     * RP26【TOP5】高評価書籍は5件だけ、順位順に、著者・★・詳細へのリンクつきで表示される
     */
    public function test_rp26_top_rated_books_show_only_five(): void
    {
        $user = User::factory()->create();

        // 候補の番号が表示順位。1〜4は評価5、5〜6は評価4（6位は表示されない）。
        // 登録順（id順）と順位が逆になるよう、1位から順に登録する
        $books = collect([5, 5, 5, 5, 4, 4])->map(function (int $rating, int $index) use ($user) {
            $number = $index + 1;
            $book = $this->createBook("TOP候補{$number}");
            $this->createReview($user, $book, $rating, now()->subDays($number));

            return $book;
        });

        $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'TOP候補1', 'TOP候補1の著者',
                'TOP候補2', 'TOP候補3', 'TOP候補4',
                'TOP候補5', 'TOP候補5の著者', '★★★★☆',
            ])
            ->assertDontSee('TOP候補6')
            ->assertSee(route('books.show', $books->first()), false);
    }

    /**
     * RP27【高評価書籍】同じ書籍を複数回レビューしても1回だけ表示され、最高評価の★で表示される
     */
    public function test_rp27_top_rated_book_is_shown_once_with_best_rating(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook('2回レビューした書籍');

        $this->createReview($user, $book, 5, now()->subDays(10));
        $this->createReview($user, $book, 4, now()->subDays(1));

        $response = $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder(['2回レビューした書籍', '★★★★★']);

        // 詳細ページへのリンクが1つだけ（タイトルは著者名にも含まれるので、リンクの数で数える）
        $this->assertSame(1, substr_count($response->getContent(), route('books.show', $book)));
        // 評価5なので ☆ は1つも表示されない
        $response->assertDontSee('☆');
    }

    /**
     * RP28【TOP5】ジャンル別評価は5件だけ、平均評価の降順→件数の降順で、件数・平均・詳細へのリンクつきで表示される
     */
    public function test_rp28_genre_ratings_show_in_ranking_order_and_limit(): void
    {
        $user = User::factory()->create();

        // 順位の番号を名前につける。ジャンルの id 順が順位と逆になるよう、6位から順に作る
        // 1位：5  2位：5・4（平均4.5）  3位：4・4（平均4.0・2件）  4位：4（平均4.0・1件）  5位：3  6位：2（表示されない）
        $genres = collect([
            6 => [2],
            5 => [3],
            4 => [4],
            3 => [4, 4],
            2 => [5, 4],
            1 => [5],
        ])->map(function (array $ratings, int $rank) use ($user) {
            $genre = Genre::factory()->create(['name' => "順位ジャンル{$rank}"]);
            $book = $this->createBook("順位{$rank}の書籍", [$genre]);
            collect($ratings)->each(fn (int $rating) => $this->createReview($user, $book, $rating));

            return $genre;
        });

        $this->actingAs($user)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'ジャンル別評価傾向 TOP5',
                '順位ジャンル1', '1件のレビュー', '5.0', '平均評価',
                '順位ジャンル2', '2件のレビュー', '4.5', '平均評価',
                '順位ジャンル3', '2件のレビュー', '4.0', '平均評価',
                '順位ジャンル4', '1件のレビュー', '4.0', '平均評価',
                '順位ジャンル5', '1件のレビュー', '3.0', '平均評価',
            ])
            ->assertDontSee('順位ジャンル6')
            ->assertSee(route('genres.show', $genres->get(1)), false);
    }

    /**
     * テスト用に書籍を作る（タイトル・著者は固定値、ジャンルがあれば紐付ける）。
     *
     * @param  string  $title  書籍のタイトル
     * @param  array<int, Genre>  $genres  紐付けるジャンル
     * @return Book 作成した書籍
     */
    private function createBook(string $title, array $genres = []): Book
    {
        $book = Book::factory()->create([
            'title' => $title,
            'author' => "{$title}の著者",
        ]);
        $book->genres()->attach(collect($genres)->pluck('id')->all());

        return $book;
    }

    /**
     * テスト用にレビューを作る（評価は必ず指定し、投稿日時は固定日時からの差で指定する）。
     *
     * @param  User  $user  投稿者
     * @param  Book  $book  対象の書籍
     * @param  int  $rating  評価（1〜5）
     * @param  Carbon|null  $createdAt  投稿日時（省略時は固定した現在日時）
     * @return Review 作成したレビュー
     */
    private function createReview(User $user, Book $book, int $rating, ?Carbon $createdAt = null): Review
    {
        return Review::factory()->for($user)->for($book)->create([
            'rating' => $rating,
            'created_at' => $createdAt ?? now(),
        ]);
    }
}
