# 0050. A multi-stop timetable lists its stops in the URL

- **Status:** Accepted
- **Date:** 2026-12-30
- **Applies to:** `front/src/routes.ts`, `front/src/timetable/page.ts`, `front/src/timetable/fetch.ts`,
  `front/src/pages/TimetablePage.vue`, `front/src/pages/StopTimetablePage.vue`

## Context

A rider wants one timetable of several stops near each other, e.g. a tram stop and a bus stop either of which gets
them home (#159). A stop group only collects stops sharing a name, often with opposite directions, so it doesn't fit.
A timetable's view lives in its URL (#216): the lines it is limited to are a path segment (ADR 0049), nothing is
saved, and links reproduce the view. The API already takes several stops in one timetable request.

## Considered options

1. **The stops in the URL, separated by commas** (`/:provider/timetable/piotrkowska-01,piotrkowska-03`). Ad hoc, a
   link reproduces it, a single stop keeps its URL, and the routes stay as they are; the URL grows with the stops.
2. **A saved combination, named by an id.** Short URLs and a name for the combination, but it needs storage and an
   account or local state, and a shared link means nothing to someone without it. Saved combinations are stop sets
   (#254), which can open as option 1.
3. **The stops in a query (`?stop=a&stop=b`).** Keeps one stop in the path, but makes the stops something other
   than the page they are on, unlike the lines (ADR 0049).

## Decision

A timetable of several stops names them in its `:stop` segment, separated by commas, each by its slug as for a
single stop (ADR 0045), in the order they were chosen; the lines segment (`/lines/2,8`) limits all of them. Nothing
about the combination is saved. The frontend asks for the day of all the stops in one request, and shows the stops
it finds when some of them are missing.

## Consequences

- One route, one page and one crumb serve one stop and several; the crumb of several says how many ("2 przystanki").
- Every place that reads the route's `:stop` reads a list (`timetableStopsFromParams`), and links that change the
  lines or the day keep all the stops.
- A canonical URL of several stops lists them; search engines index such a page only when it is linked.
- The line page next to a multi-stop timetable marks no open stop on its rail.

## Compliance

- The stops of a timetable are read from the route with `timetableStopsFromParams` and written with
  `stopLinesRoute`; nothing outside `src/timetable/page.ts` splits or joins `:stop` itself.
- No route or view is chosen by counting the stops.
- A stop missing from the provider's data leaves the others shown.
