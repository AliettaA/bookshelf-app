<?php

namespace Tests\Unit\Services;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use App\Services\ReadingReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * マイ読書レポートの集計（ReadingReportService）のテスト（ケースID RP1〜RP18）。
 *
 * サービスは DB からレビューを読むので、Tests\TestCase を継承して RefreshDatabase を使う。
 * 日時は travelTo() で固定し、レビューの created_at は固定日時からの日数差で明示する。
 */
class ReadingReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReadingReportService $service;

    /**
     * 現在日時を固定し、テスト対象のサービスを用意する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-03 12:00:00'));
        $this->service = $this->app->make(ReadingReportService::class);
    }

    /**
     * RP1【0件】レビューが0件のユーザーはエラーにならず、空の統計になる
     */
    public function test_rp1_empty_user_returns_empty_stats(): void
    {
        $stats = $this->service->buildStats(User::factory()->create());

        $this->assertSame(0, $stats['summary']['total_reviews']);
        $this->assertSame(0, $stats['summary']['books_read']);
        $this->assertSame(0.0, $stats['summary']['average_rating']);
        $this->assertSame([0, 0, 0, 0, 0], $stats['rating_distribution']->all());
        $this->assertTrue($stats['top_rated_books']->isEmpty());
        $this->assertTrue($stats['genre_ratings']->isEmpty());
    }

    /**
     * RP2【他ユーザー】基本統計と評価分布に、他のユーザーのレビューが入らない
     */
    public function test_rp2_summary_and_distribution_ignore_other_users(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $sharedBook = $this->createBook('自分も他人もレビューした書籍');
        $ownBook = $this->createBook('自分だけがレビューした書籍');
        $otherBook = $this->createBook('他人だけがレビューした書籍');

        $this->createReview($user, $sharedBook, 5);
        $this->createReview($user, $ownBook, 3);
        $this->createReview($otherUser, $sharedBook, 1);
        $this->createReview($otherUser, $otherBook, 1);
        $this->createReview($otherUser, $otherBook, 2);

        $stats = $this->service->buildStats($user);

        $this->assertSame(2, $stats['summary']['total_reviews']);
        $this->assertSame(2, $stats['summary']['books_read']);
        $this->assertSame(4.0, $stats['summary']['average_rating']);
        $this->assertSame([0, 0, 1, 0, 1], $stats['rating_distribution']->all());
    }

    /**
     * RP3【他ユーザー】高評価書籍に、他のユーザーのレビューが入らない
     */
    public function test_rp3_top_rated_books_ignore_other_users(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $ownBook = $this->createBook('自分が評価4の書籍');
        $otherBook = $this->createBook('他人が評価5の書籍');

        $this->createReview($user, $ownBook, 4);
        // 他人が同じ書籍に評価5をつけても、自分の評価（4）は変わらない
        $this->createReview($otherUser, $ownBook, 5);
        $this->createReview($otherUser, $otherBook, 5);

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertSame(['自分が評価4の書籍'], $topRatedBooks->pluck('title')->all());
        $this->assertSame(4, $topRatedBooks->first()['rating']);
    }

    /**
     * RP4【他ユーザー】ジャンル別評価に、他のユーザーのレビューが入らない
     */
    public function test_rp4_genre_ratings_ignore_other_users(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '歴史']);
        $book = $this->createBook('歴史の書籍', [$genre]);

        $this->createReview($user, $book, 4);
        collect(range(1, 3))->each(fn () => $this->createReview($otherUser, $book, 1));

        $genreRatings = $this->service->buildStats($user)['genre_ratings'];

        $this->assertCount(1, $genreRatings);
        $this->assertSame(1, $genreRatings->first()['count']);
        $this->assertEqualsWithDelta(4.0, $genreRatings->first()['average_rating'], 0.0001);
    }

    /**
     * RP5【基本統計】同じ書籍を複数回レビューしても、読了冊数は書籍の数で数える
     */
    public function test_rp5_summary_counts_unique_books(): void
    {
        $user = User::factory()->create();
        $repeatedBook = $this->createBook('2回レビューした書籍');
        $singleBook = $this->createBook('1回だけレビューした書籍');

        $this->createReview($user, $repeatedBook, 4);
        $this->createReview($user, $repeatedBook, 4);
        $this->createReview($user, $singleBook, 5);

        $summary = $this->service->buildStats($user)['summary'];

        $this->assertSame(3, $summary['total_reviews']);
        $this->assertSame(2, $summary['books_read']);
    }

    /**
     * RP6【評価分布】件数が0の星も 0 として含み、★1→★5 の5要素になる
     */
    public function test_rp6_distribution_includes_zero_counts(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook('評価分布の書籍');

        $this->createReview($user, $book, 2);
        $this->createReview($user, $book, 5);
        $this->createReview($user, $book, 5);

        $distribution = $this->service->buildStats($user)['rating_distribution'];

        $this->assertSame([0, 1, 0, 0, 2], $distribution->all());
    }

    /**
     * RP7【TOP5】高評価書籍が6冊以上あっても5件だけになる（外れるのは最下位）
     */
    public function test_rp7_top_rated_books_are_limited_to_five(): void
    {
        $user = User::factory()->create();

        // 1〜5冊目は評価5、6冊目だけ評価4（最下位）
        collect([5, 5, 5, 5, 5, 4])->each(function (int $rating, int $index) use ($user) {
            $number = $index + 1;
            $this->createReview($user, $this->createBook("TOP候補{$number}"), $rating, $this->daysAgo($number));
        });

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertSame(
            ['TOP候補1', 'TOP候補2', 'TOP候補3', 'TOP候補4', 'TOP候補5'],
            $topRatedBooks->pluck('title')->all()
        );
    }

    /**
     * RP8【TOP5】ジャンルが6つ以上あっても5件だけになる（外れるのは最下位）
     */
    public function test_rp8_genre_ratings_are_limited_to_five(): void
    {
        $user = User::factory()->create();

        // 1〜5番目のジャンルは平均5、6番目だけ平均4（最下位）
        collect([5, 5, 5, 5, 5, 4])->each(function (int $rating, int $index) use ($user) {
            $number = $index + 1;
            $genre = Genre::factory()->create(['name' => "ジャンル{$number}"]);
            $this->createReview($user, $this->createBook("ジャンル{$number}の書籍", [$genre]), $rating);
        });

        $genreRatings = $this->service->buildStats($user)['genre_ratings'];

        $this->assertSame(
            ['ジャンル1', 'ジャンル2', 'ジャンル3', 'ジャンル4', 'ジャンル5'],
            $genreRatings->pluck('name')->all()
        );
    }

    /**
     * RP9【高評価書籍】評価3以下の書籍は含まれず、評価4（境界）は含まれる
     */
    public function test_rp9_top_rated_excludes_ratings_below_four(): void
    {
        $user = User::factory()->create();

        $this->createReview($user, $this->createBook('評価3の書籍'), 3);
        $this->createReview($user, $this->createBook('評価4の書籍'), 4);

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertSame(['評価4の書籍'], $topRatedBooks->pluck('title')->all());
    }

    /**
     * RP10【高評価書籍】同じ書籍を複数回レビューした場合は最高評価を使い、書籍は1件にまとまる
     */
    public function test_rp10_top_rated_uses_highest_rating_per_book(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook('2回レビューした書籍');

        // 最高評価（5）が古く、新しいレビューは評価4
        $this->createReview($user, $book, 5, $this->daysAgo(10));
        $this->createReview($user, $book, 4, $this->daysAgo(1));

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertCount(1, $topRatedBooks);
        $this->assertSame(5, $topRatedBooks->first()['rating']);
    }

    /**
     * RP11【高評価書籍】評価が同じ書籍同士は、新しいレビューの書籍が先になる
     */
    public function test_rp11_top_rated_prefers_newer_review_when_ratings_tie(): void
    {
        $user = User::factory()->create();

        // 登録順（id順）と新しさの順が一致しないように作る
        $this->createReview($user, $this->createBook('3日前のレビュー'), 5, $this->daysAgo(3));
        $this->createReview($user, $this->createBook('5日前のレビュー'), 5, $this->daysAgo(5));
        $this->createReview($user, $this->createBook('1日前のレビュー'), 5, $this->daysAgo(1));

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertSame(
            ['1日前のレビュー', '3日前のレビュー', '5日前のレビュー'],
            $topRatedBooks->pluck('title')->all()
        );
    }

    /**
     * RP12【高評価書籍】評価も投稿日時も同じなら、レビューの id が大きい（後に登録した）書籍が先になる
     */
    public function test_rp12_top_rated_uses_id_when_created_at_is_same(): void
    {
        $user = User::factory()->create();
        $sameTime = $this->daysAgo(2);

        $this->createReview($user, $this->createBook('1番目に登録'), 5, $sameTime);
        $this->createReview($user, $this->createBook('2番目に登録'), 5, $sameTime);
        $this->createReview($user, $this->createBook('3番目に登録'), 5, $sameTime);

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertSame(
            ['3番目に登録', '2番目に登録', '1番目に登録'],
            $topRatedBooks->pluck('title')->all()
        );
    }

    /**
     * RP13【高評価書籍】書籍同士の新しさは、採用した（最高評価の）レビューの日時で決まる
     */
    public function test_rp13_top_rated_orders_by_chosen_review_not_latest_review(): void
    {
        $user = User::factory()->create();
        $bookA = $this->createBook('書籍A');
        $bookB = $this->createBook('書籍B');

        // 書籍A：採用されるのは10日前の評価5（1日前の評価4ではない）。書籍B：5日前の評価5
        $this->createReview($user, $bookA, 5, $this->daysAgo(10));
        $this->createReview($user, $bookA, 4, $this->daysAgo(1));
        $this->createReview($user, $bookB, 5, $this->daysAgo(5));

        $topRatedBooks = $this->service->buildStats($user)['top_rated_books'];

        $this->assertSame(['書籍B', '書籍A'], $topRatedBooks->pluck('title')->all());
        $this->assertSame([5, 5], $topRatedBooks->pluck('rating')->all());
    }

    /**
     * RP14【ジャンル別】平均評価の高いジャンルが先になる
     */
    public function test_rp14_genre_ratings_are_ordered_by_average_desc(): void
    {
        $user = User::factory()->create();

        // ジャンルの id 順と平均評価の順が一致しないように作る
        $lowGenre = Genre::factory()->create(['name' => '平均3のジャンル']);
        $highGenre = Genre::factory()->create(['name' => '平均5のジャンル']);
        $middleGenre = Genre::factory()->create(['name' => '平均4のジャンル']);
        $this->createReview($user, $this->createBook('書籍1', [$lowGenre]), 3);
        $this->createReview($user, $this->createBook('書籍2', [$highGenre]), 5);
        $this->createReview($user, $this->createBook('書籍3', [$middleGenre]), 4);

        $genreRatings = $this->service->buildStats($user)['genre_ratings'];

        $this->assertSame(
            ['平均5のジャンル', '平均4のジャンル', '平均3のジャンル'],
            $genreRatings->pluck('name')->all()
        );
    }

    /**
     * RP15【ジャンル別】平均評価が同じなら、レビュー件数の多いジャンルが先になる
     */
    public function test_rp15_genre_ratings_use_count_desc_when_average_ties(): void
    {
        $user = User::factory()->create();

        // 件数が少ないジャンルの方が id が小さい（id 順では結果が逆になる）
        $fewGenre = Genre::factory()->create(['name' => '1件のジャンル']);
        $manyGenre = Genre::factory()->create(['name' => '2件のジャンル']);
        $this->createReview($user, $this->createBook('書籍1', [$fewGenre]), 4);
        $manyBook = $this->createBook('書籍2', [$manyGenre]);
        $this->createReview($user, $manyBook, 4);
        $this->createReview($user, $manyBook, 4);

        $genreRatings = $this->service->buildStats($user)['genre_ratings'];

        $this->assertSame(['2件のジャンル', '1件のジャンル'], $genreRatings->pluck('name')->all());
        $this->assertSame([2, 1], $genreRatings->pluck('count')->all());
    }

    /**
     * RP16【ジャンル別】平均評価も件数も同じなら、ジャンルIDの小さい順になる
     */
    public function test_rp16_genre_ratings_use_genre_id_asc_when_average_and_count_tie(): void
    {
        $user = User::factory()->create();

        // id 順（C→B→A）と名前順（A→B→C）、レビュー作成順（A→B→C）が一致しないように作る
        $genreC = Genre::factory()->create(['name' => 'ジャンルC']);
        $genreB = Genre::factory()->create(['name' => 'ジャンルB']);
        $genreA = Genre::factory()->create(['name' => 'ジャンルA']);
        $this->createReview($user, $this->createBook('書籍A', [$genreA]), 4);
        $this->createReview($user, $this->createBook('書籍B', [$genreB]), 4);
        $this->createReview($user, $this->createBook('書籍C', [$genreC]), 4);

        $genreRatings = $this->service->buildStats($user)['genre_ratings'];

        $this->assertSame(['ジャンルC', 'ジャンルB', 'ジャンルA'], $genreRatings->pluck('name')->all());
        $this->assertSame([$genreC->id, $genreB->id, $genreA->id], $genreRatings->pluck('id')->all());
    }

    /**
     * RP17【ジャンル別】複数ジャンルの書籍は各ジャンルに数え、ジャンルのない書籍は集計に入らない
     */
    public function test_rp17_genre_ratings_count_review_for_each_genre_of_book(): void
    {
        $user = User::factory()->create();
        $novelGenre = Genre::factory()->create(['name' => '小説']);
        $historyGenre = Genre::factory()->create(['name' => '歴史']);

        $this->createReview($user, $this->createBook('2ジャンルの書籍', [$novelGenre, $historyGenre]), 5);
        $this->createReview($user, $this->createBook('ジャンルなしの書籍'), 1);

        $stats = $this->service->buildStats($user);

        $this->assertSame(['小説', '歴史'], $stats['genre_ratings']->pluck('name')->all());
        $this->assertSame([1, 1], $stats['genre_ratings']->pluck('count')->all());
        $this->assertSame([5, 5], $stats['genre_ratings']->pluck('average_rating')->all());
        // ジャンルがなくても、基本統計には数える
        $this->assertSame(2, $stats['summary']['total_reviews']);
    }

    /**
     * RP18【端数】サービスは平均を丸めず、生の値を返す（丸めは画面側）
     */
    public function test_rp18_averages_are_returned_unrounded(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create(['name' => '歴史']);
        $book = $this->createBook('歴史の書籍', [$genre]);

        // 4・4・5 の平均は 13/3（4.3333…）
        $this->createReview($user, $book, 4);
        $this->createReview($user, $book, 4);
        $this->createReview($user, $book, 5);

        $stats = $this->service->buildStats($user);

        $this->assertEqualsWithDelta(13 / 3, $stats['summary']['average_rating'], 0.000001);
        $this->assertEqualsWithDelta(13 / 3, $stats['genre_ratings']->first()['average_rating'], 0.000001);
        $this->assertNotSame(4.3, $stats['summary']['average_rating']);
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

    /**
     * 固定した現在日時から指定日数前の日時を返す。
     *
     * @param  int  $days  何日前か
     * @return Carbon 指定日数前の日時
     */
    private function daysAgo(int $days): Carbon
    {
        return now()->subDays($days);
    }
}
