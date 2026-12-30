// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { createApp } from "vue";
import type { Line, Stop } from "@/model";
import { MemoryStorage } from "@/stores/persistence/memory";
import { persistence } from "@/stores/persistence/plugin";
import { replaceStorages } from "@/stores/persistence/storages";
import { RECENT_TIMETABLES_KEPT, useRecentTimetablesStore } from "@/stores/recent-timetables";
import type { RecentTimetable } from "@/timetable";

const stop = (id: string) => ({ id, name: `Stop ${id}`, $type: "vnd.cojedzie.stop" }) as Stop;
const line = (id: string) => ({ id, symbol: id, type: "tram", night: false, fast: false }) as Line;

const whole = (id: string): RecentTimetable => ({ stops: [stop(id)], lines: [] });
const withLines = (id: string, ...lines: string[]): RecentTimetable => ({
    stops: [stop(id)],
    lines: lines.map(id => ({ line: line(id) })),
});

const shown = (entries: RecentTimetable[]) =>
    entries.map(({ stops, lines }) => [stops[0].id, ...lines.map(({ line }) => line.id)].join(" "));

function createStore() {
    replaceStorages({ local: new MemoryStorage() });

    const pinia = createPinia();
    pinia.use(persistence());
    createApp({}).use(pinia);
    setActivePinia(pinia);

    return useRecentTimetablesStore();
}

describe("recent timetables store", () => {
    beforeEach(() => replaceStorages());

    it("puts the latest timetable first, the same stop with other lines being another one", () => {
        const store = createStore();

        store.record("trojmiasto", whole("1"));
        store.record("trojmiasto", withLines("1", "2"));
        store.record("trojmiasto", withLines("1", "2", "8"));
        store.record("trojmiasto", withLines("1", "8", "2"));

        expect(shown(store.of("trojmiasto"))).toEqual(["1 8 2", "1 2", "1"]);
    });

    it("keeps each provider's timetables apart", () => {
        const store = createStore();

        store.record("trojmiasto", whole("1"));
        store.record("gzm", whole("2"));

        expect(shown(store.of("trojmiasto"))).toEqual(["1"]);
        expect(shown(store.of("gzm"))).toEqual(["2"]);
        expect(store.of("wroclaw")).toEqual([]);
    });

    it("leaves a timetable opened from the list in its place, refreshing what is known of it", () => {
        const store = createStore();
        store.record("trojmiasto", whole("1"));
        store.record("trojmiasto", whole("2"));

        store.keepPlace(whole("1"));
        store.record("trojmiasto", { stops: [{ ...stop("1"), name: "Renamed" }], lines: [] });

        expect(shown(store.of("trojmiasto"))).toEqual(["2", "1"]);
        expect(store.of("trojmiasto")[1].stops[0].name).toBe("Renamed");

        // only that opening: the next one moves it as any other
        store.record("trojmiasto", whole("1"));
        expect(shown(store.of("trojmiasto"))).toEqual(["1", "2"]);
    });

    it("keeps the latest timetables only", () => {
        const store = createStore();

        for (let id = 0; id < RECENT_TIMETABLES_KEPT + 2; id++) {
            store.record("trojmiasto", whole(`${id}`));
        }

        expect(store.of("trojmiasto")).toHaveLength(RECENT_TIMETABLES_KEPT);
        expect(store.of("trojmiasto")[0].stops[0].id).toBe(`${RECENT_TIMETABLES_KEPT + 1}`);
    });
});
