<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanReminderTiming;
use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * 通知のテスト（ケースID NT1〜NT18）。
 *
 * 通知一覧・既読・書籍削除時の通知の削除・ナビの未読件数を確認する。
 * 現在日時は travelTo() で固定する（今日は 2026-12-03 の 12:00）。
 * 通知は日次バッチを通さず、ReadingPlanReminder を notify() して作る（バッチは別のテストで確認する）。
 * ReadingPlanFactory の期日は実時刻を基準にしたランダム値なので、期日と状態は必ず指定して作る。
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    /** 固定する現在日時 */
    private const NOW = '2026-12-03 12:00:00';

    /** 既読の通知の既読日時 */
    private const READ_AT = '2026-12-02 09:00:00';

    /** 既読にしたときのメッセージ */
    private const READ_MESSAGE = '通知を既読にしました。';

    /**
     * 現在日時を固定する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse(self::NOW));
    }

    // ------------------------------------------------------------------
    // 一覧
    // ------------------------------------------------------------------

    /**
     * NT1【認証】未ログインでは通知一覧を見られず、ログイン画面へ移動する
     */
    public function test_nt1_guest_cannot_see_notification_list(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    /**
     * NT2【本人のみ】自分の通知のタイトル・本文が表示され、他のユーザーの通知は出ない
     */
    public function test_nt2_list_shows_only_own_notifications(): void
    {
        $user = User::factory()->create();
        $own = $this->sendReminder($user, $this->createPlan($user, '自分の本'));
        $otherUser = User::factory()->create();
        $this->sendReminder($otherUser, $this->createPlan($otherUser, '他人の本'));

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $response->assertOk()
            ->assertSee('読書計画リマインド — 期限まであと 3 日')
            ->assertSee('「自分の本」の期限まで残り 3 日です。引き続き読書を進めましょう。')
            ->assertDontSee('他人の本');
        $this->assertSame([$own->id], $response->viewData('notifications')->pluck('id')->all());
    }

    /**
     * NT3【並び順・全件】既読を含むすべての通知が、新しい順に表示される
     *
     * 番号が小さいほど新しい（番号の分だけ前の時刻）。作成順で並んでも通らないように、
     * 奇数番を先に、偶数番を後に作る。3の倍数は既読にする。
     * ページ分けされると分かるように、25件作る。
     */
    public function test_nt3_list_shows_all_notifications_newest_first(): void
    {
        $user = User::factory()->create();
        [$odd, $even] = collect(range(1, 25))->partition(fn (int $number): bool => $number % 2 === 1);

        $idsByNumber = $odd->concat($even)
            ->mapWithKeys(function (int $number) use ($user): array {
                $this->travelTo(Carbon::parse(self::NOW)->subMinutes($number));
                $notification = $this->sendReminder($user, $this->createPlan($user, sprintf('並び順の本%02d', $number)));

                if ($number % 3 === 0) {
                    $notification->markAsRead();
                }

                return [$number => $notification->id];
            });
        $this->travelTo(Carbon::parse(self::NOW));

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $this->assertSame(
            $idsByNumber->sortKeys()->values()->all(),
            $response->viewData('notifications')->pluck('id')->all(),
        );
        $response->assertSeeInOrder(
            collect(range(1, 25))->map(fn (int $number): string => sprintf('並び順の本%02d', $number))->all(),
        );
    }

    /**
     * NT4【並び順】作成日時が同じ通知は、id の降順に並ぶ
     *
     * 通知の id は通常ランダムな UUID なので、このテストでは固定する。
     * 作成順やその逆順では通らないように、2 → 1 → 3 の順に作る。
     */
    public function test_nt4_notifications_with_same_time_are_ordered_by_id_desc(): void
    {
        $user = User::factory()->create();
        $ids = collect([2, 1, 3])
            ->map(fn (int $number): string => "00000000-0000-4000-8000-00000000000{$number}");
        $ids->each(fn (string $id): DatabaseNotification => $this->sendReminder(
            $user,
            $this->createPlan($user, '同時刻の本'),
            $id,
        ));

        $response = $this->actingAs($user)->get(route('notifications.index'));

        $this->assertSame(
            $ids->sortDesc()->values()->all(),
            $response->viewData('notifications')->pluck('id')->all(),
        );
    }

    /**
     * NT5【表示】未読の行には「未読」と既読ボタンがあり、既読の行にはどちらもない
     */
    public function test_nt5_unread_and_read_notifications_are_displayed_differently(): void
    {
        $user = User::factory()->create();
        $unread = $this->sendReminder($user, $this->createPlan($user, '未読の通知の本'));
        $read = $this->sendReminder($user, $this->createPlan($user, '既読の通知の本'));
        $this->markAsReadAt($read, self::READ_AT);

        $xpath = $this->parseHtml($this->actingAs($user)->get(route('notifications.index')));

        $unreadRow = $this->findRow($xpath, '未読の通知の本');
        $this->assertSame(1, $xpath->query(".//span[normalize-space()='未読']", $unreadRow)->length);
        $this->assertSame(
            [route('notifications.read', $unread->id)],
            $this->formActionsIn($xpath, $unreadRow),
        );
        $this->assertStringContainsString('既読にする', $unreadRow->textContent);

        $readRow = $this->findRow($xpath, '既読の通知の本');
        $this->assertSame(0, $xpath->query(".//span[normalize-space()='未読']", $readRow)->length);
        $this->assertSame([], $this->formActionsIn($xpath, $readRow));
        $this->assertStringNotContainsString('既読にする', $readRow->textContent);
    }

    /**
     * NT6【0件】他のユーザーの通知があっても、自分の通知がなければ「通知はありません。」と表示する
     */
    public function test_nt6_empty_list_shows_no_notifications_message(): void
    {
        $otherUser = User::factory()->create();
        $this->sendReminder($otherUser, $this->createPlan($otherUser, '他人の本'));

        $this->actingAs(User::factory()->create())
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('通知はありません。')
            ->assertDontSee('既読にする')
            ->assertDontSee('他人の本');
    }

    // ------------------------------------------------------------------
    // 既読にする
    // ------------------------------------------------------------------

    /**
     * NT7【既読】自分の通知を既読にすると、一覧へ戻ってメッセージが出て、read_at が記録される
     */
    public function test_nt7_user_can_mark_own_notification_as_read(): void
    {
        $user = User::factory()->create();
        $this->travelTo(Carbon::parse(self::NOW)->subDay());
        $target = $this->sendReminder($user, $this->createPlan($user, '既読にする本'));
        $another = $this->sendReminder($user, $this->createPlan($user, '未読のままの本'));
        $this->travelTo(Carbon::parse(self::NOW));

        $this->actingAs($user)
            ->post(route('notifications.read', $target->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success', self::READ_MESSAGE);

        $this->assertSame(self::NOW, $this->readAtOf($target));
        $this->assertNull($this->readAtOf($another));
        $this->get(route('notifications.index'))->assertSee(self::READ_MESSAGE);
    }

    /**
     * NT8【認可】他のユーザーの通知を既読にしようとすると 404 で、未読のまま
     */
    public function test_nt8_other_users_notification_cannot_be_marked_as_read(): void
    {
        $owner = User::factory()->create();
        $notification = $this->sendReminder($owner, $this->createPlan($owner, '持ち主の本'));

        $this->actingAs(User::factory()->create())
            ->post(route('notifications.read', $notification->id))
            ->assertNotFound()
            ->assertSessionMissing('success');

        $this->assertNull($this->readAtOf($notification));
    }

    /**
     * NT9【存在しない ID】存在しない通知の ID は 404 で、既存の通知は変わらない
     *
     * @param  string  $id  存在しない通知の ID
     */
    #[DataProvider('nonexistentIdProvider')]
    public function test_nt9_nonexistent_notification_returns_404(string $id): void
    {
        $user = User::factory()->create();
        $notification = $this->sendReminder(
            $user,
            $this->createPlan($user, '既存の通知の本'),
            '00000000-0000-4000-8000-000000000001',
        );

        $this->actingAs($user)
            ->post(route('notifications.read', $id))
            ->assertNotFound();

        $this->assertNull($this->readAtOf($notification));
    }

    /**
     * NT9 のデータ
     *
     * @return array<string, array{string}> 名前をキー、[通知の ID] を値にした配列
     */
    public static function nonexistentIdProvider(): array
    {
        return [
            '存在しない UUID' => ['00000000-0000-4000-8000-000000000009'],
            'UUID でない文字列' => ['not-a-uuid'],
        ];
    }

    /**
     * NT10【二重操作】既読の通知をもう一度既読にしても、read_at は最初の日時のままで、同じメッセージで一覧へ戻る
     */
    public function test_nt10_marking_read_notification_again_keeps_read_at(): void
    {
        $user = User::factory()->create();
        $notification = $this->sendReminder($user, $this->createPlan($user, '二度既読にする本'));
        $this->actingAs($user)->post(route('notifications.read', $notification->id));
        // 1回目のメッセージを表示して消してから、2回目を確認する
        $this->get(route('notifications.index'))->assertSee(self::READ_MESSAGE);

        $this->travelTo(Carbon::parse(self::NOW)->addDay());

        $this->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success', self::READ_MESSAGE);

        $this->assertSame(self::NOW, $this->readAtOf($notification));
    }

    /**
     * NT11【認証】未ログインでは既読にできず、ログイン画面へ移動する
     */
    public function test_nt11_guest_cannot_mark_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = $this->sendReminder($user, $this->createPlan($user, 'ゲストが操作する本'));

        $this->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('login'));

        $this->assertNull($this->readAtOf($notification));
    }

    // ------------------------------------------------------------------
    // 書籍の削除と通知
    // ------------------------------------------------------------------

    /**
     * NT12【削除・Web】書籍を削除すると、その書籍の計画の通知は誰の分もすべて削除され、他の書籍の通知は残る
     */
    public function test_nt12_deleting_book_on_web_removes_its_plan_notifications(): void
    {
        [$owner, $book, $deletedIds, $keptIds] = $this->createDeletionScenario();
        $this->assertDatabaseCount('notifications', $deletedIds->count() + $keptIds->count());

        $this->sendBookDeletion('web', $owner, $book)->assertRedirect(route('books.index'));

        $this->assertModelMissing($book);
        $this->assertDatabaseMissing('reading_plans', ['book_id' => $book->id]);
        $this->assertSame($keptIds->sort()->values()->all(), $this->notificationIds());
    }

    /**
     * NT13【削除・API】API で書籍を削除したときも、その書籍の計画の通知だけがすべて削除される
     */
    public function test_nt13_deleting_book_via_api_removes_its_plan_notifications(): void
    {
        [$owner, $book, $deletedIds, $keptIds] = $this->createDeletionScenario();
        $this->assertDatabaseCount('notifications', $deletedIds->count() + $keptIds->count());

        $this->sendBookDeletion('api', $owner, $book)->assertNoContent();

        $this->assertModelMissing($book);
        $this->assertDatabaseMissing('reading_plans', ['book_id' => $book->id]);
        $this->assertSame($keptIds->sort()->values()->all(), $this->notificationIds());
    }

    /**
     * NT14【計画なし】読書計画がない書籍を削除しても、通知は1件も削除されない
     */
    public function test_nt14_deleting_book_without_plans_keeps_all_notifications(): void
    {
        $owner = User::factory()->create();
        $bookWithoutPlans = Book::factory()->for($owner)->create();
        $otherUser = User::factory()->create();
        $this->sendReminder($owner, $this->createPlan($owner, '残る本A'));
        $this->sendReminder($otherUser, $this->createPlan($otherUser, '残る本B'));
        $before = $this->notificationIds();

        $this->sendBookDeletion('web', $owner, $bookWithoutPlans)->assertRedirect(route('books.index'));

        $this->assertModelMissing($bookWithoutPlans);
        $this->assertCount(2, $before);
        $this->assertSame($before, $this->notificationIds());
    }

    /**
     * NT15【認可】他のユーザーによる書籍の削除は 403 で、書籍・計画・通知は残る
     *
     * @param  string  $channel  削除の経路（web / api）
     */
    #[DataProvider('channelProvider')]
    public function test_nt15_forbidden_book_deletion_keeps_notifications(string $channel): void
    {
        $book = Book::factory()->create();
        $otherUser = User::factory()->create();
        // 削除しようとするユーザー自身も、この書籍の計画と通知を持っている
        $plan = $this->createPlan($otherUser, $book);
        $notification = $this->sendReminder($otherUser, $plan);

        $this->sendBookDeletion($channel, $otherUser, $book)->assertForbidden();

        $this->assertModelExists($book);
        $this->assertModelExists($plan);
        $this->assertSame([$notification->id], $this->notificationIds());
    }

    /**
     * NT16【取り消し】書籍の削除に失敗すると、先に削除した通知も元に戻る
     *
     * アプリのコードは変えず、Eloquent が書籍を削除する直前に発行する deleting イベントに
     * リスナーを登録して例外を投げる。リスナーはこのテストの中だけで有効。
     *
     * @param  string  $channel  削除の経路（web / api）
     */
    #[DataProvider('channelProvider')]
    public function test_nt16_failed_book_deletion_restores_notifications(string $channel): void
    {
        [$owner, $book, $deletedIds, $keptIds] = $this->createDeletionScenario();
        $before = $this->notificationIds();

        $notificationsAtFailure = [];
        Book::deleting(function () use (&$notificationsAtFailure): void {
            // 失敗する時点で、取り消し対象の削除が実際に行われていることを記録しておく
            $notificationsAtFailure = $this->notificationIds();

            throw new RuntimeException('書籍の削除に失敗しました。');
        });
        $this->withoutExceptionHandling();

        $this->assertThrows(
            fn () => $this->sendBookDeletion($channel, $owner, $book),
            RuntimeException::class,
            '書籍の削除に失敗しました。',
        );

        $this->assertSame($keptIds->sort()->values()->all(), $notificationsAtFailure);
        $this->assertModelExists($book);
        $this->assertSame($before, $this->notificationIds());
        $this->assertCount($deletedIds->count() + $keptIds->count(), $before);
    }

    /**
     * NT15・NT16 のデータ
     *
     * @return array<string, array{string}> 名前をキー、[削除の経路] を値にした配列
     */
    public static function channelProvider(): array
    {
        return [
            'Web' => ['web'],
            'API' => ['api'],
        ];
    }

    // ------------------------------------------------------------------
    // ナビの表示
    // ------------------------------------------------------------------

    /**
     * NT17【未読件数】ナビの2か所（PC・スマホ）に、自分の未読の件数が表示される
     */
    public function test_nt17_navigation_shows_own_unread_count(): void
    {
        $user = User::factory()->create();
        $this->sendReminder($user, $this->createPlan($user, '未読の本A'));
        $this->sendReminder($user, $this->createPlan($user, '未読の本B'));
        $this->markAsReadAt($this->sendReminder($user, $this->createPlan($user, '既読の本')), self::READ_AT);
        $otherUser = User::factory()->create();
        collect(range(1, 3))->each(fn (int $number): DatabaseNotification => $this->sendReminder(
            $otherUser,
            $this->createPlan($otherUser, "他人の本{$number}"),
        ));

        $this->actingAs($user);

        $this->assertSame(['2', '2'], $this->navigationBadges(route('notifications.index')));
        $this->assertSame(['2', '2'], $this->navigationBadges(route('books.index')));
    }

    /**
     * NT18【件数の減少】既読にするたびに件数が減り、0件になるとバッジが消える
     *
     * テストでは同じユーザーのインスタンスが使い回され、読み込み済みの未読通知が残るため、
     * 実際のリクエストと同じになるように、画面を開く前にユーザーを取り直す。
     */
    public function test_nt18_navigation_count_decreases_after_reading(): void
    {
        $user = User::factory()->create();
        $first = $this->sendReminder($user, $this->createPlan($user, '1件目の本'));
        $second = $this->sendReminder($user, $this->createPlan($user, '2件目の本'));

        $this->actingAs($user->fresh());
        $this->assertSame(['2', '2'], $this->navigationBadges(route('notifications.index')));

        $this->post(route('notifications.read', $first->id))->assertRedirect(route('notifications.index'));
        $this->actingAs($user->fresh());
        $this->assertSame(['1', '1'], $this->navigationBadges(route('notifications.index')));

        $this->post(route('notifications.read', $second->id))->assertRedirect(route('notifications.index'));
        $this->actingAs($user->fresh());
        $this->assertSame([null, null], $this->navigationBadges(route('notifications.index')));
    }

    // ------------------------------------------------------------------
    // ヘルパー
    // ------------------------------------------------------------------

    /**
     * 読書計画を作る。期日は固定した現在日時の3日後にする。完了の場合は完了日時も設定する。
     *
     * @param  User  $user  持ち主
     * @param  Book|string  $book  対象の書籍。文字列を渡した場合は、そのタイトルの書籍を新しく作る
     * @param  ReadingPlanStatus  $status  状態
     * @return ReadingPlan 作成した読書計画
     */
    private function createPlan(
        User $user,
        Book|string $book,
        ReadingPlanStatus $status = ReadingPlanStatus::InProgress,
    ): ReadingPlan {
        return ReadingPlan::factory()
            ->for($user)
            ->for($book instanceof Book ? $book : Book::factory()->create(['title' => $book]))
            ->create([
                'status' => $status,
                'target_date' => '2026-12-06',
                'completed_at' => $status === ReadingPlanStatus::Completed ? self::READ_AT : null,
            ]);
    }

    /**
     * 読書計画の3日前の通知を送り、保存された通知を取得する。
     *
     * @param  User  $user  通知を受け取るユーザー
     * @param  ReadingPlan  $plan  対象の読書計画
     * @param  string|null  $id  通知の ID（省略した場合は新しい UUID）
     * @return DatabaseNotification 保存された通知
     */
    private function sendReminder(User $user, ReadingPlan $plan, ?string $id = null): DatabaseNotification
    {
        $reminder = new ReadingPlanReminder($plan, ReadingPlanReminderTiming::ThreeDaysBefore);
        $reminder->id = $id ?? Str::uuid()->toString();

        $user->notify($reminder);

        return DatabaseNotification::findOrFail($reminder->id);
    }

    /**
     * 日時を指定して通知を既読にする。
     *
     * @param  DatabaseNotification  $notification  対象の通知
     * @param  string  $readAt  既読日時
     */
    private function markAsReadAt(DatabaseNotification $notification, string $readAt): void
    {
        $notification->forceFill(['read_at' => $readAt])->save();
    }

    /**
     * DB に保存されている通知の既読日時を取得する。
     *
     * @param  DatabaseNotification  $notification  対象の通知
     * @return string|null 既読日時（Y-m-d H:i:s）。未読の場合は null
     */
    private function readAtOf(DatabaseNotification $notification): ?string
    {
        return $notification->fresh()->read_at?->toDateTimeString();
    }

    /**
     * 保存されているすべての通知の ID を取得する。
     *
     * @return array<int, string> 通知の ID の一覧（ID 順）
     */
    private function notificationIds(): array
    {
        return DatabaseNotification::all()->pluck('id')->sort()->values()->all();
    }

    /**
     * 書籍の削除で、消える通知と残る通知を用意する。
     *
     * 消える通知：削除する書籍の計画の分（登録者の未読と既読、登録者の完了した計画、他のユーザーの計画）。
     * 残る通知：別の書籍の計画の分（登録者と他のユーザー）。
     *
     * @return array{User, Book, Collection<int, string>, Collection<int, string>} [登録者, 削除する書籍, 消える通知の ID, 残る通知の ID]
     */
    private function createDeletionScenario(): array
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $book = Book::factory()->for($owner)->create(['title' => '削除する本']);
        $keptBook = Book::factory()->for($owner)->create(['title' => '残る本']);

        $ownPlan = $this->createPlan($owner, $book);
        $completedPlan = $this->createPlan($owner, $book, ReadingPlanStatus::Completed);
        $othersPlan = $this->createPlan($otherUser, $book);

        $readNotification = $this->sendReminder($owner, $ownPlan);
        $this->markAsReadAt($readNotification, self::READ_AT);

        $deletedIds = collect([
            $readNotification,
            $this->sendReminder($owner, $ownPlan),
            $this->sendReminder($owner, $completedPlan),
            $this->sendReminder($otherUser, $othersPlan),
        ])->pluck('id');

        $keptIds = collect([
            $this->sendReminder($owner, $this->createPlan($owner, $keptBook)),
            $this->sendReminder($otherUser, $this->createPlan($otherUser, $keptBook)),
        ])->pluck('id');

        return [$owner, $book, $deletedIds, $keptIds];
    }

    /**
     * 書籍の削除のリクエストを送る。
     *
     * @param  string  $channel  削除の経路（web / api）
     * @param  User  $user  操作するユーザー
     * @param  Book  $book  削除する書籍
     * @return TestResponse レスポンス
     */
    private function sendBookDeletion(string $channel, User $user, Book $book): TestResponse
    {
        if ($channel === 'api') {
            Sanctum::actingAs($user);

            return $this->deleteJson(route('api.v1.books.destroy', $book));
        }

        return $this->actingAs($user)->delete(route('books.destroy', $book));
    }

    /**
     * レスポンスの HTML を、XPath で調べられる形にする。
     *
     * @param  TestResponse  $response  画面のレスポンス
     * @return DOMXPath 解析した HTML
     */
    private function parseHtml(TestResponse $response): DOMXPath
    {
        $response->assertOk();

        $document = new DOMDocument;
        // 先頭の指定がないと日本語が文字化けする。HTML5 のタグへの警告は無視する
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR);

        return new DOMXPath($document);
    }

    /**
     * 通知一覧から、指定した文字を含む行を1件だけ取得する。
     *
     * @param  DOMXPath  $xpath  解析した HTML
     * @param  string  $text  行に含まれる文字
     * @return DOMNode 通知の行（li）
     */
    private function findRow(DOMXPath $xpath, string $text): DOMNode
    {
        $rows = $xpath->query("//li[contains(., '{$text}')]");
        $this->assertSame(1, $rows->length);

        return $rows->item(0);
    }

    /**
     * 通知の行にあるフォームの送信先を取得する。
     *
     * @param  DOMXPath  $xpath  解析した HTML
     * @param  DOMNode  $row  通知の行
     * @return array<int, string> フォームの action の一覧
     */
    private function formActionsIn(DOMXPath $xpath, DOMNode $row): array
    {
        return collect($xpath->query('.//form', $row))
            ->map(fn (DOMElement $form): string => $form->getAttribute('action'))
            ->all();
    }

    /**
     * 画面を開き、ナビの通知へのリンクに表示されている未読件数を取得する。
     *
     * @param  string  $url  開く画面の URL
     * @return array<int, string|null> リンクごとの件数（PC・スマホの順）。バッジがない場合は null
     */
    private function navigationBadges(string $url): array
    {
        $xpath = $this->parseHtml($this->get($url));
        $notificationsUrl = route('notifications.index');

        return collect($xpath->query("//nav//a[@href='{$notificationsUrl}']"))
            ->map(function (DOMElement $link) use ($xpath): ?string {
                $badge = $xpath->query(".//span[contains(@class, 'bg-red-600')]", $link)->item(0);

                return $badge === null ? null : trim($badge->textContent);
            })
            ->all();
    }
}
