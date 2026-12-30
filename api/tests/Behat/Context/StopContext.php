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

use App\Tests\Behat\Support\ApiClient;
use App\Tests\Behat\Support\FrozenTime;
use App\Tests\Behat\Support\Provider\TestProvider;
use App\Tests\Behat\Support\TestData;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;

final readonly class StopContext implements Context
{
    public function __construct(
        private TestData $data,
        private ApiClient $client,
        private FrozenTime $time,
    ) {
    }

    #[Given('there are stops:')]
    public function thereAreStops(TableNode $stops): void
    {
        foreach ($stops->getHash() as $stop) {
            $this->data->stop($stop['id'], $stop['name'], ($stop['variant'] ?? '') ?: null);
        }

        $this->data->flush();
    }

    #[Given('the next import renames stops:')]
    public function theNextImportRenamesStops(TableNode $stops): void
    {
        foreach ($stops->getHash() as $stop) {
            $this->data->renameStop($stop['id'], $stop['name'], ($stop['variant'] ?? '') ?: null);
        }
    }

    #[Given('line :symbol runs through :stops')]
    public function lineRunsThrough(string $symbol, string $stops): void
    {
        $this->data->track($symbol, self::split($stops));
        $this->data->flush();
    }

    #[Given('line :symbol ran through :stops until :time')]
    public function lineRanThroughUntil(string $symbol, string $stops, string $time): void
    {
        $this->data->track($symbol, self::split($stops), validTo: $this->time->at($time));
        $this->data->flush();
    }

    #[Given('line :symbol will run through :stops from :time')]
    public function lineWillRunThroughFrom(string $symbol, string $stops, string $time): void
    {
        $this->data->track($symbol, self::split($stops), validFrom: $this->time->at($time));
        $this->data->flush();
    }

    #[When('I list tracks through stop :id')]
    public function iListTracksThroughStop(string $id): void
    {
        $this->client->get(sprintf('/api/v1/%s/tracks', TestProvider::IDENTIFIER), ['stop' => $id]);
    }

    #[When('I search for stops named :name')]
    public function iSearchForStopsNamed(string $name): void
    {
        $this->search(['name' => $name]);
    }

    #[When('I search for stops named :name with destinations')]
    public function iSearchForStopsNamedWithDestinations(string $name): void
    {
        $this->search(['name' => $name, 'embed' => 'destinations']);
    }

    #[When('I search for stops named :name with main destinations')]
    public function iSearchForStopsNamedWithMainDestinations(string $name): void
    {
        $this->search(['name' => $name, 'embed' => 'destinations', 'destinations' => 'main']);
    }

    #[When('I list stops named :name with destinations')]
    public function iListStopsNamedWithDestinations(string $name): void
    {
        $this->client->get(sprintf('/api/v1/%s/stops', TestProvider::IDENTIFIER), [
            'name'  => $name,
            'embed' => 'destinations',
        ]);
    }

    #[When('I look up stop :id')]
    public function iLookUpStop(string $id): void
    {
        $this->client->get(sprintf('/api/v1/%s/stops/%s', TestProvider::IDENTIFIER, $id));
    }

    #[When('I look up stop :id with main destinations')]
    public function iLookUpStopWithMainDestinations(string $id): void
    {
        $this->client->get(sprintf('/api/v1/%s/stops/%s', TestProvider::IDENTIFIER, $id), ['destinations' => 'main']);
    }

    #[When('I search for stops whose name begins with :prefix')]
    public function iSearchForStopsWhoseNameBeginsWith(string $prefix): void
    {
        $this->search(['name:begins' => $prefix]);
    }

    #[Then('I should see stop groups:')]
    public function iShouldSeeStopGroups(TableNode $expected): void
    {
        $actual = array_map(
            fn (array $group) => [
                'name'  => $group['name'],
                'stops' => implode(', ', array_column($group['stops'], 'id')),
            ],
            $this->groups(),
        );

        Assert::assertSame($expected->getHash(), $actual, self::describe($actual));
    }

    #[Then('I should see no stop groups')]
    public function iShouldSeeNoStopGroups(): void
    {
        Assert::assertSame([], $this->groups());
    }

    #[Then('stop :id should have destinations:')]
    public function stopShouldHaveDestinations(string $id, TableNode $expected): void
    {
        $actual = array_map(
            fn (array $destination) => [
                'destination' => $destination['stop']['id'],
                'lines'       => implode(', ', array_column($destination['lines'], 'symbol')),
            ],
            $this->stop($id)['destinations'] ?? [],
        );

        Assert::assertSame($expected->getHash(), $actual, self::describe($actual));
    }

    #[Then('I should see tracks of lines :symbols')]
    public function iShouldSeeTracksOfLines(string $symbols): void
    {
        $actual = array_map(fn (array $track) => $track['line']['symbol'] ?? null, $this->groups());

        Assert::assertSame(self::split($symbols), $actual, self::describe($this->groups()));
    }

    #[Then('I should see stop :id with the slug :slug')]
    public function iShouldSeeStopWithTheSlug(string $id, string $slug): void
    {
        Assert::assertSame($slug, $this->stop($id)['slug'] ?? null, self::describe($this->groups()));
    }

    #[Then('stop :id should have no destinations')]
    public function stopShouldHaveNoDestinations(string $id): void
    {
        Assert::assertSame([], $this->stop($id)['destinations'] ?? []);
    }

    private static function describe(array $actual): string
    {
        return 'Actual: ' . json_encode($actual, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }

    /**
     * @return string[]
     */
    private static function split(string $list): array
    {
        return array_map(trim(...), explode(',', $list));
    }

    private function search(array $query): void
    {
        $this->client->get(sprintf('/api/v1/%s/stop-groups', TestProvider::IDENTIFIER), $query);
    }

    private function groups(): array
    {
        $response = $this->client->lastResponse();
        Assert::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return $this->client->json();
    }

    /**
     * Finds the stop in the last response: stop groups, a list of stops or a single stop.
     */
    private function stop(string $id): array
    {
        $response = $this->groups();
        $stops    = match (true) {
            array_key_exists('id', $response)             => [$response],
            array_key_exists('stops', $response[0] ?? []) => array_merge(...array_column($response, 'stops')),
            default                                       => $response,
        };

        foreach ($stops as $stop) {
            if ($stop['id'] === $id) {
                return $stop;
            }
        }

        Assert::fail("Stop '$id' is not in the response.");
    }
}
