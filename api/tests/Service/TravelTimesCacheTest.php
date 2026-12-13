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

namespace App\Tests\Service;

use App\DataImport\ImportStatus;
use App\Entity\ImportEntity;
use App\Entity\TrackEntity;
use App\Event\ImportFinishedEvent;
use App\Service\TravelTimes;
use App\Tests\Behat\Support\Provider\TestProvider;
use App\Tests\Behat\Support\TestData;
use Carbon\Carbon;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Travel times are computed once per provider, track and day, until an import ends.
 */
final class TravelTimesCacheTest extends KernelTestCase
{
    private const string DATE = '2026-11-16';
    private EntityManagerInterface $em;
    private TestData $data;
    private TrackEntity $track;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();

        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();

        $this->data = self::getContainer()->get(TestData::class);
        $this->data->stop('a', 'A');
        $this->data->stop('b', 'B');
        $this->track = $this->data->track('6', ['a', 'b']);
        $this->data->flush();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->em->rollback();

        parent::tearDown();
    }

    public function testASecondRequestIsServedFromTheCacheUntilAnImportEnds(): void
    {
        $this->trip('06:00', '06:05');
        $this->assertSame([1 => 0, 2 => 300], $this->travelTimes());

        // a slower trip changes the median, but not the cached one
        $this->trip('07:00', '07:15');
        $this->assertSame([1 => 0, 2 => 300], $this->travelTimes());

        $this->importEnds();
        $this->assertSame([1 => 0, 2 => 600], $this->travelTimes());
    }

    public function testADayWithoutTripsIsCachedToo(): void
    {
        $this->assertSame([1 => null, 2 => null], $this->travelTimes());

        $this->trip('06:00', '06:05');
        $this->assertSame([1 => null, 2 => null], $this->travelTimes());

        $this->importEnds();
        $this->assertSame([1 => 0, 2 => 300], $this->travelTimes());
    }

    private function trip(string ...$times): void
    {
        $this->data->run(
            $this->track,
            array_map(fn (string $time) => Carbon::parse(self::DATE . ' ' . $time, 'Europe/Warsaw'), $times),
            self::DATE,
        );
        $this->data->flush();
    }

    /**
     * @return array<int, ?int> by the order of the track stops
     */
    private function travelTimes(): array
    {
        return self::getContainer()->get(TravelTimes::class)
            ->ofTrack(TestProvider::IDENTIFIER, $this->track->getId(), self::DATE)
            ->toArray();
    }

    private function importEnds(): void
    {
        $import = new ImportEntity();
        $import->setStartedAt(Carbon::now());
        $import->setStatus(ImportStatus::Succeeded);
        $this->em->persist($import);
        $this->em->flush();

        self::getContainer()->get(EventDispatcherInterface::class)->dispatch(new ImportFinishedEvent($import));
    }
}
