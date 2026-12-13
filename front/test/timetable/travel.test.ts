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

import { Temporal } from "@/time";
import { describe, expect, it, vi } from "vitest";
import { fetchTravelTimes, relativeTravelTimes } from "@/timetable";

// seconds from the first stop of a track of five stops
const times = [0, 180, 420, 660, 1020];

describe("relative travel times", () => {
    it("measure from the first stop when none is open", () => {
        expect(relativeTravelTimes(times)).toEqual([
            null,
            { minutes: 3, before: false },
            { minutes: 7, before: false },
            { minutes: 11, before: false },
            { minutes: 17, before: false },
        ]);
    });

    it("measure from the open stop to later stops, and from earlier stops to it", () => {
        expect(relativeTravelTimes(times, 2)).toEqual([
            { minutes: 7, before: true },
            { minutes: 4, before: true },
            null,
            { minutes: 4, before: false },
            { minutes: 10, before: false },
        ]);
    });

    it("round to whole minutes", () => {
        expect(relativeTravelTimes([0, 89, 90])).toEqual([
            null,
            { minutes: 1, before: false },
            { minutes: 2, before: false },
        ]);
    });

    it("leave out stops whose time is unknown, and every stop when the open one's is", () => {
        expect(relativeTravelTimes([0, null, 600])).toEqual([null, null, { minutes: 10, before: false }]);
        expect(relativeTravelTimes([0, null, 600], 1)).toEqual([null, null, null]);
        expect(relativeTravelTimes([])).toEqual([]);
    });
});

describe("fetching travel times", () => {
    it("asks for the track's stops with their travel times on the day, and puts them in the track's order", async () => {
        const get = vi.fn(async () => ({
            data: [
                { order: 2, stop: { id: "b" }, travelTime: 300 },
                { order: 1, stop: { id: "a" }, travelTime: 0 },
                { order: 3, stop: { id: "c" }, travelTime: null },
            ],
        }));

        const fetched = await fetchTravelTimes({ get } as never, "t6", Temporal.PlainDate.from("2026-11-16"));

        expect(get).toHaveBeenCalledWith("v1_track_stops_in_track", {
            version: "^1.0",
            params: { track: "t6" },
            query: { include: "travel-time", date: "2026-11-16", limit: 100 },
        });
        expect(fetched).toEqual([0, 300, null]);
    });
});
