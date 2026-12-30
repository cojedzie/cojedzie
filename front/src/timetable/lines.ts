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

import type { ApiClient } from "@/api/client";
import type { Endpoints } from "@/api/endpoints";
import type { Line, LineType } from "@/model";

type Client = ApiClient<Endpoints, "provider">;

/** The API's largest page of lines, more than a network has (Trójmiasto has under 200). */
const LINES_LIMIT = 1000;

/** Every line of the provider, in one request. */
export async function fetchLines(client: Client): Promise<Line[]> {
    const { data } = await client.get("v1_line_list", { query: { limit: LINES_LIMIT }, version: "^1.0" });

    return data as Line[];
}

/** The lines of a vehicle type, as the line board lists them */
export type LineGroup = { type: LineType; lines: Line[] };

/** The order of the types on the line board: trams, trolleybuses and buses, then the rest. */
const TYPE_ORDER: LineType[] = ["tram", "trolleybus", "bus", "train", "other", "unknown"];

/**
 * The lines grouped by vehicle type, night and fast lines with their type; a type without lines has no group. In a
 * group numbers come first in numeric order ("2", "10", "100"), then symbols starting with a letter ("N1", "N10", "T").
 */
export function groupLinesByType(lines: Line[]): LineGroup[] {
    return TYPE_ORDER.map(type => ({
        type,
        lines: lines.filter(line => line.type === type).sort(compareLineSymbols),
    })).filter(group => group.lines.length > 0);
}

function compareLineSymbols(a: Line, b: Line): number {
    const lettered = (line: Line) => (/^\d/.test(line.symbol) ? 0 : 1);

    return lettered(a) - lettered(b) || a.symbol.localeCompare(b.symbol, undefined, { numeric: true });
}
