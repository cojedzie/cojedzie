# 0048. Renamed stops and lines keep their former slugs as aliases

- **Status:** Accepted
- **Date:** 2026-12-30
- **Applies to:** `api/src/DataImport/TableSlugs.php`, `api/src/Entity/*SlugAliasEntity.php`,
  `api/src/Filter/Handler/Database/SlugOrIdDatabaseHandler.php`, `api/src/DataImport/StaleDataCollector.php`,
  `front/src/timetable/page.ts`, the timetable's stop and line pages

## Context

[ADR 0045](0045-stops-are-addressed-by-slugs-unique-within-a-provider.md) names stops and lines in URLs by slugs made
at import, and leaves resolving former slugs to #300: a slug changes when its stop is renamed upstream, or when a clash
appears or goes, and links with the old one (bookmarks, shared links, indexed pages) would otherwise end in a 404.
A former slug may later become another stop's current slug, and a renamed stop may be renamed again.

## Considered options

1. **A list of former slugs on the stop or line** (a JSON column). No new table, but a lookup can't use an index, and
   nothing keeps two rows from claiming the same former slug.
2. **An alias table per slugged table, keyed by the provider-scoped slug** (chosen): `stop_slug_alias` and
   `line_slug_alias`, id `<provider>::<slug>` (like entity ids), pointing to the row. A slug is an alias of one row at
   most, looked up by its primary key.
3. **One alias table for every entity**, with the table's name in a column. One table, but no foreign key to the row,
   so nothing removes an alias with its stop.

## Decision

When `TableSlugs` changes a row's slug, the slug it had becomes an alias of that row, replacing an alias of the same
slug another row had: a former slug names the row that had it last. The aliases of a row are removed with it, by the
foreign key's cascade and, as SQLite doesn't enforce foreign keys here, by `StaleDataCollector` removing aliases whose
row is gone; nothing else removes them.

A record is looked up (`SlugOrIdConstraint`) by its current slug, then by a former slug, then by its id: a current
slug always wins, and a former slug wins over an id that looks the same, for the same reason a slug does (a line's
symbol can equal another line's id, and the URLs the frontend makes name slugs). Taking former slugs is a new
capability of the details endpoints, so `v1_stop_details` is 1.4 and `v1_line_details` 1.2, and the frontend requires
them.

The frontend replaces a URL naming a stop or a line by a former slug with its current slug URL, in place, as it does
for ids. A stop page's lines are matched with the stop's lines in the browser, so the params naming none of them are
asked of `v1_line_details`, which tells the line a former slug names, before the timetable is fetched.

## Consequences

- Links keep working across renames and clash changes until the stop or line is collected as stale data
  ([ADR 0038](0038-stale-data-is-collected-by-retention-and-validity-with-a-grace.md)).
- A former slug taken over as another row's current slug names that row; when that row is renamed too, the slug names
  it as an alias, not the row that had it first.
- Changing how slugs are made is now possible without breaking links: the next import turns every changed slug into
  an alias.
- A stop page whose lines are named by unknown params asks the API once per such param.

## Compliance

- Slug aliases are written only by `TableSlugs`, in the importer's transaction; a slugged table has a
  `<table>_slug_alias` table with an id `<provider>::<slug>` and a `<table>_id` foreign key with `ON DELETE CASCADE`.
- `StaleDataCollector` lists every slugged table in `SLUG_ALIASES`.
- Lookups by slug go through `SlugOrIdConstraint`, whose repositories pass the alias entity as `slugAliases`.
- Frontend pages resolve line params with `lineParams`, `lineIds` and `canonicalLineParams`, passing the former slugs
  the API resolved.
