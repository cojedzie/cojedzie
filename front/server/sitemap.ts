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

import fs from "fs";
import path from "path";
import readline from "readline";
import { pipeline, Readable } from "stream";
import { SitemapStream } from "sitemap";
import { ApiClient } from "./api";

/** How many entities the API returns in a page at most */
const PAGE = { stops: 100, lines: 1000 };

/** The path of a page of a provider's timetable: the search, a stop (`piotrkowska-02`) or a line (`lines/n1`) */
export function timetablePath(provider: string, ...segments: string[]): string {
    return ["", provider, "timetable", ...segments].map(encodeURIComponent).join("/");
}

/** The robots.txt allowing everything and pointing to the sitemaps of the providers */
export function buildRobots(origin: string, providers: string[]): string {
    const sitemaps = providers.map(
        provider => `Sitemap: ${new URL(`/${encodeURIComponent(provider)}/sitemap.xml`, origin)}`,
    );

    return ["User-agent: *", "Allow: /", ...sitemaps, ""].join("\n");
}

/** The ids of the providers the API knows */
export async function fetchProviderIds(client: ApiClient): Promise<string[]> {
    const { data } = await client.get("v1_provider_list", { version: "^1.0" });

    return data.map(({ id }) => id);
}

/** All the entities of a listing, page after page */
async function* paginate<T>(page: (range: { limit: number; offset: number }) => Promise<T[]>, limit: number) {
    for (let offset = 0; ; offset += limit) {
        const entities = await page({ limit, offset });

        yield* entities;

        if (entities.length < limit) {
            return;
        }
    }
}

/**
 * A kind of pages a provider has that a search engine should know. A sitemap is the paths its sources list one after
 * another, so a new kind of pages (vehicles, stop lists, ...) is a new source, not a change of the generator.
 */
export interface SitemapSource {
    paths(client: ApiClient, provider: string): AsyncIterable<string>;
}

/** The timetable search */
export const timetableSearch: SitemapSource = {
    async *paths(_client, provider) {
        yield timetablePath(provider);
    },
};

/**
 * The stops by their slug. An entity without one (a not-yet-reimported row, a node without slugs) is left out on
 * purpose: its id URL redirects to the slug one, so listing it would only hand crawlers a redirect.
 */
export const stops: SitemapSource = {
    async *paths(client, provider) {
        const list = ({ limit, offset }) =>
            client
                .get("v1_stop_list", { params: { provider }, query: { limit, offset }, version: "^1.0" })
                .then(({ data }) => data);

        for await (const { slug } of paginate(list, PAGE.stops)) {
            if (slug) {
                yield timetablePath(provider, slug);
            }
        }
    },
};

/** The lines by their slug, left out without one for the reason the stops are */
export const lines: SitemapSource = {
    async *paths(client, provider) {
        const list = ({ limit, offset }) =>
            client
                .get("v1_line_list", { params: { provider }, query: { limit, offset }, version: "^1.0" })
                .then(({ data }) => data);

        for await (const { slug } of paginate(list, PAGE.lines)) {
            if (slug) {
                yield timetablePath(provider, "lines", slug);
            }
        }
    },
};

export const defaultSources: SitemapSource[] = [timetableSearch, stops, lines];

/**
 * The sitemaps of the providers, kept on disk as the paths of their pages, a line each. Building one takes a lot of
 * requests, so it is done in the background and never on a request: the new file replaces the old one only when
 * complete, and serving streams it, so the memory use stays flat. The address of the pages is the one of the request.
 */
export class Sitemaps {
    private refreshing: Promise<void> | null = null;
    private generated = false;

    constructor(
        private readonly client: ApiClient,
        private readonly directory: string,
        private readonly sources: SitemapSource[] = defaultSources,
    ) {}

    private file(provider: string): string {
        return path.join(this.directory, `${encodeURIComponent(provider)}.txt`);
    }

    /** Whether the sitemaps were built at least once; before it a missing one may only be not yet ready */
    get ready(): boolean {
        return this.generated;
    }

    /** Builds the sitemap of every provider the API knows; a provider that fails keeps its previous sitemap */
    refresh(): Promise<void> {
        return (this.refreshing ??= this.build().finally(() => (this.refreshing = null)));
    }

    private async build(): Promise<void> {
        await fs.promises.mkdir(this.directory, { recursive: true });

        for (const provider of await fetchProviderIds(this.client)) {
            const target = this.file(provider);
            const temporary = `${target}.${process.pid}.tmp`;

            try {
                const output = fs.createWriteStream(temporary);

                for (const source of this.sources) {
                    for await (const location of source.paths(this.client, provider)) {
                        if (!output.write(`${location}\n`)) {
                            await new Promise(resolve => output.once("drain", resolve));
                        }
                    }
                }

                await new Promise<void>((resolve, reject) =>
                    output.end((error?: Error) => (error ? reject(error) : resolve())),
                );
                await fs.promises.rename(temporary, target);
            } catch (error) {
                await fs.promises.rm(temporary, { force: true });
                console.error(`Problem with generating sitemap for ${provider}: ${error.message}`);
            }
        }

        this.generated = true;
    }

    /** The sitemap of the provider as XML with absolute URLs, or null when there isn't one */
    open(provider: string, origin: string): Readable | null {
        const file = this.file(provider);

        if (!fs.existsSync(file)) {
            return null;
        }

        const lines = readline.createInterface({ input: fs.createReadStream(file), crlfDelay: Infinity });
        const urls = Readable.from(
            (async function* () {
                for await (const url of lines) {
                    yield { url };
                }
            })(),
        );

        return pipeline(urls, new SitemapStream({ hostname: origin }), () => {});
    }
}
