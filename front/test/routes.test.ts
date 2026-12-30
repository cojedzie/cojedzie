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

// @vitest-environment happy-dom
import { describe, expect, it } from "vitest";
import { createMemoryHistory, createRouter } from "vue-router";
import { routes } from "@/routes";
import { stopLinesRoute } from "@/timetable";

const router = createRouter({ routes, history: createMemoryHistory() });
const resolve = (url: string) => {
    const { name, params } = router.resolve(url);
    return { name, params };
};

describe("timetable routes", () => {
    it("open the timetable on a stop, for lines", () => {
        expect(resolve("/trojmiasto/timetable/piotrkowska-02")).toEqual({
            name: "timetable-stop",
            params: { provider: "trojmiasto", stop: "piotrkowska-02" },
        });
        expect(resolve("/trojmiasto/timetable/piotrkowska-02/lines/8")).toEqual({
            name: "timetable-stop-lines",
            params: { provider: "trojmiasto", stop: "piotrkowska-02", lines: "8" },
        });
        expect(resolve("/trojmiasto/timetable/piotrkowska-02/lines/2,8")).toEqual({
            name: "timetable-stop-lines",
            params: { provider: "trojmiasto", stop: "piotrkowska-02", lines: "2,8" },
        });
    });

    it("keep the line pages under `lines`, never a stop", () => {
        expect(resolve("/trojmiasto/timetable/lines/8")).toEqual({
            name: "timetable-line",
            params: { provider: "trojmiasto", line: "8" },
        });
    });

    it("are where the stop's lines lead", () => {
        const url = (lines: string[]) =>
            router.resolve(stopLinesRoute("trojmiasto", "s1", lines, "2026-11-13")).fullPath;

        expect(url([])).toBe("/trojmiasto/timetable/s1?date=2026-11-13");
        expect(url(["8"])).toBe("/trojmiasto/timetable/s1/lines/8?date=2026-11-13");
        expect(url(["2", "8"])).toBe("/trojmiasto/timetable/s1/lines/2,8?date=2026-11-13");
    });
});
