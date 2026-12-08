<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns snapshots into SVG polyline points and axis labels: x = time between $from and $to (the
 * whole day, the span from the first to the last completion, or a range of days), y = open count scaled
 * between the series minimum (bottom) and maximum (top), so small changes like 69..72 stay visible.
 */
final class OpenCountChart
{
    public const WIDTH = 600;
    public const HEIGHT = 160;
    public const PADDING = 8;
    public const TICK_HOURS = 3;
    /** Most full-hour labels between the start and end label of a trimmed range. */
    public const MAX_INNER_TICKS = 6;
    /** Closest a full-hour label may come to the start or end label, in percent of WIDTH. */
    public const EDGE_GAP_PERCENT = 6;
    /** Most date labels on a multi-day range. */
    public const MAX_DAY_TICKS = 7;
    private const TIME_FORMAT = 'H:i';
    private const DATE_FORMAT = 'm-d';

    /**
     * The chart span: from the first to the last snapshot whose completed count rose over the
     * snapshot before it. Fewer than two such times give no span, so the whole day is used.
     *
     * @param list<Snapshot> $snapshots oldest first
     * @return array{DateTimeImmutable, DateTimeImmutable}
     */
    public static function range(array $snapshots, DateTimeImmutable $dayStart, DateTimeImmutable $dayEnd): array
    {
        $completions = [];
        for ($i = 1; $i < count($snapshots); $i++) {
            if ($snapshots[$i]->completedCount > $snapshots[$i - 1]->completedCount) {
                // snapshots are stored in UTC; labels and full hours follow the day's timezone
                $completions[] = $snapshots[$i]->takenAt->setTimezone($dayStart->getTimezone());
            }
        }
        if ($completions === []) {
            return [$dayStart, $dayEnd];
        }
        $first = $completions[0];
        $last = $completions[count($completions) - 1];

        return $last > $first ? [$first, $last] : [$dayStart, $dayEnd];
    }

    /** @param list<Snapshot> $snapshots oldest first, all within [$from, $to) */
    public static function points(array $snapshots, DateTimeImmutable $from, DateTimeImmutable $to): string
    {
        if ($snapshots === []) {
            return '';
        }
        [$min, $max] = self::bounds($snapshots);

        $points = [];
        foreach ($snapshots as $snapshot) {
            $x = self::x($snapshot->takenAt, $from, $to);
            $points[] = round($x, 1) . ',' . round(self::y($snapshot->openCount, $min, $max), 1);
        }

        return implode(' ', $points);
    }

    /**
     * Vertical axis labels: the maximum, the middle and the minimum open count of the series.
     *
     * @param list<Snapshot> $snapshots
     * @return array<int, float> open count => y in percent of HEIGHT, top first
     */
    public static function levels(array $snapshots): array
    {
        if ($snapshots === []) {
            return [];
        }
        [$min, $max] = self::bounds($snapshots);

        $levels = [];
        foreach (array_unique([$max, (int) round(($min + $max) / 2), $min]) as $count) {
            $levels[$count] = round(self::y($count, $min, $max) / self::HEIGHT * 100, 2);
        }

        return $levels;
    }

    /**
     * Whole day: hour labels every TICK_HOURS hours. Trimmed range: the start and end time plus
     * full hours between them. Placed by real time so 23/25-hour DST days stay right.
     *
     * @return array<int|string, float> label ('00', '03', ... or '08:14', '09:00', ...) => x in percent of WIDTH
     */
    public static function ticks(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        if ($from == $from->setTime(0, 0) && $to == $from->modify('+1 day')) {
            $ticks = [];
            for ($hour = 0; $hour < 24; $hour += self::TICK_HOURS) {
                $at = $from->setTime($hour, 0);
                $ticks[$at->format('H')] = self::percent($at, $from, $to);
            }

            return $ticks;
        }

        $start = self::percent($from, $from, $to);
        $end = self::percent($to, $from, $to);
        $ticks = [$from->format(self::TIME_FORMAT) => $start];
        $hours = ($to->getTimestamp() - $from->getTimestamp()) / 3600;
        $step = max(1, (int) ceil($hours / self::MAX_INNER_TICKS));
        $at = $from->setTime((int) $from->format('G'), 0)->modify('+1 hour');
        for (; $at < $to; $at = $at->modify("+{$step} hours")) {
            $x = self::percent($at, $from, $to);
            if ($x - $start >= self::EDGE_GAP_PERCENT && $end - $x >= self::EDGE_GAP_PERCENT) {
                $ticks[$at->format(self::TIME_FORMAT)] = $x;
            }
        }
        $ticks[$to->format(self::TIME_FORMAT)] = $end;

        return $ticks;
    }

    /**
     * The last snapshot of each local day, for the multi-day views.
     *
     * @param list<Snapshot> $snapshots oldest first
     * @return list<Snapshot> oldest first
     */
    public static function lastPerDay(array $snapshots, DateTimeZone $timezone): array
    {
        $daily = [];
        foreach ($snapshots as $snapshot) {
            $daily[$snapshot->takenAt->setTimezone($timezone)->format('Y-m-d')] = $snapshot;
        }

        return array_values($daily);
    }

    /**
     * Date labels for a multi-day range: local midnights from $from, at most 7 of them, so a week
     * labels every day, 30 days every 5th and 365 days every 53rd.
     *
     * @return array<string, float> label ('11-14', ...) => x in percent of WIDTH
     */
    public static function dayTicks(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $days = (int) $from->diff($to)->days;
        $step = max(1, (int) ceil($days / self::MAX_DAY_TICKS));
        $ticks = [];
        for ($at = $from; $at < $to; $at = $at->modify("+{$step} days")) {
            $ticks[$at->format(self::DATE_FORMAT)] = self::percent($at, $from, $to);
        }

        return $ticks;
    }

    /**
     * @param non-empty-list<Snapshot> $snapshots
     * @return array{int, int} minimum and maximum open count
     */
    private static function bounds(array $snapshots): array
    {
        $counts = array_map(static fn (Snapshot $s): int => $s->openCount, $snapshots);

        return [min($counts), max($counts)];
    }

    private static function y(int $count, int $min, int $max): float
    {
        // max(1, ...) keeps a flat series on the baseline instead of dividing by zero
        $range = max(1, $max - $min);

        return self::HEIGHT - self::PADDING - ($count - $min) / $range * (self::HEIGHT - 2 * self::PADDING);
    }

    private static function percent(DateTimeImmutable $at, DateTimeImmutable $from, DateTimeImmutable $to): float
    {
        return round(self::x($at, $from, $to) / self::WIDTH * 100, 2);
    }

    private static function x(DateTimeImmutable $at, DateTimeImmutable $from, DateTimeImmutable $to): float
    {
        $fraction = ($at->getTimestamp() - $from->getTimestamp()) / ($to->getTimestamp() - $from->getTimestamp());

        return self::PADDING + $fraction * (self::WIDTH - 2 * self::PADDING);
    }
}
