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
import { Temporal } from "@/time";
import {
    canonicalLineParams,
    canonicalTimetablePath,
    canonicalStopParams,
    lineIds,
    lineParams,
    stopLinesRoute,
    stopsCountLabel,
    timetableStopsFromParams,
    withStops,
    timetableDateFromQuery,
    timetableDateQuery,
    timetableLinesFromParams,
    timetableTitle,
    timetableSideLine,
    toggleLine,
} from "@/timetable";

const today = Temporal.PlainDate.from("2026-11-10");
const range = { from: Temporal.PlainDate.from("2026-11-08"), to: Temporal.PlainDate.from("2026-11-22") };

describe("timetableDateFromQuery", () => {
    it("is today without a date", () => {
        expect(timetableDateFromQuery(undefined, today).toString()).toBe("2026-11-10");
    });

    it("is the date asked for", () => {
        expect(timetableDateFromQuery("2026-11-14", today).toString()).toBe("2026-11-14");
    });

    it("is today when the date isn't one", () => {
        expect(timetableDateFromQuery("jutro", today).toString()).toBe("2026-11-10");
        expect(timetableDateFromQuery("2026-02-30", today).toString()).toBe("2026-11-10");
        expect(timetableDateFromQuery(["2026-11-14", "2026-11-15"], today).toString()).toBe("2026-11-10");
    });

    it("keeps a date asked for to the days the timetable has", () => {
        expect(timetableDateFromQuery("2026-10-01", today, range).toString()).toBe("2026-11-08");
        expect(timetableDateFromQuery("2026-12-24", today, range).toString()).toBe("2026-11-22");
        expect(timetableDateFromQuery("2026-11-14", today, range).toString()).toBe("2026-11-14");
    });
});

describe("timetableDateQuery", () => {
    it("leaves today out, so a saved link shows the day it is opened on", () => {
        expect(timetableDateQuery(today, today)).toEqual({});
    });

    it("names any other day", () => {
        expect(timetableDateQuery(Temporal.PlainDate.from("2026-11-14"), today)).toEqual({ date: "2026-11-14" });
    });
});

describe("timetableLinesFromParams", () => {
    it("is the line of a line at a stop", () => {
        expect(timetableLinesFromParams({ stop: "s", line: "2" })).toEqual(["2"]);
    });

    it("is every line `:lines` lists, separated by commas, each once", () => {
        expect(timetableLinesFromParams({ lines: "2,11,2" })).toEqual(["2", "11"]);
        expect(timetableLinesFromParams({ lines: "2,,11," })).toEqual(["2", "11"]);
    });

    it("is none, for all of the stop's lines, on a whole stop", () => {
        expect(timetableLinesFromParams({ stop: "s" })).toEqual([]);
        expect(timetableLinesFromParams({ lines: "," })).toEqual([]);
    });
});

describe("toggleLine", () => {
    const order = ["2", "6", "8", "11"];

    it("adds a line not shown, in the stop's order", () => {
        expect(toggleLine(["8"], "2", order)).toEqual(["2", "8"]);
    });

    it("takes a line shown out", () => {
        expect(toggleLine(["2", "8"], "8", order)).toEqual(["2"]);
        expect(toggleLine(["2"], "2", order)).toEqual([]);
    });

    it("makes a whole stop's line the only one", () => {
        expect(toggleLine([], "6", order)).toEqual(["6"]);
    });

    it("keeps a line the stop's order doesn't know last", () => {
        expect(toggleLine(["8"], "99", order)).toEqual(["8", "99"]);
    });
});

describe("stopLinesRoute", () => {
    it("is the stop limited to the lines, one or several, the whole stop for none", () => {
        expect(stopLinesRoute("p", "s", ["2"], "2026-11-13")).toEqual({
            name: "timetable-stop-lines",
            params: { provider: "p", stop: "s", lines: "2" },
            query: { date: "2026-11-13" },
        });
        expect(stopLinesRoute("p", "s", ["2", "8"])).toEqual({
            name: "timetable-stop-lines",
            params: { provider: "p", stop: "s", lines: "2,8" },
            query: {},
        });
        expect(stopLinesRoute("p", "s", [])).toEqual({
            name: "timetable-stop",
            params: { provider: "p", stop: "s" },
            query: {},
        });
    });
});

describe("timetableSideLine", () => {
    const line = (name: string) => ({ name: "timetable-line", params: { line: name } });
    const stop = (lines?: string) => ({
        name: lines ? "timetable-stop-lines" : "timetable-stop",
        params: lines ? { stop: "s", lines } : { stop: "s" },
    });

    it("is the line of a line's page, whatever was shown", () => {
        expect(timetableSideLine(line("8"))).toBe("8");
        expect(timetableSideLine(line("8"), null)).toBe("8");
        expect(timetableSideLine(line("8"), "2")).toBe("8");
    });

    it("keeps what was shown on a stop, whichever lines it shows", () => {
        expect(timetableSideLine(stop("2,11"), "8")).toBe("8");
        expect(timetableSideLine(stop(), "8")).toBe("8");
        expect(timetableSideLine(stop("8"), null)).toBeNull();
    });

    it("shows the route of a stop opened afresh on exactly one line, otherwise the search", () => {
        expect(timetableSideLine(stop("8"))).toBe("8");
        expect(timetableSideLine(stop("2,8"))).toBeNull();
        expect(timetableSideLine(stop())).toBeNull();
    });

    it("is the search on the search", () => {
        expect(timetableSideLine({ name: "timetable", params: {} }, "8")).toBeNull();
    });
});

describe("canonicalStopParams", () => {
    const stop = { id: "1001", slug: "brama-wyzynna-01" };

    it("leaves a stop named by its slug, or one without a slug named by its id", () => {
        expect(canonicalStopParams({ provider: "p", stop: "brama-wyzynna-01" }, stop)).toBeNull();
        expect(canonicalStopParams({ provider: "p", stop: "1001" }, { id: "1001", slug: null })).toBeNull();
    });
});

describe("a multi-stop timetable", () => {
    it("reads its stops from the URL, separated by commas, each once", () => {
        expect(timetableStopsFromParams({ stop: "piotrkowska-01" })).toEqual(["piotrkowska-01"]);
        expect(timetableStopsFromParams({ stop: "piotrkowska-01,piotrkowska-03,piotrkowska-01" })).toEqual([
            "piotrkowska-01",
            "piotrkowska-03",
        ]);
        expect(timetableStopsFromParams({})).toEqual([]);
    });

    it("leads to its stops, keeping the lines and the day", () => {
        expect(stopLinesRoute("p", ["a", "b"], ["2", "8"], "2026-11-13")).toEqual({
            name: "timetable-stop-lines",
            params: { provider: "p", stop: "a,b", lines: "2,8" },
            query: { date: "2026-11-13" },
        });
        expect(withStops(["a", "b"], ["b", "c"])).toEqual(["a", "b", "c"]);
    });

    it("names its stops by their slugs, leaving the ones it doesn't know", () => {
        const stops = [
            { id: "1001", slug: "brama-wyzynna-01" },
            { id: "1002", slug: "brama-wyzynna-02" },
        ];

        expect(canonicalStopParams({ provider: "p", stop: "1001,1002,gone" }, stops)).toEqual({
            provider: "p",
            stop: "brama-wyzynna-01,brama-wyzynna-02,gone",
        });
        expect(canonicalStopParams({ provider: "p", stop: "brama-wyzynna-01,brama-wyzynna-02" }, stops)).toBeNull();
        expect(canonicalTimetablePath("p", stops)).toBe("/p/timetable/brama-wyzynna-01,brama-wyzynna-02");
    });

    it("says how many stops it is of, in the Polish plural forms", () => {
        expect([2, 4, 5, 12, 14, 21, 22, 25, 112, 122].map(stopsCountLabel)).toEqual([
            "2 przystanki",
            "4 przystanki",
            "5 przystanków",
            "12 przystanków",
            "14 przystanków",
            "21 przystanków",
            "22 przystanki",
            "25 przystanków",
            "112 przystanków",
            "122 przystanki",
        ]);
    });

    it("is titled by its stops", () => {
        const stops = [
            { name: "Piotrkowska", variant: "01" },
            { name: "Piotrkowska", variant: "03" },
        ];

        expect(timetableTitle(stops)).toBe("Rozkład jazdy na przystankach Piotrkowska 01, Piotrkowska 03 – Co Jedzie?");
        expect(timetableTitle(stops, { symbol: "8" })).toBe(
            "Rozkład jazdy linii 8 na przystankach Piotrkowska 01, Piotrkowska 03 – Co Jedzie?",
        );
    });
});

describe("lines named by their slugs", () => {
    const lines = [
        { id: "t::8", slug: "8" },
        { id: "t::n1", slug: "n1" },
        // the id of this line is the slug of the first
        { id: "8", slug: "8-2" },
        { id: "t::old", slug: null },
    ];

    it("names a line by its slug, or by its id when it has none, leaving unknown ones", () => {
        expect(lineParams(["t::n1", "n1", "t::old", "x"], lines)).toEqual(["n1", "n1", "t::old", "x"]);
    });

    it("reads a param as the slug first, then as the id", () => {
        expect(lineParams(["8"], lines)).toEqual(["8"]);
        expect(lineIds(["8", "8-2", "t::n1", "x"], lines)).toEqual(["t::8", "8", "t::n1", "x"]);
    });

    it("reads a param as the slug first, then as a former slug the API resolved, then as the id", () => {
        const former = {
            eight: { id: "t::8", slug: "8" },
            "t::old": { id: "t::n1", slug: "n1" },
            n1: { id: "8", slug: "8-2" },
        };

        expect(lineParams(["eight", "t::old", "n1", "x"], lines, former)).toEqual(["8", "n1", "n1", "x"]);
        expect(lineIds(["eight", "t::old"], lines, former)).toEqual(["t::8", "t::n1"]);
        expect(canonicalLineParams({ stop: "s", lines: "n1,eight" }, lines, former)).toEqual({
            stop: "s",
            lines: "n1,8",
        });
    });

    it("replaces the ids of the lines of a page, whichever of the line params it has", () => {
        expect(canonicalLineParams({ stop: "s", line: "t::n1" }, lines)).toEqual({ stop: "s", line: "n1" });
        expect(canonicalLineParams({ stop: "s", lines: "t::8,n1" }, lines)).toEqual({ stop: "s", lines: "8,n1" });
        expect(canonicalLineParams({ stop: "s", line: "n1" }, lines)).toBeNull();
        expect(canonicalLineParams({ stop: "s" }, lines)).toBeNull();
    });
});

describe("canonicalTimetablePath", () => {
    const stop = { id: "14950", slug: "piotrkowska-02" };
    const line = { id: "8", slug: "n1" };

    it("names the stop and the line by their slugs", () => {
        expect(canonicalTimetablePath("trojmiasto")).toBe("/trojmiasto/timetable");
        expect(canonicalTimetablePath("trojmiasto", stop)).toBe("/trojmiasto/timetable/piotrkowska-02");
        expect(canonicalTimetablePath("trojmiasto", null, line)).toBe("/trojmiasto/timetable/lines/n1");
        expect(canonicalTimetablePath("trojmiasto", stop, line)).toBe("/trojmiasto/timetable/piotrkowska-02/lines/n1");
    });

    it("falls back to the id of a stop the node gives no slug", () => {
        expect(canonicalTimetablePath("p", { id: "14950", slug: null })).toBe("/p/timetable/14950");
    });
});

describe("timetableTitle", () => {
    it("names the stop with its variant and the line", () => {
        expect(timetableTitle({ name: "Piotrkowska", variant: "02" }, { symbol: "8" })).toBe(
            "Rozkład jazdy linii 8 na przystanku Piotrkowska 02 – Co Jedzie?",
        );
        expect(timetableTitle({ name: "Piotrkowska" })).toBe("Rozkład jazdy na przystanku Piotrkowska – Co Jedzie?");
        expect(timetableTitle(null, { symbol: "N1" })).toBe("Rozkład jazdy linii N1 – Co Jedzie?");
    });
});
