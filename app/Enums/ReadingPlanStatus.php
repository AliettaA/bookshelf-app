<?php

namespace App\Enums;

/**
 * 読書計画の状態。
 *
 * reading_plans.status に文字列（string backed enum の値）で保存する。
 */
enum ReadingPlanStatus: string
{
    /** 進行中。期日までに読み終える予定の計画 */
    case InProgress = 'in_progress';

    /** 完了。読了した計画 */
    case Completed = 'completed';

    /** 期限切れ。期日を過ぎても読了していない計画 */
    case Expired = 'expired';

    /**
     * 画面に表示する日本語のラベルを返す。
     *
     * @return string 進行中／完了／期限切れ
     */
    public function label(): string
    {
        return match ($this) {
            self::InProgress => '進行中',
            self::Completed => '完了',
            self::Expired => '期限切れ',
        };
    }

    /**
     * 状態バッジに付ける Tailwind CSS のクラスを返す。
     *
     * tailwind.config.js の content に app/Enums を入れてあるため、ここに書いたクラスも CSS に含まれる。
     * クラス名は完全な文字列で書くこと（文字列の組み立てでは Tailwind が検出できない）。
     *
     * @return string 背景色と文字色のクラス（スペース区切り）
     */
    public function badgeClass(): string
    {
        return match ($this) {
            self::InProgress => 'bg-blue-100 text-blue-800',
            self::Completed => 'bg-green-100 text-green-800',
            self::Expired => 'bg-red-100 text-red-800',
        };
    }
}
