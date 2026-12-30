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

namespace App\DataImport;

use App\Dto\TrackKind;
use App\Entity\TrackEntity;
use App\Repository\TrackEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Ds\Seq;
use Ds\Set;
use Kadet\Functional\Collections as c;

/**
 * Derives the main tracks of the lines whose provider names none (ADR 0031): the most-run track, and the most-run one
 * going back, from its destination to its origin. Without such a track, the most-run one ending somewhere else; with
 * a single destination, one main track. Tracks are compared by the names of their end stops, ordered by their trips
 * valid now or later, then by their stops, then by id, so the same data gives the same choice.
 *
 * A line with a main track from the provider is left as it is, non-passenger tracks are never chosen. A derived main
 * track is marked in its metadata, so the next run tells it from the provider's and derives it anew.
 */
final readonly class MainTrackDerivation
{
    public const string DERIVED_METADATA_KEY = 'kind_derived';

    public function __construct(
        private TrackEntityRepository $tracks,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Replaces the main tracks derived before with those of the tracks valid now or later. Opens no transaction, the
     * caller decides its boundary.
     *
     * @return int number of lines given main tracks
     */
    public function derive(string $providerId, \DateTimeInterface $now): int
    {
        $derivedBefore = $this->tracks->findWithMetadata($providerId)
            |> c\filter(fn (TrackEntity $track) => $track->getMetadata()->get(self::DERIVED_METADATA_KEY) === true)
            |> c\toSet();

        $chosen = $this->tracks->findRunningWithCounts($providerId, $now)
            |> c\sort(self::mostRunFirst(...))
            |> c\map(fn (array $row) => $row['track'])
            |> c\groupBy(fn (TrackEntity $track) => $track->getLine()->getId())
            |> c\map(fn (Seq $tracks) => self::mainTracksOf($tracks, $derivedBefore))
            |> c\filter(fn (array $main) => $main !== []);
        $main = $chosen |> c\flatMap(fn (array $tracks) => $tracks) |> c\toSet();

        // the tracks derived before go back to side, unless chosen again
        foreach ($main->union($derivedBefore) as $track) {
            self::mark($track, $main->contains($track));
        }
        $this->entityManager->flush();

        return $chosen |> c\count();
    }

    /**
     * @param array{track: TrackEntity, trips: int, stops: int} $a
     * @param array{track: TrackEntity, trips: int, stops: int} $b
     */
    private static function mostRunFirst(array $a, array $b): int
    {
        return [$b['trips'], $b['stops'], $a['track']->getId()] <=> [$a['trips'], $a['stops'], $b['track']->getId()];
    }

    /**
     * The main tracks to derive for one line, none when the provider names one.
     *
     * @param Seq<TrackEntity> $tracks        the line's, from the most-run
     * @param Set<TrackEntity> $derivedBefore tracks whose kind main was derived, not named by the provider
     *
     * @return list<TrackEntity>
     */
    private static function mainTracksOf(Seq $tracks, Set $derivedBefore): array
    {
        $isProviderMain = fn (TrackEntity $track) => $track->getKind() === TrackKind::Main
            && !$derivedBefore->contains($track);

        $first = $tracks |> c\first();
        if ($first === null || $tracks |> c\any($isProviderMain)) {
            return [];
        }

        $reverse = $tracks |> c\first(fn (TrackEntity $track) => $track !== $first
            && self::originOf($track) === self::destinationOf($first)
            && self::destinationOf($track) === self::originOf($first));
        $endsElsewhere = fn (TrackEntity $track) => self::destinationOf($track) !== self::destinationOf($first);
        $other         = $reverse ?? ($tracks |> c\first($endsElsewhere));

        return $other === null ? [$first] : [$first, $other];
    }

    private static function originOf(TrackEntity $track): ?string
    {
        return $track->getOrigin()?->getStop()->getName();
    }

    private static function destinationOf(TrackEntity $track): string
    {
        return $track->getFinal()->getStop()->getName();
    }

    private static function mark(TrackEntity $track, bool $main): void
    {
        $metadata = $track->getMetadata()->without(self::DERIVED_METADATA_KEY);

        $track->setKind($main ? TrackKind::Main : TrackKind::Side);
        $track->setMetadata($main ? $metadata->with(self::DERIVED_METADATA_KEY, true) : $metadata);
    }
}
