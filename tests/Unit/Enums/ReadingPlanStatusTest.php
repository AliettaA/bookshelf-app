<?php

namespace Tests\Unit\Enums;

use App\Enums\ReadingPlanStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 読書計画の状態（ReadingPlanStatus）のテスト（ケースID U1〜U2）。
 *
 * DB もアプリの設定も使わないので、PHPUnit の TestCase を継承する。
 * 期待する値は、Enum を使わずに文字列で書く（Enum の誤りを検出するため）。
 */
class ReadingPlanStatusTest extends TestCase
{
    /**
     * U1【表示名】3つの状態の表示名は「進行中」「完了」「期限切れ」
     *
     * @param  string  $value  状態の値
     * @param  string  $label  期待する表示名
     */
    #[DataProvider('labelProvider')]
    public function test_u1_status_label_is_japanese(string $value, string $label): void
    {
        $this->assertSame($label, ReadingPlanStatus::from($value)->label());
    }

    /**
     * U1 のデータ
     *
     * @return array<string, array{string, string}> 名前をキー、[状態の値, 表示名] を値にした配列
     */
    public static function labelProvider(): array
    {
        return [
            '進行中' => ['in_progress', '進行中'],
            '完了' => ['completed', '完了'],
            '期限切れ' => ['expired', '期限切れ'],
        ];
    }

    /**
     * U2【バッジ】状態ごとに、バッジの背景色と文字色のクラスを返す
     *
     * @param  string  $value  状態の値
     * @param  string  $badgeClass  期待するクラス
     */
    #[DataProvider('badgeClassProvider')]
    public function test_u2_status_badge_class_matches_status(string $value, string $badgeClass): void
    {
        $this->assertSame($badgeClass, ReadingPlanStatus::from($value)->badgeClass());
    }

    /**
     * U2 のデータ
     *
     * @return array<string, array{string, string}> 名前をキー、[状態の値, クラス] を値にした配列
     */
    public static function badgeClassProvider(): array
    {
        return [
            '進行中' => ['in_progress', 'bg-blue-100 text-blue-800'],
            '完了' => ['completed', 'bg-green-100 text-green-800'],
            '期限切れ' => ['expired', 'bg-red-100 text-red-800'],
        ];
    }
}
