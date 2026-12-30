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

namespace App\Repository;

use App\Dto\TrackKind;
use App\Entity\TrackEntity;
use App\Entity\TripEntity;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Ds\Seq;
use Kadet\Functional\Collections as c;

/**
 * Tracks as the import works on them. Its queries refresh what the identity map holds, as importers write tracks with
 * DBAL statements.
 *
 * @extends ServiceEntityRepository<TrackEntity>
 */
class TrackEntityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrackEntity::class);
    }

    /**
     * The provider's tracks riders can take that are valid at the moment and run between two stops, each with how
     * often it runs: its trips valid then, and its stops.
     *
     * The counts are what tells a line's usual runs from its shortened and occasional ones, so they come with the
     * tracks in one query rather than by loading every trip. Tracks without stops are left out, as they have no
     * destination to show.
     *
     * @return Seq<array{track: TrackEntity, trips: int, stops: int}>
     */
    public function findRunningWithCounts(string $providerId, \DateTimeInterface $at): Seq
    {
        $rows = $this->getEntityManager()
            ->createQuery(sprintf(
                'SELECT track AS entity, origin, originStop, final, finalStop,
                    (SELECT COUNT(trip.id) FROM %s trip
                        WHERE trip.track = track AND (trip.validTo IS NULL OR trip.validTo > :at)) AS trips,
                    SIZE(track.stopsInTrack) AS stops
                FROM %s track
                JOIN track.origin origin JOIN origin.stop originStop
                JOIN track.final final JOIN final.stop finalStop
                WHERE IDENTITY(track.provider) = :provider
                    AND track.kind <> :nonPassenger
                    AND (track.validTo IS NULL OR track.validTo > :at)',
                TripEntity::class,
                TrackEntity::class,
            ))
            ->setParameter('provider', $providerId)
            ->setParameter('nonPassenger', TrackKind::NonPassenger)
            // the datetime type stores in UTC, as the columns are
            ->setParameter('at', $at, Types::DATETIME_MUTABLE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        return new Seq($rows) |> c\map(fn (array $row) => [
            'track' => $row['entity'],
            'trips' => (int) $row['trips'],
            'stops' => (int) $row['stops'],
        ]);
    }

    /**
     * The provider's tracks that have metadata, whatever their validity.
     *
     * @return Seq<TrackEntity>
     */
    public function findWithMetadata(string $providerId): Seq
    {
        return new Seq($this->createQueryBuilder('track')
            ->where('IDENTITY(track.provider) = :provider')
            ->andWhere('track.metadata IS NOT NULL')
            ->setParameter('provider', $providerId)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult());
    }
}
