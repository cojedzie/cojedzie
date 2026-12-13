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

import { clampDate, Temporal } from "@/time";
import { stopParam, type Stop, type TimetableRange } from "@/model";

/**
 * The day a timetable page shows, from its `?date=` (Y-m-d), kept to the days the timetable has; without one, or with
 * one that isn't a date, today.
 */
export function timetableDateFromQuery(
    value: unknown,
    today: Temporal.PlainDate,
    range?: TimetableRange | null,
): Temporal.PlainDate {
    const date = parseDate(value);

    return date ? clampDate(date, range?.from, range?.to) : today;
}

/** The `?date=` of a timetable page showing the date: none for today. */
export function timetableDateQuery(date: Temporal.PlainDate, today: Temporal.PlainDate): { date?: string } {
    return date.equals(today) ? {} : { date: date.toString() };
}

/**
 * The lines a stop's timetable is limited to, from its `?line=` listing them separated by commas (`?line=2,11`); none,
 * for all of the stop's lines, without one.
 */
export function timetableLinesFromQuery(value: unknown): string[] {
    const values = Array.isArray(value) ? value : [value];
    const lines = values
        .filter((list): list is string => typeof list === "string")
        .flatMap(list => list.split(","))
        .map(line => line.trim())
        .filter(line => line !== "");

    return [...new Set(lines)];
}

/** The `?line=` of a stop's timetable limited to the lines, separated by commas: none for all of them. */
export function timetableLinesQuery(lines: string[]): { line?: string } {
    return lines.length > 0 ? { line: lines.join(",") } : {};
}

/**
 * The lines shown once the line is toggled: taken out when shown, added when not; a whole stop, with no line chosen,
 * takes it as the only one. The lines keep the order given (the stop's lines), ones not in it last.
 */
export function toggleLine(shown: string[], line: string, order: string[] = []): string[] {
    const lines = shown.includes(line) ? shown.filter(id => id !== line) : [...shown, line];
    const rank = (id: string) => (order.includes(id) ? order.indexOf(id) : order.length);

    return lines
        .map((id, index) => ({ id, index }))
        .sort((a, b) => rank(a.id) - rank(b.id) || a.index - b.index)
        .map(({ id }) => id);
}

/** Where a stop's timetable of the lines is: one line at the stop, several limiting the stop to them, none all of them */
export function stopLinesRoute(provider: string, stop: string, lines: string[], date?: string) {
    const day = date ? { date } : {};

    return lines.length === 1
        ? { name: "timetable-line-stop", params: { provider, line: lines[0], stop }, query: day }
        : { name: "timetable-stop", params: { provider, stop }, query: { ...timetableLinesQuery(lines), ...day } };
}

/**
 * The params of a stop page naming the stop as its URLs do (`stopParam`, its slug), the others kept; none when they
 * already do. A page opened by the stop's id is replaced by them.
 */
export function canonicalStopParams<Params extends { stop?: unknown }>(
    params: Params,
    stop: Pick<Stop, "id" | "slug">,
): Params | null {
    const canonical = stopParam(stop);

    return params.stop === canonical ? null : { ...params, stop: canonical };
}

function parseDate(value: unknown): Temporal.PlainDate | undefined {
    if (typeof value !== "string" || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return undefined;
    }

    try {
        // without "reject" Temporal turns 30 February into the 28th
        return Temporal.PlainDate.from(value, { overflow: "reject" });
    } catch {
        return undefined;
    }
}
