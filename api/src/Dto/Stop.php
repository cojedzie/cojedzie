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

use Ds\Seq;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * @phpstan-consistent-constructor
 */
#[ContentType('vnd.cojedzie.stop')]
class Stop implements ReferableDto, Fillable, Dto
{
    use FillTrait, ReferableTrait;

    /**
     * Stop name
     */
    #[OA\Property(example: 'Jasień PKM')]
    private string $name;

    /**
     * What URLs name the stop by, unique within its provider: its name and variant ("piotrkowska-02"); the stop
     * details look a stop up by it. Null for a stop not imported since slugs exist, and missing from older nodes.
     */
    #[OA\Property(example: 'jasien-pkm-01')]
    private ?string $slug = null;

    /**
     * Optional stop description, should not be longer than 255 chars.
     */
    private ?string $description = null;

    /**
     * Optional stop variant - for example number of shed.
     */
    #[OA\Property(example: '01')]
    private ?string $variant = null;

    /**
     * Optional stop location in form of latitude and longitude
     */
    private ?Location $location = null;

    /**
     * True if stop is available only on demand
     */
    #[OA\Property(example: false)]
    private bool $onDemand = false;

    /**
     * Name of group that this stop is part of.
     */
    #[OA\Property(example: 'Jasień PKM')]
    private ?string $group = null;

    /**
     * Collection of possible destination stops.
     *
     * @var Seq<Destination>
     */
    #[Groups(['embed:destinations'])]
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: Destination::class, groups: ['default'])))]
    private Seq $destinations;

    public function __construct()
    {
        $this->destinations = new Seq();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): void
    {
        $this->slug = $slug;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getVariant(): ?string
    {
        return $this->variant;
    }

    public function setVariant(?string $variant): void
    {
        $this->variant = $variant;
    }

    public function isOnDemand(): bool
    {
        return $this->onDemand;
    }

    public function setOnDemand(bool $onDemand): void
    {
        $this->onDemand = $onDemand;
    }

    public function getLocation()
    {
        return $this->location;
    }

    public function setLocation(?Location $location): void
    {
        $this->location = $location;
    }

    public function getGroup(): ?string
    {
        return $this->group;
    }

    public function setGroup(?string $group): void
    {
        $this->group = $group;
    }

    public function getDestinations(): Seq
    {
        return $this->destinations;
    }

    public function setDestinations(iterable $destinations): void
    {
        $this->destinations = new Seq($destinations);
    }
}
