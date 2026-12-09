<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanReminderTiming;
use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 読書計画のテスト（ケースID PL1〜PL26）。
 *
 * 現在日時は travelTo() で固定する（今日は 2026-12-03）。
 * ReadingPlanFactory の期日は実時刻を基準にしたランダム値なので、期日と状態は必ず指定して作る。
 */
class ReadingPlanTest extends TestCase
{
    use RefreshDatabase;

    /** 固定する現在日時 */
    private const NOW = '2026-12-03 12:00:00';

    /** 固定した現在日時の当日 */
    private const TODAY = '2026-12-03';

    /** 固定した現在日時の前日 */
    private const YESTERDAY = '2026-12-02';

    /** 今日より後の期日 */
    private const FUTURE_DATE = '2026-12-20';

    /** 完了した計画の完了日時 */
    private const COMPLETED_AT = '2026-11-25 09:00:00';

    /** 重複エラーのメッセージ */
    private const DUPLICATE_MESSAGE = 'この書籍は既に進行中の読書計画が存在します。';

    /**
     * 現在日時を固定する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse(self::NOW));
    }

    // ------------------------------------------------------------------
    // 一覧・画面
    // ------------------------------------------------------------------

    /**
     * PL1【認証】未ログインでは一覧・作成・編集画面を見られず、ログイン画面へ移動する
     *
     * @param  string  $operation  開く画面
     */
    #[DataProvider('guestPageProvider')]
    public function test_pl1_guest_cannot_see_reading_plan_pages(string $operation): void
    {
        $plan = $this->createPlan(User::factory()->create(), ReadingPlanStatus::InProgress, '2026-12-10');

        $this->sendOperation($operation, $plan)->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /**
     * PL1 のデータ
     *
     * @return array<string, array{string}> 名前をキー、[操作] を値にした配列
     */
    public static function guestPageProvider(): array
    {
        return [
            '一覧' => ['index'],
            '作成画面' => ['create'],
            '編集画面' => ['edit'],
        ];
    }

    /**
     * PL2【認証】未ログインでは作成・更新・完了・削除もできず、DB は変わらない
     *
     * @param  string  $operation  送信する操作
     */
    #[DataProvider('guestWriteProvider')]
    public function test_pl2_guest_cannot_change_reading_plans(string $operation): void
    {
        $plan = $this->createPlan(User::factory()->create(), ReadingPlanStatus::InProgress, '2026-12-10');
        $before = $this->attributesOf($plan);

        $this->sendOperation($operation, $plan)->assertRedirect(route('login'));

        $this->assertDatabaseCount('reading_plans', 1);
        $this->assertSame($before, $this->attributesOf($plan));
    }

    /**
     * PL2 のデータ
     *
     * @return array<string, array{string}> 名前をキー、[操作] を値にした配列
     */
    public static function guestWriteProvider(): array
    {
        return [
            '作成' => ['store'],
            '更新' => ['update'],
            '完了' => ['complete'],
            '削除' => ['destroy'],
        ];
    }

    /**
     * PL3【一覧】自分の計画だけが、期日の近い順（同じ期日は id 順）で表示される
     */
    public function test_pl3_index_shows_only_own_plans_ordered_by_target_date(): void
    {
        $user = User::factory()->create();

        // 登録順（id 順）と期日順をずらして作る
        $latest = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-20', $this->createBook('期日が遅い本'));
        $earliest = $this->createPlan($user, ReadingPlanStatus::Expired, '2026-11-30', $this->createBook('期日が早い本'));
        $sameDateFirst = $this->createPlan($user, ReadingPlanStatus::Completed, '2026-12-10', $this->createBook('同じ期日の本A'));
        $sameDateSecond = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10', $this->createBook('同じ期日の本B'));
        $this->createPlan(User::factory()->create(), ReadingPlanStatus::InProgress, '2026-12-05', $this->createBook('他人の計画の本'));

        $expectedIds = [$earliest->id, $sameDateFirst->id, $sameDateSecond->id, $latest->id];

        $this->actingAs($user)
            ->get(route('reading-plans.index'))
            ->assertOk()
            ->assertViewIs('reading-plans.index')
            ->assertViewHas('readingPlans', fn (Collection $plans): bool => $plans->pluck('id')->all() === $expectedIds)
            ->assertSeeInOrder(['期日が早い本', '同じ期日の本A', '同じ期日の本B', '期日が遅い本'])
            ->assertDontSee('他人の計画の本');
    }

    /**
     * PL4【表示】各計画の状態バッジに「進行中」「完了」「期限切れ」が表示される
     *
     * 絞り込みのプルダウンや列見出し「完了日」にも同じ文字があるため、
     * 計画の行の中で、バッジのクラスと表示名をセットで確認する。
     */
    public function test_pl4_index_shows_japanese_status_labels(): void
    {
        $user = User::factory()->create();
        $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10', $this->createBook('進める本'));
        $this->createPlan($user, ReadingPlanStatus::Completed, '2026-12-11', $this->createBook('読み終えた本'));
        $this->createPlan($user, ReadingPlanStatus::Expired, '2026-11-30', $this->createBook('間に合わなかった本'));

        $content = $this->actingAs($user)
            ->get(route('reading-plans.index'))
            ->assertOk()
            ->getContent();

        collect([
            '進める本' => ['bg-blue-100 text-blue-800', '進行中'],
            '読み終えた本' => ['bg-green-100 text-green-800', '完了'],
            '間に合わなかった本' => ['bg-red-100 text-red-800', '期限切れ'],
        ])->each(function (array $badge, string $title) use ($content): void {
            [$badgeClass, $label] = $badge;

            // 同じ行（</tr> をまたがない範囲）にバッジがあること
            $this->assertMatchesRegularExpression(
                '/'.$title.'\s*<\/a>(?:(?!<\/tr>).)*?'.$badgeClass.'">\s*'.$label.'\s*<\/span>/su',
                $content,
            );
        });
    }

    /**
     * PL5【絞り込み】status で絞り込める。空や不正な値の場合は全件を表示する
     *
     * @param  string  $status  クエリの status
     * @param  array<int, string>  $expectedTitles  表示される計画の書籍タイトル（期日順）
     */
    #[DataProvider('statusFilterProvider')]
    public function test_pl5_index_filters_by_status(string $status, array $expectedTitles): void
    {
        $user = User::factory()->create();
        $this->createPlan($user, ReadingPlanStatus::Expired, '2026-11-30', $this->createBook('期限切れの本'));
        $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10', $this->createBook('進行中の本'));
        $this->createPlan($user, ReadingPlanStatus::Completed, '2026-12-11', $this->createBook('完了の本'));

        $this->actingAs($user)
            ->get(route('reading-plans.index', ['status' => $status]))
            ->assertOk()
            ->assertViewHas(
                'readingPlans',
                fn (Collection $plans): bool => $plans->pluck('book.title')->all() === $expectedTitles,
            );
    }

    /**
     * PL5 のデータ
     *
     * @return array<string, array{string, array<int, string>}> 名前をキー、[status, 期待するタイトル] を値にした配列
     */
    public static function statusFilterProvider(): array
    {
        $allTitles = ['期限切れの本', '進行中の本', '完了の本'];

        return [
            '進行中' => ['in_progress', ['進行中の本']],
            '完了' => ['completed', ['完了の本']],
            '期限切れ' => ['expired', ['期限切れの本']],
            'すべて（空）' => ['', $allTitles],
            '不正な値' => ['unknown', $allTitles],
        ];
    }

    /**
     * PL6【作成画面】書籍のプルダウンは、他人が登録した書籍も含む全書籍がタイトル順
     */
    public function test_pl6_create_page_lists_all_books_ordered_by_title(): void
    {
        $user = User::factory()->create();
        $charlie = $this->createBook('Charlie');
        Book::factory()->for($user)->create(['title' => 'Alpha']);
        $this->createBook('Bravo');
        // 進行中の計画がある書籍も、プルダウンから除かれない
        $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10', $charlie);

        $this->actingAs($user)
            ->get(route('reading-plans.create'))
            ->assertOk()
            ->assertViewIs('reading-plans.create')
            ->assertViewHas('books', fn (Collection $books): bool => $books->pluck('title')->all() === ['Alpha', 'Bravo', 'Charlie'])
            ->assertSeeInOrder(['Alpha', 'Bravo', 'Charlie']);
    }

    /**
     * PL7【編集画面】進行中・期限切れの自分の計画は、編集画面を表示できる
     *
     * @param  ReadingPlanStatus  $status  計画の状態
     */
    #[DataProvider('editableStatusProvider')]
    public function test_pl7_owner_can_see_edit_page(ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, $status, '2026-12-10', $this->createBook('編集する本'));

        $this->actingAs($user)
            ->get(route('reading-plans.edit', $plan))
            ->assertOk()
            ->assertViewIs('reading-plans.edit')
            ->assertSeeText('編集する本')
            ->assertSee('value="2026-12-10"', false);
    }

    /**
     * PL7・PL22 のデータ（完了ではない状態）
     *
     * @return array<string, array{ReadingPlanStatus}> 名前をキー、[状態] を値にした配列
     */
    public static function editableStatusProvider(): array
    {
        return [
            '進行中' => [ReadingPlanStatus::InProgress],
            '期限切れ' => [ReadingPlanStatus::Expired],
        ];
    }

    // ------------------------------------------------------------------
    // 作成
    // ------------------------------------------------------------------

    /**
     * PL8【作成】計画を作成でき、状態は進行中。一覧へ戻ってメッセージが出る
     */
    public function test_pl8_user_can_create_plan(): void
    {
        $user = User::factory()->create();
        $book = $this->createBook('作成する本');

        $this->actingAs($user)
            ->post(route('reading-plans.store'), ['book_id' => $book->id, 'target_date' => '2026-12-10'])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を作成しました。');

        $this->assertDatabaseCount('reading_plans', 1);
        $plan = ReadingPlan::firstOrFail();
        $this->assertSame($user->id, $plan->user_id);
        $this->assertSame($book->id, $plan->book_id);
        $this->assertSame('2026-12-10', $plan->target_date->format('Y-m-d'));
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
        $this->assertNull($plan->completed_at);
    }

    /**
     * PL9【境界値】期日が今日の計画は作成できる
     */
    public function test_pl9_target_date_today_is_accepted(): void
    {
        $book = $this->createBook('今日が期日の本');

        $this->actingAs(User::factory()->create())
            ->post(route('reading-plans.store'), ['book_id' => $book->id, 'target_date' => self::TODAY])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('reading-plans.index'));

        $this->assertDatabaseCount('reading_plans', 1);
        $this->assertSame(self::TODAY, ReadingPlan::firstOrFail()->target_date->format('Y-m-d'));
    }

    /**
     * PL10【境界値】期日が昨日の計画は作成できない
     */
    public function test_pl10_target_date_yesterday_is_rejected(): void
    {
        $book = $this->createBook('昨日が期日の本');

        $this->actingAs(User::factory()->create())
            ->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), ['book_id' => $book->id, 'target_date' => self::YESTERDAY])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors(['target_date' => '期日は今日以降の日付を指定してください。'])
            ->assertSessionHasInput('target_date', self::YESTERDAY);

        $this->assertDatabaseCount('reading_plans', 0);
    }

    /**
     * PL11【入力チェック】入力エラーは日本語のメッセージを表示し、作成しない
     *
     * @param  array<string, mixed>  $override  正しい送信内容から差し替える項目
     * @param  string  $field  エラーになる項目
     * @param  string  $message  期待するメッセージ
     */
    #[DataProvider('invalidStoreInputProvider')]
    public function test_pl11_store_shows_validation_messages(array $override, string $field, string $message): void
    {
        $book = $this->createBook('入力チェックの本');
        $payload = array_merge(['book_id' => $book->id, 'target_date' => '2026-12-10'], $override);

        $this->actingAs(User::factory()->create())
            ->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), $payload)
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('reading_plans', 0);
    }

    /**
     * PL11 のデータ
     *
     * @return array<string, array{array<string, mixed>, string, string}> 名前をキー、[差し替える項目, エラー項目, メッセージ] を値にした配列
     */
    public static function invalidStoreInputProvider(): array
    {
        return [
            '書籍が未選択' => [['book_id' => ''], 'book_id', '書籍を選択してください。'],
            '存在しない書籍' => [['book_id' => 999999], 'book_id', '選択された書籍は存在しません。'],
            '数字でない書籍' => [['book_id' => 'abc'], 'book_id', '選択された書籍は存在しません。'],
            '期日がない' => [['target_date' => ''], 'target_date', '期日は必須です。'],
            '日付でない文字列' => [['target_date' => 'abc'], 'target_date', '期日は有効な日付形式で入力してください。'],
            '存在しない日付' => [['target_date' => '2027-02-30'], 'target_date', '期日は有効な日付形式で入力してください。'],
        ];
    }

    /**
     * PL12【重複】同じ書籍で進行中の計画があると作成できない
     */
    public function test_pl12_duplicate_in_progress_plan_is_rejected(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10');

        $this->actingAs($user)
            ->from(route('reading-plans.create'))
            ->post(route('reading-plans.store'), ['book_id' => $plan->book_id, 'target_date' => self::FUTURE_DATE])
            ->assertRedirect(route('reading-plans.create'))
            ->assertSessionHasErrors(['book_id' => self::DUPLICATE_MESSAGE]);

        $this->assertDatabaseCount('reading_plans', 1);
    }

    /**
     * PL13【重複】同じ書籍でも、完了・期限切れの計画しかなければ作成できる
     *
     * @param  ReadingPlanStatus  $existingStatus  すでにある計画の状態
     */
    #[DataProvider('finishedStatusProvider')]
    public function test_pl13_can_create_when_only_completed_or_expired_plan_exists(ReadingPlanStatus $existingStatus): void
    {
        $user = User::factory()->create();
        $existing = $this->createPlan($user, $existingStatus, '2026-11-30');

        $this->actingAs($user)
            ->post(route('reading-plans.store'), ['book_id' => $existing->book_id, 'target_date' => self::FUTURE_DATE])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('reading-plans.index'));

        $this->assertDatabaseCount('reading_plans', 2);
        $this->assertSame($existingStatus, $existing->fresh()->status);
        $this->assertSame(1, $user->readingPlans()->inProgress()->count());
    }

    /**
     * PL13 のデータ
     *
     * @return array<string, array{ReadingPlanStatus}> 名前をキー、[状態] を値にした配列
     */
    public static function finishedStatusProvider(): array
    {
        return [
            '完了' => [ReadingPlanStatus::Completed],
            '期限切れ' => [ReadingPlanStatus::Expired],
        ];
    }

    /**
     * PL14【重複】他のユーザーが同じ書籍で進行中でも、自分は作成できる
     */
    public function test_pl14_other_users_plan_does_not_block_creation(): void
    {
        $user = User::factory()->create();
        $othersPlan = $this->createPlan(User::factory()->create(), ReadingPlanStatus::InProgress, '2026-12-10');

        $this->actingAs($user)
            ->post(route('reading-plans.store'), ['book_id' => $othersPlan->book_id, 'target_date' => self::FUTURE_DATE])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('reading-plans.index'));

        $this->assertSame(1, $user->readingPlans()->inProgress()->count());
    }

    // ------------------------------------------------------------------
    // 更新
    // ------------------------------------------------------------------

    /**
     * PL15【更新】進行中の計画の期日を変更できる
     */
    public function test_pl15_in_progress_plan_target_date_can_be_changed(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10');

        $this->actingAs($user)
            ->put(route('reading-plans.update', $plan), ['target_date' => self::FUTURE_DATE])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を更新しました。');

        $plan->refresh();
        $this->assertSame(self::FUTURE_DATE, $plan->target_date->format('Y-m-d'));
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
    }

    /**
     * PL16【境界値】更新でも、期日に今日を指定できる
     */
    public function test_pl16_update_accepts_today(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10');

        $this->actingAs($user)
            ->put(route('reading-plans.update', $plan), ['target_date' => self::TODAY])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('reading-plans.index'));

        $this->assertSame(self::TODAY, $plan->fresh()->target_date->format('Y-m-d'));
    }

    /**
     * PL17【入力チェック】更新の入力エラーは日本語のメッセージを表示し、計画は変わらない
     *
     * @param  ReadingPlanStatus  $status  計画の状態
     * @param  string  $targetDate  送信する期日
     * @param  string  $message  期待するメッセージ
     */
    #[DataProvider('invalidUpdateInputProvider')]
    public function test_pl17_update_shows_validation_messages(ReadingPlanStatus $status, string $targetDate, string $message): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, $status, '2026-11-30');
        $before = $this->attributesOf($plan);

        $this->actingAs($user)
            ->from(route('reading-plans.edit', $plan))
            ->put(route('reading-plans.update', $plan), ['target_date' => $targetDate])
            ->assertRedirect(route('reading-plans.edit', $plan))
            ->assertSessionHasErrors(['target_date' => $message]);

        $this->assertSame($before, $this->attributesOf($plan));
    }

    /**
     * PL17 のデータ
     *
     * @return array<string, array{ReadingPlanStatus, string, string}> 名前をキー、[状態, 期日, メッセージ] を値にした配列
     */
    public static function invalidUpdateInputProvider(): array
    {
        $pastMessage = '期日は今日以降の日付を指定してください。';

        return [
            '進行中で昨日' => [ReadingPlanStatus::InProgress, self::YESTERDAY, $pastMessage],
            '期限切れで昨日' => [ReadingPlanStatus::Expired, self::YESTERDAY, $pastMessage],
            '期限切れで期日なし' => [ReadingPlanStatus::Expired, '', '期日は必須です。'],
            '期限切れで日付でない' => [ReadingPlanStatus::Expired, 'abc', '期日は有効な日付形式で入力してください。'],
        ];
    }

    /**
     * PL18【復活】期限切れの計画の期日を今日以降にすると、進行中に戻る
     *
     * @param  string  $targetDate  新しい期日
     */
    #[DataProvider('todayOrLaterProvider')]
    public function test_pl18_expired_plan_returns_to_in_progress(string $targetDate): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, ReadingPlanStatus::Expired, '2026-11-30');

        $this->actingAs($user)
            ->put(route('reading-plans.update', $plan), ['target_date' => $targetDate])
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を更新しました。');

        $plan->refresh();
        $this->assertSame(ReadingPlanStatus::InProgress, $plan->status);
        $this->assertSame($targetDate, $plan->target_date->format('Y-m-d'));
    }

    /**
     * PL18 のデータ
     *
     * @return array<string, array{string}> 名前をキー、[期日] を値にした配列
     */
    public static function todayOrLaterProvider(): array
    {
        return [
            '今日' => [self::TODAY],
            '今日より後' => [self::FUTURE_DATE],
        ];
    }

    /**
     * PL19【重複】同じ書籍で別の進行中の計画があると、期限切れの計画は進行中に戻せない
     */
    public function test_pl19_expired_plan_cannot_revive_when_another_is_in_progress(): void
    {
        $user = User::factory()->create();
        $expired = $this->createPlan($user, ReadingPlanStatus::Expired, '2026-11-30');
        $inProgress = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-10', $expired->book);
        $expiredBefore = $this->attributesOf($expired);
        $inProgressBefore = $this->attributesOf($inProgress);

        // 編集画面には book_id の入力欄がないので、エラーは target_date に付く
        $this->actingAs($user)
            ->from(route('reading-plans.edit', $expired))
            ->put(route('reading-plans.update', $expired), ['target_date' => self::FUTURE_DATE])
            ->assertRedirect(route('reading-plans.edit', $expired))
            ->assertSessionHasErrors(['target_date' => self::DUPLICATE_MESSAGE]);

        $this->assertSame($expiredBefore, $this->attributesOf($expired));
        $this->assertSame($inProgressBefore, $this->attributesOf($inProgress));
    }

    /**
     * PL20【重複】他のユーザーの進行中の計画は、期限切れの計画の復活を妨げない
     */
    public function test_pl20_other_users_plan_does_not_block_revival(): void
    {
        $user = User::factory()->create();
        $expired = $this->createPlan($user, ReadingPlanStatus::Expired, '2026-11-30');
        $this->createPlan(User::factory()->create(), ReadingPlanStatus::InProgress, '2026-12-10', $expired->book);

        $this->actingAs($user)
            ->put(route('reading-plans.update', $expired), ['target_date' => self::FUTURE_DATE])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('reading-plans.index'));

        $this->assertSame(ReadingPlanStatus::InProgress, $expired->fresh()->status);
    }

    /**
     * PL21【認可】完了した計画は編集画面・更新とも 403 で、DB は変わらない（不正な期日でも 403）
     *
     * @param  string  $operation  操作
     * @param  string  $targetDate  更新で送信する期日
     */
    #[DataProvider('completedPlanEditProvider')]
    public function test_pl21_completed_plan_cannot_be_edited(string $operation, string $targetDate): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, ReadingPlanStatus::Completed, '2026-11-30');
        $before = $this->attributesOf($plan);

        $this->actingAs($user);

        $this->sendOperation($operation, $plan, $targetDate)->assertForbidden();

        $this->assertSame($before, $this->attributesOf($plan));
    }

    /**
     * PL21 のデータ
     *
     * @return array<string, array{string, string}> 名前をキー、[操作, 期日] を値にした配列
     */
    public static function completedPlanEditProvider(): array
    {
        return [
            '編集画面' => ['edit', self::FUTURE_DATE],
            '更新' => ['update', self::FUTURE_DATE],
            '不正な期日で更新' => ['update', self::YESTERDAY],
        ];
    }

    // ------------------------------------------------------------------
    // 完了・削除
    // ------------------------------------------------------------------

    /**
     * PL22【完了】進行中・期限切れの計画を完了にでき、完了日時が記録される
     *
     * @param  ReadingPlanStatus  $status  完了にする前の状態
     */
    #[DataProvider('editableStatusProvider')]
    public function test_pl22_in_progress_or_expired_plan_can_be_completed(ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, $status, '2026-12-10');

        $this->actingAs($user)
            ->post(route('reading-plans.complete', $plan))
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を完了しました。');

        $plan->refresh();
        $this->assertSame(ReadingPlanStatus::Completed, $plan->status);
        $this->assertSame(self::NOW, $plan->completed_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10', $plan->target_date->format('Y-m-d'));
    }

    /**
     * PL23【認可】完了した計画は、もう一度完了にできない（完了日時は上書きされない）
     */
    public function test_pl23_completed_plan_cannot_be_completed_again(): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, ReadingPlanStatus::Completed, '2026-11-30');
        $before = $this->attributesOf($plan);

        $this->actingAs($user)
            ->post(route('reading-plans.complete', $plan))
            ->assertForbidden();

        $this->assertSame($before, $this->attributesOf($plan));
        $this->assertSame(self::COMPLETED_AT, $plan->fresh()->completed_at->format('Y-m-d H:i:s'));
    }

    /**
     * PL24【削除】どの状態の計画も削除できる
     *
     * @param  ReadingPlanStatus  $status  削除する計画の状態
     */
    #[DataProvider('allStatusProvider')]
    public function test_pl24_plan_can_be_deleted_in_any_status(ReadingPlanStatus $status): void
    {
        $user = User::factory()->create();
        $plan = $this->createPlan($user, $status, '2026-12-10');
        $remaining = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-11');

        $this->actingAs($user)
            ->delete(route('reading-plans.destroy', $plan))
            ->assertRedirect(route('reading-plans.index'))
            ->assertSessionHas('success', '読書計画を削除しました。');

        $this->assertModelMissing($plan);
        $this->assertModelExists($remaining);
    }

    /**
     * PL24 のデータ
     *
     * @return array<string, array{ReadingPlanStatus}> 名前をキー、[状態] を値にした配列
     */
    public static function allStatusProvider(): array
    {
        return [
            '進行中' => [ReadingPlanStatus::InProgress],
            '完了' => [ReadingPlanStatus::Completed],
            '期限切れ' => [ReadingPlanStatus::Expired],
        ];
    }

    /**
     * PL25【削除】計画を削除すると、その計画の通知だけが削除される
     */
    public function test_pl25_deleting_plan_removes_only_its_notifications(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $target = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-06');
        $ownOther = $this->createPlan($user, ReadingPlanStatus::InProgress, '2026-12-06');
        $othersPlan = $this->createPlan($otherUser, ReadingPlanStatus::InProgress, '2026-12-06');

        $user->notify(new ReadingPlanReminder($target, ReadingPlanReminderTiming::ThreeDaysBefore));
        $user->notify(new ReadingPlanReminder($target, ReadingPlanReminderTiming::OnDueDate));
        $user->notify(new ReadingPlanReminder($ownOther, ReadingPlanReminderTiming::ThreeDaysBefore));
        $otherUser->notify(new ReadingPlanReminder($othersPlan, ReadingPlanReminderTiming::ThreeDaysBefore));
        $this->assertDatabaseCount('notifications', 4);

        $this->actingAs($user)
            ->delete(route('reading-plans.destroy', $target))
            ->assertRedirect(route('reading-plans.index'));

        $remainingPlanIds = DatabaseNotification::all()
            ->map(fn (DatabaseNotification $notification): int => $notification->data['reading_plan_id'])
            ->sort()
            ->values()
            ->all();
        $this->assertSame([$ownOther->id, $othersPlan->id], $remainingPlanIds);
    }

    // ------------------------------------------------------------------
    // 他人の計画
    // ------------------------------------------------------------------

    /**
     * PL26【認可】他のユーザーの計画の編集画面・更新・完了・削除は 403 で、DB は変わらない
     *
     * 更新は入力チェックより先に権限を確かめるため、不正な期日や、持ち主に同じ書籍の
     * 進行中の計画がある場合でも、入力エラーではなく 403 になる。
     *
     * @param  string  $operation  操作
     * @param  ReadingPlanStatus  $status  対象の計画の状態
     * @param  string  $targetDate  更新で送信する期日
     * @param  bool  $ownerHasInProgressPlan  持ち主が同じ書籍の進行中の計画を別に持つかどうか
     */
    #[DataProvider('otherUsersPlanProvider')]
    public function test_pl26_other_users_plan_is_forbidden(
        string $operation,
        ReadingPlanStatus $status,
        string $targetDate,
        bool $ownerHasInProgressPlan,
    ): void {
        $owner = User::factory()->create();
        $plan = $this->createPlan($owner, $status, '2026-11-30');

        if ($ownerHasInProgressPlan) {
            $this->createPlan($owner, ReadingPlanStatus::InProgress, '2026-12-10', $plan->book);
        }

        $before = $this->attributesOf($plan);
        $planCount = ReadingPlan::count();

        $this->actingAs(User::factory()->create());

        $this->sendOperation($operation, $plan, $targetDate)
            ->assertForbidden()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reading_plans', $planCount);
        $this->assertSame($before, $this->attributesOf($plan));
    }

    /**
     * PL26 のデータ
     *
     * @return array<string, array{string, ReadingPlanStatus, string, bool}> 名前をキー、[操作, 状態, 期日, 持ち主に進行中の計画があるか] を値にした配列
     */
    public static function otherUsersPlanProvider(): array
    {
        return [
            '編集画面' => ['edit', ReadingPlanStatus::InProgress, self::FUTURE_DATE, false],
            '更新' => ['update', ReadingPlanStatus::InProgress, self::FUTURE_DATE, false],
            '完了' => ['complete', ReadingPlanStatus::InProgress, self::FUTURE_DATE, false],
            '削除' => ['destroy', ReadingPlanStatus::InProgress, self::FUTURE_DATE, false],
            '不正な期日で更新' => ['update', ReadingPlanStatus::InProgress, self::YESTERDAY, false],
            '持ち主に進行中の計画がある期限切れを更新' => ['update', ReadingPlanStatus::Expired, self::FUTURE_DATE, true],
        ];
    }

    // ------------------------------------------------------------------
    // ヘルパー
    // ------------------------------------------------------------------

    /**
     * タイトルを指定して書籍を作る。
     *
     * @param  string  $title  書籍のタイトル
     * @return Book 作成した書籍
     */
    private function createBook(string $title): Book
    {
        return Book::factory()->create(['title' => $title]);
    }

    /**
     * 状態と期日を指定して読書計画を作る。完了の場合は完了日時も設定する。
     *
     * @param  User  $user  持ち主
     * @param  ReadingPlanStatus  $status  状態
     * @param  string  $targetDate  期日（Y-m-d）
     * @param  Book|null  $book  対象の書籍（省略した場合は新しく作る）
     * @return ReadingPlan 作成した読書計画
     */
    private function createPlan(User $user, ReadingPlanStatus $status, string $targetDate, ?Book $book = null): ReadingPlan
    {
        return ReadingPlan::factory()
            ->for($user)
            ->for($book ?? Book::factory()->create())
            ->create([
                'status' => $status,
                'target_date' => $targetDate,
                'completed_at' => $status === ReadingPlanStatus::Completed ? self::COMPLETED_AT : null,
            ]);
    }

    /**
     * DB に保存されている読書計画の属性を取得する（変わっていないことの比較に使う）。
     *
     * @param  ReadingPlan  $plan  対象の読書計画
     * @return array<string, mixed> カラム名をキーにした属性
     */
    private function attributesOf(ReadingPlan $plan): array
    {
        return $plan->fresh()->getAttributes();
    }

    /**
     * 読書計画の画面表示・操作のリクエストを送る。
     *
     * @param  string  $operation  index / create / store / edit / update / complete / destroy
     * @param  ReadingPlan  $plan  対象の読書計画
     * @param  string  $targetDate  作成・更新で送信する期日
     * @return TestResponse レスポンス
     */
    private function sendOperation(string $operation, ReadingPlan $plan, string $targetDate = self::FUTURE_DATE): TestResponse
    {
        return match ($operation) {
            'index' => $this->get(route('reading-plans.index')),
            'create' => $this->get(route('reading-plans.create')),
            'store' => $this->post(route('reading-plans.store'), [
                'book_id' => Book::factory()->create()->id,
                'target_date' => $targetDate,
            ]),
            'edit' => $this->get(route('reading-plans.edit', $plan)),
            'update' => $this->put(route('reading-plans.update', $plan), ['target_date' => $targetDate]),
            'complete' => $this->post(route('reading-plans.complete', $plan)),
            'destroy' => $this->delete(route('reading-plans.destroy', $plan)),
        };
    }
}
