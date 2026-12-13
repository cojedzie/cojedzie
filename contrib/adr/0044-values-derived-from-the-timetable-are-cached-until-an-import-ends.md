# 0044. Values derived from the timetable are cached until an import ends

- **Status:** Accepted
- **Date:** 2026-12-13
- **Applies to:** `api/config/packages/cache.yaml`, `api/src/Service/TravelTimes.php`,
  `api/src/Controller/Api/v1/Track*Controller.php`

## Context

Travel times (#217) are the median over a day's planned trips of a track: computing them reads every trip stop of the
track's day, a few thousand rows for a long line. The frontend asks for them each time a rider opens a line or picks
another direction or day, and every rider asks for the same few tracks and days. The timetable they come from only
changes when an import writes it, at most a few times a day. The API had no response cache; its only cache pool kept
the Sentry check-ins of running imports in Redis. One import (`app:update`, the graph of ADR 0026) writes every
provider; there is no per-provider import.

## Considered options

1. **Compute on every request.** Simple, always fresh, but repeats the same work for every rider and direction.
2. **Store travel times in a table, written by the importer.** Fresh right after the import and cheap to read, but
   every importer of trips would have to fill it for every track and day, and the schema would hold a value that is
   only a summary of others.
3. **Cache with a fixed lifetime only.** No coupling to the import, but a lifetime short enough to pick up a changed
   timetable soon recomputes all day long, and a long one shows stale times after an import.
4. **Cache in a tag-aware Redis pool, tagged with the provider, invalidated when an import ends** (chosen), with a
   lifetime of a few days as a fallback and HTTP caching on top.

## Decision

We will cache values derived from the imported timetable in tag-aware cache pools on Redis (`COJEDZIE_REDIS_URL`,
an array adapter with tags in the test env), keyed by what they are computed from (for travel times: provider, track
and service day) and tagged with the provider's identifier (`provider.<identifier>`). When an import ends
(`ImportFinishedEvent`), whatever its status, the tags of every provider `ProviderResolver` serves are invalidated:
the import writes all providers, and a failed or superseded one may have written part of a timetable. Empty results
are cached too. Each entry has a fallback lifetime of a few days, for an import end that could not reach Redis.
Responses built from such values say `Cache-Control: public` with a `max-age` short enough for "today" to move on at
midnight (an hour).

## Consequences

- A track's day is computed once per import; the next import's end makes the next request compute it again.
- The cache follows the import, not the stale data collector (ADR 0038): a day collected after it was cached is
  still served until the next import ends. Only past days are collected, which riders rarely ask for.
- With imports per provider later, the listener would invalidate only the providers the import wrote; the tags
  already allow it.
- Browsers and proxies may show a response up to its `max-age` after an import changed it.
- Without Redis the pool only logs warnings and every request computes the values again.

## Compliance

- A cache of values derived from imported data is a tag-aware pool (`cache.adapter.redis_tag_aware`, `tags: true` on
  the array adapter of the test env), its entries tagged with the provider.
- Its tags are invalidated by a listener of `ImportFinishedEvent`, for every status.
- Its keys include the provider and everything the value is computed from (e.g. the date), never "today": a default
  day is resolved before the key is built.
- Responses built from it set `Cache-Control: public, max-age=…`.
