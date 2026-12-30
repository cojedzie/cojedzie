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

import { isStopParam, type Line, type Stop, type Track } from "@/model";

/** The order riders pick a line's tracks in: the main ones first, then the side ones, each kind in the API's order. */
export function orderTracks(tracks: Track[]): Track[] {
    // a track without a kind (from an API older than 1.1) counts as a side one, like any a provider can't tell (ADR 0031)
    const main = tracks.filter(track => track.kind === "main");

    return [...main, ...tracks.filter(track => track.kind !== "main")];
}

type TrackChoice = {
    /** The page's `?track=` */
    query: unknown;
    /** The open stop as the URL names it (its slug or id), if any */
    stop?: string;
};

/**
 * The track a line page shows: the one its `?track=` names, when the line has it; otherwise the first one through the
 * open stop; otherwise the first one, main before side. An unknown `?track=` falls back silently, like an invalid
 * `?date=`.
 */
export function chooseTrack(tracks: Track[], { query, stop }: TrackChoice): Track | undefined {
    const asked = typeof query === "string" ? tracks.find(track => track.id === query) : undefined;
    const throughStop = stop !== undefined ? trackThroughStop(tracks, stop) : undefined;

    return asked ?? throughStop ?? orderTracks(tracks)[0];
}

/** The first track through the stop, main before side, judged by the tracks' stops. */
function trackThroughStop(tracks: Track[], stop: string): Track | undefined {
    return orderTracks(tracks).find(track => track.stops?.some(other => isStopParam(other, stop)));
}

/**
 * The stop of the track on the same spot as the given one, typically across the street: the stop itself when the track
 * passes it, else the first along the track in its stop group (by name when either has no group); none when the track
 * doesn't come by.
 */
export function pairedStop(stop: Stop, track: Track): Stop | undefined {
    const stops = track.stops ?? [];

    return stops.find(({ id }) => id === stop.id) ?? stops.find(other => sameSpot(stop, other));
}

function sameSpot(stop: Stop, other: Stop): boolean {
    // the API sends `null` for a stop without a group
    return stop.group && other.group ? stop.group === other.group : stop.name === other.name;
}

/** Where the track goes: its destination, or else its last stop. */
export function trackDestination(track: Track): Stop | undefined {
    return track.destination ?? track.stops?.at(-1);
}

/**
 * The track's label among the line's tracks, "→ Jelitkowo"; tracks sharing one get their first stop too,
 * "Łostowice → Jelitkowo".
 */
export function trackLabel(track: Track, tracks: Track[]): string {
    const label = destinationLabel(track);
    const shared = tracks.some(other => other.id !== track.id && destinationLabel(other) === label);

    return shared ? `${track.stops?.[0]?.name ?? ""} ${label}` : label;
}

/** Where the track runs from and to, "Łostowice → Jelitkowo", or only "→ Jelitkowo" when its origin isn't known. */
export function trackEndsLabel(track: Track): string {
    const label = destinationLabel(track);

    return track.origin ? `${track.origin.name} ${label}` : label;
}

/** A line as the timetable search lists it: with its two ends, when a main track tells them. */
export type FoundLine = { line: Line; ends?: string };

/**
 * The lines with their ends, in the lines' order: where the first main track runs, "Cisowa SKM ↔ Gdynia Dworzec Gł.
 * PKP" when the line has other main tracks (the way back), "Oliwa → Jelitkowo" when it is the only one; only
 * "→ Jelitkowo" when its origin isn't known, and no ends without a main track.
 */
export function linesWithEnds(lines: Line[], tracks: Track[]): FoundLine[] {
    return lines.map(line => {
        const [first, ...others] = tracks.filter(track => track.line.id === line.id && track.kind === "main");

        if (!first) {
            return { line };
        }

        const destination = trackDestination(first)?.name ?? "";

        if (!first.origin) {
            return { line, ends: `→ ${destination}` };
        }

        return { line, ends: `${first.origin.name} ${others.length > 0 ? "↔" : "→"} ${destination}` };
    });
}

function destinationLabel(track: Track): string {
    return `→ ${trackDestination(track)?.name ?? ""}`;
}

/** A line at a stop, with where it mainly goes from there */
export type StopLine = { line: Line; direction?: string };

/**
 * The lines of a stop's tracks, each once, in the order of their symbols ("6", "12", "N1") as the timetable lists them,
 * each with the destination of its first track through the stop, main before side.
 */
export function linesOfStop(tracks: Track[]): StopLine[] {
    const lines = new Map<string, Track[]>();

    for (const track of tracks) {
        lines.set(track.line.id, [...(lines.get(track.line.id) ?? []), track]);
    }

    return [...lines.values()]
        .map(tracks => {
            const [main] = orderTracks(tracks);
            return { line: main.line, direction: trackDestination(main)?.name };
        })
        .sort((a, b) => a.line.symbol.localeCompare(b.line.symbol, undefined, { numeric: true }));
}
