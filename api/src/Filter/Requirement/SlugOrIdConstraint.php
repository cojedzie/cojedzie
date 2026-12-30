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

namespace App\Filter\Requirement;

/**
 * The record a URL names, by its slug, a slug it had before (it was renamed), or else by its provider-local id: a
 * record whose slug it is wins over one it is a former slug of, which wins over one whose id it is, as a slug can look
 * like an id.
 */
final readonly class SlugOrIdConstraint implements Requirement
{
    public function __construct(
        public string $value,
    ) {
    }
}
