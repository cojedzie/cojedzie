// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { createPinia, setActivePinia } from "pinia";
import { createApp, nextTick } from "vue";
import { Temporal } from "@/time";
import type { Line, Stop } from "@/model";
import { persistence, flushPersistence } from "@/stores/persistence/plugin";
import { replaceStorages } from "@/stores/persistence/storages";
import { useFavouritesStore } from "@/stores/favourites";
import { useDeparturesSettingsStore } from "@/stores/departures-settings";
import { useMessagesSettingsStore } from "@/stores/messages-settings";
import { useHistoryStore } from "@/stores/history";
import { useRecentTimetablesStore } from "@/stores/recent-timetables";
import { useSelectionStore } from "@/stores/selection";
import { useTimetableSettingsStore } from "@/stores/timetable-settings";

// Users' saved data has this shape, so the stores must keep reading and writing it.

const stop = { id: "1", name: "Brama Wyżynna", group: "Brama Wyżynna", $type: "vnd.cojedzie.stop" } as Stop;

function saved(key: string) {
    return JSON.parse(window.localStorage.getItem(key));
}

// Saving starts once the store has loaded, and it is queued after the change is flushed.
async function change<T extends { $hydrated: Promise<void> }>(store: T, update: (store: T) => void) {
    await store.$hydrated;
    update(store);
    await nextTick();
    await flushPersistence();
}

describe("persisted store format", () => {
    beforeEach(() => {
        window.localStorage.clear();
        window.sessionStorage.clear();
        replaceStorages();

        const pinia = createPinia();
        pinia.use(persistence());
        createApp({}).use(pinia);
        setActivePinia(pinia);
    });

    afterEach(() => window.localStorage.clear());

    it("saves favourites under the favourites key", async () => {
        await change(useFavouritesStore(), store => store.add({ id: "a", name: "Home", stops: [stop] }));

        expect(saved("favourites")).toEqual({ favourites: [{ id: "a", name: "Home", stops: [stop] }] });
    });

    it("saves departures settings as a flat object", async () => {
        await change(useDeparturesSettingsStore(), store =>
            store.update({ autorefresh: false, autorefreshInterval: 20 }),
        );

        expect(saved("departures-settings")).toEqual({
            autorefresh: false,
            autorefreshInterval: 20,
            displayedEntriesCount: 10,
            relativeTimes: false,
            relativeTimesForScheduled: true,
            relativeTimesLimit: 40,
            relativeTimesLimitEnabled: true,
        });
    });

    it("saves messages settings as a flat object", async () => {
        await change(useMessagesSettingsStore(), store => store.update({ displayedEntriesCount: 3 }));

        expect(saved("messages-settings")).toEqual({
            autorefresh: true,
            autorefreshInterval: 60,
            displayedEntriesCount: 3,
        });
    });

    it("saves timetable settings as a flat object", async () => {
        await change(useTimetableSettingsStore(), store => store.update({ grouping: "combined" }));

        expect(saved("timetable-settings")).toEqual({ view: null, grouping: "combined" });
    });

    it("saves history entries with ISO dates and the settings", async () => {
        await change(useHistoryStore(), history => {
            history.saveSettings({ maxEntries: 5 });
            history.push({ stop, date: Temporal.Instant.from("2026-10-31T08:00:00Z") });
        });

        expect(saved("history")).toEqual({
            entries: [{ stop, date: "2026-10-31T08:00:00.000Z" }],
            settings: { maxEntries: 5 },
        });
    });

    it("saves the recent timetables per provider, as stops and lines with their directions", async () => {
        const line = {
            id: "l2",
            symbol: "2",
            type: "tram",
            night: false,
            fast: false,
            $type: "vnd.cojedzie.line",
        } as Line;

        await change(useRecentTimetablesStore(), store => {
            store.record("trojmiasto", { stops: [stop], lines: [] });
            store.record("trojmiasto", { stops: [stop], lines: [{ line, direction: "Oliwa" }] });
        });

        expect(saved("recent-timetables")).toEqual({
            entries: {
                trojmiasto: [
                    { stops: [stop], lines: [{ line, direction: "Oliwa" }] },
                    { stops: [stop], lines: [] },
                ],
            },
        });
    });

    it("saves the selected stops under the selection key in the session", async () => {
        await change(useSelectionStore(), store => store.add(stop));

        expect(JSON.parse(window.sessionStorage.getItem("selection"))).toEqual({ stops: [stop] });
    });
});
