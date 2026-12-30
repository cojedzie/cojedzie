// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount, type VueWrapper } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { createMemoryHistory, createRouter, type RouteRecordRaw } from "vue-router";
import StopTimetablePage from "@/pages/StopTimetablePage.vue";
import { useRecentTimetablesStore } from "@/stores/recent-timetables";
import { useSelectionStore } from "@/stores/selection";
import { useTimetableSettingsStore } from "@/stores/timetable-settings";
import { Temporal, todayIn } from "@/time";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/api", () => ({ default: { get } }));

const line = (id: string, symbol: string) => ({ id, symbol, type: "tram", night: false, fast: false });
const six = line("l6", "6");
const eight = line("l8", "8");

const strzyza = { id: "d2", name: "Strzyża PKM" };
const wrzeszcz = { id: "d3", name: "Wrzeszcz" };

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
        props: ["departures", "date", "view", "grouping", "lineFixed", "now", "loading", "lineTo"],
        emits: ["update:date", "update:view", "update:grouping"],
        template: `<div class="timetable" :data-date="date.toString()" :data-view="view" :data-line-fixed="!!lineFixed">
            <button class="next-day" @click="$emit('update:date', date.add({ days: 1 }))" />
            <button class="hours" @click="$emit('update:view', 'hours')" />
        </div>`,
    },
};

const page = { template: "<div />" };
const baseRoutes: RouteRecordRaw[] = [
    { path: "/:provider/timetable/:stop", name: "timetable-stop", component: page },
    { path: "/:provider/timetable/:stop/lines/:line([^,/]+)", name: "timetable-stop-line", component: page },
    { path: "/:provider/timetable/:stop/lines/:lines([^/]*,[^/]*)", name: "timetable-stop-lines", component: page },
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

/** The link to the line's route, if the page shows one */
const routeLink = (wrapper: VueWrapper) => wrapper.findAll("a").find(link => link.text() === "Trasa");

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

        expect(wrapper.emitted("stop")).toEqual([[stop]]);
        expect(wrapper.emitted("tracks")).toEqual([
            [stop, [expect.objectContaining({ id: "t8" }), expect.objectContaining({ id: "t6" })]],
        ]);
    });

    it("remembers every timetable opened, with its lines, but not the day", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");
        const recent = useRecentTimetablesStore();

        expect(recent.of("trojmiasto")).toEqual([{ stops: [stop], lines: [{ line: six, direction: "Strzyża PKM" }] }]);

        await wrapper.find(".next-day").trigger("click");
        await flushPromises();
        expect(recent.of("trojmiasto")).toHaveLength(1);

        await router.push("/trojmiasto/timetable/s1");
        await flushPromises();
        expect(recent.of("trojmiasto")).toEqual([
            { stops: [stop], lines: [] },
            { stops: [stop], lines: [{ line: six, direction: "Strzyża PKM" }] },
        ]);
    });

    it("opens a stop by its slug, asking for the rest by its id", async () => {
        get.mockImplementation(async (endpoint: string) =>
            endpoint === "v1_stop_details" ? { data: { ...stop, slug: "brama-wyzynna-01" } } : { data: [] },
        );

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

    it("shows a stop's day of all lines, today without a date", async () => {
        const { wrapper } = await mountPage("/trojmiasto/timetable/s1");
        const today = todayIn(Temporal.Now.timeZoneId()).toString();

        expect(timetableQueries()).toEqual([expect.objectContaining({ date: today, offset: 0 })]);
        expect(timetableQueries()[0]).not.toHaveProperty("line");
        expect(wrapper.find(".timetable").attributes("data-date")).toBe(today);
        expect(wrapper.find(".timetable").attributes("data-line-fixed")).toBe("false");
    });

    it("shows one line's day on the line's route", async () => {
        const { wrapper } = await mountPage("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");

        expect(timetableQueries()).toEqual([expect.objectContaining({ date: "2026-11-13", line: "l6" })]);
        expect(wrapper.find(".timetable").attributes("data-line-fixed")).toBe("true");
    });

    it("shows the day of the lines a stop's timetable is limited to, keeping them with another date", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-13");

        expect(timetableQueries()).toEqual([expect.objectContaining({ date: "2026-11-13", line: "l6,l8" })]);
        // several lines are grouped as the rider likes, like all of them
        expect(wrapper.find(".timetable").attributes("data-line-fixed")).toBe("false");

        await wrapper.find(".next-day").trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-14");
        expect(timetableQueries()[1]).toMatchObject({ date: "2026-11-14", line: "l6,l8" });
    });

    it("leads from each line's table of a stop to the line at the stop, on the same day", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6,l8?date=2026-11-13");
        const lineTo = wrapper.findComponent({ name: "StopTimetable" }).props("lineTo");

        expect(router.resolve(lineTo(six)).fullPath).toBe("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");
        // a shift, ctrl or cmd click toggles the line among the ones shown
        expect(router.resolve(lineTo(six, true)).fullPath).toBe("/trojmiasto/timetable/s1/lines/l8?date=2026-11-13");

        // a line at a stop is the line's own table already
        const atLine = await mountPage("/trojmiasto/timetable/s1/lines/l6");
        expect(atLine.wrapper.findComponent({ name: "StopTimetable" }).props("lineTo")).toBeUndefined();
    });

    it("puts another date picked in the URL and fetches its day", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1?date=2026-11-13");

        await wrapper.find(".next-day").trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ date: "2026-11-14" });
        expect(timetableQueries().map(query => query.date)).toEqual(["2026-11-13", "2026-11-14"]);
        expect(wrapper.find(".timetable").attributes("data-date")).toBe("2026-11-14");
    });

    it("shows a stop as a list and a line as hour rows until a view is picked", async () => {
        const stop = await mountPage("/trojmiasto/timetable/s1?date=2026-11-13");
        expect(stop.wrapper.find(".timetable").attributes("data-view")).toBe("list");

        const line = await mountPage("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");
        expect(line.wrapper.find(".timetable").attributes("data-view")).toBe("hours");
    });

    it("remembers the view picked, for stops and lines alike", async () => {
        const { wrapper, router } = await mountPage("/trojmiasto/timetable/s1/lines/l6?date=2026-11-13");

        await wrapper.find(".hours").trigger("click");
        await router.push("/trojmiasto/timetable/s1?date=2026-11-13");
        await flushPromises();

        expect(useTimetableSettingsStore().view).toBe("hours");
        expect(wrapper.find(".timetable").attributes("data-view")).toBe("hours");
    });

    it("says so when the provider has no timetable", async () => {
        const { wrapper } = await mountPage("/trojmiasto/timetable/s1", {
            details: { ...provider, timetable: null },
        });

        expect(wrapper.find(".timetable").exists()).toBe(false);
        expect(wrapper.find(".no-timetable").exists()).toBe(true);
        expect(timetableQueries()).toEqual([]);
    });

    describe("with the line page", () => {
        const routes = [
            ...baseRoutes,
            { path: "/:provider/timetable/lines/:line", name: "timetable-line", component: page },
        ];

        beforeEach(() => {
            const fallback = get.getMockImplementation()!;
            get.mockImplementation(async (endpoint: string, options: unknown) =>
                endpoint === "v1_stop_tracks"
                    ? {
                          data: [
                              { order: 1, track: { id: "t6-short", kind: "side", line: six, destination: wrzeszcz } },
                              { order: 2, track: { id: "t8", kind: "main", line: eight } },
                              { order: 3, track: { id: "t6", kind: "main", line: six, destination: strzyza } },
                          ],
                      }
                    : fallback(endpoint, options),
            );
        });

        it("links a line to its route through the stop, preferring a main track", async () => {
            const { wrapper } = await mountPage("/trojmiasto/timetable/s1/lines/l6", { routes });

            expect(routeLink(wrapper)?.attributes("href")).toBe("/trojmiasto/timetable/lines/l6?track=t6");
        });

        it("keeps the track in the URL when it runs through the stop", async () => {
            const kept = await mountPage("/trojmiasto/timetable/s1/lines/l6?track=t6-short", { routes });
            expect(routeLink(kept.wrapper)?.attributes("href")).toBe("/trojmiasto/timetable/lines/l6?track=t6-short");

            const elsewhere = await mountPage("/trojmiasto/timetable/s1/lines/l6?track=t8", { routes });
            expect(routeLink(elsewhere.wrapper)?.attributes("href")).toBe("/trojmiasto/timetable/lines/l6?track=t6");
        });
    });
});
