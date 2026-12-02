<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 書籍一覧の検索・絞り込み・並び替えと、出版日の任意化・ISBN の必須のテスト（ケースID S1〜S22）。
 *
 * 仕様は CLAUDE.md §7（books.index）と §10。確かめたい値（タイトル・著者）は固定し、ランダムな値に左右されないようにする。
 */
class BookSearchTest extends TestCase
{
    use RefreshDatabase;

    private const NOT_FOUND_MESSAGE = '書籍が見つかりませんでした。';

    // ------------------------------------------------------------------
    // 検索・絞り込み
    // ------------------------------------------------------------------

    /**
     * S1【検索】keyword はタイトルだけ・著者だけに含まれる語のどちらでもヒットし、一致しない書籍は出ない
     */
    public function test_s1_keyword_matches_title_only_and_author_only_words(): void
    {
        $this->createBook('吾輩は猫である', ['author' => '著者A']);
        $this->createBook('別の書籍', ['author' => '夏目 漱石']);
        $this->createBook('無関係の書籍', ['author' => '著者C']);

        // タイトルだけに含まれる語
        $this->get(route('books.index', ['keyword' => '吾輩']))
            ->assertOk()
            ->assertSee('吾輩は猫である')
            ->assertDontSee('別の書籍')
            ->assertDontSee('無関係の書籍');

        // 著者だけに含まれる語
        $this->get(route('books.index', ['keyword' => '漱石']))
            ->assertOk()
            ->assertSee('別の書籍')
            ->assertDontSee('吾輩は猫である')
            ->assertDontSee('無関係の書籍');

        // どれにも一致しない語
        $this->get(route('books.index', ['keyword' => '存在しない語']))
            ->assertOk()
            ->assertSee(self::NOT_FOUND_MESSAGE)
            ->assertDontSee('吾輩は猫である')
            ->assertDontSee('別の書籍')
            ->assertDontSee('無関係の書籍');
    }

    /**
     * S2【検索】keyword と genre を組み合わせると、両方を満たす書籍だけが出る
     */
    public function test_s2_keyword_and_genre_return_only_books_matching_both(): void
    {
        $target = Genre::factory()->create(['name' => '対象ジャンル']);
        $other = Genre::factory()->create(['name' => '別ジャンル']);

        // 両方を満たす（タイトルに一致・著者に一致）
        $this->createBook('共通語の本', ['author' => '著者A'])->genres()->attach($target->id);
        $this->createBook('別名の本', ['author' => '共通語 太郎'])->genres()->attach($target->id);

        // keyword だけ一致（ジャンル違い。タイトルに一致・著者に一致）
        $this->createBook('共通語だけ一致の本', ['author' => '著者C'])->genres()->attach($other->id);
        $this->createBook('著者一致だけの本', ['author' => '共通語 次郎'])->genres()->attach($other->id);

        // genre だけ一致
        $this->createBook('ジャンルだけ一致の本', ['author' => '著者D'])->genres()->attach($target->id);

        $this->get(route('books.index', ['keyword' => '共通語', 'genre' => $target->id]))
            ->assertOk()
            ->assertSee('共通語の本')
            ->assertSee('別名の本')
            ->assertDontSee('共通語だけ一致の本')
            ->assertDontSee('著者一致だけの本')
            ->assertDontSee('ジャンルだけ一致の本')
            ->assertSee('検索結果: 2件');
    }

    /**
     * S3【検索】keyword の % と _ は普通の文字として扱われる
     */
    public function test_s3_keyword_treats_percent_and_underscore_as_plain_characters(): void
    {
        $this->createBook('100%達成の本');
        $this->createBook('100点達成の本');
        $this->createBook('under_score本');
        $this->createBook('underXscore本');

        // % はワイルドカードではなく、% を含むタイトルだけに一致する
        $this->get(route('books.index', ['keyword' => '%']))
            ->assertOk()
            ->assertSee('100%達成の本')
            ->assertDontSee('100点達成の本')
            ->assertDontSee('under_score本')
            ->assertDontSee('underXscore本');

        // _ は任意の1文字ではなく、_ を含むタイトルだけに一致する
        $this->get(route('books.index', ['keyword' => '_']))
            ->assertOk()
            ->assertSee('under_score本')
            ->assertDontSee('underXscore本')
            ->assertDontSee('100%達成の本')
            ->assertDontSee('100点達成の本');
    }

    /**
     * S4【絞り込み】genre を指定すると、そのジャンルの書籍だけが出る
     */
    public function test_s4_genre_returns_only_books_of_that_genre(): void
    {
        $novel = Genre::factory()->create(['name' => '小説']);
        $cooking = Genre::factory()->create(['name' => '料理']);

        $this->createBook('ノベル本A')->genres()->attach($novel->id);
        $this->createBook('ノベル本B')->genres()->attach($novel->id);
        $this->createBook('レシピ本')->genres()->attach($cooking->id);
        $this->createBook('ジャンルなしの本');

        $this->get(route('books.index', ['genre' => $novel->id]))
            ->assertOk()
            ->assertSee('ノベル本A')
            ->assertSee('ノベル本B')
            ->assertDontSee('レシピ本')
            ->assertDontSee('ジャンルなしの本')
            ->assertSee('検索結果: 2件');
    }

    /**
     * S5【絞り込み】genre が空（プルダウンの「すべて」）なら絞り込みなし
     */
    public function test_s5_empty_genre_does_not_filter(): void
    {
        $novel = Genre::factory()->create();
        $this->createBook('ノベル本A')->genres()->attach($novel->id);
        $this->createBook('ジャンルなしの本');

        // 検索フォームを何も入力せずに送信したときのクエリ
        $this->get('/books?keyword=&genre=&sort=newest')
            ->assertOk()
            ->assertSee('ノベル本A')
            ->assertSee('ジャンルなしの本')
            ->assertDontSee(self::NOT_FOUND_MESSAGE)
            ->assertDontSee('検索結果');
    }

    /**
     * S6【絞り込み】genre が数字でない値・存在しない ID なら0件で、メッセージが表示される
     */
    #[DataProvider('invalidGenreProvider')]
    public function test_s6_non_numeric_or_nonexistent_genre_returns_no_books(string $genre): void
    {
        // '1abc' が ID 1 として扱われないことを確かめるため、ID 1 のジャンルを用意する
        $existing = Genre::factory()->create(['id' => 1, 'name' => '対象ジャンル']);
        $this->createBook('ジャンルありの本')->genres()->attach($existing->id);

        $this->get(route('books.index', ['genre' => $genre]))
            ->assertOk()
            ->assertSee(self::NOT_FOUND_MESSAGE)
            ->assertSee('検索結果: 0件')
            ->assertDontSee('ジャンルありの本');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidGenreProvider(): array
    {
        return [
            '文字' => ['abc'],
            '数字の後ろに文字' => ['1abc'],
            '小数' => ['1.5'],
            '負の数' => ['-1'],
            '存在しないID' => ['9999'],
        ];
    }

    /**
     * S7【検索】keyword か genre があるときは「検索結果: ◯件」が表示される（全体の件数で、条件がなければ出ない）
     */
    public function test_s7_shows_total_count_only_when_keyword_or_genre_is_given(): void
    {
        // keyword に一致する書籍は11件（1ページ目は10件だが、件数は全体の11件）
        Collection::times(11, fn (int $number) => $this->createBook(sprintf('件数確認の本%02d', $number)));
        $genre = Genre::factory()->create();
        $this->createBook('ジャンル件数の本A')->genres()->attach($genre->id);
        $this->createBook('ジャンル件数の本B')->genres()->attach($genre->id);

        $this->get(route('books.index', ['keyword' => '件数確認']))
            ->assertOk()
            ->assertSee('検索結果: 11件');

        $this->get(route('books.index', ['genre' => $genre->id]))
            ->assertOk()
            ->assertSee('検索結果: 2件');

        $this->get(route('books.index'))
            ->assertOk()
            ->assertDontSee('検索結果');
    }

    // ------------------------------------------------------------------
    // 並び替え
    // ------------------------------------------------------------------

    /**
     * S8【並び替え】newest（指定なしも）は新しい順
     */
    public function test_s8_sort_newest_is_default_and_orders_newest_first(): void
    {
        $this->createBooksForTimeSort();

        // 指定なし
        $this->get(route('books.index'))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Book', 'Bravo Book', 'Charlie Book']);

        // newest を指定
        $this->get(route('books.index', ['sort' => 'newest']))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Book', 'Bravo Book', 'Charlie Book']);
    }

    /**
     * S9【並び替え】oldest は古い順
     */
    public function test_s9_sort_oldest_orders_oldest_first(): void
    {
        $this->createBooksForTimeSort();

        $this->get(route('books.index', ['sort' => 'oldest']))
            ->assertOk()
            ->assertSeeInOrder(['Charlie Book', 'Bravo Book', 'Alpha Book']);
    }

    /**
     * S10【並び替え】title はタイトル順
     */
    public function test_s10_sort_title_orders_by_title(): void
    {
        $this->createBooksForTimeSort();

        $this->get(route('books.index', ['sort' => 'title']))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Book', 'Bravo Book', 'Charlie Book']);
    }

    /**
     * S11【並び替え】rating は平均評価の高い順（レビュー件数の多さでは決まらない）
     */
    public function test_s11_sort_rating_orders_by_average_rating_descending(): void
    {
        $this->createBookWithReviews('Rated Low', [1, 2]); // 平均 1.5（レビュー2件）
        $this->createBookWithReviews('Rated High', [5, 4]); // 平均 4.5（レビュー2件）
        $this->createBookWithReviews('Rated Mid', [3]); // 平均 3（レビュー1件）

        $this->get(route('books.index', ['sort' => 'rating']))
            ->assertOk()
            ->assertSeeInOrder(['Rated High', 'Rated Mid', 'Rated Low']);
    }

    /**
     * S12【並び替え】rating の同順位は、レビュー件数の多い順 → id の降順
     */
    public function test_s12_sort_rating_breaks_ties_by_review_count_then_id_descending(): void
    {
        // どれも平均 4。作る順は A → B → C
        $this->createBookWithReviews('Rating Tie A', [4]); // 1件
        $this->createBookWithReviews('Rating Tie B', [4, 4]); // 2件
        $this->createBookWithReviews('Rating Tie C', [4]); // 1件（A と平均も件数も同じで、id が大きい）

        $this->get(route('books.index', ['sort' => 'rating']))
            ->assertOk()
            ->assertSeeInOrder(['Rating Tie B', 'Rating Tie C', 'Rating Tie A']);
    }

    /**
     * S13【並び替え】rating ではレビューのない書籍が最後になる
     */
    public function test_s13_sort_rating_puts_books_without_reviews_last(): void
    {
        $this->createBook('Unreviewed Early');
        $this->createBookWithReviews('Reviewed Low', [1]);
        $this->createBook('Unreviewed Late');

        // レビューのない書籍は、id が大きくても評価のある書籍より後ろ（レビューなし同士は id の降順）
        $this->get(route('books.index', ['sort' => 'rating']))
            ->assertOk()
            ->assertSeeInOrder(['Reviewed Low', 'Unreviewed Late', 'Unreviewed Early']);
    }

    /**
     * S14【並び替え】newest の同順位（created_at が同じ）は id の降順
     */
    public function test_s14_sort_newest_breaks_ties_by_id_descending(): void
    {
        $createdAt = now()->subDay();
        $this->createBook('Tie First', ['created_at' => $createdAt]);
        $this->createBook('Tie Second', ['created_at' => $createdAt]);
        $this->createBook('Tie Third', ['created_at' => $createdAt]);

        $this->get(route('books.index', ['sort' => 'newest']))
            ->assertOk()
            ->assertSeeInOrder(['Tie Third', 'Tie Second', 'Tie First']);
    }

    /**
     * S15【並び替え】oldest の同順位（created_at が同じ）は id の昇順
     */
    public function test_s15_sort_oldest_breaks_ties_by_id_ascending(): void
    {
        $createdAt = now()->subDay();
        $this->createBook('Tie First', ['created_at' => $createdAt]);
        $this->createBook('Tie Second', ['created_at' => $createdAt]);
        $this->createBook('Tie Third', ['created_at' => $createdAt]);

        $this->get(route('books.index', ['sort' => 'oldest']))
            ->assertOk()
            ->assertSeeInOrder(['Tie First', 'Tie Second', 'Tie Third']);
    }

    /**
     * S16【並び替え】title の同順位（タイトルが同じ）は id の昇順（著者で作った順を見分ける）
     */
    public function test_s16_sort_title_breaks_ties_by_id_ascending(): void
    {
        $this->createBook('Same Title', ['author' => 'Writer First']);
        $this->createBook('Same Title', ['author' => 'Writer Second']);
        $this->createBook('Same Title', ['author' => 'Writer Third']);

        $this->get(route('books.index', ['sort' => 'title']))
            ->assertOk()
            ->assertSeeInOrder(['Writer First', 'Writer Second', 'Writer Third']);
    }

    /**
     * S17【並び替え】不正な sort は newest と同じ並びになる
     */
    #[DataProvider('invalidSortProvider')]
    public function test_s17_invalid_sort_is_treated_as_newest(mixed $sort): void
    {
        $this->createBooksForTimeSort();

        $this->get(route('books.index', ['sort' => $sort]))
            ->assertOk()
            ->assertSeeInOrder(['Alpha Book', 'Bravo Book', 'Charlie Book']);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidSortProvider(): array
    {
        return [
            '存在しない値' => ['unknown'],
            '空' => [''],
            '配列' => [['title']],
        ];
    }

    // ------------------------------------------------------------------
    // ページネーション
    // ------------------------------------------------------------------

    /**
     * S18【ページネーション】2ページ目のリンクに keyword・genre・sort が引き継がれる
     */
    public function test_s18_pagination_links_keep_keyword_genre_and_sort(): void
    {
        $genre = Genre::factory()->create();
        $otherGenre = Genre::factory()->create();
        Collection::times(11, fn (int $number) => $this->createBook(sprintf('ページ送りの本%02d', $number))
            ->genres()->attach($genre->id));
        // 条件に合わない書籍（ジャンル違い）は、どのページにも出ない
        $this->createBook('ページ送りの本ジャンル違い')->genres()->attach($otherGenre->id);

        $firstPage = $this->get(route('books.index', [
            'keyword' => 'ページ送りの本',
            'genre' => $genre->id,
            'sort' => 'title',
        ]))->assertOk();

        // 2ページ目のリンクのクエリに、検索条件がそのまま入っている
        $nextUrl = $firstPage->viewData('books')->nextPageUrl();
        $this->assertNotNull($nextUrl);
        parse_str((string) parse_url($nextUrl, PHP_URL_QUERY), $query);
        $this->assertEquals([
            'keyword' => 'ページ送りの本',
            'genre' => (string) $genre->id,
            'sort' => 'title',
            'page' => '2',
        ], $query);
        // そのリンクが画面にも出ている
        $firstPage->assertSee(e($nextUrl), false);

        // リンクの先でも、同じ条件で絞り込まれたまま2ページ目が表示される
        $this->get($nextUrl)
            ->assertOk()
            ->assertSee('ページ送りの本11')
            ->assertDontSee('ページ送りの本01')
            ->assertDontSee('ページ送りの本ジャンル違い')
            ->assertSee('検索結果: 11件');
    }

    // ------------------------------------------------------------------
    // 出版日の任意化・ISBN の必須
    // ------------------------------------------------------------------

    /**
     * S19【登録】出版日を空のまま（または送らずに）書籍を登録でき、詳細画面へ移動する
     *
     * @param  array<string, string>  $optionalFields  出版日として送る値
     */
    #[DataProvider('emptyPublishedDateProvider')]
    public function test_s19_store_allows_empty_published_date(array $optionalFields): void
    {
        $genre = Genre::factory()->create();

        $response = $this->actingAs(User::factory()->create())->post(route('books.store'), [
            'title' => '出版日なしの本',
            'author' => '登録 太郎',
            'isbn' => '9784000000001',
            'genres' => [$genre->id],
            ...$optionalFields,
        ]);

        $book = Book::where('title', '出版日なしの本')->firstOrFail();
        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', '書籍を登録しました。');
        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'isbn' => '9784000000001',
            'published_date' => null,
        ]);
    }

    /**
     * S20【更新】出版日を空にして書籍を更新でき、詳細画面へ移動する
     *
     * ブラウザのフォームは空でも項目を送るため、空のまま送るケースだけを確かめる。
     * （項目ごと送らない場合、Web の更新はその項目を変更しない。CLAUDE.md §10。「送らなければ null」は API の PUT だけの決まり）
     */
    public function test_s20_update_allows_empty_published_date(): void
    {
        $owner = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->for($owner)->create([
            'title' => '更新前のタイトル',
            'author' => '更新前 著者',
            'isbn' => '9784000000002',
            'published_date' => '2024-01-01',
        ]);
        $book->genres()->sync([$genre->id]);

        $this->actingAs($owner)->put(route('books.update', $book), [
            'title' => '出版日なしに更新した本',
            'author' => '更新後 著者',
            'isbn' => '9784000000002',
            'published_date' => '',
            'genres' => [$genre->id],
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', '書籍情報を更新しました。');

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '出版日なしに更新した本',
            'isbn' => '9784000000002',
            'published_date' => null,
        ]);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function emptyPublishedDateProvider(): array
    {
        return [
            '空のまま送る' => [['published_date' => '']],
            '項目ごと送らない' => [[]],
        ];
    }

    /**
     * S21【詳細】出版日が未登録の書籍には「未登録」と表示される（入力済みの書籍には出ない）
     */
    public function test_s21_show_displays_unregistered_for_empty_published_date(): void
    {
        $emptyBook = Book::factory()->create(['isbn' => '9784000000001', 'published_date' => null]);
        $filledBook = Book::factory()->create(['isbn' => '9784000000002', 'published_date' => '2024-03-15']);

        // ISBN は必須のため、ISBN の欄に「未登録」は出ない
        $this->get(route('books.show', $emptyBook))
            ->assertOk()
            ->assertSee('<strong>出版日:</strong> 未登録', false)
            ->assertDontSee('<strong>ISBN:</strong> 未登録', false);

        $this->get(route('books.show', $filledBook))
            ->assertOk()
            ->assertSee('9784000000002')
            ->assertSee('2024-03-15')
            ->assertDontSee('未登録');
    }

    /**
     * S22【登録・更新】ISBN が空（または送られない）と、登録も更新もできない
     *
     * @param  array<string, string>  $isbnField  ISBN として送る値
     */
    #[DataProvider('emptyIsbnProvider')]
    public function test_s22_store_and_update_reject_empty_isbn(array $isbnField): void
    {
        $owner = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->for($owner)->create([
            'title' => '更新前のタイトル',
            'author' => '更新前 著者',
            'isbn' => '9784000000002',
        ]);
        $book->genres()->sync([$genre->id]);

        // 登録
        $this->actingAs($owner)->post(route('books.store'), [
            'title' => 'ISBNなしの本',
            'author' => '登録 太郎',
            'genres' => [$genre->id],
            ...$isbnField,
        ])->assertSessionHasErrors(['isbn' => 'ISBNは必須です。']);

        $this->assertDatabaseMissing('books', ['title' => 'ISBNなしの本']);
        $this->assertDatabaseCount('books', 1);

        // 更新（書籍は変わらない）
        $this->actingAs($owner)->put(route('books.update', $book), [
            'title' => 'ISBNなしに更新した本',
            'author' => '更新後 著者',
            'genres' => [$genre->id],
            ...$isbnField,
        ])->assertSessionHasErrors(['isbn' => 'ISBNは必須です。']);

        $this->assertDatabaseHas('books', [
            'id' => $book->id,
            'title' => '更新前のタイトル',
            'isbn' => '9784000000002',
        ]);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function emptyIsbnProvider(): array
    {
        return [
            '空のまま送る' => [['isbn' => '']],
            '項目ごと送らない' => [[]],
        ];
    }

    // ------------------------------------------------------------------
    // ヘルパー
    // ------------------------------------------------------------------

    /**
     * タイトルと著者を固定した書籍を作る。ランダムな値が検索や並び順に影響しないようにする。
     *
     * @param  string  $title  書籍のタイトル
     * @param  array<string, mixed>  $overrides  上書きする項目（著者・作成日時など）
     * @return Book 作成した書籍
     */
    private function createBook(string $title, array $overrides = []): Book
    {
        return Book::factory()->create([
            'title' => $title,
            'author' => '固定 著者',
            ...$overrides,
        ]);
    }

    /**
     * 指定した評価のレビューを持つ書籍を作る。
     *
     * @param  string  $title  書籍のタイトル
     * @param  array<int, int>  $ratings  レビューの評価（1件ずつ作る）
     * @return Book 作成した書籍
     */
    private function createBookWithReviews(string $title, array $ratings): Book
    {
        $book = $this->createBook($title);

        collect($ratings)->each(fn (int $rating) => Review::factory()->for($book)->create(['rating' => $rating]));

        return $book;
    }

    /**
     * 作る順と、作成日時・タイトルの並びが一致しない3冊を作る（作る順は Bravo → Charlie → Alpha）。
     *
     * 新しい順は Alpha → Bravo → Charlie、古い順は Charlie → Bravo → Alpha、タイトル順は Alpha → Bravo → Charlie。
     * id の順（作る順）とはどの並びも異なるため、id だけで並んでいると失敗する。
     */
    private function createBooksForTimeSort(): void
    {
        collect([
            ['title' => 'Bravo Book', 'daysAgo' => 2],
            ['title' => 'Charlie Book', 'daysAgo' => 4],
            ['title' => 'Alpha Book', 'daysAgo' => 1],
        ])->each(fn (array $row) => $this->createBook($row['title'], ['created_at' => now()->subDays($row['daysAgo'])]));
    }
}
