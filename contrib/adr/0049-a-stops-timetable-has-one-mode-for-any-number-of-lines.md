# 0049. A stop's timetable has one mode for any number of lines, its side column follows the way in

- **Status:** Accepted
- **Date:** 2026-12-30
- **Applies to:** `front/src/routes.ts`, `front/src/pages/TimetablePage.vue`, `front/src/pages/StopTimetablePage.vue`,
  `front/src/pages/TimetableLinePage.vue`, `front/src/timetable/page.ts`

## Context

A stop's timetable can be limited to lines (#313). It used to come in two modes: one line (`/:stop/lines/8`, a route
of its own with the line's route as its side view, the trail "Rozkład › Linia 8 › stop", no grouping switch, hour
rows by default) and several lines (`/:stop/lines/2,8`, the search on the side, "Rozkład › stop", a grouping switch, a
list by default). Ticking a second line, or a shift/ctrl click, switched between them, so the page changed around the
rider while only the lines should have (#327). The side column is the hard part: with one line the line's route next
to the stop is useful, with several there is no one route to show.

## Considered options

1. **Two routes, the side view declared by each** (as before). Rejected: the number of lines decides the page's
   shape, which is what riders found confusing.
2. **One route, the side column decided by the number of lines.** Rejected: the same swap, only computed in the
   layout instead of the router.
3. **One route, the side column decided by how the rider got there** (chosen). A line's page keeps its route next to
   the stops opened from it whichever lines are ticked later; the search stays next to a stop opened from it; a stop
   opened afresh shows the route when its URL names exactly one line, otherwise the search.
4. **The side column in the URL** (a query naming the line whose route is shown). Rejected for now: one more thing in
   every shared link, for a choice riders don't make explicitly.

## Decision

- One route, `timetable-stop-lines` (`/:provider/timetable/:stop/lines/:lines`), serves a stop limited to one line or
  several; `timetable-stop` is the whole stop. Both have the same crumb, parent and controls: the heading names the
  lines with the line picker, the grouping switch is always there and the default view is hour rows.
- The layout, not the router, decides the side column: `timetableSideLine(route, shown)` gives the line whose route it
  shows, or `null` for the search, from the route and what the column showed before. The routes have no `side` view.
- What the side column shows is kept in the layout's memory only, not in the URL; reloading or opening a link applies
  the rule for a stop opened afresh.

## Consequences

- Changing the lines keeps the side column, the trail and the controls as they were.
- The line page can show another line than the ones the stop shows (opened on line 8, then 2 and 11 ticked); it takes
  its line as a prop.
- From the search on a desktop, a stop limited to one line has no way to that line's route but the line itself; a
  phone has "Trasa" next to the heading. The rule is a first version, to be revised after use.
- Back and Forward within the section follow the same rule as links, so they may show the search where the route was
  shown before, and the other way round.

## Compliance

- Routes of a stop's timetable don't depend on the number of lines: no route or view is chosen by counting them.
- The side column of the timetable is chosen only by `timetableSideLine`; no route declares a `side` view.
- The trail of a stop's timetable is the same for any lines: `Rozkład › stop`.
