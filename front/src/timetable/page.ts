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
import { lineParam, stopParam, type Line, type Stop, type TimetableRange } from "@/model";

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
 * The lines a stop's timetable shows, from its route's params: the `:line` of one line at the stop, or the `:lines` the
 * stop is limited to, separated by commas (`2,11`); none, for all of the stop's lines, on a whole stop.
 */
export function timetableLinesFromParams(params: { line?: unknown; lines?: unknown }): string[] {
    const lines = [params.line, params.lines]
        .flat()
        .filter((list): list is string => typeof list === "string")
        .flatMap(list => list.split(","))
        .map(line => line.trim())
        .filter(line => line !== "");

    return [...new Set(lines)];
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

/**
 * Where a stop's timetable of the lines is: none, the whole stop (`/:stop`); one or several, the stop limited to them,
 * separated by commas (`/:stop/lines/8`, `/:stop/lines/2,8`), one page whatever their number.
 */
export function stopLinesRoute(provider: string, stop: string, lines: string[], date?: string) {
    const query = date ? { date } : {};

    return lines.length === 0
        ? { name: "timetable-stop", params: { provider, stop }, query }
        : { name: "timetable-stop-lines", params: { provider, stop, lines: lines.join(",") }, query };
}

/**
 * The line whose route the timetable's side column shows (as the route names it), `null` for the search. It depends on
 * how the rider got to the page, not on the number of lines: a line's page shows its route, a stop keeps what the side
 * showed before (`shown`), so ticking lines never swaps the column. A stop opened afresh (`shown` undefined) shows the
 * route when it is limited to exactly one line, otherwise the search; so does the search itself.
 */
export function timetableSideLine(
    route: { name?: unknown; params: { line?: unknown; lines?: unknown; stop?: unknown } },
    shown?: string | null,
): string | null {
    if (route.name === "timetable-line") {
        return typeof route.params.line === "string" ? route.params.line : null;
    }

    if (route.params.stop === undefined) {
        return null;
    }

    if (shown !== undefined) {
        return shown;
    }

    const lines = timetableLinesFromParams(route.params);

    return lines.length === 1 ? lines[0] : null;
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

/**
 * The lines the API named by a former slug (a line renamed since the link was made), by that slug. Only the API knows
 * them, so a page asks it about a param that names none of the lines it has.
 */
export type FormerLines = Record<string, Pick<Line, "id" | "slug">>;

/**
 * The line a param names, as the API resolves it: the line whose slug it is, the one it is a former slug of, or the one
 * whose id it is.
 */
function namedLine(
    param: string,
    lines: Pick<Line, "id" | "slug">[],
    former: FormerLines,
): Pick<Line, "id" | "slug"> | undefined {
    return (
        lines.find(known => param === known.slug) ??
        (Object.hasOwn(former, param) ? former[param] : undefined) ??
        lines.find(known => param === known.id)
    );
}

/**
 * The line params as the URLs name the lines (`lineParam`, the slug): the ones naming a known line by its id, by a
 * former slug, or by the slug it has now, turned to it; unknown ones stay as they are.
 */
export function lineParams(params: string[], lines: Pick<Line, "id" | "slug">[], former: FormerLines = {}): string[] {
    return params.map(param => {
        const line = namedLine(param, lines, former);

        return line ? lineParam(line) : param;
    });
}

/**
 * The ids of the lines the params name, for requests; a param that names no known line is passed as it is. A slug wins
 * over a former slug, which wins over an id that looks the same.
 */
export function lineIds(params: string[], lines: Pick<Line, "id" | "slug">[], former: FormerLines = {}): string[] {
    return params.map(param => namedLine(param, lines, former)?.id ?? param);
}

/**
 * The params of a page naming its lines (`:line` or `:lines`) as its URLs do (`lineParam`, the slug), the others kept;
 * none when they already do. A page opened by a line's id or a former slug is replaced by them.
 */
export function canonicalLineParams<Params extends { line?: unknown; lines?: unknown }>(
    params: Params,
    lines: Pick<Line, "id" | "slug">[],
    former: FormerLines = {},
): Params | null {
    const given = timetableLinesFromParams(params);
    const canonical = lineParams(given, lines, former);

    if (canonical.join(",") === given.join(",")) {
        return null;
    }

    return typeof params.line === "string"
        ? { ...params, line: canonical[0] }
        : { ...params, lines: canonical.join(",") };
}

/** The params that name none of the lines by their slug or id: former slugs, or lines the stop doesn't have */
export function unknownLineParams(params: string[], lines: Pick<Line, "id" | "slug">[]): string[] {
    return params.filter(param => !lines.some(line => param === line.slug || param === line.id));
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

/**
 * The canonical path of a timetable page: the stop's (`/:provider/timetable/piotrkowska-02`), the line's
 * (`.../lines/8`), or the line at the stop (`.../piotrkowska-02/lines/8`), named by their current slugs and without the
 * day or track the page was opened on. The search is the provider's `/timetable`.
 */
export function canonicalTimetablePath(
    provider: string,
    stop?: Pick<Stop, "id" | "slug"> | null,
    line?: Pick<Line, "id" | "slug"> | null,
): string {
    const base = `/${encodeURIComponent(provider)}/timetable`;
    const segment = (param: string) => encodeURIComponent(param);

    if (stop) {
        return line
            ? `${base}/${segment(stopParam(stop))}/lines/${segment(lineParam(line))}`
            : `${base}/${segment(stopParam(stop))}`;
    }

    return line ? `${base}/lines/${segment(lineParam(line))}` : base;
}

/** The document title of a timetable page, naming the stop and/or the line it is about */
export function timetableTitle(
    stop?: Pick<Stop, "name" | "variant"> | null,
    line?: Pick<Line, "symbol"> | null,
): string {
    const name = stop ? (stop.variant ? `${stop.name} ${stop.variant}` : stop.name) : null;

    if (name && line) {
        return `Rozkład jazdy linii ${line.symbol} na przystanku ${name} – Co Jedzie?`;
    }

    if (name) {
        return `Rozkład jazdy na przystanku ${name} – Co Jedzie?`;
    }

    return line ? `Rozkład jazdy linii ${line.symbol} – Co Jedzie?` : "Rozkłady jazdy – Co Jedzie?";
}
