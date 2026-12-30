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
import type { UrlParams } from "@/api/utils";
import { Temporal } from "@/time";
import type { Departure, Line, Stop, Track } from "@/model";

/**
 * Which entries make up a day (ADR 0029). Provisional: the views are to be tried with it, so nothing may depend on
 * its value.
 */
export const TIMETABLE_DAY_MODE: "calendar" | "service" | "extended" = "extended";

/** The largest page the API serves; a busy stop's day takes more than one. */
export const TIMETABLE_PAGE_SIZE = 1000;

export type TimetableDayQuery = {
    /** The stop's id, or several stops' ids: a multi-stop timetable */
    stop: string | string[];
    /** Only these lines' entries; all of them without any */
    lines?: string[];
    /** The day in the provider's time zone */
    date: Temporal.PlainDate;
};

type Client = ApiClient<Endpoints, "provider">;

/**
 * Fetches every timetable entry of a stop's day, or of several stops' in one go. Entries carry only references of
 * their line and stop, so the lines are filled in from the stops' tracks, fetched unless given (a line no track of the
 * stops has anymore shows its id as the symbol), and the stops from the ones given (a reference without them).
 */
export async function fetchTimetableDay(
    client: Client,
    query: TimetableDayQuery,
    tracks?: Track[],
    stops: Stop[] = [],
): Promise<Departure[]> {
    const [entries, known] = await Promise.all([
        fetchEntries(client, query),
        tracks ?? Promise.all([query.stop].flat().map(stop => fetchStopTracks(client, stop))).then(all => all.flat()),
    ]);
    const lines = new Map(known.map(track => [track.line.id, track.line]));
    const named = new Map(stops.map(stop => [stop.id, stop]));

    return entries.map((entry): Departure => ({
        ...entry,
        line: lines.get(entry.line.id) ?? unknownLine(entry.line.id),
        stop: named.get(entry.stop.id) ?? (entry.stop as Stop),
        scheduled: Temporal.Instant.from(entry.scheduled),
        estimated: entry.estimated ? Temporal.Instant.from(entry.estimated) : null,
        serviceDay: entry.serviceDay ? Temporal.PlainDate.from(entry.serviceDay) : null,
    }));
}

async function fetchEntries(client: Client, { stop, lines, date }: TimetableDayQuery) {
    const entries = [];
    // the stop's endpoint adds the stops of its `stop` to the one it is of
    const [first, ...others] = [stop].flat();

    for (let offset = 0; ; offset += TIMETABLE_PAGE_SIZE) {
        const query: UrlParams = { date: date.toString(), day: TIMETABLE_DAY_MODE };
        if (others.length > 0) {
            query.stop = others.join(",");
        }
        // the API takes a comma-separated list
        if (lines?.length) {
            query.line = lines.join(",");
        }

        const { data } = await client.get("v1_stop_timetable", {
            version: "^1.0",
            params: { stop: first },
            query: { ...query, limit: TIMETABLE_PAGE_SIZE, offset },
        });

        entries.push(...data);

        if (data.length < TIMETABLE_PAGE_SIZE) {
            return entries;
        }
    }
}

/** The tracks running through a stop, with their kind (version 1.1). */
export async function fetchStopTracks(client: Client, stop: string): Promise<Track[]> {
    const { data } = await client.get("v1_stop_tracks", { version: "^1.1", params: { stop } });

    return data.map(({ track }) => track as Track);
}

/** The tracks of a line, in one request: the API's largest page, more than any line has. */
const LINE_TRACKS_LIMIT = 100;

export type LineWithTracks = {
    line: Line;
    /** The tracks riders can take, each with its stops in order */
    tracks: Track[];
};

/**
 * Fetches a line and its tracks with their stops, or `null` when the provider has no such line. The line is named as
 * a URL names it (`fetchLineDetails`); its tracks are asked for by the id the details return.
 */
export async function fetchLine(client: Client, line: string): Promise<LineWithTracks | null> {
    const found = await fetchLineDetails(client, line);

    if (!found) {
        return null;
    }

    // `kind` is there from version 1.1; non-passenger tracks never are (ADR 0031)
    const tracks = await client.get("v1_track_list", {
        version: "^1.1",
        query: { line: found.id, embed: "stops", limit: LINE_TRACKS_LIMIT },
    });

    return { line: found, tracks: tracks.data as Track[] };
}

/**
 * Fetches a line named as a URL names it, by its slug, a slug it had before it was renamed, or its id (details 1.2),
 * or `null` when the provider has no such line.
 */
export async function fetchLineDetails(client: Client, line: string): Promise<Line | null> {
    try {
        const details = await client.get("v1_line_details", { version: "^1.2", params: { line } });

        return details.data as Line;
    } catch (error) {
        if (isNotFound(error)) {
            return null;
        }

        throw error;
    }
}

/** Whether the API answered that what was asked for doesn't exist (404) */
export function isNotFound(error: unknown): boolean {
    return (error as { response?: { status?: number } } | null)?.response?.status === 404;
}

function unknownLine(id: string): Line {
    return { id, symbol: id, type: "unknown", night: false, fast: false, $type: "vnd.cojedzie.line" };
}
