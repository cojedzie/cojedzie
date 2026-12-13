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

use App\Filter\Requirement\IncludeField;
use Attribute;
use OpenApi\Attributes\Items;
use OpenApi\Attributes\Parameter;
use OpenApi\Attributes\Schema;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * `?include=a,b` → an `IncludeField` for each allowed field; unknown fields are dropped, like unknown embeds.
 */
#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_PARAMETER)]
final readonly class IncludeParameterBinding implements ParameterBinding
{
    public const string QUERY_PARAMETER = 'include';

    /**
     * @param list<string> $allowed fields that may be included, kebab-case
     */
    public function __construct(
        public array $allowed,
    ) {
    }

    #[\Override]
    public function getRequirementsFromRequest(Request $request): iterable
    {
        if (!$request->query->has(self::QUERY_PARAMETER)) {
            return;
        }

        foreach (explode(',', (string) $request->query->get(self::QUERY_PARAMETER)) as $field) {
            if (in_array($field, $this->allowed, true)) {
                yield new IncludeField($field);
            }
        }
    }

    #[\Override]
    public function getDocumentation(Route $route): iterable
    {
        yield new Parameter(
            name: self::QUERY_PARAMETER,
            description: 'Fields computed on request to add to the result.',
            in: 'query',
            explode: false,
            schema: new Schema(type: 'array', items: new Items(type: 'string', enum: $this->allowed)),
        );
    }
}
