// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { createMemoryHistory, createRouter, type RouteRecordRaw } from "vue-router";
import StopTimetablePage from "@/pages/StopTimetablePage.vue";
import { useSelectionStore } from "@/stores/selection";
import { useTimetableSettingsStore } from "@/stores/timetable-settings";
import { Temporal, todayIn } from "@/time";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/api", () => ({ default: { get } }));

const line = (id: string, symbol: string) => ({ id, symbol, type: "tram", night: false, fast: false });
const six = line("l6", "6");
const eight = line("l8", "8");

const strzyza = { id: "d2", name: "Strzyża PKM" };

const stop = {
    id: "s1",
    name: "Brama Wyżynna",
    variant: "01",
    destinations: [
        { stop: { id: "d1", name: "Jelitkowo" }, lines: [eight] },
        { stop: { id: "d2", name: "Strzyża PKM" }, lines: [six] },
    ],
};

const provider = {
    id: "trojmiasto",
    name: "Trójmiasto",
    timezone: "Europe/Warsaw",
    timetable: { from: "2020-01-01", to: "2030-12-31" },
};

const stubs = {
    UiIcon: true,
    StopDestinations: { name: "StopDestinations", props: ["destinations"], template: "<ul />" },
    StopLabel: { props: ["stop"], template: "<span class='stop-label'>{{ stop.name }} {{ stop.variant }}</span>" },
    LineSymbol: { props: ["line"], template: "<span class='symbol'>{{ line.symbol }}</span>" },
    StopTimetable: {
        name: "StopTimetable",
        props: ["departures", "date", "view", "grouping", "now", "loading", "lineTo", "showStops"],
        emits: ["update:date", "update:view", "update:grouping"],
        template: `<div class="timetable" :data-date="date.toString()" :data-view="view">
            <button class="next-day" @click="$emit('update:date', date.add({ days: 1 }))" />
            <button class="list" @click="$emit('update:view', 'list')" />
        </div>`,
    },
};

const page = { template: "<div />" };
const baseRoutes: RouteRecordRaw[] = [
    { path: "/:provider/timetable/:stop", name: "timetable-stop", component: page },
    { path: "/:provider/timetable/:stop/lines/:lines", name: "timetable-stop-lines", component: page },
];

async function mountPage(path: string, { routes = baseRoutes, details = provider as unknown } = {}) {
    const pinia = createPinia();
    setActivePinia(pinia);
    useSelectionStore().provider = details as never;

    const router = createRouter({ history: createMemoryHistory(), routes });
    await router.push(path);
    await router.isReady();

    const wrapper = mount(StopTimetablePage, { global: { plugins: [pinia, router], stubs } });
    await flushPromises();

    return { wrapper, router };
}

const notFound = { response: { status: 404 } };

const timetableQueries = () =>
    get.mock.calls.filter(([endpoint]) => endpoint === "v1_stop_timetable").map(([, options]) => options.query);

describe("StopTimetablePage", () => {
    beforeEach(() => {
        get.mockReset();
        get.mockImplementation(async (endpoint: string) => {
            switch (endpoint) {
                case "v1_stop_details":
                    return { data: stop };
                case "v1_stop_tracks":
                    return {
                        data: [
                            { order: 1, track: { id: "t8", line: eight } },
                            { order: 2, track: { id: "t6", line: six, destination: strzyza } },
                        ],
                    };
                case "v1_line_details":
                    throw notFound;
                default:
                    return { data: [] };
            }
        });
    });

    it("leaves naming the stop and listing its lines to the page's heading", async () => {
        const whole = await mountPage("/trojmiasto/timetable/s1?date=2026-11-13");
        expect(whole.wrapper.find("header").exists()).toBe(false);

        const atLine = await mountPage("/trojmiasto/timetable/s1/lines/l6");
        expect(atLine.wrapper.findComponent({ name: "StopLabel" }).exists()).toBe(false);
        expect(atLine.wrapper.findComponent({ name: "StopDestinations" }).exists()).toBe(false);
    });

    it("tells the layout which stop it loaded and its tracks, so it can name the stop and list its lines", async () => {
        const { wrapper } = await mountPage("/trojmiasto/timetable/s1");

        // the layout lists the stop's main destinations under its name
        expect(get).toHaveBeenCalledWith(
            "v1_stop_details",
            expect.objectContaining({ params: { stop: "s1" }, query: { destinations: "main" } }),
        );

        expect(wrapper.emitted("stops")).toEqual([[[stop], []]]);
        expect(wrapper.emitted("tracks")).toEqual([
            [[stop], [expect.objectContaining({ id: "t8" }), expect.objectContaining({ id: "t6" })]],
        ]);
    });

    it("opens a stop by its slug, asking for the rest by its id", async () => {
        get.mockImplementation(async (endpoint: string) => {
            if (endpoint === "v1_line_details") {
                throw notFound;
            }

            return endpoint === "v1_stop_details" ? { data: { ...stop, slug: "brama-wyzynna-01" } } : { data: [] };
        });

        const { router } = await mountPage("/trojmiasto/timetable/brama-wyzynna-01/lines/l6?date=2026-11-13");

        // a node that can look a stop up by its slug
        expect(get).toHaveBeenCalledWith(
            "v1_stop_details",
            expect.objectContaining({ version: "^1.4", params: { stop: "brama-wyzynna-01" } }),
        );
        expect(get).toHaveBeenCalledWith("v1_stop_tracks", expect.objectContaining({ params: { stop: "s1" } }));
        expect(get).toHaveBeenCalledWith("v1_stop_timetable", expect.objectContaining({ params: { stop: "s1" } }));
        expect(router.currentRoute.value.fullPath).toBe(
            "/trojmiasto/timetable/brama-wyzynna-01/lines/l6?date=2026-11-13",
        );
    });

    it("replaces a URL naming the stop by its id with its slug URL, keeping the lines and the query", async () => {
        // the stop opened before, from a node without slugs
        const oliwa = { id: "s9", name: "Oliwa", variant: "01" };
        get.mockImplementation(async (endpoint: string, { params }) => {
            if (endpoint === "v1_line_details") {
                throw notFound;
            }

            if (endpoint !== "v1_stop_details") {
                return { data: [] };
            }

            return { data: params.stop === "s9" ? oliwa : { ...stop, slug: "brama-wyzynna-01" } };
        });

        const pinia = createPinia();
        setActivePinia(pinia);
        useSelectionStore().provider = provider as never;

        const router = createRouter({ history: createMemoryHistory(), routes: baseRoutes });
        await router.push("/trojmiasto/timetable/s9");
        await router.push("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-13");
        await router.isReady();

        mount(StopTimetablePage, { global: { plugins: [pinia, router], stubs } });
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe(
            "/trojmiasto/timetable/brama-wyzynna-01/lines/l6,l8?date=2026-11-13",
        );
        // the same stop isn't asked for again
        expect(get.mock.calls.filter(([endpoint]) => endpoint === "v1_stop_details")).toHaveLength(1);

        // in place of the id URL, not after it
        router.back();
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/s9");
    });

    it("names the lines by their slugs: asks the API for their ids and replaces ids in the URL", async () => {
        get.mockImplementation(async (endpoint: string) => {
            switch (endpoint) {
                case "v1_stop_details":
                    return { data: { ...stop, slug: "brama-wyzynna-01" } };
                case "v1_stop_tracks":
                    return {
                        data: [
                            { order: 1, track: { id: "t8", line: { ...eight, slug: "8" } } },
                            { order: 2, track: { id: "t6", line: { ...six, slug: "6" }, destination: strzyza } },
                        ],
                    };
                default:
                    return { data: [] };
            }
        });

        const bySlug = await mountPage("/trojmiasto/timetable/brama-wyzynna-01/lines/6,8");
        expect(timetableQueries()).toEqual([expect.objectContaining({ line: "l6,l8" })]);
        expect(bySlug.router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/brama-wyzynna-01/lines/6,8");

        const byId = await mountPage("/trojmiasto/timetable/brama-wyzynna-01/lines/l6");
        expect(byId.router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/brama-wyzynna-01/lines/6");
        // the lines are the same, only their names changed
        expect(
            timetableQueries()
                .slice(1)
                .map(query => query.line),
        ).toEqual(expect.arrayContaining(["l6"]));
        expect(timetableQueries().map(query => query.line)).not.toContain("6");
    });

    it("replaces a line named by a slug it had before it was renamed with its slug, as the API resolves it", async () => {
        get.mockImplementation(async (endpoint: string, { params }) => {
            switch (endpoint) {
                case "v1_stop_details":
                    return { data: { ...stop, slug: "brama-wyzynna-01" } };
                case "v1_stop_tracks":
                    return {
                        data: [
                            { order: 1, track: { id: "t8", line: { ...eight, slug: "8" } } },
                            { order: 2, track: { id: "t6", line: { ...six, slug: "6" }, destination: strzyza } },
                        ],
                    };
                case "v1_line_details":
                    if (params.line === "n6") {
                        return { data: { ...six, slug: "6" } };
                    }

                    throw notFound;
                default:
                    return { data: [] };
            }
        });

        const { router } = await mountPage("/trojmiasto/timetable/brama-wyzynna-01/lines/8,n6,x?date=2026-11-13");

        // only the params naming none of the stop's lines are asked about, with a node that knows former slugs
        expect(get.mock.calls.filter(([endpoint]) => endpoint === "v1_line_details")).toEqual([
            ["v1_line_details", { version: "^1.2", params: { line: "n6" } }],
            ["v1_line_details", { version: "^1.2", params: { line: "x" } }],
        ]);
        expect(router.currentRoute.value.fullPath).toBe(
            "/trojmiasto/timetable/brama-wyzynna-01/lines/8,6,x?date=2026-11-13",
        );
        // the line's timetable is asked for by its id from the start, never by the former slug
        expect([...new Set(timetableQueries().map(query => query.line))]).toEqual(["l8,l6,x"]);
    });

    describe("of several stops", () => {
        const other = { ...stop, id: "s2", variant: "02", destinations: [] };

        beforeEach(() => {
            get.mockImplementation(async (endpoint: string, { params }) => {
                switch (endpoint) {
                    case "v1_stop_details":
                        if (params.stop.startsWith("gone")) {
                            throw notFound;
                        }
                        return { data: params.stop === "s2" ? other : stop };
                    case "v1_stop_tracks":
                        // both stops are on line 8's track
                        return {
                            data:
                                params.stop === "s2"
                                    ? [{ order: 3, track: { id: "t8", line: eight } }]
                                    : [
                                          { order: 1, track: { id: "t8", line: eight } },
                                          { order: 2, track: { id: "t6", line: six, destination: strzyza } },
                                      ],
                        };
                    case "v1_line_details":
                        throw notFound;
                    default:
                        return { data: [] };
                }
            });
        });

        it("shows them as one timetable, saying which stop each run leaves from, without a missing one", async () => {
            const { wrapper } = await mountPage("/trojmiasto/timetable/s1,gone,s2/lines/l8");

            expect(get).toHaveBeenCalledWith(
                "v1_stop_timetable",
                expect.objectContaining({
                    params: { stop: "s1" },
                    query: expect.objectContaining({ stop: "s2", line: "l8" }),
                }),
            );
            expect(wrapper.emitted("stops")).toEqual([[[stop, other], ["gone"]]]);
            expect(wrapper.emitted("tracks")).toEqual([
                [
                    [stop, other],
                    [expect.objectContaining({ id: "t8" }), expect.objectContaining({ id: "t6" })],
                ],
            ]);
            expect(wrapper.findComponent({ name: "StopTimetable" }).props("showStops")).toBe(true);
        });

        it("leads from a line's table to the stops limited to the line", async () => {
            const { wrapper } = await mountPage("/trojmiasto/timetable/s1,s2");
            const lineTo = wrapper.findComponent({ name: "StopTimetable" }).props("lineTo");

            expect(lineTo(six)).toMatchObject({ params: { stop: "s1,s2", lines: "l6" } });
        });

        it("says so when none of them is found", async () => {
            const { wrapper } = await mountPage("/trojmiasto/timetable/gone,gone-too");

            expect(wrapper.text()).toContain("Nie znaleziono tych przystanków.");
            expect(timetableQueries()).toEqual([]);
        });
    });

    it("shows a stop's day of all lines, today without a date", async () => {
        const { wrapper } = await mountPage("/trojmiasto/timetable/s1");
        const today = todayIn(Temporal.Now.timeZoneId()).toString();

        expect(timetableQueries()).toEqual([expect.objectContaining({ date: today, offset: 0 })]);
        expect(timetableQueries()[0]).not.toHaveProperty("line");
        expect(wrapper.find(".timetable").attributes("data-date")).toBe(today);
    });

    it("shows one line's day", async () => {
        await mountPage("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");

        expect(timetableQueries()).toEqual([expect.objectContaining({ date: "2026-11-13", line: "l6" })]);
    });

    it("shows the day of the lines a stop's timetable is limited to, keeping them with another date", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-13");

        expect(timetableQueries()).toEqual([expect.objectContaining({ date: "2026-11-13", line: "l6,l8" })]);

        await wrapper.find(".next-day").trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-14");
        expect(timetableQueries()[1]).toMatchObject({ date: "2026-11-14", line: "l6,l8" });
    });

    it("leads from each line's table to the stop limited to the line, on the same day", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-13");
        const lineTo = wrapper.findComponent({ name: "StopTimetable" }).props("lineTo");

        expect(router.resolve(lineTo(six)).fullPath).toBe("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");
        // a shift, ctrl or cmd click toggles the line among the ones shown
        expect(router.resolve(lineTo(six, true)).fullPath).toBe("/trojmiasto/timetable/s1/lines/l8?date=2026-11-13");

        // one line's table toggles a second line in the same way
        const one = await mountPage("/trojmiasto/timetable/s1/lines/l6");
        const oneTo = one.wrapper.findComponent({ name: "StopTimetable" }).props("lineTo");
        expect(one.router.resolve(oneTo(eight, true)).fullPath).toBe("/trojmiasto/timetable/s1/lines/l6,l8");
    });

    it("puts another date picked in the URL and fetches its day", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1?date=2026-11-13");

        await wrapper.find(".next-day").trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ date: "2026-11-14" });
        expect(timetableQueries().map(query => query.date)).toEqual(["2026-11-13", "2026-11-14"]);
        expect(wrapper.find(".timetable").attributes("data-date")).toBe("2026-11-14");
    });

    it("shows hour rows until a view is picked, for a whole stop, one line or several", async () => {
        for (const path of ["s1", "s1/lines/l6", "s1/lines/l6,l8"]) {
            const { wrapper } = await mountPage(`/trojmiasto/timetable/${path}?date=2026-11-13`);
            expect(wrapper.find(".timetable").attributes("data-view")).toBe("hours");
        }
    });

    it("remembers the view picked, for stops and lines alike", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");

        await wrapper.find(".list").trigger("click");
        await router.push("/trojmiasto/timetable/s1?date=2026-11-13");
        await flushPromises();

        expect(useTimetableSettingsStore().view).toBe("list");
        expect(wrapper.find(".timetable").attributes("data-view")).toBe("list");
    });

    it("says so when the provider has no timetable", async () => {
        const { wrapper } = await mountPage("/trojmiasto/timetable/s1", {
            details: { ...provider, timetable: null },
        });

        expect(wrapper.find(".timetable").exists()).toBe(false);
        expect(wrapper.find(".no-timetable").exists()).toBe(true);
        expect(timetableQueries()).toEqual([]);
    });
});
