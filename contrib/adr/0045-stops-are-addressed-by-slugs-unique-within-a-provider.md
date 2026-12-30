# 0045. Stops are addressed by slugs unique within a provider

- **Status:** Accepted
- **Date:** 2026-12-13
- **Applies to:** `api/src/Service/Slugger.php`, `api/src/DataImport/TableSlugs.php`, `api/src/Filter/**/SlugOrId*`,
  stop importers, `front/src/model/stop.ts`, `front/src/timetable/page.ts`, the timetable's pages and links

## Context

Timetable URLs named stops by their provider-local id (`/trojmiasto/timetable/stops/14950`), which tells neither a
rider nor a search engine what the page is about (#296). Names alone don't identify a stop: a stop has a variant per
direction ("Piotrkowska 02"), and ZTM has 31 pairs of stops with the same name and variant (streets of the same name in
Gdańsk and Gdynia, 2026-10-28). URLs get bookmarked and indexed, so how a slug is made is hard to change later; lines
are to get slugs the same way (#299), and renamed stops are to keep their former slugs as aliases (#300).

## Considered options

1. **Slug and id together in the URL** (`/stops/14950-piotrkowska-02`). Always unique and needs no storage, but the
   id stays in every URL and a renamed stop's old links need the same redirect anyway.
2. **Slug computed on request, not stored.** No migration, but looking a stop up by slug means slugging every stop of
   the provider, and clashes can only be settled against all of them anyway.
3. **A stored slug, unique within the provider, made at import from the name and variant; clashes settled by id**
   (chosen).

## Decision

A stop's slug is its name and variant (the name alone without a variant) in ASCII lowercase, words separated by
dashes, Polish letters transliterated (`Service\Slugger`). It is stored on the stop, unique per provider (index on
`provider_id, slug`), and made at import for **all** the provider's stops at once (`DataImport\TableSlugs`): of the
stops sharing a slug, the first by provider-local id in natural order keeps it and the others get the lowest free
numeric suffix from 2, skipping slugs other stops have of their own. The same stored stops always give the same slugs.
The column is nullable; a migration adding slugs fills them with the same code.

A stop's page is `/:provider/timetable/:stop`, on the same URL level as the line pages under
`/:provider/timetable/lines/:line`, which riders read as "the timetable on a stop" and keep short. So `lines` is a
reserved slug: no stop gets it, the stop that would takes the next suffix (`lines-2`) by the same tie-break, and the
router matches the static `lines` before a stop. A stop named "Lines" would otherwise make
`/:provider/timetable/lines/…` ambiguous. Another word the timetable puts at that level has to be reserved the same way,
before its routes ship.

The API looks a record up by slug first, then by id (`SlugOrIdConstraint`), since a slug can look like an id. It
returns `slug` on the DTO and keys by id everywhere else. Taking a slug is a new capability of the endpoint, so its
version is bumped and the frontend requires it.

The frontend names a stop by its slug in every URL, falling back to its id when a node gives none (`stopParam`), and
a stop page opened by anything else than that replaces its URL in place (`router.replace`, query kept, no history
entry) once the stop is loaded.

## Consequences

- A slug can change: when the stop is renamed, or when a clash appears or goes (a stop missing from the feed holds its
  slug until stale data is collected). Slugs are for URLs, never keys; former slugs resolve as aliases, see
  [ADR 0048](0048-renamed-stops-and-lines-keep-their-former-slugs-as-aliases.md).
- Old id links keep working and end up on the slug URL.
- Requests about a stop other than its details take its id, so the stop page asks for the details first and the rest
  after them.
- Changing how slugs are made changes public URLs; it needs the aliases of #300 first.

## Compliance

- Slugs are made by `Slugger` and written by `TableSlugs` for the whole provider, in the importer's transaction; no
  importer writes a slug column directly.
- Every static segment the timetable's routes put next to `:stop` is a reserved stop slug in `TableSlugs`.
- A slug column is nullable and unique on `(provider_id, slug)`; its migration fills it for existing rows.
- An endpoint that takes a slug resolves it with `SlugOrIdConstraint` (slug first) and bumps its version.
- Frontend links to stop pages name the stop with `stopParam`; comparisons of a stop with the route's `:stop` use
  `isStopParam`; nothing else builds a stop page URL from `stop.id`.
