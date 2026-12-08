<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\SnapshotRepository;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Tests\Support\ContractSchema;

final class SnapshotRepositoryTest extends TestCase
{
    private SnapshotRepository $repository;

    protected function setUp(): void
    {
        $pdo = ContractSchema::createDatabase($this);
        foreach ([[12, 0], [10, 2], [7, 5]] as $hour => [$open, $completed]) {
            ContractSchema::insert($pdo, "2026-11-19T0{$hour}:00:00+00:00", 'Today', $open, $completed);
        }
        $this->repository = new SnapshotRepository($pdo);
    }

    public function testLatestIsNewestRow(): void
    {
        $latest = $this->repository->latest();

        $this->assertNotNull($latest);
        $this->assertSame(7, $latest->openCount);
        $this->assertSame(5, $latest->completedCount);
        $this->assertSame('2026-11-19 02:00', $latest->takenAt->format('Y-m-d H:i'));
    }

    public function testCount(): void
    {
        $this->assertSame(3, $this->repository->count());
    }

    public function testPageIsNewestFirstAndPaged(): void
    {
        $first = $this->repository->page(1, 2);
        $second = $this->repository->page(2, 2);

        $this->assertSame([7, 10], array_map(fn ($s) => $s->openCount, $first));
        $this->assertSame([12], array_map(fn ($s) => $s->openCount, $second));
    }

    public function testBetweenIsOldestFirstAndHalfOpen(): void
    {
        $pdo = ContractSchema::createDatabase($this);
        ContractSchema::insert($pdo, '2026-11-19T00:59:59.999999+00:00', 'Today', 1, 0);
        ContractSchema::insert($pdo, '2026-11-19T01:30:00.123456+00:00', 'Today', 3, 0);
        ContractSchema::insert($pdo, '2026-11-19T01:00:00+00:00', 'Today', 2, 0);
        ContractSchema::insert($pdo, '2026-11-19T02:00:00+00:00', 'Today', 4, 0);
        // bounds in local time: 02:00..03:00 Berlin = 01:00..02:00 UTC
        $from = new DateTimeImmutable('2026-11-19 02:00:00', new DateTimeZone('Europe/Berlin'));

        $rows = (new SnapshotRepository($pdo))->between($from, $from->modify('+1 hour'));

        $this->assertSame([2, 3], array_map(fn ($s) => $s->openCount, $rows));
    }

    public function testLastPerHourKeepsNewestRowOfEachUtcHourInRange(): void
    {
        $pdo = ContractSchema::createDatabase($this);
        ContractSchema::insert($pdo, '2026-11-19T00:55:00.5+00:00', 'Today', 1, 0);
        ContractSchema::insert($pdo, '2026-11-19T01:05:00.5+00:00', 'Today', 2, 0);
        ContractSchema::insert($pdo, '2026-11-19T01:55:00.5+00:00', 'Today', 3, 0);
        ContractSchema::insert($pdo, '2026-11-19T02:05:00.5+00:00', 'Today', 4, 0);
        ContractSchema::insert($pdo, '2026-11-19T03:00:00.5+00:00', 'Today', 5, 0);
        $from = new DateTimeImmutable('2026-11-19T01:00:00+00:00');

        $rows = (new SnapshotRepository($pdo))->lastPerHour($from, $from->modify('+2 hours'));

        $this->assertSame([3, 4], array_map(fn ($s) => $s->openCount, $rows));
    }

    public function testEmptyTable(): void
    {
        $repository = new SnapshotRepository(ContractSchema::createDatabase($this));

        $this->assertNull($repository->latest());
        $this->assertSame(0, $repository->count());
        $this->assertSame([], $repository->page(1, 10));
    }

    public function testOpenReadOnlyRefusesWrites(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'rtm_frontend_');
        ContractSchema::createDatabase($this, 'sqlite:' . $file);

        $pdo = SnapshotRepository::openReadOnly($file);

        try {
            $this->expectException(\PDOException::class);
            ContractSchema::insert($pdo, '2026-11-19T00:00:00+00:00', 'Today', 1, 1);
        } finally {
            unset($pdo);
            @unlink($file);
        }
    }
}
