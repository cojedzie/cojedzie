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

namespace App\Service;

use App\Entity\TrackStopEntity;
use App\Entity\TripStopEntity;
use App\Event\ImportFinishedEvent;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Ds\Map;
use Ds\Seq;
use Kadet\Functional\Collections as c;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Travel times of tracks: how long, in seconds, the planned trips of a service day take from the track's first stop
 * to each of its stops, the median over the trips. They are computed from the imported timetable, so they are cached
 * until an import ends, as the import is the only thing that changes them.
 */
final readonly class TravelTimes
{
    /**
     * How long clients may keep a response with travel times, in seconds. Short, as "today" moves on at midnight.
     */
    public const int MAX_AGE = 3600;

    public function __construct(
        private EntityManagerInterface $em,
        #[Autowire(service: 'cache.travel_times')]
        private TagAwareCacheInterface $cache,
        private ProviderResolver $providers,
    ) {
    }

    /**
     * @param string $provider identifier of the provider
     * @param string $track    the track's entity id, with the provider's prefix
     * @param string $date     the service day, Y-m-d
     *
     * @return Map<int, ?int> seconds from the track's first stop by the order of its track stops, null for a stop no
     *                        trip of the day calls at, all of them null when the day has no trips of the track
     */
    public function ofTrack(string $provider, string $track, string $date): Map
    {
        $key = hash('xxh128', implode("\0", [$provider, $track, $date]));

        return $this->cache->get($key, function (ItemInterface $item) use ($provider, $track, $date) {
            $item->tag(self::tag($provider));

            return $this->compute($track, $date);
        });
    }

    /**
     * An import ends, whether it succeeded or not: it may have written any provider's timetable.
     */
    #[AsEventListener]
    public function onImportFinished(ImportFinishedEvent $event): void
    {
        $this->cache->invalidateTags(
            $this->providers->all() |> c\keys() |> c\map(self::tag(...)) |> c\toArray()
        );
    }

    /**
     * The median travel time to each of a track's stops over its trips. A trip is measured from its departure at the
     * track's first stop, a trip that doesn't call there is left out. A stop the track calls at twice (a loop) is
     * matched by how many times it was called at before.
     *
     * @param Seq<string>                                           $stops ids of the track's stops in order
     * @param Seq<Seq<array{stop: string, departure: \DateTimeInterface}>> $trips each trip's stops in order
     *
     * @return Seq<?int> seconds, in the order of the stops; null for a stop none of the trips calls at
     */
    public static function median(Seq $stops, Seq $trips): Seq
    {
        $calls = self::calls($stops);
        $first = $calls |> c\first();

        // each trip's departures from the track's first stop, by call
        $offsets = $trips
            |> c\map(self::departures(...))
            |> c\filter(fn (Map $departures) => $first !== null && $departures->hasKey($first))
            |> c\map(fn (Map $departures) => $departures
                |> c\map(fn (int $departure) => $departure - $departures->get($first)));

        return $calls |> c\map(fn (string $call) => $offsets
            |> c\filter(fn (Map $offsets) => $offsets->hasKey($call))
            |> c\map(fn (Map $offsets) => $offsets->get($call))
            |> self::middle(...));
    }

    /**
     * @param Seq<array{stop: string, departure: \DateTimeInterface}> $trip
     *
     * @return Map<string, int> departure timestamps by call
     */
    private static function departures(Seq $trip): Map
    {
        $calls = self::calls($trip |> c\map(fn (array $stop) => $stop['stop']));

        return $trip
            |> c\keyBy(fn (array $stop, int $index) => $calls[$index])
            |> c\map(fn (array $stop) => $stop['departure']->getTimestamp());
    }

    /**
     * Names the calls of stops in order, "a#0", "b#0", "a#1", so a stop called at twice is told apart.
     *
     * @param Seq<string> $stops
     *
     * @return Seq<string>
     */
    private static function calls(Seq $stops): Seq
    {
        $seen = [];

        return $stops |> c\map(function (string $stop) use (&$seen) {
            $seen[$stop] = ($seen[$stop] ?? -1) + 1;

            return sprintf('%s#%d', $stop, $seen[$stop]);
        });
    }

    /**
     * @param Seq<int> $values
     */
    private static function middle(Seq $values): ?int
    {
        if ($values->isEmpty()) {
            return null;
        }

        $sorted = $values |> c\sort();
        $count  = count($sorted);
        $half   = intdiv($count, 2);

        // an even count lies between its two middle values, rounded to whole seconds
        return $count % 2 === 1
            ? $sorted[$half]
            : (int) round(($sorted[$half - 1] + $sorted[$half]) / 2);
    }

    /**
     * @return Map<int, ?int>
     */
    private function compute(string $track, string $date): Map
    {
        $stops = $this->em->createQueryBuilder()
            ->select('IDENTITY(track_stop.stop) AS stop', 'track_stop.order AS position')
            ->from(TrackStopEntity::class, 'track_stop')
            ->where('track_stop.track = :track')
            ->orderBy('track_stop.order')
            ->setParameter('track', $track)
            ->getQuery()
            ->getArrayResult()
            |> c\toSeq();

        $trips = $this->em->createQueryBuilder()
            ->select(
                'IDENTITY(trip_stop.trip) AS tripId',
                'IDENTITY(trip_stop.stop) AS stop',
                'trip_stop.departure AS departure',
            )
            ->from(TripStopEntity::class, 'trip_stop')
            ->join('trip_stop.trip', 'trip')
            ->where('trip.track = :track')
            ->andWhere('trip.serviceDate = :date')
            ->orderBy('trip.id')
            ->addOrderBy('trip_stop.order')
            ->setParameter('track', $track)
            ->setParameter('date', new \DateTimeImmutable($date), Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult()
            |> c\groupBy(fn (array $stop) => $stop['tripId'])
            |> c\values();

        $times = self::median($stops |> c\map(fn (array $stop) => $stop['stop']), $trips);

        return $stops
            |> c\map(fn (array $stop, int $index) => ['position' => $stop['position'], 'time' => $times[$index]])
            |> c\keyBy(fn (array $stop) => $stop['position'])
            |> c\map(fn (array $stop) => $stop['time']);
    }

    private static function tag(string $provider): string
    {
        return sprintf('provider.%s', $provider);
    }
}
