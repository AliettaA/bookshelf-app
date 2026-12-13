<?php

namespace Tests\Unit\Enums;

use App\Enums\ReadingPlanReminderTiming;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * リマインダー通知の種類（ReadingPlanReminderTiming）のテスト（ケースID U3〜U6）。
 *
 * DB は使わないが、travelTo() とアプリのタイムゾーン設定を使うので Tests\TestCase を継承する。
 * 現在日時は travelTo() で固定する（今日は 2026-12-03）。
 * 期待する値は、Enum を使わずに文字列で書く（Enum の誤りを検出するため）。
 * タイトル・本文は BT7 で確認しているため、ここでは扱わない。
 */
class ReadingPlanReminderTimingTest extends TestCase
{
    /**
     * 現在日時を固定する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-03 20:00:00'));
    }

    /**
     * U3【対象の状態】3日前・当日は進行中、3日後は期限切れの計画が対象
     *
     * @param  string  $timing  通知の種類の値
     * @param  string  $status  期待する状態の値
     */
    #[DataProvider('targetStatusProvider')]
    public function test_u3_timing_target_status(string $timing, string $status): void
    {
        $this->assertSame($status, ReadingPlanReminderTiming::from($timing)->targetStatus()->value);
    }

    /**
     * U3 のデータ
     *
     * @return array<string, array{string, string}> 名前をキー、[種類, 状態] を値にした配列
     */
    public static function targetStatusProvider(): array
    {
        return [
            '3日前' => ['three_days_before', 'in_progress'],
            '当日' => ['on_due_date', 'in_progress'],
            '3日後' => ['three_days_after', 'expired'],
        ];
    }

    /**
     * U4【対象の期日】対象の期日は、今日を基準に3日後・当日・3日前
     *
     * @param  string  $timing  通知の種類の値
     * @param  string  $targetDate  期待する期日（Y-m-d）
     */
    #[DataProvider('targetDateProvider')]
    public function test_u4_timing_target_date_is_offset_from_today(string $timing, string $targetDate): void
    {
        $this->assertSame(
            $targetDate,
            ReadingPlanReminderTiming::from($timing)->targetDate(today())->toDateString(),
        );
    }

    /**
     * U4 のデータ（今日は 2026-12-03）
     *
     * @return array<string, array{string, string}> 名前をキー、[種類, 期日] を値にした配列
     */
    public static function targetDateProvider(): array
    {
        return [
            '3日前' => ['three_days_before', '2026-12-06'],
            '当日' => ['on_due_date', '2026-12-03'],
            '3日後' => ['three_days_after', '2026-11-30'],
        ];
    }

    /**
     * U5【年またぎ】年をまたぐ場合も、対象の期日を正しく計算する
     *
     * @param  string  $today  固定する今日の日付
     * @param  string  $timing  通知の種類の値
     * @param  string  $targetDate  期待する期日（Y-m-d）
     */
    #[DataProvider('yearBoundaryProvider')]
    public function test_u5_timing_target_date_crosses_year_boundary(
        string $today,
        string $timing,
        string $targetDate,
    ): void {
        $this->travelTo(Carbon::parse("{$today} 20:00:00"));

        $this->assertSame(
            $targetDate,
            ReadingPlanReminderTiming::from($timing)->targetDate(today())->toDateString(),
        );
    }

    /**
     * U5 のデータ
     *
     * @return array<string, array{string, string, string}> 名前をキー、[今日, 種類, 期日] を値にした配列
     */
    public static function yearBoundaryProvider(): array
    {
        return [
            '年末の3日前の通知' => ['2026-12-30', 'three_days_before', '2027-01-02'],
            '年始の3日後の通知' => ['2027-01-02', 'three_days_after', '2026-12-30'],
        ];
    }

    /**
     * U6【引数】対象の期日を計算しても、引数の今日の日付は変わらない
     *
     * 日次バッチは同じ今日の日付を3種類の通知で使い回す。
     * today() が返すのは値を書き換えられる Carbon なので、copy() が抜けるとここで検出できる。
     */
    public function test_u6_timing_target_date_does_not_change_argument(): void
    {
        $today = today();

        collect(['three_days_before', 'on_due_date', 'three_days_after'])
            ->each(function (string $timing) use ($today): void {
                $targetDate = ReadingPlanReminderTiming::from($timing)->targetDate($today);

                $this->assertNotSame($today, $targetDate);
                $this->assertSame('2026-12-03 00:00:00', $today->format('Y-m-d H:i:s'));
            });
    }
}
