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

import { defineStore } from "pinia";
import { ref } from "vue";
import { storages } from "@/stores/persistence/storages";
import { recentTimetableKey, type RecentTimetable } from "@/timetable";

/** How many timetables are kept per provider; the start page shows fewer */
export const RECENT_TIMETABLES_KEPT = 10;

// the timetables opened on this device, the latest first, per provider, as stops and lines are a provider's own
export const useRecentTimetablesStore = defineStore(
    "recent-timetables",
    () => {
        const entries = ref<Record<string, RecentTimetable[]>>({});

        /** The timetable opened from the list itself, which keeps its place there */
        let keeping: string | null = null;

        function of(provider: string): RecentTimetable[] {
            return entries.value[provider] ?? [];
        }

        /** The timetable opened next is the entry, opened from the list: it stays where it is */
        function keepPlace(entry: RecentTimetable) {
            keeping = recentTimetableKey(entry);
        }

        /** A timetable was opened: it becomes the latest, unless it was opened from the list */
        function record(provider: string, entry: RecentTimetable) {
            const key = recentTimetableKey(entry);
            const kept = keeping === key;
            keeping = null;

            // saved as plain data, whatever the page holds it in
            const saved = JSON.parse(JSON.stringify(entry)) as RecentTimetable;
            const current = entries.value[provider] ?? [];
            const index = current.findIndex(known => recentTimetableKey(known) === key);

            // what is known of the stop and the lines is refreshed either way
            const updated =
                kept && index !== -1
                    ? current.map((known, at) => (at === index ? saved : known))
                    : [saved, ...current.filter((_, at) => at !== index)].slice(0, RECENT_TIMETABLES_KEPT);

            entries.value = { ...entries.value, [provider]: updated };
        }

        return { entries, of, keepPlace, record };
    },
    {
        persist: {
            key: "recent-timetables",
            storage: storages.local,
            pick: state => ({ entries: state.entries }),
        },
    },
);
