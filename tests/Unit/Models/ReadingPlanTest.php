<?php

namespace Tests\Unit\Models;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ReadingPlan モデルのリレーション・キャスト・スコープのテスト（ケースID U7〜U13）。
 *
 * 現在日時は travelTo() で固定する（今日は 2026-12-03）。
 * ReadingPlanFactory の期日は実時刻を基準にしたランダム値なので、日付が結果に関係するテストでは指定して作る。
 */
class ReadingPlanTest extends TestCase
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
     * U7 ReadingPlan は持ち主・書籍に属する（user / book）
     */
    public function test_u7_reading_plan_belongs_to_user_and_book(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $plan = ReadingPlan::factory()->for($user)->for($book)->create();

        $this->assertInstanceOf(BelongsTo::class, $plan->user());
        $this->assertSame('user_id', $plan->user()->getForeignKeyName());
        $this->assertInstanceOf(User::class, $plan->user);
        $this->assertTrue($plan->user->is($user));

        $this->assertInstanceOf(BelongsTo::class, $plan->book());
        $this->assertSame('book_id', $plan->book()->getForeignKeyName());
        $this->assertInstanceOf(Book::class, $plan->book);
        $this->assertTrue($plan->book->is($book));
    }

    /**
     * U8 User は複数の読書計画を持つ（readingPlans）
     */
    public function test_u8_user_has_many_reading_plans(): void
    {
        $user = User::factory()->create();
        $ownPlans = ReadingPlan::factory()->count(2)->for($user)->create();
        $othersPlan = ReadingPlan::factory()->create();

        $this->assertInstanceOf(HasMany::class, $user->readingPlans());
        $this->assertSame('user_id', $user->readingPlans()->getForeignKeyName());
        $this->assertCount(2, $user->readingPlans);
        $this->assertEqualsCanonicalizing($ownPlans->pluck('id')->all(), $user->readingPlans->pluck('id')->all());
        $this->assertFalse($user->readingPlans->contains($othersPlan));
    }

    /**
     * U9 Book は複数の読書計画を持つ（readingPlans）。持ち主が違う計画も含む
     */
    public function test_u9_book_has_many_reading_plans(): void
    {
        $book = Book::factory()->create();
        // 計画ごとに別のユーザーが作られる
        $plans = ReadingPlan::factory()->count(2)->for($book)->create();
        $otherBooksPlan = ReadingPlan::factory()->create();

        $this->assertInstanceOf(HasMany::class, $book->readingPlans());
        $this->assertSame('book_id', $book->readingPlans()->getForeignKeyName());
        $this->assertCount(2, $plans->pluck('user_id')->unique());
        $this->assertCount(2, $book->readingPlans);
        $this->assertEqualsCanonicalizing($plans->pluck('id')->all(), $book->readingPlans->pluck('id')->all());
        $this->assertFalse($book->readingPlans->contains($otherBooksPlan));
    }

    /**
     * U10【キャスト】status は ReadingPlanStatus になる
     */
    public function test_u10_status_is_cast_to_enum(): void
    {
        $plan = ReadingPlan::factory()->create(['status' => 'completed'])->fresh();

        $this->assertInstanceOf(ReadingPlanStatus::class, $plan->status);
        $this->assertSame('completed', $plan->status->value);
    }

    /**
     * U11【キャスト】target_date は日付になり、時刻は切り捨てられる
     *
     * DB の列は DATE 型なので、保存して読み直すと datetime のキャストでも時刻が消えてしまう。
     * date のキャストであることを確かめるため、保存していないモデルで確認する。
     */
    public function test_u11_target_date_is_cast_to_date(): void
    {
        $plan = new ReadingPlan(['target_date' => '2026-12-10 15:30:00']);

        $this->assertInstanceOf(CarbonInterface::class, $plan->target_date);
        $this->assertSame('2026-12-10 00:00:00', $plan->target_date->format('Y-m-d H:i:s'));
    }

    /**
     * U12【キャスト】completed_at は時刻を持つ日時になり、未設定なら null のまま
     */
    public function test_u12_completed_at_is_cast_to_datetime(): void
    {
        $completed = ReadingPlan::factory()->create(['completed_at' => '2026-12-01 21:34:56'])->fresh();
        $notCompleted = ReadingPlan::factory()->create(['completed_at' => null])->fresh();

        $this->assertInstanceOf(CarbonInterface::class, $completed->completed_at);
        $this->assertSame('2026-12-01 21:34:56', $completed->completed_at->format('Y-m-d H:i:s'));
        $this->assertNull($notCompleted->completed_at);
    }

    /**
     * U13【スコープ】inProgress は、期日に関係なく状態が進行中の計画だけを返す
     */
    public function test_u13_in_progress_scope_returns_only_in_progress_plans(): void
    {
        $overdue = ReadingPlan::factory()->create(['status' => 'in_progress', 'target_date' => '2026-11-30']);
        $upcoming = ReadingPlan::factory()->create(['status' => 'in_progress', 'target_date' => '2026-12-10']);
        ReadingPlan::factory()->create(['status' => 'completed', 'target_date' => '2026-12-10']);
        ReadingPlan::factory()->create(['status' => 'expired', 'target_date' => '2026-12-10']);

        $this->assertEqualsCanonicalizing(
            [$overdue->id, $upcoming->id],
            ReadingPlan::query()->inProgress()->pluck('id')->all(),
        );
    }
}
