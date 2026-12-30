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

namespace App\Tests\Behat\Support;

use App\DataImport\TableSlugs;
use App\Dto\TrackKind;
use App\Entity\ImportEntity;
use App\Entity\LineEntity;
use App\Entity\OperatorEntity;
use App\Entity\ProviderEntity;
use App\Entity\StopEntity;
use App\Entity\TrackEntity;
use App\Entity\TrackStopEntity;
use App\Entity\TripEntity;
use App\Entity\TripStopEntity;
use App\Service\IdUtils;
use App\Service\Slugger;
use App\Tests\Behat\Support\Provider\TestProvider;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Builds the database data of the fake "test" provider from scenario tables.
 */
final class TestData
{
    // the frozen time zone, in which service days are local dates
    private const string TIMEZONE     = 'Europe/Warsaw';
    private ?ImportEntity $import     = null;
    private ?ProviderEntity $provider = null;
    private ?OperatorEntity $operator = null;

    /**
     * @var array<string, LineEntity>
     */
    private array $lines = [];

    /**
     * @var array<string, StopEntity>
     */
    private array $stops = [];
    private int $tracks  = 0;
    private int $trips   = 0;

    /**
     * @var array<string, TrackEntity> the first track of each line, by the line's symbol
     */
    private array $firstTracks = [];

    /**
     * @var array<string, TrackEntity> tracks of departures, by line, stop, destination and kind
     */
    private array $routes = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IdUtils $ids,
        private readonly Slugger $slugger,
        private readonly TableSlugs $slugs,
    ) {
    }

    public function stop(string $id, string $name, ?string $variant = null): StopEntity
    {
        $stop = new StopEntity();
        $stop->fill([
            'id'      => $this->ids->generate(TestProvider::IDENTIFIER, $id),
            'name'    => $name,
            'slug'    => $this->slugger->slug($name, $variant),
            'variant' => $variant,
            'group'   => $name,
        ]);

        return $this->stops[$id] = $this->persist($stop);
    }

    /**
     * Renames a stop as an import does: its name and variant change, then the provider's stops get their slugs again.
     */
    public function renameStop(string $id, string $name, ?string $variant = null): void
    {
        $this->em->flush();
        $this->em->getConnection()->update(
            'stop',
            ['name' => $name, 'variant' => $variant, 'group_name' => $name],
            ['id' => $this->ids->generate(TestProvider::IDENTIFIER, $id)],
        );
        $this->slugs->update('stop', TestProvider::IDENTIFIER, 'name', 'variant');
    }

    /**
     * Gives a line another symbol as an import does, keeping its id (the symbol it was created with), then the
     * provider's lines get their slugs again.
     */
    public function renameLine(string $symbol, string $renamed): void
    {
        $this->em->flush();
        $this->em->getConnection()->update(
            'line',
            ['symbol' => $renamed],
            ['id' => $this->ids->generate(TestProvider::IDENTIFIER, $symbol)],
        );
        $this->slugs->update('line', TestProvider::IDENTIFIER, 'symbol');
    }

    public function line(string $symbol, string $type = 'bus', bool $night = false): LineEntity
    {
        if (isset($this->lines[$symbol])) {
            return $this->lines[$symbol];
        }

        $line = new LineEntity();
        $line->fill([
            'id'       => $this->ids->generate(TestProvider::IDENTIFIER, $symbol),
            'symbol'   => $symbol,
            'slug'     => $this->slugger->slug($symbol),
            'type'     => $type,
            'night'    => $night,
            'operator' => $this->operator(),
        ]);

        return $this->lines[$symbol] = $this->persist($line);
    }

    /**
     * @param string[] $stopIds stops in the order the line visits them
     * @param ?Carbon  $validFrom start of the track's validity, null for always
     * @param ?Carbon  $validTo   end of the track's validity, null for until changed
     */
    public function track(
        string $lineSymbol,
        array $stopIds,
        ?Carbon $validFrom = null,
        ?Carbon $validTo = null,
        TrackKind $kind = TrackKind::Side,
    ): TrackEntity {
        $track = new TrackEntity();
        $track->fill([
            'id'   => $this->ids->generate(TestProvider::IDENTIFIER, sprintf('%s-%d', $lineSymbol, ++$this->tracks)),
            'line' => $this->line($lineSymbol),
            'kind' => $kind,
        ]);
        $track->setValidFrom($validFrom);
        $track->setValidTo($validTo);
        $this->persist($track);

        $stopsInTrack = [];
        foreach (array_values($stopIds) as $order => $stopId) {
            $stopInTrack = new TrackStopEntity();
            $stopInTrack->fill([
                'stop'  => $this->stops[$stopId] ?? throw new \InvalidArgumentException("Unknown stop '$stopId'."),
                'track' => $track,
                'order' => $order + 1,
            ]);
            $stopInTrack->setImport($this->import());
            $stopInTrack->setValidFrom($validFrom);
            $stopInTrack->setValidTo($validTo);

            $this->em->persist($stopInTrack);
            $stopsInTrack[] = $stopInTrack;
        }

        $track->setStopsInTrack($stopsInTrack);

        $this->firstTracks[$lineSymbol] ??= $track;

        return $track;
    }

    public function firstTrackOf(string $lineSymbol): TrackEntity
    {
        return $this->firstTracks[$lineSymbol]
            ?? throw new \InvalidArgumentException("Line '$lineSymbol' has no track.");
    }

    /**
     * A timetable entry: a trip of the line leaving the stop at the given time towards a destination stop named
     * like the departure's display.
     *
     * @param ?string $serviceDay Y-m-d, by default the local date of the departure
     */
    public function trip(
        string $lineSymbol,
        string $stopId,
        Carbon $departure,
        string $display,
        ?string $serviceDay = null,
        TrackKind $kind = TrackKind::Side,
    ): TripEntity {
        $destination = 'destination-' . new AsciiSlugger()->slug($display)->lower();
        if (!isset($this->stops[$destination])) {
            $this->stop($destination, $display);
        }

        $route = sprintf('%s|%s|%s|%s', $lineSymbol, $stopId, $destination, $kind->value);
        $track = $this->routes[$route] ??= $this->track($lineSymbol, [$stopId, $destination], kind: $kind);

        return $this->run(
            $track,
            [$departure, $departure->clone()->addMinutes(5)],
            $serviceDay ?? $departure->clone()->tz(self::TIMEZONE)->format('Y-m-d'),
        );
    }

    /**
     * A trip along the track, calling at each of its stops at the given time.
     *
     * @param Carbon[] $departures one for each of the track's stops, in order
     * @param string   $serviceDay Y-m-d
     */
    public function run(TrackEntity $track, array $departures, string $serviceDay): TripEntity
    {
        $trip = new TripEntity();
        $trip->fill([
            'id'          => $this->ids->generate(TestProvider::IDENTIFIER, sprintf('trip-%d', ++$this->trips)),
            'track'       => $track,
            'operator'    => $this->operator(),
            'serviceDate' => new \DateTimeImmutable($serviceDay),
        ]);
        $this->persist($trip);

        $stopsInTrack = [...$track->getStopsInTrack()];
        if (count($stopsInTrack) !== count($departures)) {
            throw new \InvalidArgumentException('A trip calls at each stop of its track once.');
        }

        $stops = [];
        foreach (array_values($departures) as $order => $time) {
            $stop = new TripStopEntity();
            $stop->fill([
                'stop'      => $stopsInTrack[$order]->getStop(),
                'trip'      => $trip,
                'order'     => $order + 1,
                'arrival'   => $time->clone()->tz('UTC'),
                'departure' => $time->clone()->tz('UTC'),
            ]);
            $stop->setImport($this->import());

            $this->em->persist($stop);
            $stops[] = $stop;
        }
        $trip->setStops($stops);

        return $trip;
    }

    public function flush(): void
    {
        $this->em->flush();
    }

    private function persist(object $entity): object
    {
        $entity->setProvider($this->provider());
        $entity->setImport($this->import());

        $this->em->persist($entity);

        return $entity;
    }

    private function import(): ImportEntity
    {
        if ($this->import === null) {
            $this->import = new ImportEntity();
            $this->import->setStartedAt(Carbon::now());
            $this->em->persist($this->import);
        }

        return $this->import;
    }

    private function provider(): ProviderEntity
    {
        if ($this->provider === null) {
            $this->provider = $this->em->find(ProviderEntity::class, TestProvider::IDENTIFIER) ?? new ProviderEntity();
            $this->provider->fill([
                'id'     => TestProvider::IDENTIFIER,
                'name'   => TestProvider::NAME,
                'class'  => TestProvider::class,
                'import' => $this->import(),
            ]);
            $this->em->persist($this->provider);
        }

        return $this->provider;
    }

    private function operator(): OperatorEntity
    {
        if ($this->operator === null) {
            $this->operator = new OperatorEntity();
            $this->operator->fill([
                'id'   => $this->ids->generate(TestProvider::IDENTIFIER, 'operator'),
                'name' => 'Test Operator',
            ]);
            $this->persist($this->operator);
        }

        return $this->operator;
    }
}
