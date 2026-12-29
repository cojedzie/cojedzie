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

import { afterEach, beforeEach, describe, expect, it } from "vitest";
import fs from "fs";
import os from "os";
import path from "path";
import type { ApiClient } from "../server/api";
import {
    buildRobots,
    fetchProviderIds,
    lines,
    SitemapSource,
    Sitemaps,
    stops,
    timetablePath,
    timetableSearch,
} from "../server/sitemap";

const collect = async <T>(iterable: AsyncIterable<T>) => {
    const items: T[] = [];

    for await (const item of iterable) {
        items.push(item);
    }

    return items;
};

type Call = { endpoint: string; options: { params?: { provider: string }; query?: { limit: number; offset: number } } };

/** A fake client: each endpoint answers with what the handler returns for the request, a missing answer is a failure */
const api = (answer: (call: Call) => unknown) => {
    const calls: Call[] = [];
    const client = {
        get: async (endpoint: string, options: Call["options"]) => {
            const call = { endpoint, options };
            const data = answer(call);

            calls.push(call);

            if (data === undefined) {
                throw new Error(`the API responded with 404 for ${endpoint}`);
            }

            return { data };
        },
    } as unknown as ApiClient;

    return { client, calls };
};

describe("buildRobots", () => {
    it("points to the sitemap of each provider", () => {
        expect(buildRobots("https://cojedzie.pl", ["a", "b"])).toContain(
            "Sitemap: https://cojedzie.pl/a/sitemap.xml\nSitemap: https://cojedzie.pl/b/sitemap.xml",
        );
    });
});

describe("timetablePath", () => {
    it("encodes each segment", () => {
        expect(timetablePath("p", "lines", "a b")).toBe("/p/timetable/lines/a%20b");
    });
});

describe("the providers of the API", () => {
    it("are their ids", async () => {
        const { client } = api(({ endpoint }) =>
            endpoint === "v1_provider_list" ? [{ id: "a" }, { id: "b" }] : undefined,
        );

        expect(await fetchProviderIds(client)).toEqual(["a", "b"]);
    });
});

describe("the sources of a sitemap", () => {
    it("list the timetable search", async () => {
        const { client } = api(() => undefined);

        expect(await collect(timetableSearch.paths(client, "p"))).toEqual(["/p/timetable"]);
    });

    it("list the stops with a slug, page after page", async () => {
        const first = Array.from({ length: 100 }, (_, index) => ({ slug: `s${index}` }));
        const { client } = api(({ options }) =>
            options.query.offset === 0 ? first : [{ slug: "last" }, {}, { slug: null }],
        );

        const paths = await collect(stops.paths(client, "p"));

        expect(paths).toHaveLength(101);
        expect(paths).toContain("/p/timetable/last");
    });

    it("list the lines with a slug", async () => {
        const { client } = api(() => [{ slug: "n1" }, { slug: null }]);

        expect(await collect(lines.paths(client, "p"))).toEqual(["/p/timetable/lines/n1"]);
    });
});

describe("Sitemaps", () => {
    let directory: string;

    beforeEach(() => {
        directory = fs.mkdtempSync(path.join(os.tmpdir(), "sitemaps-test-"));
    });

    afterEach(() => fs.rmSync(directory, { recursive: true, force: true }));

    const answers = (failing: string[] = []) =>
        api(({ endpoint, options }) => {
            if (failing.includes(endpoint)) {
                return undefined;
            }

            switch (endpoint) {
                case "v1_provider_list":
                    return [{ id: "p" }, { id: "broken" }];
                case "v1_stop_list":
                    return options.params.provider === "p" ? [{ slug: "a&b" }] : undefined;
                case "v1_line_list":
                    return options.params.provider === "p" ? [{ slug: "n1" }] : undefined;
            }
        });

    const read = async (stream: NodeJS.ReadableStream) => {
        let text = "";

        for await (const chunk of stream) {
            text += chunk;
        }

        return text;
    };

    it("serves the built sitemap with the address of the request", async () => {
        const sitemaps = new Sitemaps(answers().client, directory);

        expect(sitemaps.ready).toBe(false);
        expect(sitemaps.open("p", "https://cojedzie.pl")).toBeNull();

        await sitemaps.refresh();

        const xml = await read(sitemaps.open("p", "https://cojedzie.pl")!);

        expect(sitemaps.ready).toBe(true);
        expect(xml).toContain("<loc>https://cojedzie.pl/p/timetable</loc>");
        expect(xml).toContain("<loc>https://cojedzie.pl/p/timetable/a%26b</loc>");
        expect(xml).toContain("<loc>https://cojedzie.pl/p/timetable/lines/n1</loc>");
        expect(xml.trimEnd().endsWith("</urlset>")).toBe(true);
    });

    it("builds the sitemap of the sources it is given", async () => {
        const vehicles: SitemapSource = {
            async *paths(_client, provider) {
                yield `/${provider}/vehicles`;
            },
        };
        const sitemaps = new Sitemaps(answers().client, directory, [timetableSearch, vehicles]);

        await sitemaps.refresh();

        const xml = await read(sitemaps.open("p", "https://cojedzie.pl")!);

        expect(xml).toContain("<loc>https://cojedzie.pl/p/vehicles</loc>");
        expect(xml).not.toContain("lines/n1");
    });

    it("keeps the previous sitemap of a provider that fails", async () => {
        await new Sitemaps(answers().client, directory).refresh();

        const sitemaps = new Sitemaps(answers(["v1_line_list"]).client, directory);
        await sitemaps.refresh();

        expect(await read(sitemaps.open("p", "https://x")!)).toContain("lines/n1");
        expect(sitemaps.open("broken", "https://x")).toBeNull();
        expect(fs.readdirSync(directory).filter(file => file.endsWith(".tmp"))).toEqual([]);
    });
});
