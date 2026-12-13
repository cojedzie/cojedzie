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

namespace App\Tests\ZtmGdansk\DataImporter;

use App\DataImport\TableSlugs;
use App\DataImport\TableUpserter;
use App\Event\DataUpdateEvent;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskStopDataImporter;
use App\Service\IdUtils;
use App\Tests\DataImport\ImporterTestCase;
use App\Tests\DataImport\StubJsonStreamer;

final class ZtmGdanskStopDataImporterTest extends ImporterTestCase
{
    public function testFirstImportInsertsRows(): void
    {
        $event = $this->newImport();

        $this->import($event, [$this->stop(1001, 'Brama Wyżynna', '01')]);

        $this->assertSame([
            [
                'id'          => 'trojmiasto::1001',
                'provider_id' => 'trojmiasto',
                'import_id'   => $event->import->getId()->toBinary(),
                'name'        => 'Brama Wyżynna',
                'variant'     => '01',
                'latitude'    => 54.35,
                'longitude'   => 18.64,
                'on_demand'   => 0,
                'group_name'  => 'Brama Wyżynna',
                'slug'        => 'brama-wyzynna-01',
            ],
        ], $this->stops());
    }

    public function testSlugIsTheNameAloneWithoutAVariant(): void
    {
        $this->import($this->newImport(), [$this->stop(1, 'Łostowice Świętokrzyska', '')]);

        $this->assertSame([['lostowice-swietokrzyska']], $this->connection->fetchAllNumeric('SELECT slug FROM stop'));
    }

    public function testStopsOfTheSameSlugAreToldApartInIdOrder(): void
    {
        // Gdańsk and Gdynia both have a Wyczółkowskiego 01; ids in natural order, 999 before 1000
        $this->import($this->newImport(), [
            $this->stop(1000, 'Wyczółkowskiego', '01'),
            $this->stop(999, 'Wyczółkowskiego', '01'),
            $this->stop(5, 'Wyczółkowskiego 01', null),
        ]);

        $this->assertSame([
            ['trojmiasto::1000', 'wyczolkowskiego-01-3'],
            ['trojmiasto::5', 'wyczolkowskiego-01'],
            ['trojmiasto::999', 'wyczolkowskiego-01-2'],
        ], $this->connection->fetchAllNumeric('SELECT id, slug FROM stop ORDER BY id'));
    }

    public function testNoStopIsCalledLines(): void
    {
        // stop pages share their URL level with /timetable/lines/
        $this->import($this->newImport(), [$this->stop(1, 'Lines', null)]);

        $this->assertSame([['lines-2']], $this->connection->fetchAllNumeric('SELECT slug FROM stop'));
    }

    public function testReimportKeepsTheSlugs(): void
    {
        $stops = [$this->stop(2, 'Oliwa', '01'), $this->stop(1, 'Oliwa', '01')];

        $this->import($this->newImport(), $stops);
        $first = $this->connection->fetchAllNumeric('SELECT id, slug FROM stop ORDER BY id');
        $this->import($this->newImport(), array_reverse($stops));

        $this->assertSame([['trojmiasto::1', 'oliwa-01'], ['trojmiasto::2', 'oliwa-01-2']], $first);
        $this->assertSame($first, $this->connection->fetchAllNumeric('SELECT id, slug FROM stop ORDER BY id'));
    }

    public function testSlugsMoveWhenStopsAreRenamed(): void
    {
        $this->import($this->newImport(), [$this->stop(1, 'Oliwa', '01'), $this->stop(2, 'Oliwa', '01')]);
        // the stop that had the plain slug is renamed, the other takes it over
        $this->import($this->newImport(), [$this->stop(1, 'Oliwa PKM', '01'), $this->stop(2, 'Oliwa', '01')]);

        $this->assertSame(
            [['trojmiasto::1', 'oliwa-pkm-01'], ['trojmiasto::2', 'oliwa-01']],
            $this->connection->fetchAllNumeric('SELECT id, slug FROM stop ORDER BY id'),
        );
    }

    public function testStopsMissingFromTheFeedKeepTheirSlugs(): void
    {
        $this->import($this->newImport(), [$this->stop(1, 'Oliwa', '01')]);
        // stop 1 stays until stale data is collected, so the new one can't take its slug
        $this->import($this->newImport(), [$this->stop(2, 'Oliwa', '01')]);

        $this->assertSame(
            [['trojmiasto::1', 'oliwa-01'], ['trojmiasto::2', 'oliwa-01-2']],
            $this->connection->fetchAllNumeric('SELECT id, slug FROM stop ORDER BY id'),
        );
    }

    public function testTechnicalStopsAreSkipped(): void
    {
        $this->import($this->newImport(), [
            [...$this->stop(1, 'Zajezdnia', '01'),
                'depot' => true],
            [...$this->stop(2, 'Techniczny', '01'),
                'nonpassenger' => true],
            [...$this->stop(3, 'Wirtualny', '01'),
                'virtual' => true],
        ]);

        $this->assertSame([], $this->stops());
    }

    public function testNameFallsBackToDescription(): void
    {
        $this->import($this->newImport(), [
            [...$this->stop(1, null, null),
                'stopDesc' => ' Oliwa ',
                'subName'  => '02'],
            [...$this->stop(2, 'Wrzeszcz', ''),
                'subName' => ''],
        ]);

        // name, variant, group name
        $this->assertSame([
            ['Oliwa', '02', 'Oliwa'],
            ['Wrzeszcz', null, 'Wrzeszcz'],
        ], $this->connection->fetchAllNumeric('SELECT name, variant, group_name FROM stop ORDER BY id'));
    }

    public function testStopOnlyListedOnALaterDayIsImported(): void
    {
        $this->importDays([
            '2026-10-28' => [$this->stop(1, 'Pierwszy', '01')],
            '2026-10-30' => [$this->stop(2, 'Drugi', '01')],
        ]);

        $this->assertSame(
            [['trojmiasto::1'], ['trojmiasto::2']],
            $this->connection->fetchAllNumeric('SELECT id FROM stop ORDER BY id'),
        );
    }

    public function testTodaysVersionWinsOverLaterDays(): void
    {
        $this->importDays([
            '2026-10-28' => [$this->stop(1, 'Dzisiejszy', '01')],
            '2026-10-29' => [$this->stop(1, 'Jutrzejszy', '01')],
        ]);

        $this->assertSame([['Dzisiejszy']], $this->connection->fetchAllNumeric('SELECT name FROM stop'));
    }

    public function testProgressIsReportedPerDayOfTheWindow(): void
    {
        $this->importDays([
            '2026-10-28' => [$this->stop(1, 'Pierwszy', '01')],
            '2026-10-29' => [$this->stop(2, 'Drugi', '01')],
            '2026-10-30' => [$this->stop(3, 'Trzeci', '01')],
        ]);

        // one call per day present in the feed and the final one, all with the total
        $this->assertSame(array_fill(0, 4, 7.0), $this->progressTotals);
    }

    /**
     * Imports with every day of the window listing the same stops.
     */
    private function import(DataUpdateEvent $event, array $stops): void
    {
        $this->importFrom($event, new StubJsonStreamer(fn () => $stops));
    }

    /**
     * Imports with only the given days listing anything.
     *
     * @param array<string, list<array<string, mixed>>> $days stops of the feed by date
     */
    private function importDays(array $days): void
    {
        $this->importFrom(
            $this->newImport(),
            StubJsonStreamer::byDate(fn (string $url, string $date) => $days[$date] ?? []),
        );
    }

    private function importFrom(DataUpdateEvent $event, StubJsonStreamer $streamer): void
    {
        new ZtmGdanskStopDataImporter(
            $this->connection,
            new TableUpserter($this->connection),
            new TableSlugs($this->connection),
            $streamer,
            new IdUtils(),
            $this->config(),
            $this->clock(),
        )->import($this->reporter(), $event);
    }

    private function stop(int $id, ?string $name, ?string $code): array
    {
        return [
            'stopId'       => $id,
            'stopName'     => $name,
            'stopDesc'     => $name,
            'stopCode'     => $code,
            'subName'      => null,
            'stopLat'      => 54.35,
            'stopLon'      => 18.64,
            'onDemand'     => false,
            'nonpassenger' => false,
            'virtual'      => false,
            'depot'        => false,
        ];
    }

    private function stops(): array
    {
        return $this->rows(
            'stop',
            'id',
            'provider_id',
            'import_id',
            'name',
            'variant',
            'latitude',
            'longitude',
            'on_demand',
            'group_name',
            'slug',
        );
    }
}
