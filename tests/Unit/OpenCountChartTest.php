<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\OpenCountChart;
use App\Snapshot;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class OpenCountChartTest extends TestCase
{
    private const DAY = '2026-11-19';

    private static function from(string $day = self::DAY, string $tz = 'UTC'): DateTimeImmutable
    {
        return new DateTimeImmutable($day . ' 00:00:00', new DateTimeZone($tz));
    }

    private static function snapshot(int $open, string $time = '08:00:00', int $completed = 0): Snapshot
    {
        return new Snapshot(new DateTimeImmutable(self::DAY . "T{$time}+00:00"), 'Today', $open, $completed);
    }

    /**
     * @param list<Snapshot> $snapshots
     * @return list<string> range start and end as H:i
     */
    private static function range(array $snapshots): array
    {
        $from = self::from();
        $range = OpenCountChart::range($snapshots, $from, $from->modify('+1 day'));

        return array_map(static fn (DateTimeImmutable $at): string => $at->format('H:i'), $range);
    }

    /** @param list<Snapshot> $snapshots */
    private static function points(array $snapshots): string
    {
        $from = self::from();

        return OpenCountChart::points($snapshots, $from, $from->modify('+1 day'));
    }

    public function testEmptyListHasNoPoints(): void
    {
        $this->assertSame('', self::points([]));
    }

    public function testSinglePointSitsAtItsTimeOnBaseline(): void
    {
        $x = OpenCountChart::WIDTH / 2;
        $bottom = OpenCountChart::HEIGHT - OpenCountChart::PADDING;
        $this->assertSame("$x,$bottom", self::points([self::snapshot(5, '12:00:00')]));
    }

    public function testScalesBetweenMinimumAndMaximum(): void
    {
        $points = explode(' ', self::points([self::snapshot(70), self::snapshot(72, '09:00:00')]));

        $bottom = OpenCountChart::HEIGHT - OpenCountChart::PADDING;
        $this->assertStringEndsWith(",$bottom", $points[0]);
        $this->assertStringEndsWith(',' . OpenCountChart::PADDING, $points[1]);
    }

    public function testXFollowsTimeOfDay(): void
    {
        $points = explode(' ', self::points([
            self::snapshot(0, '00:00:00'),
            self::snapshot(5, '12:00:00'),
            self::snapshot(10, '23:59:59'),
        ]));

        $bottom = OpenCountChart::HEIGHT - OpenCountChart::PADDING;
        $middle = OpenCountChart::HEIGHT / 2;
        $this->assertSame(OpenCountChart::PADDING . ",$bottom", $points[0]);
        $this->assertSame(OpenCountChart::WIDTH / 2 . ",$middle", $points[1]);
        $this->assertStringEndsWith(',' . OpenCountChart::PADDING, $points[2]);
    }

    public function testAllZeroStaysOnBaseline(): void
    {
        $bottom = OpenCountChart::HEIGHT - OpenCountChart::PADDING;
        $this->assertStringEndsWith(",$bottom", self::points([self::snapshot(0), self::snapshot(0, '09:00:00')]));
    }

    public function testLevelsLabelMaximumMiddleAndMinimum(): void
    {
        $levels = OpenCountChart::levels([self::snapshot(60), self::snapshot(70, '09:00:00')]);

        $this->assertSame([70, 65, 60], array_keys($levels));
        $this->assertSame(round(OpenCountChart::PADDING / OpenCountChart::HEIGHT * 100, 2), $levels[70]);
        $this->assertSame(50.0, $levels[65]);
        $this->assertSame(round((OpenCountChart::HEIGHT - OpenCountChart::PADDING) / OpenCountChart::HEIGHT * 100, 2), $levels[60]);
    }

    public function testLevelsOfFlatSeriesIsOneBaselineLabel(): void
    {
        $bottom = round((OpenCountChart::HEIGHT - OpenCountChart::PADDING) / OpenCountChart::HEIGHT * 100, 2);

        $this->assertSame([5 => $bottom], OpenCountChart::levels([self::snapshot(5), self::snapshot(5, '09:00:00')]));
        $this->assertSame([], OpenCountChart::levels([]));
    }

    public function testTicksEveryThreeHours(): void
    {
        $from = self::from();
        $ticks = OpenCountChart::ticks($from, $from->modify('+1 day'));

        $this->assertSame(['00', '03', '06', '09', '12', '15', '18', '21'], array_map('strval', array_keys($ticks)));
        $this->assertSame(round(OpenCountChart::PADDING / OpenCountChart::WIDTH * 100, 2), $ticks['00']);
        $this->assertSame(50.0, $ticks['12']);
    }

    public function testRangeSpansFirstToLastCompletion(): void
    {
        $this->assertSame(['08:14', '17:52'], self::range([
            self::snapshot(10, '06:00:00', 0),
            self::snapshot(9, '08:14:00', 1),
            self::snapshot(9, '12:00:00', 1),
            self::snapshot(7, '17:52:00', 3),
            self::snapshot(8, '20:00:00', 3),
        ]));
    }

    public function testRangeIgnoresDecreasingCompletedCount(): void
    {
        $this->assertSame(['09:00', '11:00'], self::range([
            self::snapshot(5, '08:00:00', 4),
            self::snapshot(5, '09:00:00', 5),
            self::snapshot(5, '10:00:00', 0),
            self::snapshot(5, '11:00:00', 1),
        ]));
    }

    public function testRangeIsFullDayWithFewerThanTwoCompletions(): void
    {
        $this->assertSame(['00:00', '00:00'], self::range([]));
        $this->assertSame(['00:00', '00:00'], self::range([
            self::snapshot(5, '08:00:00', 0),
            self::snapshot(4, '09:00:00', 1),
            self::snapshot(4, '10:00:00', 1),
        ]));
    }

    public function testTicksOfTrimmedRangeShowStartEndAndFullHours(): void
    {
        $from = new DateTimeImmutable(self::DAY . 'T08:14:00+00:00');
        $ticks = OpenCountChart::ticks($from, $from->setTime(17, 52));

        $labels = array_keys($ticks);
        $this->assertSame('08:14', $labels[0]);
        $this->assertSame('17:52', $labels[count($labels) - 1]);
        $this->assertSame(round(OpenCountChart::PADDING / OpenCountChart::WIDTH * 100, 2), $ticks['08:14']);
        $this->assertSame(round((OpenCountChart::WIDTH - OpenCountChart::PADDING) / OpenCountChart::WIDTH * 100, 2), $ticks['17:52']);
        $inner = array_slice($labels, 1, -1);
        $this->assertNotEmpty($inner);
        foreach ($inner as $label) {
            $this->assertStringEndsWith(':00', $label);
            $this->assertGreaterThanOrEqual(OpenCountChart::EDGE_GAP_PERCENT, $ticks[$label] - $ticks['08:14']);
            $this->assertGreaterThanOrEqual(OpenCountChart::EDGE_GAP_PERCENT, $ticks['17:52'] - $ticks[$label]);
        }
        $this->assertLessThanOrEqual(OpenCountChart::MAX_INNER_TICKS, count($inner));
    }

    public function testLastPerDayKeepsLastSnapshotOfEachLocalDay(): void
    {
        // 23:30 UTC on 11-19 is already 11-20 in Berlin (UTC+1)
        $daily = OpenCountChart::lastPerDay([
            self::snapshot(10, '08:00:00'),
            self::snapshot(9, '20:00:00'),
            self::snapshot(8, '23:30:00'),
            new Snapshot(new DateTimeImmutable('2026-11-20T10:00:00+00:00'), 'Today', 7, 0),
        ], new DateTimeZone('Europe/Berlin'));

        $this->assertSame([9, 7], array_map(static fn (Snapshot $s): int => $s->openCount, $daily));
    }

    public function testDayTicksOfWeekLabelEveryDay(): void
    {
        $from = self::from('2026-11-14', 'Europe/Berlin');

        $ticks = OpenCountChart::dayTicks($from, $from->modify('+7 days'));

        $this->assertSame(['11-14', '11-15', '11-16', '11-17', '11-18', '11-19', '11-20'], array_keys($ticks));
        $this->assertSame(round(OpenCountChart::PADDING / OpenCountChart::WIDTH * 100, 2), $ticks['11-14']);
    }

    public function testDayTicksOfMonthAndYearStayFew(): void
    {
        $from = self::from('2026-11-09');
        $month = OpenCountChart::dayTicks($from, $from->modify('+30 days'));
        $year = OpenCountChart::dayTicks($from, $from->modify('+365 days'));

        $this->assertSame(['11-09', '11-14', '11-19', '11-24', '11-29', '12-04'], array_keys($month));
        $this->assertLessThanOrEqual(8, count($year));
        $this->assertGreaterThanOrEqual(6, count($year));
    }

    public function testTicksOfShortRangeStepEveryHour(): void
    {
        $from = new DateTimeImmutable(self::DAY . 'T09:30:00+00:00');

        $this->assertSame(['09:30', '10:00', '11:00', '12:00', '12:30'], array_keys(OpenCountChart::ticks($from, $from->setTime(12, 30))));
    }

    public function testTicksFollowShortDstDay(): void
    {
        // 2026-03-29 has 23 hours in Europe/Berlin: noon is only 11 hours in, before the middle
        $from = self::from('2026-03-29', 'Europe/Berlin');
        $ticks = OpenCountChart::ticks($from, $from->modify('+1 day'));

        $this->assertCount(8, $ticks);
        $this->assertLessThan(50.0, $ticks['12']);
    }
}
