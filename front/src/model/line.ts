/*
 * Copyright (C) 2021 Kacper Donat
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

import { Stop } from "@/model/stop";
import { Identity } from "@/model/identity";

export type LineType = "tram" | "bus" | "trolleybus" | "train" | "other" | "unknown";

export interface Line {
    id: string;
    /** What the line's pages are named by in URLs, "n1"; null or missing from older nodes, see `lineParam` */
    slug?: string | null;
    symbol: string;
    type: LineType;
    operator?: Identity<Operator> | Operator;
    night: boolean;
    fast: boolean;
    $type: "vnd.cojedzie.line";
}

/** What a URL names the line by: its slug, or its id when a node gives it none */
export function lineParam(line: Pick<Line, "id" | "slug">): string {
    return line.slug || line.id;
}

/** Whether the line is the one a URL names, by its slug or its id */
export function isLineParam(line: Pick<Line, "id" | "slug">, param: unknown): boolean {
    return param !== undefined && (param === line.id || param === line.slug);
}

export interface Operator {
    id: string;
    name: string;
    $type: "vnd.cojedzie.operator";
}

/**
 * What a track is to riders (ADR 0031): the line in one direction, a shortened or otherwise different run, or a run to
 * or from the depot, which the API never returns
 */
export type TrackKind = "main" | "side" | "non-passenger";

export interface Track {
    id: string;
    description: string;
    /** From version 1.1 of the track endpoints */
    kind?: TrackKind;
    line: Line;
    /** The first stop; an API that doesn't tell it yet leaves it out */
    origin?: Stop;
    destination?: Stop;
    stops?: Stop[];
}

/** A track's stop, at its place on the track */
export interface TrackStop {
    order: number;
    stop: Stop;
    /** Seconds from the track's first stop on the day asked for, only with `include=travel-time`; `null` if unknown */
    travelTime?: number | null;
}
