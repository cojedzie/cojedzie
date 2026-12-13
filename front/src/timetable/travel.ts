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
import type { Temporal } from "@/time";

type Client = ApiClient<Endpoints, "provider">;

/** More stops than any track has; the API's largest page. */
const TRACK_STOPS_LIMIT = 100;

/**
 * Fetches a track's travel times (glossary: the median planned time between two of its stops) on a day: seconds from
 * the track's first stop to each of its stops, in the track's order, `null` for a stop no trip of the day calls at.
 * Every one is `null` on a day without trips of the track, and the list is empty from an API that doesn't know them.
 */
export async function fetchTravelTimes(
    client: Client,
    track: string,
    date: Temporal.PlainDate,
): Promise<(number | null)[]> {
    const { data } = await client.get("v1_track_stops_in_track", {
        version: "^1.0",
        params: { track },
        query: { include: "travel-time", date: date.toString(), limit: TRACK_STOPS_LIMIT },
    });

    // the API doesn't order track stops
    return [...data].sort((a, b) => a.order - b.order).map(stop => stop.travelTime ?? null);
}

/** A stop's travel time as the line page shows it */
export type StopTravelTime = {
    /** Whole minutes, never negative */
    minutes: number;
    /** The stop comes before the one the times are measured from: its time is the time to that stop */
    before: boolean;
};

/**
 * The travel times of a track's stops measured from one of them, the open stop (by its index), or the first one: to
 * each later stop from it, and from each earlier stop to it. None for that stop itself, nor for a stop whose time, or
 * the measured-from stop's, is unknown.
 *
 * @param times seconds from the track's first stop, in the track's order, see `fetchTravelTimes`
 */
export function relativeTravelTimes(times: (number | null)[], from = 0): (StopTravelTime | null)[] {
    const origin = times[from] ?? null;

    return times.map((time, index) =>
        index === from || time === null || origin === null
            ? null
            : { minutes: Math.round(Math.abs(time - origin) / 60), before: index < from },
    );
}
