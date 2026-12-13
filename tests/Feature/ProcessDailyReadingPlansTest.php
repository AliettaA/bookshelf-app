<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * 読書計画の日次バッチのテスト（ケースID BT1〜BT14）。
 *
 * 現在日時は travelTo() で固定する（今日は 2026-12-03 の 20:00）。
 * 通知の期日の基準は、3日後が 12-06、当日が 12-03、3日前が 11-30。
 * 通知は Notification::fake() を使わず、notifications テーブルに保存された内容で確認する。
 * ReadingPlanFactory の期日は実時刻を基準にしたランダム値なので、期日と状態は必ず指定して作る。
 */
class ProcessDailyReadingPlansTest extends TestCase
{
    use RefreshDatabase;

    /** 固定する現在日時（バッチの実行時刻） */
    private const NOW = '2026-12-03 20:00:00';

    /** 3日前の通知の対象になる期日 */
    private const THREE_DAYS_LATER = '2026-12-06';

    /** 当日の通知の対象になる期日 */
    private const TODAY = '2026-12-03';

    /** 3日後の通知の対象になる期日 */
    private const THREE_DAYS_AGO = '2026-11-30';

    /**
     * 現在日時を固定する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse(self::NOW));
    }

    // ------------------------------------------------------------------
    // 期限切れへの変更
    // ------------------------------------------------------------------

    /**
     * BT1【境界値】期日を過ぎた進行中の計画は期限切れになり、期日が今日以降の計画は進行中のまま
     */
    public function test_bt1_overdue_in_progress_plans_become_expired(): void
    {
        $longOverdue = $this->createPlan(ReadingPlanStatus::InProgress, '2026-11-20');
        $yesterday = $this->createPlan(ReadingPlanStatus::InProgress, '2026-12-02');
        $today = $this->createPlan(ReadingPlanStatus::InProgress, self::TODAY);
        $tomorrow = $this->createPlan(ReadingPlanStatus::InProgress, '2026-12-04');

        $this->runBatch();

        $this->assertSame(ReadingPlanStatus::Expired, $longOverdue->fresh()->status);
        $this->assertSame(ReadingPlanStatus::Expired, $yesterday->fresh()->status);
        $this->assertSame(ReadingPlanStatus::InProgress, $today->fresh()->status);
        $this->assertSame(ReadingPlanStatus::InProgress, $tomorrow->fresh()->status);
    }

    /**
     * BT2【対象外】完了・期限切れの計画は、期日を過ぎていても変わらない
     *
     * 更新されれば updated_at の違いで分かるように、計画は過去の日時で作る。
     */
    public function test_bt2_completed_and_expired_plans_are_not_changed(): void
    {
        $this->travelTo(Carbon::parse('2026-11-01 09:00:00'));
        $completed = $this->createPlan(ReadingPlanStatus::Completed, '2026-11-20');
        $completedYesterday = $this->createPlan(ReadingPlanStatus::Completed, '2026-12-02');
        $expired = $this->createPlan(ReadingPlanStatus::Expired, '2026-11-20');
        // バッチが実際に処理していることを確かめるための、期限切れになる計画
        $overdue = $this->createPlan(ReadingPlanStatus::InProgress, '2026-11-20');
        $this->travelTo(Carbon::parse(self::NOW));

        $plans = collect([$completed, $completedYesterday, $expired]);
        $before = $plans->map(fn (ReadingPlan $plan): array => $plan->fresh()->getAttributes())->all();

        $this->runBatch();

        $after = $plans->map(fn (ReadingPlan $plan): array => $plan->fresh()->getAttributes())->all();
        $this->assertSame($before, $after);
        $this->assertSame(ReadingPlanStatus::Expired, $overdue->fresh()->status);
    }

    // ------------------------------------------------------------------
    // 通知
    // ------------------------------------------------------------------

    /**
     * BT3【3日前】期日がちょうど3日後の進行中の計画だけに通知する
     */
    public function test_bt3_reminder_is_sent_three_days_before_due_date(): void
    {
        $this->createPlan(ReadingPlanStatus::InProgress, '2026-12-05');
        $target = $this->createPlan(ReadingPlanStatus::InProgress, self::THREE_DAYS_LATER);
        $this->createPlan(ReadingPlanStatus::InProgress, '2026-12-07');

        $this->runBatch();

        $this->assertSame([[$target->id, 'three_days_before']], $this->sentReminders());
    }

    /**
     * BT4【当日】期日が今日の進行中の計画だけに通知する
     */
    public function test_bt4_reminder_is_sent_on_due_date(): void
    {
        $this->createPlan(ReadingPlanStatus::InProgress, '2026-12-02');
        $target = $this->createPlan(ReadingPlanStatus::InProgress, self::TODAY);
        $this->createPlan(ReadingPlanStatus::InProgress, '2026-12-04');

        $this->runBatch();

        $this->assertSame([[$target->id, 'on_due_date']], $this->sentReminders());
    }

    /**
     * BT5【3日後】期日がちょうど3日前の期限切れの計画だけに通知する
     */
    public function test_bt5_reminder_is_sent_three_days_after_due_date(): void
    {
        $this->createPlan(ReadingPlanStatus::Expired, '2026-12-01');
        $target = $this->createPlan(ReadingPlanStatus::Expired, self::THREE_DAYS_AGO);
        $this->createPlan(ReadingPlanStatus::Expired, '2026-11-29');

        $this->runBatch();

        $this->assertSame([[$target->id, 'three_days_after']], $this->sentReminders());
    }

    /**
     * BT6【対象外】完了した計画には、どの通知も送らない
     */
    public function test_bt6_completed_plans_receive_no_reminders(): void
    {
        $this->createPlan(ReadingPlanStatus::Completed, self::THREE_DAYS_LATER);
        $this->createPlan(ReadingPlanStatus::Completed, self::TODAY);
        $this->createPlan(ReadingPlanStatus::Completed, self::THREE_DAYS_AGO);
        // バッチが実際に通知を送っていることを確かめるための、対象の計画
        $control = $this->createPlan(ReadingPlanStatus::InProgress, self::TODAY);

        $this->runBatch();

        $this->assertSame([[$control->id, 'on_due_date']], $this->sentReminders());
    }

    /**
     * BT7【文言】通知のタイトル・本文は PM 指定の文言どおりで、data に種類と計画の ID が入る
     *
     * 期待する文言は、Enum を使わずに文字列で書く（Enum の誤りを検出するため）。
     *
     * @param  ReadingPlanStatus  $status  計画の状態
     * @param  string  $targetDate  期日
     * @param  string  $timing  期待する通知の種類
     * @param  string  $title  期待するタイトル
     * @param  string  $body  期待する本文
     */
    #[DataProvider('notificationContentProvider')]
    public function test_bt7_notification_content_matches_specified_wording(
        ReadingPlanStatus $status,
        string $targetDate,
        string $timing,
        string $title,
        string $body,
    ): void {
        $plan = $this->createPlan($status, $targetDate, book: Book::factory()->create(['title' => '吾輩は猫である']));

        $this->runBatch();

        $this->assertDatabaseCount('notifications', 1);
        $notification = DatabaseNotification::firstOrFail();
        $this->assertSame(ReadingPlanReminder::class, $notification->type);
        $this->assertNull($notification->read_at);
        $this->assertSame([
            'timing' => $timing,
            'title' => $title,
            'body' => $body,
            'reading_plan_id' => $plan->id,
        ], $notification->data);
    }

    /**
     * BT7 のデータ
     *
     * @return array<string, array{ReadingPlanStatus, string, string, string, string}> 名前をキー、[状態, 期日, 種類, タイトル, 本文] を値にした配列
     */
    public static function notificationContentProvider(): array
    {
        return [
            '3日前' => [
                ReadingPlanStatus::InProgress,
                self::THREE_DAYS_LATER,
                'three_days_before',
                '読書計画リマインド — 期限まであと 3 日',
                '「吾輩は猫である」の期限まで残り 3 日です。引き続き読書を進めましょう。',
            ],
            '当日' => [
                ReadingPlanStatus::InProgress,
                self::TODAY,
                'on_due_date',
                '読書計画 — 本日が期限',
                '「吾輩は猫である」は本日が期限です。読了済みなら完了登録を、もう少し必要なら期限を変更してください。',
            ],
            '3日後' => [
                ReadingPlanStatus::Expired,
                self::THREE_DAYS_AGO,
                'three_days_after',
                '読書計画 — 期限超過 3 日経過',
                '「吾輩は猫である」の期限から 3 日が経過しました。読了済みなら完了登録、続けるなら期限を変更してください。',
            ],
        ];
    }

    /**
     * BT8【宛先】通知は計画の持ち主に届き、他のユーザーには届かない
     */
    public function test_bt8_notification_is_delivered_only_to_plan_owner(): void
    {
        $firstOwner = User::factory()->create();
        $secondOwner = User::factory()->create();
        $userWithoutPlan = User::factory()->create();
        $firstPlan = $this->createPlan(ReadingPlanStatus::InProgress, self::THREE_DAYS_LATER, $firstOwner);
        $secondPlan = $this->createPlan(ReadingPlanStatus::InProgress, self::TODAY, $secondOwner);

        $this->runBatch();

        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame([$firstPlan->id], $firstOwner->notifications()->get()->pluck('data.reading_plan_id')->all());
        $this->assertSame([$secondPlan->id], $secondOwner->notifications()->get()->pluck('data.reading_plan_id')->all());
        $this->assertSame(0, $userWithoutPlan->notifications()->count());
    }

    // ------------------------------------------------------------------
    // 処理の順番・連続実行・取り消し
    // ------------------------------------------------------------------

    /**
     * BT9【順番】期日が3日前の進行中の計画は、期限切れになってから3日後の通知を受け取る
     *
     * シーディングの計画3と同じシナリオ。通知を先に送ると、この計画は通知を受け取れない。
     */
    public function test_bt9_overdue_plan_is_expired_before_three_days_after_reminder(): void
    {
        $plan = $this->createPlan(ReadingPlanStatus::InProgress, self::THREE_DAYS_AGO);

        $this->runBatch();

        $this->assertSame(ReadingPlanStatus::Expired, $plan->fresh()->status);
        $this->assertSame([[$plan->id, 'three_days_after']], $this->sentReminders());
    }

    /**
     * BT10【連続実行】毎日実行すると、3種類の通知がそれぞれの日に1回ずつ送られる
     */
    public function test_bt10_daily_runs_send_each_reminder_once(): void
    {
        $plan = $this->createPlan(ReadingPlanStatus::InProgress, self::THREE_DAYS_LATER);

        // 12-03 から 12-09 まで毎日 20:00 に実行し、実行後の状態と通知の件数を記録する
        $history = collect(range(3, 9))
            ->mapWithKeys(function (int $day) use ($plan): array {
                $date = sprintf('2026-12-%02d', $day);
                $this->travelTo(Carbon::parse("{$date} 20:00:00"));

                $this->runBatch();

                return [$date => [$plan->fresh()->status->value, DatabaseNotification::count()]];
            })
            ->all();

        $this->assertSame([
            '2026-12-03' => ['in_progress', 1],
            '2026-12-04' => ['in_progress', 1],
            '2026-12-05' => ['in_progress', 1],
            '2026-12-06' => ['in_progress', 2],
            '2026-12-07' => ['expired', 2],
            '2026-12-08' => ['expired', 2],
            '2026-12-09' => ['expired', 3],
        ], $history);

        $sentDates = DatabaseNotification::query()
            ->orderBy('created_at')
            ->get()
            ->mapWithKeys(fn (DatabaseNotification $notification): array => [
                $notification->created_at->toDateString() => $notification->data['timing'],
            ])
            ->all();

        $this->assertSame([
            '2026-12-03' => 'three_days_before',
            '2026-12-06' => 'on_due_date',
            '2026-12-09' => 'three_days_after',
        ], $sentDates);
    }

    /**
     * BT11【取り消し】通知の送信に失敗すると、期限切れ化と送信済みの通知も取り消される
     *
     * アプリのコードは変えず、Laravel が通知を保存する直前に発行する NotificationSending イベントに
     * リスナーを登録して、2件目で例外を投げる。リスナーはこのテストの中だけで有効。
     */
    public function test_bt11_all_changes_are_rolled_back_when_sending_fails(): void
    {
        // 送信順は「当日」→「3日後」。1件目が当日の計画、2件目が期限切れになる計画
        $dueToday = $this->createPlan(ReadingPlanStatus::InProgress, self::TODAY);
        $overdue = $this->createPlan(ReadingPlanStatus::InProgress, self::THREE_DAYS_AGO);

        $sendingCount = 0;
        $stateAtFailure = [];
        Event::listen(NotificationSending::class, function () use (&$sendingCount, &$stateAtFailure, $overdue): void {
            $sendingCount++;

            if ($sendingCount === 2) {
                // 失敗する時点で、取り消し対象の変更が実際にあることを記録しておく
                $stateAtFailure = [$overdue->fresh()->status, DatabaseNotification::count()];

                throw new RuntimeException('通知の送信に失敗しました。');
            }
        });

        $this->assertThrows(
            fn () => $this->artisan('reading-plans:process-daily')->run(),
            RuntimeException::class,
            '通知の送信に失敗しました。',
        );

        $this->assertSame([ReadingPlanStatus::Expired, 1], $stateAtFailure);
        $this->assertSame(ReadingPlanStatus::InProgress, $overdue->fresh()->status);
        $this->assertSame(ReadingPlanStatus::InProgress, $dueToday->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);
    }

    // ------------------------------------------------------------------
    // スケジュール
    // ------------------------------------------------------------------

    /**
     * BT12【スケジュール】バッチは毎日 20:00（Asia/Tokyo）に実行するように登録されている
     */
    public function test_bt12_command_is_scheduled_daily_at_20(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'reading-plans:process-daily'))
            ->values();

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertSame('0 20 * * *', $event->expression);
        $this->assertSame('Asia/Tokyo', $event->timezone);

        $this->travelTo(Carbon::parse('2026-12-03 19:59:00', 'Asia/Tokyo'));
        $this->assertFalse($event->isDue($this->app));

        $this->travelTo(Carbon::parse('2026-12-03 20:00:00', 'Asia/Tokyo'));
        $this->assertTrue($event->isDue($this->app));
    }

    // ------------------------------------------------------------------
    // その他
    // ------------------------------------------------------------------

    /**
     * BT13【0件】対象がなくても正常終了し、何も変えない
     *
     * @param  array<int, array{ReadingPlanStatus, string}>  $nonTargetPlans  対象外の計画の [状態, 期日]
     */
    #[DataProvider('noTargetProvider')]
    public function test_bt13_command_succeeds_when_there_are_no_targets(array $nonTargetPlans): void
    {
        $plans = collect($nonTargetPlans)
            ->map(fn (array $plan): ReadingPlan => $this->createPlan(...$plan));

        $this->runBatch();

        $this->assertSame(
            collect($nonTargetPlans)->pluck(0)->all(),
            $plans->map(fn (ReadingPlan $plan): ReadingPlanStatus => $plan->fresh()->status)->all(),
        );
        $this->assertDatabaseCount('notifications', 0);
    }

    /**
     * BT13 のデータ
     *
     * @return array<string, array{array<int, array{ReadingPlanStatus, string}>}> 名前をキー、[対象外の計画] を値にした配列
     */
    public static function noTargetProvider(): array
    {
        return [
            '計画が0件' => [[]],
            '対象外の計画だけ' => [[
                [ReadingPlanStatus::InProgress, '2026-12-10'],
                [ReadingPlanStatus::Completed, self::THREE_DAYS_AGO],
                [ReadingPlanStatus::Expired, '2026-11-20'],
            ]],
        ];
    }

    /**
     * BT14【実行しなかった日】送る日の翌日に実行しても通知しない（期限切れ化は遅れても行う）
     *
     * @param  string  $targetDate  進行中の計画の期日
     * @param  ReadingPlanStatus  $expectedStatus  実行後の状態
     */
    #[DataProvider('missedReminderProvider')]
    public function test_bt14_missed_reminders_are_not_sent_later(string $targetDate, ReadingPlanStatus $expectedStatus): void
    {
        $missed = $this->createPlan(ReadingPlanStatus::InProgress, $targetDate);
        // バッチが実際に通知を送っていることを確かめるための、対象の計画
        $control = $this->createPlan(ReadingPlanStatus::InProgress, self::TODAY);

        $this->runBatch();

        $this->assertSame($expectedStatus, $missed->fresh()->status);
        $this->assertSame([[$control->id, 'on_due_date']], $this->sentReminders());
    }

    /**
     * BT14 のデータ（いずれも、通知を送るはずの日が前日の 12-02）
     *
     * @return array<string, array{string, ReadingPlanStatus}> 名前をキー、[期日, 実行後の状態] を値にした配列
     */
    public static function missedReminderProvider(): array
    {
        return [
            '3日前の通知' => ['2026-12-05', ReadingPlanStatus::InProgress],
            '当日の通知' => ['2026-12-02', ReadingPlanStatus::Expired],
            '3日後の通知' => ['2026-11-29', ReadingPlanStatus::Expired],
        ];
    }

    // ------------------------------------------------------------------
    // ヘルパー
    // ------------------------------------------------------------------

    /**
     * 状態と期日を指定して読書計画を作る。完了の場合は完了日時も設定する。
     *
     * @param  ReadingPlanStatus  $status  状態
     * @param  string  $targetDate  期日（Y-m-d）
     * @param  User|null  $user  持ち主（省略した場合は新しく作る）
     * @param  Book|null  $book  対象の書籍（省略した場合は新しく作る）
     * @return ReadingPlan 作成した読書計画
     */
    private function createPlan(
        ReadingPlanStatus $status,
        string $targetDate,
        ?User $user = null,
        ?Book $book = null,
    ): ReadingPlan {
        return ReadingPlan::factory()
            ->for($user ?? User::factory()->create())
            ->for($book ?? Book::factory()->create())
            ->create([
                'status' => $status,
                'target_date' => $targetDate,
                'completed_at' => $status === ReadingPlanStatus::Completed ? '2026-11-25 09:00:00' : null,
            ]);
    }

    /**
     * 日次バッチを実行し、正常終了（終了コード 0）を確認する。
     */
    private function runBatch(): void
    {
        $this->artisan('reading-plans:process-daily')
            ->assertExitCode(0)
            ->run();
    }

    /**
     * 保存されたすべての通知を、読書計画の ID と種類の組にして取得する。
     *
     * @return array<int, array{int, string}> [読書計画の ID, 通知の種類] の一覧（読書計画の ID 順）
     */
    private function sentReminders(): array
    {
        return DatabaseNotification::all()
            ->map(fn (DatabaseNotification $notification): array => [
                $notification->data['reading_plan_id'],
                $notification->data['timing'],
            ])
            ->sortBy(fn (array $reminder): int => $reminder[0])
            ->values()
            ->all();
    }
}
