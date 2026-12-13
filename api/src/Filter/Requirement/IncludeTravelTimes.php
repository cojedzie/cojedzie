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

use App\Exception\InvalidArgumentException;

/**
 * Includes the travel time of track stops: the median planned time from their track's first stop over the trips of a
 * service day, in the provider's time zone.
 */
final class IncludeTravelTimes extends IncludeField
{
    public const string FIELD = 'travel-time';

    /**
     * @param ?string $date Y-m-d, null for today
     */
    public function __construct(
        public readonly ?string $date = null,
    ) {
        if ($date !== null && !TimetableDay::isDate($date)) {
            throw new InvalidArgumentException(sprintf('Expected a date as YYYY-MM-DD, got "%s".', $date));
        }

        parent::__construct(self::FIELD);
    }
}
