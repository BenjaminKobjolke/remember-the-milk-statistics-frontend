<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Snapshot;
use App\StatisticsPage;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StatisticsPageTest extends TestCase
{
    /** @return array<string, array{mixed, int}> */
    public static function queryValues(): array
    {
        return [
            'missing' => [null, 1],
            'valid' => ['3', 3],
            'zero' => ['0', 1],
            'negative' => ['-2', 1],
            'text' => ['abc', 1],
            'array' => [['1'], 1],
        ];
    }

    #[DataProvider('queryValues')]
    public function testPageFromQuery(mixed $raw, int $expected): void
    {
        $this->assertSame($expected, StatisticsPage::pageFromQuery($raw));
    }

    public function testDayFromQueryAcceptsPastDayAtLocalMidnight(): void
    {
        $day = StatisticsPage::dayFromQuery('2026-11-01', new DateTimeZone('Europe/Berlin'));

        $this->assertSame('2026-11-01 00:00 Europe/Berlin', $day->format('Y-m-d H:i e'));
    }

    /** @return array<string, array{mixed}> */
    public static function invalidDays(): array
    {
        return [
            'missing' => [null],
            'text' => ['abc'],
            'today link' => ['today'],
            'impossible date' => ['2026-02-30'],
            'trailing junk' => ['2026-11-01x'],
            'future' => ['2999-01-01'],
            'array' => [['2026-11-01']],
        ];
    }

    #[DataProvider('invalidDays')]
    public function testDayFromQueryFallsBackToToday(mixed $raw): void
    {
        $tz = new DateTimeZone('Europe/Berlin');

        $this->assertEquals(new DateTimeImmutable('today', $tz), StatisticsPage::dayFromQuery($raw, $tz));
    }

    /** @return array<string, array{list<string>, string, int}> snapshot times, now, expected seconds */
    public static function refreshCases(): array
    {
        return [
            'no snapshot' => [[], '12:00:00', 300],
            'one snapshot' => [['11:58:00'], '12:00:00', 300],
            'same time' => [['11:50:00', '11:50:00'], '12:00:00', 300],
            // next due 12:00 + 10 min + 30 s grace
            'waits for next' => [['11:50:00', '12:00:00'], '12:02:00', 510],
            'short wait uses minimum' => [['11:50:00', '12:00:00'], '12:10:00', 60],
            'overdue waits one interval' => [['11:50:00', '12:00:00'], '12:30:00', 600],
        ];
    }

    /** @param list<string> $times */
    #[DataProvider('refreshCases')]
    public function testRefreshSeconds(array $times, string $now, int $expected): void
    {
        $snapshots = array_map(
            static fn (string $time): Snapshot => new Snapshot(new DateTimeImmutable("2026-11-19T{$time}+00:00"), 'Today', 1, 0),
            $times,
        );

        $this->assertSame(
            $expected,
            StatisticsPage::refreshSeconds($snapshots, new DateTimeImmutable("2026-11-19T{$now}+00:00")),
        );
    }
}
