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

use App\DataImport\MainTrackDerivation;
use App\DataImport\TableSlugs;
use App\DataImport\TableUpserter;
use App\Dto\Line;
use App\Event\DataUpdateEvent;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskLineDataImporter;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskMainTrackDataImporter;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskOperatorsDataImporter;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskScheduleDataImporter;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskStopDataImporter;
use App\Provider\ZtmGdansk\DataImporter\ZtmGdanskTrackDataImporter;
use App\Provider\ZtmGdansk\ZtmGdanskConfig;
use App\Service\IdUtils;
use App\Service\JsonStreamer;
use App\Tests\DataImport\ImporterTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Checks that what ZTM Gdańsk publishes still matches what the importers expect, by importing feeds recorded from
 * upstream (see Resources/2026-10-28/README.md) through the real feed readers.
 */
final class ZtmGdanskRecordedFeedsTest extends ImporterTestCase
{
    private const string FEEDS = __DIR__ . '/../Resources/2026-10-28';
    private DataUpdateEvent $event;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->event = $this->newImport();
    }

    /**
     * One test, as importing the day takes a while: each step depends on the ones before.
     */
    public function testRecordedDayIsImported(): void
    {
        $this->importOperatorsStopsAndLines();

        $this->assertSame(11, $this->rowCount('operator'));
        $this->assertGreaterThan(2000, $this->rowCount('stop'));
        $this->assertSame(0, $this->rowCount('stop', "name = '' OR latitude IS NULL OR longitude IS NULL"));
        // unique by the index, also where Gdańsk and Gdynia have a street of the same name
        $this->assertSame(0, $this->rowCount('stop', 'slug IS NULL'));
        // every route of the day belongs to a known operator
        $this->assertSame(183, $this->rowCount('line'));
        $this->assertSame(0, $this->rowCount('line', 'slug IS NULL'));
        $this->assertSame(
            [Line::TYPE_BUS, Line::TYPE_TRAM, Line::TYPE_TROLLEYBUS],
            $this->connection->fetchFirstColumn('SELECT DISTINCT type FROM line ORDER BY type'),
        );

        $this->tracks()->import($this->reporter(), $this->event);

        $tracks = $this->rowCount('track');
        $this->assertSame(1481, $tracks);
        // stops in trips refer to tracks of the trips feed and to stops of the stops feed
        $this->assertGreaterThan(
            0.95 * $tracks,
            $this->rowCount('track', 'origin_id IS NOT NULL AND final_id IS NOT NULL'),
        );
        $this->assertGreaterThan(20000, $this->rowCount('track_stop'));
        // every kind is in the feed, other agencies' tracks of unknown kind are side ones
        $this->assertSame(
            [['main', 185], ['non-passenger', 303], ['side', 993]],
            $this->connection->fetchAllNumeric('SELECT kind, COUNT(*) FROM track GROUP BY kind ORDER BY kind'),
        );

        $this->runImporter($this->schedule(), $this->event);

        $this->assertSame([], $this->warnings);
        $this->assertSame([], $this->failures);
        $this->assertGreaterThan(0, $this->rowCount('trip_stop'));
        // trips of the schedule feed are tracks of the trips feed
        $this->assertSame(0, $this->rowCount('trip', 'track_id NOT IN (SELECT id FROM track)'));
        // the day's departures, stored in UTC, lie between 2026-10-27 23:00 and 2026-10-29 23:00 (overnight trips)
        $this->assertSame(0, $this->rowCount(
            'trip_stop',
            "departure < '2026-10-27 23:00:00' OR departure > '2026-10-29 23:00:00'",
        ));

        $this->mainTracks()->import($this->reporter(), $this->event);

        // every line with a passenger track with stops has a main one, derived where its agency names none
        $this->assertSame(0, $this->rowCount(
            'line',
            "id IN (SELECT line_id FROM track WHERE kind <> 'non-passenger' AND final_id IS NOT NULL)
                AND id NOT IN (SELECT line_id FROM track WHERE kind = 'main')",
        ));
        // ZTM Gdańsk's own lines are left as they are
        $this->assertSame(185, $this->rowCount('track', "kind = 'main' AND metadata IS NULL"));
        // Gdynia's line 22, by its stops as its schedule isn't recorded: not the shortened run from Grabówek SKM
        $this->assertSame(
            [['Cisowa SKM', 'Gdynia Dworzec Gł. PKP'], ['Gdynia Dworzec Gł. PKP', 'Cisowa SKM']],
            $this->mainTrackEnds('22'),
        );
    }

    /**
     * Names of the origin and final stop of each main track of the line.
     *
     * @return list<array{string, string}>
     */
    private function mainTrackEnds(string $symbol): array
    {
        return $this->connection->fetchAllNumeric(
            "SELECT os.name, fs.name FROM track t
                JOIN line l ON l.id = t.line_id
                JOIN track_stop ots ON ots.id = t.origin_id JOIN stop os ON os.id = ots.stop_id
                JOIN track_stop fts ON fts.id = t.final_id JOIN stop fs ON fs.id = fts.stop_id
            WHERE l.symbol = :symbol AND t.kind = 'main'
            ORDER BY os.name",
            ['symbol' => $symbol],
        );
    }

    private function importOperatorsStopsAndLines(): void
    {
        $upserter = new TableUpserter($this->connection);
        $streamer = new JsonStreamer();
        $ids      = new IdUtils();

        foreach ([
            new ZtmGdanskOperatorsDataImporter($this->connection, $upserter, $streamer, $ids, $this->config()),
            new ZtmGdanskStopDataImporter(
                $this->connection,
                $upserter,
                new TableSlugs($this->connection),
                $streamer,
                $ids,
                $this->config(),
                $this->clock(),
            ),
            new ZtmGdanskLineDataImporter(
                $this->connection,
                $upserter,
                new TableSlugs($this->connection),
                $streamer,
                $ids,
                $this->config(),
                $this->clock(),
            ),
        ] as $importer) {
            $importer->import($this->reporter(), $this->event);
        }
    }

    private function tracks(): ZtmGdanskTrackDataImporter
    {
        return new ZtmGdanskTrackDataImporter(
            $this->connection,
            new TableUpserter($this->connection),
            new IdUtils(),
            new JsonStreamer(),
            $this->config(),
            $this->clock(),
        );
    }

    private function mainTracks(): ZtmGdanskMainTrackDataImporter
    {
        return new ZtmGdanskMainTrackDataImporter(
            $this->connection,
            self::getContainer()->get(MainTrackDerivation::class),
            $this->clock(),
        );
    }

    private function schedule(): ZtmGdanskScheduleDataImporter
    {
        return new ZtmGdanskScheduleDataImporter(
            $this->connection,
            new IdUtils(),
            new JsonStreamer(),
            $this->schedules(),
            $this->config(),
            $this->clock(),
        );
    }

    /**
     * Serves a route's schedule of the recorded day from its own file, routes and days not recorded have none.
     */
    private function schedules(): MockHttpClient
    {
        return new MockHttpClient(function (string $method, string $url): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $file = sprintf('%s/stopTimes/%s.json', self::FEEDS, $query['routeId']);

            return new MockResponse(
                $query['date'] === basename(self::FEEDS) && is_file($file)
                    ? (string) file_get_contents($file)
                    : '{"stopTimes":[]}'
            );
        });
    }

    #[\Override]
    protected function config(): ZtmGdanskConfig
    {
        return new ZtmGdanskConfig(
            apiUrl: 'https://recorded.example/api',
            stopsUrl: self::FEEDS . '/stops.json',
            routesUrl: self::FEEDS . '/routes.json',
            tripsUrl: self::FEEDS . '/trips.json',
            stopsInTripsUrl: self::FEEDS . '/stopsintrips.json',
            agenciesUrl: self::FEEDS . '/agencies.json',
            displaysUrl: self::FEEDS . '/displays.json',
            scheduleDays: 7,
        );
    }

    private function rowCount(string $table, string $where = '1 = 1'): int
    {
        return (int) $this->connection->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s', $table, $where));
    }
}
