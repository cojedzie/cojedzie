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

use App\DataImport\MainTrackDerivation;

/**
 * A line's main tracks are derived from its trips when the provider names none: the most-run track and the most-run
 * one back. Tracks run from the first to the last of their stops, named by letters; trips are valid until tomorrow.
 */
final class MainTrackDerivationTest extends ImporterTestCase
{
    private const string LATER   = '2026-10-29 12:00:00';
    private const string EARLIER = '2026-10-27 12:00:00';
    private int $trips           = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->connection->insert('line', [
            'id'          => self::PROVIDER . '::22',
            'provider_id' => self::PROVIDER,
            'symbol'      => '22',
            'type'        => 'bus',
            'fast'        => 0,
            'night'       => 0,
        ]);

        foreach (['A', 'B', 'C', 'D'] as $name) {
            $this->connection->insert('stop', [
                'id'          => self::PROVIDER . '::' . $name,
                'provider_id' => self::PROVIDER,
                'name'        => $name,
                'on_demand'   => 0,
            ]);
        }
        // another stop of the same name, as a stop has one per direction
        $this->connection->insert('stop', [
            'id'          => self::PROVIDER . '::A2',
            'provider_id' => self::PROVIDER,
            'name'        => 'A',
            'on_demand'   => 0,
        ]);
    }

    public function testMostRunTrackAndItsReverseAreMain(): void
    {
        $this->track('there', ['A', 'B', 'C'], trips: 10);
        $this->track('back', ['C', 'B', 'A2'], trips: 8);
        $this->track('short', ['A', 'B'], trips: 9);
        $this->track('short-back', ['B', 'A'], trips: 2);

        $this->assertSame(1, $this->derive());
        $this->assertSame(['back', 'there'], $this->mainTracks());
    }

    public function testWithoutAReverseTheMostRunTrackEndingElsewhereIsMain(): void
    {
        $this->track('there', ['A', 'B', 'C'], trips: 10);
        $this->track('to-c-again', ['B', 'C'], trips: 9);
        $this->track('elsewhere', ['C', 'B', 'D'], trips: 5);

        $this->derive();

        $this->assertSame(['elsewhere', 'there'], $this->mainTracks());
    }

    public function testLineWithOneDestinationHasOneMainTrack(): void
    {
        $this->track('there', ['A', 'B', 'C'], trips: 10);
        $this->track('shorter', ['B', 'C'], trips: 4);

        $this->derive();

        $this->assertSame(['there'], $this->mainTracks());
    }

    public function testWithoutTripsTheTracksWithMostStopsAreMain(): void
    {
        $this->track('short', ['A', 'C']);
        $this->track('there', ['A', 'B', 'C']);
        $this->track('back', ['C', 'B', 'A']);
        $this->track('expired-trips', ['C', 'A'], trips: 10, tripsValidTo: self::EARLIER);

        $this->derive();

        $this->assertSame(['back', 'there'], $this->mainTracks());
    }

    public function testLineWithAMainTrackFromTheProviderIsLeftAsItIs(): void
    {
        $this->track('there', ['A', 'B', 'C'], trips: 10);
        $this->track('provider-main', ['B', 'C'], trips: 1, kind: 'main');

        $this->assertSame(0, $this->derive());
        $this->assertSame(['provider-main'], $this->mainTracks());
    }

    public function testNonPassengerAndExpiredTracksAreNeverMain(): void
    {
        $this->track('depot', ['A', 'B', 'C'], trips: 50, kind: 'non-passenger');
        $this->track('expired', ['C', 'B', 'A'], trips: 50, validTo: self::EARLIER);
        $this->track('there', ['A', 'C'], trips: 1);

        $this->derive();

        $this->assertSame(['there'], $this->mainTracks());
    }

    public function testValidityIsComparedInUtc(): void
    {
        // valid until half an hour after now, which is 13:00 in Warsaw
        $this->track('there', ['A', 'B', 'C'], validTo: '2026-10-28 12:30:00', tripsValidTo: '2026-10-28 12:30:00');

        $this->derive(new \DateTimeImmutable('2026-10-28 13:00:00', new \DateTimeZone('Europe/Warsaw')));

        $this->assertSame(['there'], $this->mainTracks());
    }

    public function testDerivingAgainGivesTheSameResultUntilTheTimetableChanges(): void
    {
        $this->track('there', ['A', 'B', 'C'], trips: 10);
        $this->track('back', ['C', 'B', 'A'], trips: 8);
        $this->track('other', ['A', 'D'], trips: 5);
        $this->track('other-back', ['D', 'A'], trips: 5);

        $this->derive();
        $this->derive();
        $this->assertSame(['back', 'there'], $this->mainTracks());

        $this->addTrips('other', 10);
        $this->derive();
        $this->assertSame(['other', 'other-back'], $this->mainTracks());
    }

    public function testDerivedMainTracksAreMarkedInTheirMetadataKeepingTheRest(): void
    {
        $this->track('there', ['A', 'B', 'C'], trips: 10);
        $this->track('other', ['A', 'D'], trips: 5);
        $this->connection->update('track', ['metadata' => '{"other":1}'], ['id' => 'there']);

        $this->derive();
        $this->assertSame(
            [['other', '{"kind_derived":true}'], ['there', '{"other":1,"kind_derived":true}']],
            $this->connection->fetchAllNumeric('SELECT id, metadata FROM track ORDER BY id'),
        );

        $this->connection->update('track', ['valid_to' => self::EARLIER], ['id' => 'there']);
        $this->derive();
        $this->assertSame(
            [['other', '{"kind_derived":true}'], ['there', '{"other":1}']],
            $this->connection->fetchAllNumeric('SELECT id, metadata FROM track ORDER BY id'),
        );
    }

    private function derive(?\DateTimeImmutable $now = null): int
    {
        return self::getContainer()->get(MainTrackDerivation::class)
            ->derive(self::PROVIDER, $now ?? new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));
    }

    /**
     * @return list<string>
     */
    private function mainTracks(): array
    {
        return $this->connection->fetchFirstColumn(
            "SELECT id FROM track WHERE kind = 'main' ORDER BY id",
        );
    }

    /**
     * @param list<string> $stops
     */
    private function track(
        string $id,
        array $stops,
        int $trips = 0,
        string $kind = 'side',
        string $validTo = self::LATER,
        string $tripsValidTo = self::LATER,
    ): void {
        $this->connection->insert('track', [
            'id'          => $id,
            'provider_id' => self::PROVIDER,
            'line_id'     => self::PROVIDER . '::22',
            'kind'        => $kind,
            'valid_to'    => $validTo,
        ]);

        $ids = [];
        foreach ($stops as $sequence => $stop) {
            $this->connection->insert('track_stop', [
                'track_id' => $id,
                'stop_id'  => self::PROVIDER . '::' . $stop,
                'sequence' => $sequence,
            ]);
            $ids[] = $this->connection->lastInsertId();
        }
        $this->connection->update('track', ['origin_id' => $ids[0], 'final_id' => end($ids)], ['id' => $id]);

        $this->addTrips($id, $trips, $tripsValidTo);
    }

    private function addTrips(string $track, int $count, string $validTo = self::LATER): void
    {
        for ($i = 0; $i < $count; $i++) {
            $this->connection->insert('trip', [
                'id'           => 'trip-' . ++$this->trips,
                'provider_id'  => self::PROVIDER,
                'track_id'     => $track,
                'service_date' => '2026-10-28',
                'valid_to'     => $validTo,
            ]);
        }
    }
}
