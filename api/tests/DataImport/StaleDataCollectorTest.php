<?php
/*
 * Copyright (C) 2026 Kacper Donat
 *
 * @author Kacper Donat <kacper@kadet.net>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace App\Tests\DataImport;

use App\DataImport\ImportStatus;
use App\DataImport\StaleDataCollector;
use Doctrine\DBAL\Types\Type;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

final class StaleDataCollectorTest extends ImporterTestCase
{
    public function testRemovesRowsNotImportedWithinTheRetention(): void
    {
        $old   = $this->import('-10 days');
        $fresh = $this->import('-1 day');

        $this->row('stop', 'gone', $old);
        $this->row('stop', 'kept', $fresh);

        $this->collect();

        $this->assertSame(['kept'], $this->ids('stop'));
    }

    public function testRetentionIsConfigurable(): void
    {
        $this->import('-1 day');
        $this->row('stop', 'five-days-old', $this->import('-5 days'));

        $this->collect('7 days');
        $this->assertSame(['five-days-old'], $this->ids('stop'));

        $this->collect('3 days');
        $this->assertSame([], $this->ids('stop'));
    }

    public function testFormerSlugsGoWithTheirStopOrLine(): void
    {
        $old   = $this->import('-10 days');
        $fresh = $this->import('-1 day');

        $this->row('stop', 'gone', $old);
        $this->row('stop', 'kept', $fresh);
        $this->row('line', 'gone', $old);
        $this->connection->insert('stop_slug_alias', ['id' => self::PROVIDER . '::gone-01', 'stop_id' => 'gone']);
        $this->connection->insert('stop_slug_alias', ['id' => self::PROVIDER . '::kept-01', 'stop_id' => 'kept']);
        $this->connection->insert('line_slug_alias', ['id' => self::PROVIDER . '::n1', 'line_id' => 'gone']);

        $this->collect();

        $this->assertSame([self::PROVIDER . '::kept-01'], $this->ids('stop_slug_alias'));
        $this->assertSame([], $this->ids('line_slug_alias'));
    }

    public function testRemovesAStaleLineWithItsTracksAndTrips(): void
    {
        $old = $this->import('-10 days');
        $this->import('-1 day');

        $this->row('operator', 'operator', $old);
        $this->row('line', 'line', $old, ['operator_id' => 'operator']);
        $this->row('stop', 'stop', $old);
        $this->row('track', 'track', $old, ['line_id' => 'line']);
        $this->row('track_stop', null, $old, ['track_id' => 'track', 'stop_id' => 'stop']);
        $this->row('trip', 'trip', $old, ['track_id' => 'track', 'operator_id' => 'operator']);
        $this->row('trip_stop', null, $old, ['trip_id' => 'trip', 'stop_id' => 'stop']);

        $this->collect();

        foreach (['operator', 'line', 'stop', 'track', 'track_stop', 'trip', 'trip_stop'] as $table) {
            $this->assertSame(0, $this->countRows($table), $table);
        }
    }

    public function testKeepsStaleRowsThatFreshRowsStillUse(): void
    {
        $old   = $this->import('-10 days');
        $fresh = $this->import('-1 day');

        $this->row('operator', 'operator', $old);
        $this->row('stop', 'stop', $old);
        $this->row('line', 'line', $fresh, ['operator_id' => 'operator']);
        $this->row('track', 'track', $fresh, ['line_id' => 'line']);
        $this->row('track_stop', null, $fresh, ['track_id' => 'track', 'stop_id' => 'stop']);

        $this->collect();

        $this->assertSame(['operator'], $this->ids('operator'));
        $this->assertSame(['stop'], $this->ids('stop'));
        $this->assertSame(1, $this->countRows('track_stop'));
    }

    public function testKeepsTheOriginAndFinalStopOfAFreshTrack(): void
    {
        $old   = $this->import('-10 days');
        $fresh = $this->import('-1 day');

        $this->row('stop', 'stop', $fresh);
        $this->row('line', 'line', $fresh);
        $this->row('track', 'track', $fresh, ['line_id' => 'line']);
        $this->row('track_stop', null, $old, ['track_id' => 'track', 'stop_id' => 'stop']);
        $origin = $this->connection->lastInsertId();
        $this->row('track_stop', null, $old, ['track_id' => 'track', 'stop_id' => 'stop', 'sequence' => '2']);
        $final = $this->connection->lastInsertId();
        $this->row('track_stop', null, $old, ['track_id' => 'track', 'stop_id' => 'stop', 'sequence' => '3']);
        $this->connection->update('track', ['origin_id' => $origin, 'final_id' => $final], ['id' => 'track']);

        $this->collect();

        $this->assertEquals(
            [$origin, $final],
            $this->connection->fetchFirstColumn('SELECT id FROM track_stop ORDER BY sequence'),
        );
    }

    public function testDoesNothingWithoutARecentSucceededImport(): void
    {
        $old = $this->import('-10 days');
        $this->import('-1 day', ImportStatus::Running);

        $this->row('stop', 'stop', $old);

        $this->assertSame([], $this->collect());
        $this->assertSame(['stop'], $this->ids('stop'));
    }

    public function testRemovesOldImportsNothingRefersTo(): void
    {
        $unused = $this->import('-10 days');
        $used   = $this->import('-9 days');
        $fresh  = $this->import('-1 day');

        $this->row('stop', 'stop', $fresh);
        $this->connection->update(
            'provider',
            ['import_id' => $used],
            ['id' => self::PROVIDER],
            ['import_id' => 'uuid'],
        );

        $this->collect();

        $imports = $this->imports();
        $this->assertNotContains($unused->toRfc4122(), $imports);
        $this->assertContains($used->toRfc4122(), $imports);
        $this->assertContains($fresh->toRfc4122(), $imports);
    }

    public function testExpiredTripsAreCollectedEvenIfRecentlyImported(): void
    {
        $fresh = $this->import('-1 day');
        $this->network($fresh);

        $this->tripWithAStop('expired', $fresh, validTo: '2026-10-27 11:00:00');
        $this->tripWithAStop('valid', $fresh, validTo: '2026-10-28 22:59:59');

        $this->collect();

        $this->assertSame(['valid'], $this->ids('trip'));
        $this->assertSame(['valid'], $this->tripsWithStops());
    }

    public function testVersionedRowsStayForTheGraceAfterTheirValidityEnded(): void
    {
        $fresh = $this->import('-1 day');
        $this->network($fresh, validTo: '2026-10-27 13:00:00');

        // ended 23 hours ago, within the default grace of a day
        $this->tripWithAStop('yesterday', $fresh, validTo: '2026-10-27 13:00:00');

        $this->collect();

        $this->assertSame(['yesterday'], $this->ids('trip'));
        $this->assertSame(['yesterday'], $this->tripsWithStops());
        $this->assertSame(['track'], $this->ids('track'));
    }

    public function testGraceIsConfigurable(): void
    {
        $fresh = $this->import('-1 day');
        $this->network($fresh);

        $this->tripWithAStop('ended', $fresh, validTo: '2026-10-28 09:00:00');

        $this->collect(grace: '6 hours');
        $this->assertSame(['ended'], $this->ids('trip'));

        $this->collect(grace: '2 hours');
        $this->assertSame([], $this->ids('trip'));
    }

    public function testFutureTripsOutliveTheRetentionOfTheirImport(): void
    {
        $old   = $this->import('-10 days');
        $fresh = $this->import('-1 day');
        $this->network($fresh);

        $this->tripWithAStop('future', $old, validTo: '2026-11-07 12:00:00');
        $this->tripWithAStop('undated', $old);

        $this->collect();

        $this->assertSame(['future'], $this->ids('trip'));
        $this->assertSame(['future'], $this->tripsWithStops());
    }

    public function testOpenEndedTracksStay(): void
    {
        $fresh = $this->import('-1 day');
        $this->network($fresh);

        $this->collect();

        $this->assertSame(['track'], $this->ids('track'));
        $this->assertSame(1, $this->countRows('track_stop'));
    }

    public function testExpiredTrackStillReferencedByAValidTripStays(): void
    {
        $fresh = $this->import('-1 day');
        $this->network($fresh, validTo: '2026-10-25 22:59:59');

        $this->row('trip', 'trip', $fresh, ['track_id' => 'track', 'valid_to' => '2026-10-28 22:59:59']);

        $this->collect();

        $this->assertSame(['track'], $this->ids('track'));
        $this->assertSame(['trip'], $this->ids('trip'));
        // the trip's track keeps its stops while it stays
        $this->assertSame(1, $this->countRows('track_stop'));
    }

    public function testCollectingAnOldImportKeepsTheScheduleDays(): void
    {
        $old   = $this->import('-10 days');
        $fresh = $this->import('-1 day');
        $this->network($fresh);

        // written by the old import, nothing refers to it anymore
        $this->scheduleDay('2026-10-30');

        $this->collect();

        $this->assertNotContains($old->toRfc4122(), $this->imports());
        $this->assertSame(1, $this->countRows('ztm_gdansk_schedule_day'));
    }

    #[DataProvider('importsThatDidNotSucceed')]
    public function testImportThatDidNotSucceedDoesNotReleaseTheBrake(ImportStatus $status): void
    {
        $old = $this->import('-10 days');
        $this->import('-1 day', $status);

        $this->row('stop', 'stop', $old);

        $this->assertSame([], $this->collect());
        $this->assertSame(['stop'], $this->ids('stop'));
    }

    public static function importsThatDidNotSucceed(): iterable
    {
        yield 'failed' => [ImportStatus::Failed];
        yield 'superseded' => [ImportStatus::Superseded];
    }

    public function testNothingIsCollectedWhileAnImportRuns(): void
    {
        $old = $this->import('-10 days');
        $this->import('-1 day');
        $this->import('-30 minutes', ImportStatus::Running);

        $this->row('stop', 'stop', $old);

        $this->assertSame([], $this->collect());
        $this->assertSame(['stop'], $this->ids('stop'));
    }

    public function testAbandonedImportDoesNotBlockCollection(): void
    {
        $old = $this->import('-10 days');
        $this->import('-1 day');
        $this->import('-2 hours', ImportStatus::Running);

        $this->row('stop', 'stop', $old);

        $this->collect();

        $this->assertSame([], $this->ids('stop'));
    }

    /**
     * @return array<string, int>
     */
    private function collect(string $retention = '7 days', string $now = self::NOW, string $grace = '1 day'): array
    {
        return new StaleDataCollector($this->connection, new MockClock($now), $retention, $grace, '1 hour')->collect();
    }

    private function import(string $started, ImportStatus $status = ImportStatus::Succeeded): Uuid
    {
        $id = Uuid::v4();
        $at = new \DateTimeImmutable(self::NOW)->modify($started);

        $this->connection->insert(
            'import',
            [
                'id'          => $id,
                'started_at'  => $at,
                'finished_at' => $status === ImportStatus::Running ? null : $at->modify('+10 minutes'),
                'status'      => $status->value,
            ],
            [
                'id'          => 'uuid',
                'started_at'  => 'datetime_immutable',
                'finished_at' => 'datetime_immutable',
            ],
        );

        return $id;
    }

    /**
     * A line with a track of one stop.
     */
    private function network(Uuid $import, ?string $validTo = null): void
    {
        $this->row('stop', 'stop', $import);
        $this->row('line', 'line', $import);
        $this->row('track', 'track', $import, ['line_id' => 'line', 'valid_to' => $validTo]);
        $this->row('track_stop', null, $import, ['track_id' => 'track', 'stop_id' => 'stop', 'valid_to' => $validTo]);
    }

    /**
     * A trip on the track of the network, with one stop sharing its validity.
     */
    private function tripWithAStop(string $id, Uuid $import, ?string $validTo = null): void
    {
        $this->row('trip', $id, $import, ['track_id' => 'track', 'valid_to' => $validTo]);
        $this->row('trip_stop', null, $import, ['trip_id' => $id, 'stop_id' => 'stop', 'valid_to' => $validTo]);
    }

    /**
     * @return list<string>
     */
    private function tripsWithStops(): array
    {
        return $this->connection->fetchFirstColumn('SELECT DISTINCT trip_id FROM trip_stop ORDER BY trip_id');
    }

    private function scheduleDay(string $date): void
    {
        $this->connection->insert(
            'ztm_gdansk_schedule_day',
            ['line_id' => 'line', 'date' => $date, 'imported_at' => self::NOW],
        );
    }

    /**
     * @return list<string>
     */
    private function imports(): array
    {
        return array_map(
            fn ($id) => Type::getType('uuid')
                ->convertToPHPValue($id, $this->connection->getDatabasePlatform())
                ->toRfc4122(),
            $this->connection->fetchFirstColumn('SELECT id FROM import'),
        );
    }

    /**
     * @param array<string, ?string> $columns
     */
    private function row(string $table, ?string $id, Uuid $import, array $columns = []): void
    {
        $required = match ($table) {
            'operator'   => ['name' => 'Operator'],
            'line'       => ['symbol' => '6', 'type' => 'tram', 'fast' => 0, 'night' => 0],
            'stop'       => ['name' => 'Stop', 'on_demand' => 0],
            'trip'       => ['service_date' => '2026-10-28'],
            'track_stop' => ['sequence' => 1],
            'trip_stop'  => ['sequence' => 1, 'arrival' => self::NOW, 'departure' => self::NOW],
            default      => [],
        };
        $provider = in_array($table, ['track_stop', 'trip_stop'], true) ? [] : ['provider_id' => self::PROVIDER];

        $this->connection->insert(
            $table,
            [...($id === null ? [] : ['id' => $id]),
                ...$provider,
                ...$required,
                ...$columns,
                'import_id' => $import],
            ['import_id' => 'uuid'],
        );
    }

    /**
     * @return list<string>
     */
    private function ids(string $table): array
    {
        return $this->connection->fetchFirstColumn(sprintf('SELECT id FROM %s ORDER BY id', $table));
    }

    private function countRows(string $table): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s', $table));
    }
}
