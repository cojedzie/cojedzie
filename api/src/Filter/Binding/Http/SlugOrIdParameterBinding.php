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

use App\Filter\Requirement\SlugOrIdConstraint;
use OpenApi\Attributes\Parameter;
use OpenApi\Attributes\Schema;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * A route placeholder naming a record by its slug or its id → `SlugOrIdConstraint`.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_PARAMETER | \Attribute::IS_REPEATABLE)]
final readonly class SlugOrIdParameterBinding implements ParameterBinding
{
    public function __construct(
        public string $parameter,
        public string $description = 'Slug, or else the identifier as provided by the data provider.',
    ) {
    }

    #[\Override]
    public function getRequirementsFromRequest(Request $request): iterable
    {
        $value = $request->attributes->get($this->parameter);

        if (is_string($value) && $value !== '') {
            yield new SlugOrIdConstraint($value);
        }
    }

    #[\Override]
    public function getDocumentation(Route $route): iterable
    {
        yield new Parameter(
            name: $this->parameter,
            description: $this->description,
            in: 'path',
            required: true,
            schema: new Schema(type: 'string'),
        );
    }
}
