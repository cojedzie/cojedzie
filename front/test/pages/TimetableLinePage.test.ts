// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from "vitest";
import { defineComponent } from "vue";
import { flushPromises, mount } from "@vue/test-utils";
import { createPinia, setActivePinia } from "pinia";
import { createMemoryHistory, createRouter, type RouteRecordRaw } from "vue-router";
import TimetablePage from "@/pages/TimetablePage.vue";
import TimetableLinePage from "@/pages/TimetableLinePage.vue";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/api", () => ({ default: { get } }));

const line = (id: string, symbol: string) => ({ id, symbol, type: "tram", night: false, fast: false });
const six = line("l6", "6");
const eight = line("l8", "8");
const nine = line("l9", "9");
const empty = line("l0", "0");
const seven = line("l7", "7");

const stop = (id: string, name: string) => ({ id, name });
const lostowice = stop("a", "Łostowice");
const brama = stop("s1", "Brama Wyżynna");
const wrzeszcz = stop("b", "Wrzeszcz");
const jelitkowo = stop("c", "Jelitkowo");

const track = (id: string, kind: string, line: object, stops: object[]) => ({
    id,
    kind,
    description: "",
    line,
    stops,
    origin: stops[0],
    destination: stops.at(-1),
});

// in the API's order: a side track first, the main ones in both directions after it
const tracks: Record<string, object[]> = {
    l6: [
        track("t3", "side", six, [lostowice, brama, wrzeszcz]),
        track("t2", "main", six, [jelitkowo, wrzeszcz, lostowice]),
        track("t1", "main", six, [lostowice, brama, wrzeszcz, jelitkowo]),
    ],
    l8: [track("t8", "main", eight, [wrzeszcz, jelitkowo])],
    // the directions stop on either side of the street, a stop of each by the same name; one turns at a loop
    l9: [
        track("t9", "main", nine, [stop("o1", "Oliwa"), stop("z1", "Zaspa"), stop("p1", "Pętla")]),
        track("t10", "main", nine, [stop("z2", "Zaspa"), stop("o2", "Oliwa")]),
    ],
    // stops named by slugs in URLs, like l9's
    l7: [
        track("t7a", "main", seven, [
            { ...stop("z3", "Zaspa"), slug: "zaspa-01" },
            { ...stop("o3", "Oliwa"), slug: "oliwa-01" },
        ]),
        track("t7b", "main", seven, [
            { ...stop("o4", "Oliwa"), slug: "oliwa-02" },
            { ...stop("z4", "Zaspa"), slug: "zaspa-02" },
        ]),
    ],
    l0: [],
};

const lines: Record<string, object> = { l6: six, l7: seven, l8: eight, l9: nine, l0: empty };

// seconds from the first stop of t1, Łostowice, to Brama Wyżynna, Wrzeszcz and Jelitkowo, in the API's (any) order
const travelTimes: Record<string, object[]> = {
    t1: [
        { order: 2, stop: brama, travelTime: 120 },
        { order: 1, stop: lostowice, travelTime: 0 },
        { order: 3, stop: wrzeszcz, travelTime: 480 },
        { order: 4, stop: jelitkowo, travelTime: 900 },
    ],
};

// the overflow menu's popup, in place
const UiDialog = defineComponent({ emits: ["leave"], template: "<div class='popup'><slot /></div>" });

const stubs = {
    UiIcon: true,
    UiTooltip: true,
    UiDialog,
    teleport: true,
    LineSymbol: { props: ["line"], template: "<span class='symbol'>{{ line.symbol }}</span>" },
    StopLabel: { props: ["stop"], template: "<span>{{ stop.name }}</span>" },
};

const stopPage = { template: "<p class='stop-page'>{{ $route.params.stop }}</p>" };
const routes: RouteRecordRaw[] = [
    {
        path: "/:provider/timetable",
        name: "timetable",
        component: TimetablePage,
        children: [
            { path: "lines/:line", name: "timetable-line", components: {} },
            { path: ":stop", name: "timetable-stop", component: stopPage },
            { path: ":stop/lines/:lines", name: "timetable-stop-lines", component: stopPage },
        ],
    },
];

async function mountSection(path: string) {
    const pinia = createPinia();
    setActivePinia(pinia);

    const router = createRouter({ history: createMemoryHistory(), routes });
    await router.push(path);
    await router.isReady();

    const wrapper = mount({ template: "<router-view />" }, { global: { plugins: [pinia, router], stubs } });
    await flushPromises();

    return { wrapper, router };
}

const notFound = () => Promise.reject({ response: { status: 404 } });

function answer(endpoint: string, options: { params?: { line?: string; track?: string }; query?: { line?: string } }) {
    switch (endpoint) {
        case "v1_provider_details":
            return Promise.resolve({ data: { id: "trojmiasto", timezone: "Europe/Warsaw" } });
        case "v1_line_details": {
            const found = lines[options.params?.line ?? ""];
            return found ? Promise.resolve({ data: found }) : notFound();
        }
        case "v1_track_list":
            return Promise.resolve({ data: tracks[options.query?.line ?? ""] ?? [] });
        case "v1_track_stops_in_track":
            return Promise.resolve({ data: travelTimes[options.params?.track ?? ""] ?? [] });
        default:
            return Promise.resolve({ data: [] });
    }
}

const requests = (endpoint: string) => get.mock.calls.filter(([called]) => called === endpoint);

type Wrapper = Awaited<ReturnType<typeof mountSection>>["wrapper"];

const direction = (wrapper: Wrapper) => wrapper.find("[role=group][aria-label=Kierunek]");
const segments = (wrapper: Wrapper) =>
    direction(wrapper)
        .findAll("button[aria-pressed]")
        .map(segment => segment.text());
const pressed = (wrapper: Wrapper) =>
    direction(wrapper)
        .findAll("button[aria-pressed=true]")
        .map(segment => segment.text());
const overflow = (wrapper: Wrapper) => direction(wrapper).find("button[aria-haspopup]");
const menu = (wrapper: Wrapper) => wrapper.findAll(".popup li button");
/** The stop rail, the line page's list (the section's breadcrumbs are one too) */
const rail = (wrapper: Wrapper) => wrapper.findComponent(TimetableLinePage).find("ol");
const railStops = (wrapper: Wrapper) =>
    rail(wrapper)
        .findAll("li")
        .map(item => item.text());
/** Each stop's travel time as read out, "" for none, and whether it is washed out as before the open stop */
const railTimes = (wrapper: Wrapper) =>
    rail(wrapper)
        .findAll("li")
        .map(item => {
            const time = item.find(".time");

            return time.exists() ? `${time.text()}${item.classes("before") ? " (before)" : ""}` : "";
        });
const railLinks = (wrapper: Wrapper) =>
    rail(wrapper)
        .findAll("a")
        .map(link => link.attributes("href"));

describe("the line page", () => {
    beforeEach(() => {
        get.mockReset();
        get.mockImplementation(answer);
    });

    it("heads the page with the line and offers its main tracks by where they go", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l6");

        // the section's heading names the line, the page names its route for screen readers only
        expect(wrapper.find("h1").text()).toBe("Rozkład linii 6");
        expect(wrapper.findComponent(TimetableLinePage).find("section").attributes("aria-label")).toBe("Trasa");
        expect(segments(wrapper)).toEqual(["Łostowice", "Jelitkowo"]);
        expect(requests("v1_line_details")).toHaveLength(1);
        expect(requests("v1_track_list")).toHaveLength(1);
    });

    it("shows the first main track's stops, each but the last opening the line's timetable there", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l6");

        expect(pressed(wrapper)).toEqual(["Łostowice"]);
        expect(railStops(wrapper)).toEqual(["Jelitkowo", "Wrzeszcz", "Łostowice przystanek końcowy"]);
        expect(railLinks(wrapper)).toEqual([
            "/trojmiasto/timetable/c/lines/l6?track=t2",
            "/trojmiasto/timetable/b/lines/l6?track=t2",
        ]);
    });

    it("shows the track the URL asks for, and the first main one for a track the line doesn't have", async () => {
        const asked = await mountSection("/trojmiasto/timetable/lines/l6?track=t1");
        expect(pressed(asked.wrapper)).toEqual(["Jelitkowo"]);
        expect(railStops(asked.wrapper)[0]).toBe("Łostowice");

        const unknown = await mountSection("/trojmiasto/timetable/lines/l6?track=gone");
        expect(pressed(unknown.wrapper)).toEqual(["Łostowice"]);
        expect(unknown.router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/lines/l6?track=gone");
    });

    it("puts the track picked in the URL without adding to the history", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable");
        await router.push("/trojmiasto/timetable/lines/l6");
        await flushPromises();

        await direction(wrapper).findAll("button[aria-pressed]")[1].trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ track: "t1" });
        expect(pressed(wrapper)).toEqual(["Jelitkowo"]);

        router.back();
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable");
    });

    it("folds the side tracks into a menu, picking one presses no direction and marks the menu", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable");
        await router.push("/trojmiasto/timetable/lines/l6");
        await flushPromises();

        expect(overflow(wrapper).attributes("aria-label")).toBe("Inne przebiegi");
        expect(menu(wrapper)).toEqual([]);

        await overflow(wrapper).trigger("click");
        expect(menu(wrapper).map(item => item.text())).toEqual(["Łostowice → Wrzeszcz"]);

        await menu(wrapper)[0].trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ track: "t3" });
        expect(menu(wrapper)).toEqual([]);
        expect(pressed(wrapper)).toEqual([]);
        expect(overflow(wrapper).attributes("aria-label")).toBe("Inne przebiegi: Łostowice → Wrzeszcz");
        expect(railStops(wrapper)).toEqual(["Łostowice", "Brama Wyżynna", "Wrzeszcz przystanek końcowy"]);

        router.back();
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable");
    });

    it("shows a side track the URL asks for as the menu's choice", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l6?track=t3");

        expect(pressed(wrapper)).toEqual([]);
        expect(overflow(wrapper).attributes("aria-label")).toBe("Inne przebiegi: Łostowice → Wrzeszcz");

        await overflow(wrapper).trigger("click");
        expect(menu(wrapper).map(item => item.attributes("aria-current"))).toEqual(["true"]);
    });

    it("has no menu for a line without side tracks", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l8");

        expect(segments(wrapper)).toEqual(["Jelitkowo"]);
        expect(overflow(wrapper).exists()).toBe(false);
    });

    it("stays next to a stop opened on the route, marking it current", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/lines/l6");

        await rail(wrapper).findAll("a")[1].trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/b/lines/l6?track=t2");
        expect(wrapper.find(".stop-page").text()).toBe("b");
        expect(requests("v1_line_details")).toHaveLength(1);
        expect(
            rail(wrapper)
                .findAll("a")
                .map(link => link.attributes("aria-current")),
        ).toEqual([undefined, "page"]);
    });

    it("shows how long the ride takes from the line's first stop while no stop is open", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l6?track=t1&date=2026-11-20");

        expect(railTimes(wrapper)).toEqual(["", "dojazd 2 min", "dojazd 8 min", "dojazd 15 min"]);
        expect(requests("v1_track_stops_in_track").at(-1)?.[1]).toMatchObject({
            params: { track: "t1" },
            query: { include: "travel-time", date: "2026-11-20" },
        });
    });

    it("shows the times from the open stop, and washes out the earlier stops with their time to it", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/s1/lines/l6?track=t1");

        expect(railTimes(wrapper)).toEqual([
            "stąd do otwartego przystanku 2 min (before)",
            "",
            "dojazd 6 min",
            "dojazd 13 min",
        ]);
    });

    it("moves to the stop across the street when the direction is switched with a stop open", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/lines/l9");
        await router.push("/trojmiasto/timetable/z1/lines/l9?track=t9");
        await flushPromises();

        await direction(wrapper).findAll("button[aria-pressed]")[1].trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/z2/lines/l9?track=t10");
        expect(pressed(wrapper)).toEqual(["Oliwa"]);
        expect(wrapper.find(".stop-page").text()).toBe("z2");
        expect(rail(wrapper).find("a[aria-current=page]").text()).toBe("Zaspa");

        router.back();
        await flushPromises();
        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/lines/l9");
    });

    it("opens a line by its slug, asking for its tracks by its id, and replaces a URL naming it by its id", async () => {
        const slugged = { ...eight, slug: "osiem" };
        get.mockImplementation((endpoint: string, options: { params?: { line?: string } }) =>
            endpoint === "v1_line_details" && ["l8", "osiem"].includes(options.params?.line ?? "")
                ? Promise.resolve({ data: slugged })
                : answer(endpoint, options as never),
        );

        const bySlug = await mountSection("/trojmiasto/timetable/lines/osiem");
        expect(bySlug.router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/lines/osiem");
        expect(requests("v1_track_list").map(([, { query }]) => query.line)).toEqual(["l8"]);

        get.mockClear();
        const byId = await mountSection("/trojmiasto/timetable/lines/l8");
        expect(byId.router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/lines/osiem");
        // the same line isn't asked for again
        expect(requests("v1_line_details")).toHaveLength(1);
    });

    it("replaces a URL naming the line by a slug it had before it was renamed with its slug URL", async () => {
        const renamed = { ...eight, slug: "osiem" };
        get.mockImplementation((endpoint: string, options: { params?: { line?: string } }) =>
            endpoint === "v1_line_details" && options.params?.line === "eight"
                ? Promise.resolve({ data: renamed })
                : answer(endpoint, options as never),
        );

        const { router } = await mountSection("/trojmiasto/timetable/lines/eight?track=t8");
        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/lines/osiem?track=t8");
        expect(requests("v1_line_details")).toHaveLength(1);
    });

    it("names the stops by their slugs, also the one across the street", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/zaspa-01/lines/l7?track=t7a");

        expect(rail(wrapper).find("a[aria-current=page]").text()).toBe("Zaspa");
        expect(railLinks(wrapper)).toEqual(["/trojmiasto/timetable/zaspa-01/lines/l7?track=t7a"]);

        await direction(wrapper).findAll("button[aria-pressed]")[1].trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/zaspa-02/lines/l7?track=t7b");
    });

    it("keeps the open stop when the other direction doesn't come by", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/p1/lines/l9?track=t9");

        await direction(wrapper).findAll("button[aria-pressed]")[1].trigger("click");
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe("/trojmiasto/timetable/p1/lines/l9?track=t10");
        expect(pressed(wrapper)).toEqual(["Oliwa"]);
        expect(wrapper.find(".stop-page").text()).toBe("p1");
    });

    it("shows a track through the open stop when the URL names none", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/s1/lines/l6");

        expect(pressed(wrapper)).toEqual(["Jelitkowo"]);
        expect(rail(wrapper).find("a[aria-current=page]").attributes("href")).toBe(
            "/trojmiasto/timetable/s1/lines/l6?track=t1",
        );
    });

    it("asks to pick a stop on the line's route while none is open", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l6");

        expect(wrapper.text()).toContain("Wybierz przystanek na trasie linii 6");
    });

    it("stays next to the stop opened from it, whichever lines are shown, until the search is opened", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/lines/l6");
        const page = wrapper.findComponent(TimetableLinePage);

        for (const path of ["s1/lines/l6", "s1/lines/l6,l8", "s1/lines/l8", "s1"]) {
            await router.push(`/trojmiasto/timetable/${path}`);
            await flushPromises();

            expect(wrapper.find(".stop-page").text()).toBe("s1");
            // the same page, still the line it was opened for
            expect(wrapper.findComponent(TimetableLinePage).vm.$.uid).toBe(page.vm.$.uid);
            expect(segments(wrapper)).toEqual(["Łostowice", "Jelitkowo"]);
        }

        await router.push("/trojmiasto/timetable");
        await flushPromises();

        expect(wrapper.findComponent(TimetableLinePage).exists()).toBe(false);
        expect(wrapper.findComponent({ name: "TimetableStartPage" }).exists()).toBe(true);
    });

    it("says when the line doesn't exist", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/gone");

        expect(wrapper.text()).toContain("Nie znaleziono linii");
        expect(rail(wrapper).exists()).toBe(false);
    });

    it("says when the line has no tracks", async () => {
        const { wrapper } = await mountSection("/trojmiasto/timetable/lines/l0");

        expect(wrapper.find("h1").text()).toBe("Rozkład linii 0");
        expect(wrapper.text()).toContain("Ta linia nie ma żadnej trasy");
        expect(rail(wrapper).exists()).toBe(false);
    });

    it("keeps the route shown, busy, while the next line loads, so the page doesn't shrink", async () => {
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/lines/l8");
        get.mockImplementation((endpoint: string, options: { params?: { line?: string } }) =>
            endpoint === "v1_line_details" ? new Promise(() => {}) : answer(endpoint, options),
        );

        await router.push("/trojmiasto/timetable/lines/l6");
        await flushPromises();

        expect(railStops(wrapper)).toEqual(["Wrzeszcz", "Jelitkowo przystanek końcowy"]);
        expect(wrapper.find("[aria-busy=true]").exists()).toBe(true);
    });

    it("is busy until the line arrives, and drops a late answer for the previous line", async () => {
        let answerSix: () => void = () => {};
        get.mockImplementation((endpoint: string, options: { params?: { line?: string } }) =>
            endpoint === "v1_line_details" && options.params?.line === "l6"
                ? new Promise(resolve => (answerSix = () => resolve({ data: six })))
                : answer(endpoint, options),
        );
        const { wrapper, router } = await mountSection("/trojmiasto/timetable/lines/l6");

        expect(wrapper.find("[aria-busy=true]").exists()).toBe(true);

        await router.push("/trojmiasto/timetable/lines/l8");
        await flushPromises();
        answerSix();
        await flushPromises();

        expect(wrapper.find("h1").text()).toBe("Rozkład linii 8");
        expect(railStops(wrapper)).toEqual(["Wrzeszcz", "Jelitkowo przystanek końcowy"]);
        expect(wrapper.find("[aria-busy=true]").exists()).toBe(false);
    });
});
