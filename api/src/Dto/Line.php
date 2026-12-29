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
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;

/**
 * @phpstan-consistent-constructor
 */
#[ContentType('vnd.cojedzie.line')]
class Line implements Fillable, ReferableDto, Dto
{
    final public const string TYPE_TRAM       = 'tram';
    final public const string TYPE_BUS        = 'bus';
    final public const string TYPE_TRAIN      = 'train';
    final public const string TYPE_METRO      = 'metro';
    final public const string TYPE_TROLLEYBUS = 'trolleybus';
    final public const string TYPE_UNKNOWN    = 'unknown';

    use FillTrait, ReferableTrait;

    /**
     * Line symbol, for example '10', or 'A'
     */
    #[OA\Property(example: '10')]
    private string $symbol;

    /**
     * What URLs name the line by, unique within its provider: its symbol ("n1"); the line details look a line up by
     * it. Null for a line not imported since slugs exist, and missing from older nodes.
     */
    #[OA\Property(example: 'n1')]
    private ?string $slug = null;

    /**
     * Line type tram, bus or whatever.
     */
    #[OA\Property(
        type: 'string',
        enum: [
            Line::TYPE_BUS,
            Line::TYPE_UNKNOWN,
            Line::TYPE_METRO,
            Line::TYPE_TRAIN,
            Line::TYPE_TRAM,
            Line::TYPE_TROLLEYBUS,
        ],
    )]
    private string $type;

    /**
     * Is line considered as fast line?
     */
    private bool $fast = false;

    /**
     * Is line considered as night line?
     */
    private bool $night = false;

    /**
     * Line operator
     */
    #[Context(context: [
        AbstractNormalizer::GROUPS => ['reference'],
    ])]
    #[OA\Property(ref: new Model(type: Operator::class, groups: ['reference']))]
    private Operator $operator;

    /**
     * Tracks for this line
     * @var Seq<Track>
     */
    #[Groups(['full'])]
    #[OA\Property(type: 'array', items: new OA\Items(ref: new Model(type: Track::class)))]
    private Seq $tracks;

    public function __construct()
    {
        $this->tracks = new Seq();
    }

    public function getSymbol(): string
    {
        return $this->symbol;
    }

    public function setSymbol(string $symbol): void
    {
        $this->symbol = $symbol;
    }

    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setSlug(?string $slug): void
    {
        $this->slug = $slug;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): void
    {
        $this->type = $type;
    }

    public function isFast(): bool
    {
        return $this->fast;
    }

    public function setFast(bool $fast): void
    {
        $this->fast = $fast;
    }

    public function isNight(): bool
    {
        return $this->night;
    }

    public function setNight(bool $night): void
    {
        $this->night = $night;
    }

    public function getTracks(): ?Seq
    {
        return $this->tracks;
    }

    public function setTracks(iterable $tracks): void
    {
        $this->tracks = new Seq($tracks);
    }

    public function getOperator(): ?Operator
    {
        return $this->operator;
    }

    public function setOperator(Operator $operator): void
    {
        $this->operator = $operator;
    }
}
