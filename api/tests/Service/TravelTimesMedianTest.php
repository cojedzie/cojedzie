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

use App\Service\TravelTimes;
use Ds\Seq;
use PHPUnit\Framework\TestCase;

final class TravelTimesMedianTest extends TestCase
{
    public function testTakesTheMedianOfTripsThatTakeDifferentTimes(): void
    {
        $times = TravelTimes::median(new Seq(['a', 'b', 'c']), new Seq([
            self::trip(['a' => '06:00', 'b' => '06:04', 'c' => '06:10']),
            self::trip(['a' => '07:00', 'b' => '07:06', 'c' => '07:14']),
            self::trip(['a' => '08:00', 'b' => '08:05', 'c' => '08:12']),
        ]));

        $this->assertSame([0, 300, 720], $times->toArray());
    }

    public function testAnEvenNumberOfTripsGivesTheMiddleOfTheirTwoMiddleTimes(): void
    {
        $times = TravelTimes::median(new Seq(['a', 'b']), new Seq([
            self::trip(['a' => '06:00', 'b' => '06:04']),
            self::trip(['a' => '07:00', 'b' => '07:05']),
            self::trip(['a' => '08:00', 'b' => '08:08']),
            self::trip(['a' => '09:00', 'b' => '09:20']),
        ]));

        $this->assertSame([0, 390], $times->toArray());
    }

    public function testTellsTheCallsOfALoopApart(): void
    {
        $times = TravelTimes::median(new Seq(['a', 'b', 'a']), new Seq([
            new Seq([
                ['stop' => 'a', 'departure' => new \DateTimeImmutable('2026-11-16 06:00')],
                ['stop' => 'b', 'departure' => new \DateTimeImmutable('2026-11-16 06:10')],
                ['stop' => 'a', 'departure' => new \DateTimeImmutable('2026-11-16 06:25')],
            ]),
        ]));

        $this->assertSame([0, 600, 1500], $times->toArray());
    }

    public function testLeavesStopsNoTripCallsAtAndTripsMissingTheFirstStopOut(): void
    {
        $times = TravelTimes::median(new Seq(['a', 'b', 'c']), new Seq([
            self::trip(['a' => '06:00', 'c' => '06:10']),
            self::trip(['b' => '07:00', 'c' => '07:30']),
        ]));

        $this->assertSame([0, null, 600], $times->toArray());
    }

    public function testADayWithoutTripsHasNoTravelTimes(): void
    {
        $this->assertSame([null, null], TravelTimes::median(new Seq(['a', 'b']), new Seq())->toArray());
    }

    /**
     * @param array<string, string> $calls departure times ("HH:MM") by stop, in order
     *
     * @return Seq<array{stop: string, departure: \DateTimeInterface}>
     */
    private static function trip(array $calls): Seq
    {
        return new Seq(array_map(
            fn (string $stop, string $time) => [
                'stop'      => $stop,
                'departure' => new \DateTimeImmutable('2026-11-16 ' . $time),
            ],
            array_keys($calls),
            $calls,
        ));
    }
}
