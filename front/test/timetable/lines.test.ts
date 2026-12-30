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

import { describe, expect, it } from "vitest";
import { groupLinesByType } from "@/timetable";
import type { Line, LineType } from "@/model";

const line = (symbol: string, type: LineType, night = false): Line => ({
    id: `l${symbol}`,
    symbol,
    type,
    night,
    fast: false,
    $type: "vnd.cojedzie.line",
});

describe("groupLinesByType", () => {
    it("groups trams, trolleybuses and buses first, night lines with their type, and skips a type without lines", () => {
        const groups = groupLinesByType([
            line("F5", "other"),
            line("N1", "bus", true),
            line("21", "trolleybus"),
            line("100", "bus"),
            line("8", "tram"),
            line("A", "bus"),
            line("N10", "bus", true),
            line("N2", "bus", true),
            line("9", "bus"),
        ]);

        expect(groups.map(({ type, lines }) => [type, lines.map(({ symbol }) => symbol)])).toEqual([
            ["tram", ["8"]],
            ["trolleybus", ["21"]],
            ["bus", ["9", "100", "A", "N1", "N2", "N10"]],
            ["other", ["F5"]],
        ]);
    });
});
