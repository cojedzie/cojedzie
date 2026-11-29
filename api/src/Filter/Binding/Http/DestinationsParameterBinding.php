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

namespace App\Filter\Binding\Http;

use App\Filter\Binding\Http\Exception\InvalidParameterException;
use App\Filter\Requirement\DestinationTracks;
use App\Filter\Requirement\EmbedDestinations;
use App\Utility\RequestUtils;
use Attribute;
use OpenApi\Attributes\Parameter;
use OpenApi\Attributes\Schema;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Embeds the destinations of stops, from `?embed=destinations` or always, taken from the tracks `?destinations=`
 * picks.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PARAMETER)]
final readonly class DestinationsParameterBinding implements ParameterBinding
{
    public const string QUERY_PARAMETER = 'destinations';
    private EmbedParameterBinding $embed;

    /**
     * @param bool $always embed the destinations without `?embed=destinations`, for endpoints that always return them
     */
    public function __construct(
        private bool $always = false,
    ) {
        $this->embed = new EmbedParameterBinding(['destinations']);
    }

    #[\Override]
    public function getRequirementsFromRequest(Request $request): iterable
    {
        $tracks = self::tracks($request);

        if ($this->always || !empty([...$this->embed->getRequirementsFromRequest($request)])) {
            yield new EmbedDestinations($tracks);
        }
    }

    #[\Override]
    public function getDocumentation(Route $route): iterable
    {
        if (!$this->always) {
            yield from $this->embed->getDocumentation($route);
        }

        yield new Parameter(
            name: self::QUERY_PARAMETER,
            description: 'Which tracks through a stop its destinations come from: all (every track riders can take) ' .
                'or main (the main tracks of each line, or its other tracks when the line has no main track ' .
                'through the stop). Defaults to all.',
            in: 'query',
            required: false,
            schema: new Schema(
                type: 'string',
                default: DestinationTracks::All->value,
                enum: array_map(fn (DestinationTracks $tracks) => $tracks->value, DestinationTracks::cases()),
            ),
        );
    }

    private static function tracks(Request $request): DestinationTracks
    {
        $value = RequestUtils::getString($request, self::QUERY_PARAMETER);

        if ($value === null) {
            return DestinationTracks::All;
        }

        return DestinationTracks::tryFrom($value) ?? throw InvalidParameterException::invalid(
            self::QUERY_PARAMETER,
            sprintf(
                'expected one of %s',
                implode(', ', array_map(fn (DestinationTracks $tracks) => $tracks->value, DestinationTracks::cases()))
            ),
        );
    }
}
