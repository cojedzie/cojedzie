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

namespace App\Tests\Behat\Context;

use App\Dto\TrackKind;
use App\Service\IdUtils;
use App\Tests\Behat\Support\ApiClient;
use App\Tests\Behat\Support\FrozenTime;
use App\Tests\Behat\Support\Provider\TestProvider;
use App\Tests\Behat\Support\TestData;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Kadet\Functional\Collections as c;
use PHPUnit\Framework\Assert;

final readonly class TrackContext implements Context
{
    public function __construct(
        private TestData $data,
        private ApiClient $client,
        private FrozenTime $time,
        private IdUtils $ids,
    ) {
    }

    #[Given('there are tracks:')]
    public function thereAreTracks(TableNode $tracks): void
    {
        foreach ($tracks->getHash() as $track) {
            $this->data->track(
                $track['line'],
                array_map(trim(...), explode(',', $track['stops'])),
                kind: TrackKind::from($track['kind']),
            );
        }

        $this->data->flush();
    }

    #[When('I list tracks of lines :ids')]
    public function iListTracksOfLines(string $ids): void
    {
        $this->client->get(sprintf('/api/v1/%s/tracks', TestProvider::IDENTIFIER), [
            'line' => explode(',', $ids) |> c\map(trim(...)) |> c\join(','),
        ]);
    }

    /**
     * Compares the columns the table has: the line's symbol, the kind, and the ids of the origin and destination.
     */
    #[Then('I should see tracks:')]
    public function iShouldSeeTracks(TableNode $expected): void
    {
        $response = $this->client->lastResponse();
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $columns = $expected->getRow(0);
        $actual  = array_map(
            fn (array $track) => array_intersect_key([
                'line'        => $track['line']['symbol'] ?? null,
                'kind'        => $track['kind'] ?? null,
                'origin'      => $track['origin']['id'] ?? null,
                'destination' => $track['destination']['id'] ?? null,
            ], array_flip($columns)),
            $this->client->json(),
        );

        Assert::assertSame(
            $expected->getHash(),
            $actual,
            'Actual: ' . json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        );
    }

    /**
     * Trips along the line's first track, a row each: the columns are the track's stops in order, the cells the
     * departure times ("HH:MM") on the service day.
     */
    #[Given('trips of line :line on :date call at:')]
    public function tripsOfLineCallAt(string $line, string $date, TableNode $trips): void
    {
        $track = $this->data->firstTrackOf($line);

        foreach ($trips->getHash() as $trip) {
            $this->data->run(
                $track,
                array_map(fn (string $time) => $this->time->moment("$date $time"), array_values($trip)),
                $date,
            );
        }

        $this->data->flush();
    }

    #[When('I list the stops of line :line with travel times')]
    public function iListTheStopsOfLineWithTravelTimes(string $line): void
    {
        $this->listStopsWithTravelTimes($line, []);
    }

    #[When('I list the stops of line :line with travel times on :date')]
    public function iListTheStopsOfLineWithTravelTimesOn(string $line, string $date): void
    {
        $this->listStopsWithTravelTimes($line, ['date' => $date]);
    }

    /**
     * Compares the stops' ids and travel times in seconds, an empty cell for none, in the order of the track (the API
     * doesn't order track stops).
     */
    #[Then('I should see travel times:')]
    public function iShouldSeeTravelTimes(TableNode $expected): void
    {
        $response = $this->client->lastResponse();
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        $actual = $this->client->json()
            |> c\sortBy(fn (array $stop) => $stop['order'])
            |> c\map(fn (array $stop) => [
                'stop'        => $stop['stop']['id'],
                'travel time' => isset($stop['travelTime']) ? (string) $stop['travelTime'] : '',
            ])
            |> c\values();

        Assert::assertSame(
            $expected->getHash(),
            $actual,
            'Actual: ' . json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        );
    }

    /**
     * @param array<string, string> $query
     */
    private function listStopsWithTravelTimes(string $line, array $query): void
    {
        $track = $this->ids->strip($this->data->firstTrackOf($line)->getId());

        $this->client->get(
            sprintf('/api/v1/%s/tracks/%s/stops', TestProvider::IDENTIFIER, $track),
            ['include' => 'travel-time', ...$query],
        );
    }
}
