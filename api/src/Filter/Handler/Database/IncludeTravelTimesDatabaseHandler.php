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

namespace App\Filter\Handler\Database;

use App\Dto\TrackStop;
use App\Entity\ProviderEntity;
use App\Event\PostProcessEvent;
use App\Filter\Handler\PostProcessingHandler;
use App\Filter\Requirement\IncludeTravelTimes;
use App\Service\IdUtils;
use App\Service\TravelTimes;
use Ds\Map;
use Kadet\Functional\Collections as c;
use Psr\Clock\ClockInterface;

/**
 * Fills the travel time of track stops from their track's travel times on the day asked for, today in the time zone
 * given in the `timezone` meta key by default.
 */
final readonly class IncludeTravelTimesDatabaseHandler implements PostProcessingHandler
{
    public function __construct(
        private TravelTimes $travelTimes,
        private IdUtils $id,
        private ClockInterface $clock,
    ) {
    }

    #[\Override]
    public function postProcess(PostProcessEvent $event)
    {
        /** @var IncludeTravelTimes $include */
        $include = $event->getRequirement();

        /** @var ProviderEntity $provider */
        $provider = $event->getMeta()['provider'];
        $timezone = $event->getMeta()['timezone']
            ?? throw new \LogicException('Travel times need the provider\'s time zone.');

        $date = $include->date ?? $this->clock->now()->setTimezone($timezone)->format('Y-m-d');

        /** @var Map<string, Map<int, ?int>> $tracks */
        $tracks = $event->getData()
            |> c\map(fn (TrackStop $stop) => $stop->getTrack()->getId())
            |> c\unique()
            |> c\keyBy(fn (string $track) => $track)
            |> c\map(fn (string $track) => $this->travelTimes->ofTrack(
                $provider->getId(),
                $this->id->generate($provider, $track),
                $date,
            ));

        foreach ($event->getData() as $stop) {
            $stop->setTravelTime($tracks->get($stop->getTrack()->getId())->get($stop->getOrder(), null));
        }
    }
}
