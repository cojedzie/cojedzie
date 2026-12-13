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
use App\Filter\Requirement\IncludeTravelTimes;
use App\Utility\RequestUtils;
use Attribute;
use OpenApi\Attributes\Parameter;
use OpenApi\Attributes\Schema;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Includes the travel times of track stops, from `?include=travel-time`, for the service day `?date=` (today by
 * default).
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PARAMETER)]
final readonly class TravelTimesParameterBinding implements ParameterBinding
{
    public const string QUERY_PARAMETER = 'date';
    private IncludeParameterBinding $include;

    public function __construct()
    {
        $this->include = new IncludeParameterBinding([IncludeTravelTimes::FIELD]);
    }

    #[\Override]
    public function getRequirementsFromRequest(Request $request): iterable
    {
        if (empty([...$this->include->getRequirementsFromRequest($request)])) {
            return;
        }

        try {
            yield new IncludeTravelTimes(RequestUtils::getString($request, self::QUERY_PARAMETER));
        } catch (\InvalidArgumentException) {
            throw InvalidParameterException::invalid(self::QUERY_PARAMETER, 'expected a date as YYYY-MM-DD');
        }
    }

    #[\Override]
    public function getDocumentation(Route $route): iterable
    {
        yield from $this->include->getDocumentation($route);

        yield new Parameter(
            name: self::QUERY_PARAMETER,
            description: 'Service day of the travel times (include=travel-time), in the provider\'s time zone. ' .
                'Defaults to today.',
            in: 'query',
            required: false,
            schema: new Schema(type: 'string', format: 'date'),
        );
    }
}
