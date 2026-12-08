<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\ChartView;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChartViewTest extends TestCase
{
    /** @return array<string, array{mixed, ChartView}> */
    public static function queryValues(): array
    {
        return [
            'missing' => [null, ChartView::Day],
            'day' => ['day', ChartView::Day],
            'week' => ['week', ChartView::Week],
            'month' => ['month', ChartView::Month],
            'year' => ['year', ChartView::Year],
            'unknown' => ['decade', ChartView::Day],
            'array' => [['week'], ChartView::Day],
        ];
    }

    #[DataProvider('queryValues')]
    public function testFromQuery(mixed $raw, ChartView $expected): void
    {
        $this->assertSame($expected, ChartView::fromQuery($raw));
    }

    public function testDays(): void
    {
        $this->assertSame([1, 7, 30, 365], array_map(static fn (ChartView $v): int => $v->days(), ChartView::cases()));
    }
}
