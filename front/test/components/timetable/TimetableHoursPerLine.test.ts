// @vitest-environment happy-dom
import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import TimetableHoursPerLine from "@/components/timetable/TimetableHoursPerLine.vue";
import { buildLineTimetables } from "@/timetable";
import { atTwoStops, date, liveDay, timeZone } from "@/components/timetable/timetable.fixtures";

const global = {
    stubs: { LineSymbol: { props: ["line"], template: "<span class='symbol'>{{ line.symbol }}</span>" } },
};

const mountTables = (nearest?: string) =>
    mount(TimetableHoursPerLine, { props: { tables: buildLineTimetables(liveDay, date, timeZone), nearest }, global });

const rows = (wrapper: ReturnType<typeof mountTables>, line: number) =>
    wrapper
        .findAll(".line")
        [line].findAll(".row")
        .map(row => [row.find(".hour").text(), row.findAll(".minute").map(minute => minute.text())]);

describe("TimetableHoursPerLine", () => {
    it("heads each line's table with its symbol and main headsign", () => {
        const headings = mountTables().findAll(".heading");

        expect(headings.map(heading => heading.find(".headsign").text())).toEqual([
            "Łostowice",
            "Jelitkowo",
            "Oliwa PKP",
            "Dworzec Główny",
        ]);
    });

    it("lists a line's minutes in rows of hours, its other headsigns lettered", () => {
        const wrapper = mountTables();

        expect(rows(wrapper, 0).slice(0, 2)).toEqual([
            ["04", ["55"]],
            ["05", ["10", "25a", "40", "55"]],
        ]);
        expect(rows(wrapper, 1)[0]).toEqual(["05", ["10", "30", "50"]]);
    });

    it("dims departed minutes", () => {
        const wrapper = mountTables();
        const nine = wrapper.findAll(".line")[0].findAll(".row")[5].findAll(".minute");

        expect(nine.map(minute => minute.classes("departed"))).toEqual([true, true, false, false]);
    });

    it("marks the run to scroll to", () => {
        const wrapper = mountTables("l6-2026-11-13-09:40");

        const marked = wrapper.findAll("[data-nearest]");
        expect(marked.map(minute => minute.text())).toEqual(["40"]);
    });

    it("names the stop of each line's table when the timetable is of several stops", () => {
        const wrapper = mount(TimetableHoursPerLine, {
            props: { tables: buildLineTimetables(atTwoStops(liveDay), date, timeZone), showStops: true },
            global: {
                stubs: {
                    ...global.stubs,
                    StopLabel: {
                        props: ["stop"],
                        template: "<span class='stop'>{{ stop.name }} {{ stop.variant }}</span>",
                    },
                },
            },
        });

        expect(
            wrapper
                .findAll(".heading")
                .map(heading => `${heading.find(".symbol").text()} ${heading.find(".stop").text()}`),
        ).toEqual([
            "6 Brama Wyżynna 01",
            "6 Brama Wyżynna 02",
            "8 Brama Wyżynna 02",
            "111 Brama Wyżynna 01",
            "N1 Brama Wyżynna 01",
        ]);
    });
});
