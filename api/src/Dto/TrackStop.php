<?php
/*
 * Copyright (C) 2021 Kacper Donat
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

namespace App\Dto;

use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

#[ContentType('vnd.cojedzie.track.stop')]
class TrackStop implements Fillable, Dto
{
    use FillTrait;

    /**
     * Order in trip
     */
    private int $order;

    /**
     * Stop (as a place) related to that scheduled bus stop
     */
    private Stop $stop;

    /**
     * Track that this stop is part of.
     */
    private ?Track $track = null;

    /**
     * Travel time from the track's first stop, in seconds: the median over the planned trips of the track on the day
     * asked for, null when none of them calls here. Only with include=travel-time.
     */
    #[Groups(['include:travel-time'])]
    #[OA\Property(type: 'integer', nullable: true, example: 420)]
    private ?int $travelTime = null;

    public function getStop(): Stop
    {
        return $this->stop;
    }

    public function setStop($stop): void
    {
        $this->stop = $stop;
    }

    public function getOrder(): int
    {
        return $this->order;
    }

    public function setOrder(int $order): void
    {
        $this->order = $order;
    }

    public function getTrack(): ?Track
    {
        return $this->track;
    }

    public function setTrack(?Track $track): void
    {
        $this->track = $track;
    }

    public function getTravelTime(): ?int
    {
        return $this->travelTime;
    }

    public function setTravelTime(?int $travelTime): void
    {
        $this->travelTime = $travelTime;
    }
}
