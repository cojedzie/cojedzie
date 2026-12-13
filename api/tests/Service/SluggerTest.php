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

namespace App\Tests\Service;

use App\Service\Slugger;
use PHPUnit\Framework\TestCase;

final class SluggerTest extends TestCase
{
    public function testSlugIsAsciiLowercaseWithDashes(): void
    {
        $this->assertSame(
            'gdansk-wrzeszcz-pkm-dworzec-kolejowy-01',
            new Slugger()->slug('Gdańsk Wrzeszcz PKM (Dworzec Kolejowy)', '01'),
        );
    }

    public function testSuffixSkipsASlugAnotherRecordHasOfItsOwn(): void
    {
        // "Oliwa 2" is a stop of its own, so the second "Oliwa" can't be oliwa-2
        $this->assertSame(
            [
                'a::1' => 'oliwa',
                'a::2' => 'oliwa-3',
                'a::3' => 'oliwa-2',
            ],
            new Slugger()->unique([
                'a::2' => 'oliwa',
                'a::1' => 'oliwa',
                'a::3' => 'oliwa-2',
            ]),
        );
    }

    public function testNoRecordGetsAReservedSlug(): void
    {
        $this->assertSame(
            [
                'a::1' => 'lines-2',
                'a::2' => 'lines-3',
                'a::3' => 'oliwa',
            ],
            new Slugger()->unique([
                'a::2' => 'lines',
                'a::1' => 'lines',
                'a::3' => 'oliwa',
            ], reserved: ['lines']),
        );
    }
}
