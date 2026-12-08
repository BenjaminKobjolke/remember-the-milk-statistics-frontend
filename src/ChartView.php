<?php

declare(strict_types=1);

namespace App;

use App\Config\TranslationKeys as TK;

/** The chart period: one day, or a rolling window of days ending on the selected day. */
enum ChartView: string
{
    case Day = 'day';
    case Week = 'week';
    case Month = 'month';
    case Year = 'year';

    /** Validates the ?view= query value; anything unknown means the day view. */
    public static function fromQuery(mixed $raw): self
    {
        return is_string($raw) ? self::tryFrom($raw) ?? self::Day : self::Day;
    }

    public function days(): int
    {
        return match ($this) {
            self::Day => 1,
            self::Week => 7,
            self::Month => 30,
            self::Year => 365,
        };
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::Day => TK::CHART_VIEW_DAY,
            self::Week => TK::CHART_VIEW_WEEK,
            self::Month => TK::CHART_VIEW_MONTH,
            self::Year => TK::CHART_VIEW_YEAR,
        };
    }
}
