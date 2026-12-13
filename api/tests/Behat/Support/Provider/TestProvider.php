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

namespace App\Tests\Behat\Support\Provider;

use App\DepartureHistory\DepartureHistory;
use App\Dto\Location;
use App\Entity\ProviderEntity;
use App\Filter\Requirement\Requirement;
use App\Provider\Database\GenericLineRepository;
use App\Provider\Database\GenericStopRepository;
use App\Provider\Database\GenericTimetableRepository;
use App\Provider\Database\GenericTrackRepository;
use App\Provider\Database\GenericTripRepository;
use App\Provider\Database\ObservedTimetableRepository;
use App\Provider\Database\RealtimeTimetableDepartureRepository;
use App\Provider\DepartureRepository;
use App\Provider\LineRepository;
use App\Provider\MessageRepository;
use App\Provider\Provider;
use App\Provider\StopRepository;
use App\Provider\TimetableRepository;
use App\Provider\TrackRepository;
use App\Provider\TripRepository;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Ds\Seq;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Provider used only by behavioural tests; its data is defined by scenarios.
 */
final readonly class TestProvider implements Provider
{
    public const string IDENTIFIER = 'test';
    public const string NAME       = 'Test City';

    /**
     * Time zone in which the scenarios' timetable days are dates.
     */
    public const string TIMEZONE = 'Europe/Warsaw';

    public function __construct(
        private EntityManagerInterface $em,
        private GenericLineRepository $lines,
        private GenericStopRepository $stops,
        private GenericTrackRepository $tracks,
        private GenericTripRepository $trips,
        private GenericTimetableRepository $timetable,
        private InMemoryDepartureRepository $live,
        private ClockInterface $clock,
        private DepartureHistory $history,
        private LoggerInterface $logger,
        #[Autowire(env: 'COJEDZIE_TIMETABLE_ESTIMATE_MAX_AGE')]
        private string $estimateMaxAge,
    ) {
    }

    #[\Override]
    public function getDepartureRepository(): DepartureRepository
    {
        // the timetable from the database joined with live departures, the same way real providers do it
        return new RealtimeTimetableDepartureRepository(
            $this->timetable->withProvider($this->entity()),
            $this->live,
            $this->clock,
        );
    }

    #[\Override]
    public function getLineRepository(): LineRepository
    {
        return $this->lines->withProvider($this->entity());
    }

    #[\Override]
    public function getStopRepository(): StopRepository
    {
        return $this->stops->withProvider($this->entity());
    }

    #[\Override]
    public function getMessageRepository(): MessageRepository
    {
        return new class() implements MessageRepository {
            #[\Override]
            public function first(Requirement ...$requirements)
            {
                return null;
            }

            #[\Override]
            public function all(Requirement ...$requirements): Seq
            {
                return new Seq();
            }
        };
    }

    #[\Override]
    public function getTrackRepository(): TrackRepository
    {
        return $this->tracks->withProvider($this->entity())->withTimezone($this->getTimezone());
    }

    #[\Override]
    public function getTripRepository(): TripRepository
    {
        return $this->trips->withProvider($this->entity());
    }

    #[\Override]
    public function getTimetableRepository(): TimetableRepository
    {
        return new ObservedTimetableRepository(
            $this->timetable->withProvider($this->entity())->withTimezone($this->getTimezone()),
            $this->history,
            $this->clock,
            $this->logger,
            self::IDENTIFIER,
            $this->estimateMaxAge,
        );
    }

    #[\Override]
    public function getName(): string
    {
        return self::NAME;
    }

    #[\Override]
    public function getShortName(): string
    {
        return 'Test';
    }

    #[\Override]
    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    #[\Override]
    public function getAttribution(): ?string
    {
        return null;
    }

    #[\Override]
    public function getLocation(): Location
    {
        return new Location(18.6466, 54.3520);
    }

    #[\Override]
    public function getLastUpdate(): ?Carbon
    {
        return null;
    }

    #[\Override]
    public function getTimezone(): \DateTimeZone
    {
        return new \DateTimeZone(self::TIMEZONE);
    }

    private function entity(): ProviderEntity
    {
        // looked up on every call, the database is rolled back after each scenario
        return $this->em->getReference(ProviderEntity::class, self::IDENTIFIER);
    }
}
