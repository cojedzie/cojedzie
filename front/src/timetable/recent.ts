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

import { isLineParam, isStopParam, lineParam, stopParam, type Destination, type StopWithDestinations } from "@/model";
import { stopLinesRoute, timetableLinesFromParams } from "./page";
import type { StopLine } from "./tracks";

/**
 * A timetable as it was opened: its stops and the lines chosen there, each with its main direction from the stop, or
 * none for all of them. The date isn't part of it, an entry opens today. Stops come as a list so that multi-stop
 * timetables (#159) fit without a migration; today there is always one.
 */
export interface RecentTimetable {
    stops: StopWithDestinations[];
    lines: StopLine[];
}

/** What tells two entries apart: the same stops with other lines are another entry, the order of either doesn't matter */
export function recentTimetableKey({ stops, lines }: RecentTimetable): string {
    const ids = (list: { id: string }[]) => list.map(({ id }) => id).sort();

    return JSON.stringify([ids(stops), ids(lines.map(({ line }) => line))]);
}

/**
 * Where the entry's lines go, as `StopDestinations` lists them: a whole stop's main destinations, or the chosen lines
 * grouped by their direction from the stop
 */
export function recentTimetableDestinations({ stops, lines }: RecentTimetable): Destination[] {
    if (lines.length === 0) {
        return stops.flatMap(stop => stop.destinations ?? []);
    }

    const byDirection = new Map<string, StopLine["line"][]>();
    for (const { line, direction } of lines) {
        byDirection.set(direction ?? "", [...(byDirection.get(direction ?? "") ?? []), line]);
    }

    // a destination is only named here, it needs no stop of its own
    return [...byDirection.entries()].map(([name, lines]) => ({
        stop: { id: name, name, $type: "vnd.cojedzie.stop" },
        lines,
    }));
}

/** The entry's timetable, today */
export function recentTimetableRoute(provider: string, { stops, lines }: RecentTimetable) {
    return stopLinesRoute(
        provider,
        stopParam(stops[0]),
        lines.map(({ line }) => lineParam(line)),
    );
}

/** Whether the route's params name the entry's timetable: its stop and exactly its lines */
export function isRecentTimetableOpen({ stops, lines }: RecentTimetable, params: Record<string, unknown>): boolean {
    const named = timetableLinesFromParams(params);

    return (
        isStopParam(stops[0], params.stop) &&
        named.length === lines.length &&
        named.every(param => lines.some(({ line }) => isLineParam(line, param)))
    );
}
