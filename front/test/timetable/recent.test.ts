import { describe, expect, it } from "vitest";
import type { Line, StopWithDestinations } from "@/model";
import { recentTimetableDestinations } from "@/timetable";

const line = (id: string) => ({ id, symbol: id, type: "tram", night: false, fast: false }) as Line;
const [two, six, eight] = [line("2"), line("6"), line("8")];

const stop = {
    id: "s1",
    name: "Piotrkowska",
    variant: "01",
    destinations: [
        { stop: { id: "d1", name: "Jelitkowo" }, lines: [two, eight] },
        { stop: { id: "d2", name: "Oliwa" }, lines: [six] },
    ],
} as StopWithDestinations;

const named = (destinations: ReturnType<typeof recentTimetableDestinations>) =>
    destinations.map(({ stop, lines }) => [stop.name, lines.map(({ id }) => id)]);

describe("recentTimetableDestinations", () => {
    it("gives a whole stop its main destinations", () => {
        expect(named(recentTimetableDestinations({ stops: [stop], lines: [] }))).toEqual([
            ["Jelitkowo", ["2", "8"]],
            ["Oliwa", ["6"]],
        ]);
    });

    it("gives the chosen lines their directions, lines going the same way together", () => {
        const lines = [
            { line: two, direction: "Jelitkowo" },
            { line: six, direction: "Oliwa" },
            { line: eight, direction: "Jelitkowo" },
        ];

        expect(named(recentTimetableDestinations({ stops: [stop], lines }))).toEqual([
            ["Jelitkowo", ["2", "8"]],
            ["Oliwa", ["6"]],
        ]);
    });
});
