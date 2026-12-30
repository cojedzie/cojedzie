# Frontend architecture (`front/`)

Vue 3 (every component is `<script setup lang="ts">`), Pinia, vue-router, Leaflet + MapLibre maps (ADR 0016), Tailwind CSS 4
(scoped plain CSS, no Sass), built with Vite into `front/build/public`.
Path alias `@/` → `front/src/`.

## Serving

`front/server/server.ts` is an Express server (compiled with `npm run build:server` to `build/server/server.js`).
It renders the HTML shell (EJS views in `resources/views`), injects runtime config from env
(`COJEDZIE_API`, `COJEDZIE_API_HUB`, `COJEDZIE_MAPTILER_KEY`, `COJEDZIE_GTM`, Sentry settings) and serves
provider manifests. With `COJEDZIE_MODE=development` it mounts Vite as middleware (HMR on port 3001);
otherwise it serves the built assets using Vite's `build/public/.vite/manifest.json` (in a dot-directory, so
`express.static` doesn't serve it and `/manifest.json` stays the web manifest). `/assets/` (the hashed build output)
is served as immutable and never falls through to the page: a missing asset is a 404, because during a rolling
deploy a request can reach a replica of the other version, and a 200 HTML page would be cached as the asset.
There is no service worker: the Workbox one only precached assets and kept serving such poisoned copies (#243), so
`vite-plugin-pwa` now builds a self-destroying `sw.js` that removes it from browsers that installed it, and the
page registers none. Routes use Express 5 (path-to-regexp 8)
syntax: optional parts are braces (`{/:provider}/manifest.json`), wildcards are named (`{/*path}`).

Runtime config reaches components via `composables/useAppConfig`.

Search engines: `/:provider/sitemap.xml` (`server/sitemap.ts`, class `Sitemaps`) lists the pages of a provider that a
crawler should know. The API knows nothing of the frontend's routes, so the server builds it: a sitemap is the paths
that its `SitemapSource`s list one after another (`timetableSearch`, `stops`, `lines`; a new kind of pages, such as
vehicles, is a new source passed to `Sitemaps`). The sources read the API with the app's own typed client
(`StaticClient`, built by `server/api.ts` without load balancing); the compiled server reaches the `@/` imports of
`src` through `server/aliases.ts` (`module-alias`) and `paths` of `server/tsconfig.json`, which is why axios, lodash
and `module-alias` are runtime dependencies. On start and then every `COJEDZIE_SITEMAP_INTERVAL` seconds (6 hours)
the paths are fetched in the background, never on a request, and written a line each to `COJEDZIE_SITEMAP_DIR` (the
system temp directory by default), replacing a provider's file only when complete. A request streams the file through
the `sitemap` package's `SitemapStream` (XML, escaping) with the request's origin, so memory stays flat. Until the
first build finishes a missing sitemap is a 503, after it a 404. Entities without a slug are left out (their id URL
only redirects). `/robots.txt` allows everything and points to
the sitemap of each provider, with the address of the request (the forwarded proto and host headers) or
`COJEDZIE_PUBLIC_URL`. The app is rendered in the browser, so the timetable pages declare
their own `<link rel="canonical">` (the slug URL without `?date=` and `?track=`, a stop limited to several lines is the
stop's) and title through `composables/useDocumentHead`, set by `TimetablePage` once the stop and line are loaded.

Sentry: the browser (`src/sentry.ts`, project `frontend-vue`) is configured from `SENTRY_DSN` and friends passed
through that runtime config; the Express server reports to its own project (`frontend-server`) from
`SENTRY_SERVER_DSN`. `server/instrument.ts` initialises it and must stay the first import of `server.ts`, so Sentry
can instrument Express. Node is 24 in every image and compose service (Sentry SDK 11 needs 20.19+).

## Structure worth knowing

- `src/components/app` — the app shell, see [App shell and navigation](#app-shell-and-navigation).
- `src/api` — typed endpoint map (`endpoints.ts`), HTTP / static / load-balanced clients, load balancer
  (see [API nodes and load balancing](#api-nodes-and-load-balancing)).
- `src/stores` — Pinia setup stores and the persistence layer, see [State](#state-stores-and-persistence).
- `src/composables` — shared logic of components (`useRemoved`, `useIsTouch`, `useService`, `useAppConfig`, ...).
  Nothing is registered globally on the app except directives: those in `src/filters.ts`, and `dragscroll` (from
  `vue-dragscroll`) registered in `src/app.ts`. Components are imported where they are used.
- `src/utils/container.ts` — small service container, accessed via `composables/useService`; tested in
  `front/test/container.test.ts`.
- `src/model` — domain types mirroring the API DTOs.
- `src/timetable` — the timetable's logic, framework-free so the views can be ported to another framework (ESLint
  forbids Vue, Pinia, stores, composables and components there). `fetchTimetableDay(client, { stop, line?, date })`
  takes the API client as an argument, reads every page of a stop's day (`v1_stop_timetable`, pages of 1000) and fills
  in the lines from the stop's tracks, because timetable entries carry only a reference of their line.
  `fetchTimetableDay` takes the stop's tracks as a third argument when the caller already has them
  (`fetchStopTracks`), and `linesOfTracks` lists their lines once each, by symbol (the page's line chips).
  `TIMETABLE_DAY_MODE` (`extended`, provisional) is the only place the day mode is set. Pure builders turn the
  entries into the list (`buildTimetableList`), the list per line (`buildLineLists`, headed by the line's most
  frequent headsign), hour rows per line (`buildLineTimetables`) and combined hour rows (`buildCombinedTimetable`).
  Both per-line builders share one grouping (`byLine`: line order, the main headsign, footnote letters and legend), so
  a line's letters match between the list and hour rows. The main (most frequent) headsign heads the line and gets no
  letter; only the others are lettered, in the order they first run, and listed in the legend. They take the requested date, to mark entries of another service day,
  and the provider's time zone, which the hours are shown in. Hour rows group consecutive entries of the same hour,
  so with `extended` the runs after midnight get their own rows at the end of the day. `nearestEntry(entries, now)`
  picks the entry to scroll to. `page.ts` holds the stop timetable page's logic: `timetableDateFromQuery(value, today,
  range)` reads `?date=` (only a strict, existing Y-m-d; anything else is today, a date outside the provider's range is
  clamped to it), `timetableDateQuery(date, today)` writes it back (none for today, so a saved link shows the day it is
  opened on). The line page's logic: `fetchLine(client, line)` fetches the line (`fetchLineDetails`, `v1_line_details`) and then
  its tracks with their stops in order (`v1_track_list` with `line`, `embed=stops` and `limit=100`, the API's default
  page being 20; version `^1.1` for `kind`), and is `null` for a line the API answers 404 for. `tracks.ts` orders a line's
  tracks as riders pick them (`orderTracks`: main before side, the API's order within a kind, a track without `kind`
  counting as side), chooses the one shown (`chooseTrack(tracks, { query, stop })`: `?track=` when the line has it,
  else the first through the open stop, main before side, judged by the tracks' stops, else the first; an unknown
  `?track=` falls back silently), pairs a stop with a track's (`pairedStop(stop, track)`: the stop itself when the track
  passes it, else the first along the track in its stop group, by name when either has no group, as the API sends
  `group: null`; none when the track doesn't come by) and labels them (`trackLabel`: "→ destination", the destination or else the last
  stop, with the first stop in front when several of the line's tracks share a label; provisional, to be checked on
  real data, where side tracks often end at a main track's destination).
  Non-passenger tracks never come from the API (ADR 0031), so nothing filters them. Tests: `test/timetable/`.
- `components/timetable/` — the timetable's views (#146), thin over the builders of `src/timetable`: `StopTimetable`
  puts them together for a stop's day in a `UiSection` "Godziny odjazdów" (no icon, like every section of the
  timetable's pages: they add nothing there), its actions the date picker (`v-model:date`, small, limited to `range`; on a phone, where the
  header has no room for it, under the header across the width, placed by `useMediaQuery`) and a gear "Ustawienia
  rozkładu" (`UiSectionSettings`) whose dialog holds how the day is shown, as it is set once and kept: "Widok" (`v-model:view`,
  `list` / `hours`) and "Grupowanie" (`v-model:grouping`, `line` / `combined`, there for any number of lines), small toggle groups in settings rows. Then the loading and empty-day messages, and only
  the shown view built (one computed). With `loading` the departures given stay shown, dimmed and `aria-busy`, until
  the next day comes (the page keeps the previous day meanwhile), and "Wczytywanie rozkładu…" only stands in for no
  departures at all, so another line or day doesn't shrink the page under the reader's scroll; the
  page fetches the day and persists the choices (see [Timetable pages](#timetable-pages)). With `now` (the page passes
  it only for today) it marks the first run not gone yet (`nearestEntry` over the day sorted by planned time): each
  view sets `data-nearest` on that run's cell (prop `nearest`, a departure key) and `StopTimetable` scrolls it to the
  middle when the first day is shown and when a view or grouping is picked; another stop, line or day keeps the page
  where the reader left it (the timetable stays mounted across them), and so does a minute passing. The views: `TimetableListPerLine` (`buildLineLists`), `TimetableListCombined`
  (`buildTimetableList`: each cell a button with the time and `LineSymbol simple`, the headsign in a `UiTooltip` with
  the `click` trigger, which toggles on a tap and closes with a click elsewhere or Escape; tooltips have no tap
  otherwise, as a tapped button isn't focused on iOS), `TimetableHoursPerLine` (`buildLineTimetables`: a table of hour
  rows per line, the minutes zero-padded as in printed timetables, the other headsigns' minutes lettered; the tables stand side by side
  in an auto-fill grid on wide screens; hour rows show the planned minute only, no estimates), `TimetableHoursCombined`
  (`buildCombinedTimetable`: one table of hour rows, each minute a button with `LineSymbol simple` under it and the
  headsign in the click tooltip), with shared parts `TimetableLineHeading` (`LineSymbol` and the main headsign in its
  default slot, underlined in the line's colour, `var(--color-line-<type>)`; given `line-to`, which `StopTimetable` passes
  down, the symbol is a link to the stop limited to that line), `TimetableLegend` (footnote letter →
  headsign) and `TimetableEntry` (a cell's content: the planned time, its footnote letter, and for a live run the
  planned time struck through, the estimate and the departure board's delay badge, early by any amount or late by over
  30 s). Runs of another service day (after midnight) carry no mark, as it tells a rider nothing and takes room; the
  builders still compute `otherDay`. Departed runs are dimmed by the view's cell (`--opacity-muted`). Cells are a dense
  auto-fill grid with `grid-auto-rows: auto`: the global reset gives grids `minmax(0, 1fr)` rows, which makes every row
  as tall as the tallest. The `Timetable/Overview` docs page draws the composition (`Timetable.mdx`). Stories show how
  the views are composed: each part has its own (`Timetable/Parts/*`: one entry per state, a heading per line type, a
  legend), and the views get small slices of `timetable.fixtures.ts`, a Friday at a stop at 09:40 with three lines (one
  with two headsigns), a night line with runs after midnight at both ends of the day, departed and live runs;
  `between(departures, "09:00", "10:30")` and `ofLine(departures, line)` cut the slices.
- `components/track/` — tracks. `TrackPicker` (departure filters) shows each track's description and stops. The line
  page has its own two, thin over `src/timetable`: `TrackDirectionSwitch` (`v-model` track), a `UiToggleGroup`
  "Kierunek" of the line's **main** tracks named by their destination (`trackEndsLabel`, origin → destination, for main
  tracks sharing one), and in its `after` slot a "⋮" button (`overflow` icon) opening a `UiMenu` of the side tracks
  (and those without a kind), each `trackEndsLabel`, the chosen one `aria-current`. The button is there only when the
  line has side tracks; with one chosen no segment is pressed, and the button is filled like a pressed one and named
  "Inne przebiegi: <track>". Like `UiSectionSettings`, opening the menu focuses its first item and Escape returns to
  the button. It has two roots (the menu is teleported), so the page places it in a box of its own;
  `TrackStopRail` (`track`, `current` stop id), the stops on a vertical line in `var(--color-line-<type>)` with a dot
  each, filled at both ends, every stop but the last a stretched link to the stop limited to the line (`timetable-stop-lines`) keeping `?track=`, the
  last one "przystanek końcowy". The current stop's link is `aria-current="page"` and the rail highlights its own row
  from that. Stories (`Track/*`) use `track.fixtures.ts`, a tram line with two shortened runs and a bus line; Storybook's
  router has `timetable-stop-lines` for the rail's links.
- `src/time` — dates and times (ADR 0033), framework-free like `src/timetable` (same ESLint rule). Calendar dates are
  `Temporal.PlainDate`, months `Temporal.PlainYearMonth`, moments `Temporal.Instant`, clock times of a day
  `Temporal.PlainTime`, from `temporal-polyfill` until Safari ships Temporal: `src/time/temporal.ts` is the only file
  importing it (ESLint enforces it), everything else imports `Temporal` from `@/time`. Models and stores hold
  `Instant`s; a zone is applied only when a moment is shown or split into a day and a time, so reading API data never
  needs the provider's details. ISO strings exist only at the edges: API responses (`serviceDay`, converted in the
  departures store and `fetchTimetableDay`), API queries (`date`), URLs and saved state (the stop history writes dates
  with milliseconds, `toString({ fractionalSecondDigits: 3 })`, as moment did, so the saved format didn't change);
  `Jsonified` maps `PlainDate` and `Instant` to strings. Values compare with `equals()`/`compare()`, never `===`, and
  tests compare `toString()`, as matchers can't see into Temporal objects. Dates: `todayIn(timeZone, now?)`,
  `clampDate`, `isWithin`, Polish labels through `toLocaleString` (`formatLongDate` "poniedziałek, 09.11.2026",
  `formatShortDate` "pon. 09.11", `formatDateInWords` "10 listopada 2026", `formatMonth`, which goes through the month's
  first day, as a year-month formats only in its own calendar). Times: `formatClockTime(instant, zone)` "14:05",
  `formatDateTime` "10.11.2026, 14:05", `dateIn`, `clockTimeIn`, `wholeMinutesBetween` (towards zero),
  `formatDayAndTime(instant, now, zone)` ("dzisiaj o 14:05", "jutro o 9:00" within a day, the date in words beyond; day
  words from `Intl.RelativeTimeFormat` with `numeric: "auto"`) and `formatRelativeTime(target, now)` through
  `Intl.RelativeTimeFormat`: "za chwilę" within a minute, whole minutes rounded down within an hour ("za 44 minuty"),
  hours beyond. Every formatter uses one locale, `LOCALE` ("pl"), where a chosen locale would come in (#180). What Intl
  can't say is written by hand and marked for translation: the "o" joining a day word and a time, and the short date
  without Intl's comma. Polish also declines day words after prepositions ("do jutra", where Intl gives "jutro"), so
  message validity uses a day word only for today. `buildMonth` lays a month out as six weeks from Monday of
  `CalendarDay` cells (today, selected, out of range). Whatever a calendar day shows belongs in that cell model; marking
  days (no service, day categories) is expected later. Tests: `test/time/`.
- `composables/useToday.ts` — today as the app sees it: `Application.vue` provides today in the current provider's time
  zone (`provideToday(useTodayIn(() => selection.provider?.timezone))`, checked every minute, a new value only when the
  day changes), `useToday()` injects it, falling back to the device's time zone where nothing provides one (stories,
  tests). Components take an explicit `today` prop as an override.
- `composables/useDisplayTimeZone.ts` — the time zone clock times are shown in: `Application.vue` provides the
  provider's (`provideDisplayTimeZone`), the one place a rider's preference would change; `useDisplayTimeZone()` falls
  back to the device's zone where nothing provides one. Days never follow it: they stay the provider's (`useToday`).
- `components/ui/UiSection.vue` + `UiSectionSettings.vue` — the page's titled blocks. A section has an optional
  `icon` and `title` (or a `#title` slot getting both), an `#actions` slot on the right of the header and the
  content in the default slot; the actions take no height (centred on the bar, reaching into its padding), so every
  section's bar is as tall as its title, with buttons or a date picker or without; `collapsible` adds a fold button (state in `v-model:collapsed`, or internal).
  `UiSectionSettings` is the gear button for `#actions`: it opens its slot in a `UiDialog` anchored to itself,
  teleported to `#popups` and labelled with the gear's `label`. As the dialog is at the end of the page, opening it
  focuses its first control, and Escape closes it and focuses the gear again (`usePopupFocus`, shared by the popups a
  button opens: the direction switch's menu, the heading's line picker). Having two roots, it takes no
  class: a parent places it in a box of its own. Stories: `Ui/Section`, `Ui/Section/Settings`.
- `components/ui/UiToggleGroup.vue` — one of a few options side by side (`v-model`, `options` of `{ value, label,
  icon? }`, `label` for screen readers, `variant` `normal`/`primary`, `size` `small`/`normal`/`large`): a
  `role="group"` of buttons with `aria-pressed`, styled like the switch. A thumb measured from the selected button
  slides under it; until it is measured (first render, tests) the selected button fills itself. Only `large` is 44px
  high. Its `after` slot holds more of the group after the options, a `ui-control-segment` (the direction switch's
  "⋮"); with a value no option has, nothing is pressed and the thumb is gone. Generic in the value type, so its story
  casts it to a component with string values for `Meta`. Story:
  `Ui/ToggleGroup`.
- `components/ui/UiDatePicker.vue` + `UiCalendar.vue` — choosing one day (`v-model` `Temporal.PlainDate`, `min`/`max`,
  `today` override, `label`, `variant`, `size`): day arrows around a field opening `UiCalendar` in a `UiDialog`, and a
  "dziś" button after a separator, so it isn't hit instead of the arrow. Nothing may move while clicking through days:
  "dziś" (optional, `todayButton`, on by default) stays, disabled on today, and the field's grid cell holds, besides the
  long and short labels, hidden long labels of the whole week, so it is as wide as the longest day name. The long label
  switches to the short one when it is cut (measured with a ResizeObserver). `UiCalendar` is the month grid
  (`buildMonth`), outlined on its own (e.g. as a filter) and `flat` in the picker's popup, keyboard-navigable after the
  WAI-ARIA date picker dialog pattern with one focusable day (roving tabindex); Escape in the popup closes it and
  returns focus to the field. A click on the field while open is ignored by the dialog's `leave`, so the field toggles.
  Story: `Ui/DatePicker`.
- `components/ui/UiMenu.vue` + `UiMenuItem.vue` — the list of actions in a popup or sheet (`AppMoreMenu`,
  `ProviderSwitcher`). The menu reaches the popup's edges (negative `$popup-padding` margins), so item hovers do too.
  An item renders a `<button type="button">` inside an `<li>`, or the `tag` it is given (`tag="a"`,
  `tag="router-link"`: the globally registered name, as vue-tsc rejects `RouterLink` itself). Classes, attributes and
  listeners go to the item, not the `<li>`. To restyle, put your own class on `ui-menu` / `ui-menu-item`: a
  single-class rule there beats the base one, because a component's CSS is emitted after the CSS of the components it
  imports. Story: `Ui/Menu`.
- `src/components/map.ts` + `components/ui/UiMap.vue` — maps: `@vue-leaflet/vue-leaflet` with a vector base layer
  (`LVectorLayer`) drawn by MapLibre through `@maplibre/maplibre-gl-leaflet`, style from MapTiler
  (`COJEDZIE_MAPTILER_KEY`; without it MapTiler answers 403 and the map stays grey). MapLibre finds its web worker
  next to its own module, which breaks once Vite pre-bundles it, so `map.ts` passes the worker's URL
  (`maplibre-gl-worker.mjs?url`) to `setWorkerUrl`. The attribution goes in `attributionControl.customAttribution`,
  which is where the plugin reads it from.
- `src/icons.ts` + `components/ui/UiIcon.vue` — icons, see ADR 0017. Templates use names (`<ui-icon icon="refresh">`),
  the registry maps them to `@tabler/icons-vue` components, or to the transport icons in `resources/icons/light`,
  wrapped with `custom()`. `src/svg-icon-loader.ts` (a Vite plugin) turns each icon SVG into `{ viewBox, content }`:
  the markup inside the root `<svg>`, without `<title>`/`<desc>`/`<metadata>`, comments, `data-name` and ids
  nothing refers to (they would repeat for every rendered icon). Any number of paths and groups works, so editor
  exports load as they are; `custom()` renders the content as the svg's `innerHTML`. It returns an empty source map
  (`{ mappings: "" }`), as the generated module has no source to map to. An entry is `simple` (optionally `spin`,
  `fixedWidth`) or `stacked`: layers placed with `scale` and `x`/`y` in em, for combinations Tabler lacks. `UiIcon`
  sizes icons to 1em and crops the 2px padding of Tabler's grid off the view box (`2 2 20 20`), so they fill the box;
  our icons are drawn on the same 24×24 grid and take it too. The Storybook `Ui/Icon` page shows the whole catalog.
  `resources/icons/light/fast-train.svg` is left out of the registry on purpose: it is drawn for intercity trains,
  which the app doesn't support yet; register it as that line type's icon when it does.
- `src/stories` + `.storybook` — Storybook, served at http://storybook.cojedzie.localhost through nginx in docker
  (`nginx/storybook.conf`; also published on port 6006). It gets its own host because Storybook injects preview
  scripts at root paths that ignore a Vite `base`, so it can't live under a path of the app's host. The `storybook`
  service sets `COJEDZIE_MAPTILER_KEY` and `COJEDZIE_API`, and runs with `--host 0.0.0.0` (Storybook listens on
  127.0.0.1 by default) and `--no-version-updates` (the version check crashes on Node 24).
  In MDX docs, a story block is `<Canvas of={Stories.Name} />`: `Canvas` ignores children, so the old
  `<Canvas><Story of={...} /></Canvas>` renders the primary story in every block.
- Docker: `front/Dockerfile` has a `dev` target (used by the compose `frontend`, `storybook` and `front-setup`
  services, run as `COJEDZIE_UID`) and a `prod` target (the published image).

## App shell and navigation

`components/Application.vue` renders the shell around the routed page:

- `AppHeader` (every page, sticky, `--app-header-height` tall, `styles/global/base.css`, for what sticks under it): logo linking to the provider's board (or `/` on the chooser), the
  `ProviderSwitcher` chip and, from 768 px (`md`), the menu with a "Więcej" dropdown (`UiDialog`). The chip and the
  menu are shown only on routes with a `provider` param. The chip shows `selection.provider.name` once the details of
  the route's provider are loaded, the id from the URL until then. It gets a shadow (`app-header--stuck`) once it
  sticks: an `IntersectionObserver` watches a 1px marker placed just above it, which scrolls away while the header
  stays. CSS can't do this in every browser yet (scroll-driven animations and `scroll-state` queries lack Firefox).
- `AppBottomBar` (below 768 px, only on a provider's routes): fixed to the bottom, the tabs (one per navigation entry
  with `bottomBar: true`) centred and "Więcej" at the right end, which opens `AppMoreMenu` in a `UiSheet`. Tabs show
  their icon, named by `aria-label`; only the current page's tab shows its label too. Its height is the
  `--app-bottom-bar-height` variable (`styles/global/base.css`) plus `env(safe-area-inset-bottom)`; `main` gets the same
  bottom padding, so the bar never covers the end of the page.
- `AppFooter` (from 768 px): the former server-rendered footer of `index.ejs`, now in Vue.
- `AppMoreMenu`: the navigation entries it is given, then the about links from `useAboutLinks()` (API, Storybook
  only when `AppConfig.production` is false, GitHub), version and copyright.

Routes are named: `providers` (`/`), `departures` (`/:provider`) and the timetable's (see [Timetable
pages](#timetable-pages)). `src/navigation.ts` lists the menu entries
(`{ id, label, icon, route, bottomBar }`); the route takes the provider as its only param. **Adding a feature** is a
route under `/:provider/<feature>` plus an entry there; it appears in the desktop menu, and in the bottom bar or the
"Więcej" sheet depending on `bottomBar`. Nothing unbuilt is listed. The bars mark an entry with `active-class`, not
`exact-active-class`, so a section's entry stays lit on the pages nested under its route (the timetable's stop pages).
Tests and Storybook build their own routers: each needs a stub route for every entry (`departures`, `timetable`).

**Breadcrumbs** come from the route, never from the browser history, so a deep link gets a meaningful trail. A route
declares its crumb in `meta.breadcrumb` (`RouteMeta` is augmented in `src/breadcrumbs.ts`): `label(route, data)`, the
crumb's text, saying what the crumb is ("Linia", "Przystanek") until `data` holds a line or stop the route's params
name (a line by its id, a stop by its slug or id, `isStopParam`), so a previous stop's name never shows for the next one; `parent`, the name of the previous crumb's
route, which is logical rather than the router's nesting (every timetable page's is `timetable`, a stop limited to
lines too: the trail depends only on the URL, ADR 0049); and `query`, the keys its link keeps (the line crumb keeps `track`, none keeps
`date`), and optionally `content(route, data)`, a component and its props shown instead of the text once the data is
there (the timetable's, `components/timetable/breadcrumbs.ts`: the stop as `StopLabel truncate`, its code in a badge,
the line as "Linia" and its `LineSymbol`, `LineCrumb`); the label then stays the crumb's accessible name; and `icon`,
shown instead of the text when space runs out (the section's, `calendar`). A crumb whose content isn't loaded yet is
`pending` and drawn muted. `buildTrail(route, router, data)`
walks the parents and returns `{ label, content, icon, pending, to, current }`, root first, each linking to its route with the params
of the current route it takes; `useBreadcrumbs(data)` wraps it for a component and keeps a pending crumb showing what
it showed before, for the same route, until its content arrives or `BREADCRUMB_HOLD_MS` (a second) passes, so opening
another stop doesn't flash "Przystanek" between two names.
Nothing is fetched for the trail: the pages emit what they loaded (the line page `line`, the stop timetable `stop`)
and the layout passes it as `data`. `UiBreadcrumbs` only renders crumbs (a `nav` "Ścieżka", the last one plain text
with `aria-current="page"`, `chevron-right` separators hidden from screen readers and outside the links). Each crumb
fills the row: 44px high on a phone, `--control-height-md` from `md`. It never wraps, and collapses in steps, measured
on resize before paint: first only the current crumb shortens (text with an ellipsis, a component as it can, the links
before it never); once it would drop under 6rem, crumbs with an icon show just the icon; last, the middle crumbs
become "…", kept in the list as visually hidden links. A component nested in
flex boxes only shrinks when every box on the way allows it (`min-inline-size: 0`), so `StopLabel` has a `truncate`
prop (name shortened, code whole) rather than the trail styling inside it. Only the timetable section shows a trail, above both columns (see
[Timetable pages](#timetable-pages)); another section adopts it by declaring crumbs and rendering the component.
Tests: `test/breadcrumbs.test.ts` over the real route table; story `Ui/Breadcrumbs`.

Switching the provider only pushes the new route. `<router-view>` is keyed by the provider, so `MainPage` mounts
anew: it clears the previous provider's messages and departures, and `selection.loadProvider` clears the stops and
the old provider when the id differs (so Back/Forward clears them too) and ignores details of a provider it was
switched away from. Stops restored from the session on the first load are kept.

The shell components are styled like every other (see Stylesheets): scoped CSS with short class names, shared looks
from `@utility` definitions. `app-bar-control` is a borderless button or link tinted with `--color-hover-primary` when
hovered or open (the provider chip). `app-nav-item` is the pill of the items of both bars (header links, bottom bar
tabs, both "Więcej" buttons); `app-nav-item-active` fills it with `--gradient-primary` for the current page (the
router link's `active-class="active"`), `--gradient-primary-hover` when hovered. Icon-only buttons carry an
`aria-label`.

The compact controls of the UI kit (`UiToggleGroup`, `UiDatePicker`) share `@utility ui-control` (the outlined row,
setting `--ui-control-*` custom properties), `ui-control-primary` / `-small` / `-large` (applied by the component's
`.primary`, `.small`, `.large` classes) and `ui-control-segment` (a button in it).

The bottom bar names only the current tab until it is 576 px wide: it takes the `size-*` classes of `v-responsive`
(`src/filters.ts`), and component tests stub the directive (`directives: { responsive: {} }`).

The phone/desktop split is 768 px everywhere: `@variant md` / `@variant max-md` in styles, `useMediaQuery("(min-width:
768px)")` in scripts.

The header and bottom bar use `--z-index-bar` (90): `UiDialog` puts a popup at 100 over its reference's stacking
context, so board popups stay above the bars while the header's own dropdowns (90 + 100) stay above the header.

`UiSheet` is the phone counterpart of `UiDialog`: teleported to `#popups`, slides up from the bottom, emits `leave` on
a backdrop click or Escape. `ProviderSwitcher` picks between the two with `useMediaQuery("(min-width: 768px)")`.

Images in templates go through `@resources/images/...`: a root-relative `src="/images/..."` is turned into a module
import by `@vitejs/plugin-vue`, which the dev server answers with the PNG and the page fails to load.

Storybook's preview installs Pinia and a memory router with stub `providers`, `departures` and `timetable` routes and
the timetable's pages (at `/trojmiasto`), so components using `RouterLink` (the shell, the stop rail, the breadcrumbs)
render; `.storybook/setup.js` sets `version` and `production`.

## Timetable pages

The "Rozkład" navigation entry (both bars) is the route `timetable` (`/:provider/timetable`), a feature section (ADR
0037) whose component `pages/TimetablePage.vue` is the layout of its pages: the departures page's columns, a third on
the left and two thirds on the right. Above the columns, on every page of the section, is its header: the breadcrumb
trail (see [App shell and navigation](#app-shell-and-navigation)) and the page's `h1`, both named from the `line` and
`stop` its pages emit, nothing fetched for them. The trail fills the band the departures page leaves empty under the
app's header (the section has less padding at its top), with room between it and the `h1`. The `h1` is "Rozkład linii" with the line's `LineSymbol` (`size="large"`)
on a line, "Rozkład dla" with the line picker naming the lines shown on a stop ("Rozkład dla 2 11", "Rozkład dla
wszystkich linii"), the same for one line or several (#327), and "Rozkłady jazdy" on the search, visually hidden there
as the search's own section says it. Like the crumbs, it names only the line of its route (no symbol, "dla linii" on a
limited stop, until the page loads it). On a phone, a stop limited to one line has a "Trasa" link at the end of the
heading's row (below). Under it, on a stop, the section "Przystanki" (`components/stop-picker/ChosenStops.vue`, an `h2`, made to be shared
with the departures page, #361) lists the stops of the URL, each named (`StopLabel`, "Przystanek" until it loads,
"Nie znaleziono przystanku „…”" once the stop page says the provider has none such) with its directions and their
lines (`StopDestinations`, from the emitted stops); a single stop is held for at most `BREADCRUMB_HOLD_MS` while the
next loads (`useHeld`, a value that keeps what it was for a while once it goes `null`), so moving between stops
doesn't flash a placeholder. With two stops or more each has a remove button (`aria-label` "Usuń przystanek" and the
stop), leading to the others with the same lines and day; "Dodaj przystanek" below them opens `StopSearch` (same
folder) in a `UiSheet` on a phone, a `UiDialog` by the button from `md`. It finds stops only (`searchStopGroups`,
from three characters), each row's button adding the stop, disabled for the stops already chosen, and a name's
heading has "wybierz wszystkie" (when it has two stops not chosen yet) adding them at once; it only emits `select`,
the layout pushes the URL with the stops added (`withStops`) and the section closes the search. Each line there is a
link ("Linia 8") to the stop limited to it, the same `lineAtStop` the line picker leads to (so `?date=` is kept), with
a focus ring; the lines shown are current, their symbols filled (`LineSymbol filled`: the number on the line type's
colour): `aria-current="page"` on the link to the page itself (`isExactActive` of a custom `router-link`),
`aria-current="true"` on the other lines a stop's timetable is limited to (#313).
A shift, ctrl or cmd click on such a line, or on a per-line table's symbol, toggles it among the lines shown instead
of showing it alone (`toggleLine`: taken out when shown, added when not, a whole stop taking it as the only one, in the
stop's order); `line-to` is called with `toggle` for it, and `stopLinesRoute` turns the lines into the route (one or
several: the stop limited to them, `timetable-stop-lines`; none: the whole stop, `timetable-stop`), shared by the
layout and the stop timetable.
`StopDestinations` links the lines when given `line-to` (and `current`, the ids of the lines shown), and then lists
each line on its own instead of compacting them by type. On every stop's timetable the heading names the lines
shown with `TimetableLinePicker` ("dla 2 11", "dla wszystkich linii" on a whole stop), which, like the links under the
heading, changes the lines a stop's timetable shows: a button "Linia 8, zmień linię" ("Linie 2, 11, zmień linie" for
several, "Wszystkie linie, wybierz linie" for a whole stop; `aria-haspopup="dialog"`, `aria-expanded`) opening "Linie na tym przystanku" below it (across the page on a
phone). It is a form: a fieldset with that legend listing the open stop's lines, each a checkbox labelled by its
`LineSymbol` (with a visually hidden "Linia") and only its main direction from the stop (`linesOfStop` over the tracks
through the stop, which the stop timetable emits as `tracks` with the stop's id: the destination of the line's first
track there, main before side, so a short run's end doesn't crowd out where the line goes; by symbol), the lines shown
ticked each time it opens and tinted while ticked, rows 44px tall on a phone; then "Pokaż wybrane", which applies the
choice, and after a divider the link "Wszystkie linie razem" (`timetable-stop` keeping only `?date=`). Leaving the
popup, by a click outside (the dialog's `leave`; a click on the button only closes it) or by moving the focus out of it,
applies the lines ticked as the button does, unless they are the ones shown; Escape cancels. Applying
emits `choose` with the lines ticked, in the popup's order, and the layout goes (`linesAtStop`): one line or several to the
stop limited to them (`timetable-stop-lines`, `:lines` listing them separated by commas), none to the whole stop, always keeping only `?date=` (another line's `?track=` means nothing).
Nothing is saved, the URL is the view (#216), so a link opened afresh shows the same lines, ticked. It is
presentational, the layout passes the lines shown and the stop's lines; it lists the stop's lines only once the tracks
of the route's stop are loaded, and on a limited stop names its lines only then, leaving out a line the stop doesn't
have ("dla linii" until then). Story: `Timetable/Line Picker`
(also with several lines shown, and with another ticked). It loads
the provider's details (`selection.loadProvider`), which the pages wait
for: they carry the time zone and the timetable's range. The left column is the line page or
`TimetableStartPage`, the search, as the rider came, not by the number of lines (ADR 0049): the layout keeps the line
whose route it shows (`sideLine`), updated on every route by `timetableSideLine(route, shown)`: a line's page shows its
line; a stop keeps what was shown, so ticking lines never swaps the column (opened from line 8's route, the route of 8
stays next to "dla 2 11"); a stop opened afresh (the layout mounted on it: a link, a reload, another section) shows the
route when its URL names exactly one line, otherwise the search; the search shows the search. Nothing of it is in the
URL. The layout renders them itself (`v-if`/`v-else`), the routes have no `side` view, so each stays the same instance
across routes: what was typed and found survives opening a stop, and the line page its line. The right column is the routed page (the
default view); without one it says "Wybierz przystanek albo linię" on `timetable` and "Wybierz przystanek na trasie
linii" with the line's symbol on `timetable-line`, from `md` only. The layout doesn't fetch the line: the line page
emits `line` with the line it loaded, and the hint shows its symbol once it matches the route's `:line`. On a phone
an open stop's timetable stands alone (the left column is hidden, whenever the route has a `:stop`); otherwise the left
column does (the search, or the line page). The two columns load on their own, so the layout keeps them at least as
tall as they were while anything in them is `aria-busy` (`useHeightWhileBusy`): otherwise, switching the line, the
first column to arrive could be the shorter one, shorten the page for a moment and pull the scroll up for good. From
`md` only the main view makes the page longer: the side view sits in a frame filling its column (`.side-frame`,
absolutely placed, so it takes no room), in a pane that sticks under the app's header (`--app-header-height`), no
taller than the column or the window, and scrolls what doesn't fit (`.side-pane`). The columns reach down to the footer
at least (`main` fills the window, `Application.vue`), so next to a short page the pane has the window's height.

The line page (`pages/TimetableLinePage.vue`) is the left column of `timetable-line` (`lines/:line`, which has no
view of its own: `components: {}`) and of the stops opened from it, taking its line as the `line` prop from the layout
(a line's slug, id or former slug), which on a stop can be another than the lines shown. Only on `timetable-line` does
it replace a URL naming its line by an id or a former slug; on a stop the stop page names the lines. It fetches the line once per line
(`fetchLine`, after the provider's details, dropping a late answer for a previous line) and leaves naming the line to
the section's `h1`; while loading it is `aria-busy`, with a spinner only until something is shown: the previous line's
route stays, dimmed, while the next line loads, so the page keeps its height. It says "Nie znaleziono linii." (404), "Ta linia
nie ma żadnej trasy." or "Nie udało się wczytać linii." instead of the route (a section named "Trasa" by `aria-label`, without a heading of its own): the direction switch
and the rail. The track shown is `chooseTrack` of `?track=` and the open stop (`route.params.stop`); picking one in
`TrackDirectionSwitch` `replace`s
`?track=`, so trying directions adds no history entries, and an unknown one stays in the URL. With a stop open it
replaces the stop too, by the new track's `pairedStop` (the stop across the street, found among the line's tracks'
stops), and keeps it when the new track doesn't come by; `?track=` naming the new track makes `chooseTrack` show it. `TrackStopRail` gets the
open stop as `current`, and the track's travel times (#217) as `travel-times`: `fetchTravelTimes` (`src/timetable/travel.ts`)
asks `v1_track_stops_in_track` with `include=travel-time` and the timetable's day (`?date=` through
`timetableDateFromQuery`, today without one) whenever the track or the day changes, and gives seconds from the
track's first stop in the track's order (the API doesn't order track stops, so they are sorted by `order`); a failure
or an older API leaves the rail without times. `relativeTravelTimes` turns them into what each row shows, a plain
"N min" (rounded, never a sign): from the open stop to each later stop, from each earlier stop to the open stop, those
rows' labels and times washed out (`.before`, `--opacity-muted`); without an open stop, from the first stop. The stop
measured from and a stop without a time show none. A visually hidden "dojazd" or "stąd do otwartego przystanku" tells
the two apart for screen readers. Stories: `Track/Stop Rail` › Travel Times, Travel Times From Open Stop. Its links carry `?track=` and no `?date=`, so an opened stop starts at today, and the stop
timetable page's chips keep `track` along harmlessly. From `md` it fits the height the layout's side pane gives it (see
below) down to the direction switch, and the rail scrolls in a box of its own (`.stops`): a long route never makes the
page scroll to reach a stop. A route shown anew (a line loaded, another direction) scrolls that box, never the page, to the open stop when it
is out of sight.

The search (`pages/TimetableStartPage.vue`) is a stack of `UiSection`s, so its headers look like the departures page's
and the stop timetable's: "Rozkłady jazdy" has one field, "Przystanek lub linia", and one 400 ms
debounce per change of it. Its "Linie" section, above the stops, finds lines whose symbol starts with the query (the
API's case-insensitive prefix, so "n1" finds N1) from one character and lists their main tracks, one row each,
"`LineSymbol` Lawendowe Wzgórze → Strzyża PKM" (`trackEndsLabel`: the track's `origin` → `destination`, only
"→ Strzyża PKM" from a node without `origin`). `searchLineTracks` (`components/line/search.ts`) asks `v1_line_list`
with `symbol`, then the tracks of the first ten lines found in one `v1_track_list` request (`line=<id>,<id>…`,
version `^1.1` for `kind`, limit 100), without `embed=stops`; `mainTracksOfLines` (`src/timetable/tracks.ts`) keeps
the main ones, grouped by line in the lines' display order, and gives a line without a main track one row of its
symbol alone. A late answer is dropped, the rows stay until the next query's answer, and the section is hidden when no
line matches or the search fails. A row links to `timetable-line` with `?track=<id>`, a lone line without it (only
when `router.hasRoute("timetable-line")`, otherwise the rows aren't links); the rows are the page's own, styled like
the stop rows (`list-underlined`).
Its "Przystanki" section searches stop groups by name from three characters, through `searchStopGroups`
(`components/stop-picker/search.ts`, framework-free, taking the API client, shared with `StopPicker` so both find stops
alike, each with its main destinations: `embed=destinations&destinations=main`); a late answer to an older query is dropped, and an empty answer
says "Brak przystanków dla „…”". The results stay while a longer query is searched, as in `StopPicker`, so they don't
flicker away while typing; the spinner shows only while there are none yet. Group names are headings, with "wybierz
wszystkie" opening the name's stops as one multi-stop timetable (below) when it has several; each stop is a
`StopPickerEntry` whose `primary-action` is `TimetableStopLink`
(`components/timetable/`), a stretched router link to `timetable-stop` with only the stop's slug, so a newly opened
stop starts at today. Below three characters the section is "Ostatnio wybierane", the history store rendered by
`StopPickerHistory`, whose scoped `primary-action` slot (receiving the stop) the search fills with the same link; by
default it adds the stop to the departures board's selection. It is hidden while the history is empty. A link in
the results pushes the stop it opens to the history, shared with the departures page (`remember`); one in the recent
stops doesn't, as on the departures page, so the list doesn't reorder under the rider, who on a wide screen still sees
it next to the opened stop. Deep links and `StopDetailsDialog` don't record either. The lists look like `StopPicker`'s
through `@utility list-header` (a stop group's heading bar, inside the section) and `@utility stop-entry-list` (rows of `StopPickerEntry`). The
open stop (the route's `:stop`, where the router's exact-active match wouldn't see it) gets
`aria-current="page"` on its link, and its row the background of a current row elsewhere (`--color-hover-primary`): `stop-entry-list` highlights a row holding `[aria-current="page"]`, so the history's rows get
it without the page styling inside `StopPickerHistory` (ADR 0036).

Children, "the timetable on a stop, for lines": `timetable-stop` (`:stop`, all its lines) and `timetable-stop-lines`
(`:stop/lines/:lines`, the stop limited to one line or several separated by commas, `lines/8`, `lines/2,8`), both
`pages/StopTimetablePage.vue`, of a single stop, never a group; and `timetable-line` (`lines/:line`). One line and
several are one route with one crumb (#327, ADR 0049); until then they were two (`timetable-stop-line` had the line's
route as its side view and the line's crumb as its parent). The lines are path params, never a query: `?date=`
and `?track=` are the only queries. The static `lines` shares the level of `:stop`, ranks before it, and no stop has
the slug `lines` (the API reserves it, ADR 0045), so `/timetable/lines/8` is always the line page. Test:
`test/routes.test.ts`. The old URLs (`stops/:stop`, `lines/:line/stops/:stop`, `?line=`) were never released and have
no redirects.

**Stops in URLs are named by their slugs** (`/trojmiasto/timetable/piotrkowska-02`, see the API's
[dto-and-entities.md](../api/dto-and-entities.md#slugs)). `Stop.slug` may be null or missing (a stop not imported
since, an older node), so every link names a stop by `stopParam(stop)` (`model/stop.ts`: the slug, else the id), and
whatever compares a stop with the route's `:stop` uses `isStopParam(stop, param)` (its slug or its id): the layout's
heading and line picker, the crumbs, `TimetableStopLink`'s `aria-current`, the line page's open stop (`chooseTrack`,
`TrackStopRail`'s `current`, the stop across the street, whose slug it moves to). Only `v1_stop_details` takes a slug
(version `^1.4`, which also takes a slug the stop had before it was renamed; nodes on an older image are skipped); every other request about the stop uses the id it returns. The
stop timetable fetches the details by the param, then the stop's tracks by its id (one after the other, as the id is
known only then), then the day (`fetchTimetableDay` with those tracks) whenever the stop, the lines or the date
change; stale responses are dropped. Once loaded, a param that isn't the stop's `stopParam` (an id from an old
bookmark, a link from a node without slugs, a former slug) is replaced in place by it: `canonicalStopParams(params, stop)`
(`src/timetable/page.ts`) and `router.replace` keeping the other params, the query and the hash, so no history entry
is added and Back skips the id URL. The page then sees the same stop under its new param and fetches nothing again.
**A multi-stop timetable** (#159, `contrib/GLOSSARY.md`, ADR 0050) names its stops in `:stop`, separated by commas
(`/trojmiasto/timetable/piotrkowska-01,piotrkowska-03`, `.../lines/2,8` too), read by `timetableStopsFromParams`;
nothing is saved, the URL is the view, and a single stop keeps its URL. Slugs and the ids of the providers have no
commas. The stop page loads each stop as above, in parallel (a stop already shown isn't asked for again when the
stops change), leaves out a stop the API answers 404 for and shows the others (none found: "Nie znaleziono tych
przystanków."), and asks for the day of all of them in one request: `fetchTimetableDay` with several ids puts the
first in the path and the others in `?stop=` (the stop's endpoint adds them to its own), and fills in each run's
stop from the stops loaded (the API sends references). It emits `stops` (the stops found and the params of the
missing ones) and `tracks` (the stops and their tracks, each once), and the layout uses them only while they are of
the URL's stops (`ofRoute`). The line picker lists every stop's lines, and lines limit them all. `canonicalStopParams`
names each stop by its slug, `canonicalTimetablePath` and `timetableTitle` ("na przystankach A 01, A 03") list them,
and the crumb is "2 przystanki" (`stopsCountLabel`, the Polish plural forms), known from the URL so never pending: a
crumb's `content` is `null` while it waits for data, `undefined` when it needs none. The stop page gives the
timetable `show-stops` (below) with several stops. The line page
next to a multi-stop timetable marks no stop on its rail. The timetable search's "wybierz wszystkie" on a name with
several stops opens them as one (a link to `timetable-stop` with their slugs); stop sets (#254) are meant to open
the same way.

**Lines in URLs are named by their slugs too** (`/trojmiasto/timetable/lines/n1`, `/piotrkowska-02/lines/8,n1`), the
slug being the line's symbol in lowercase. `Line.slug` may be null or missing as well, so links name a line by
`lineParam(line)` (`model/line.ts`: the slug, else the id), and whatever compares a line with the route's `:line` uses
`isLineParam(line, param)` (the crumbs, the layout's heading and hint, the stop page's line at the stop). Only
`v1_line_details` takes a slug (version `^1.2`, older nodes are skipped, a slug winning over a former slug, which wins
over an id that looks the same);
the line's tracks and the stop's timetable are asked for by the id it returns: the line page fetches the details first,
the stop page turns its line params to ids with `lineIds(params, stopLines)` from the stop's tracks (`fetchTimetableDay`
takes ids). A param that is an id, or a slug the line no longer has, is replaced in place by the current slug URL once the
page loaded the line (`canonicalLineParams`, as for stops, with `router.replace`, no history entry); the stop page
replaces its stop and lines in one go. A former slug of a line (the line renamed since the link was made, ADR 0048) is
known only to the API: the line page gets the line by it, so it passes `{ [param]: line }` as the `FormerLines` of
`canonicalLineParams`; the stop page asks `fetchLineDetails` about each of `unknownLineParams(params, stopLines)` (the
params naming none of the stop's lines) before it shows the stop, so the timetable is asked for by ids from the start,
and passes the lines found as `FormerLines` to `lineParams`, `lineIds` and `canonicalLineParams`; a param the API
doesn't know, or fails to answer about, stays as it is. `lineParams(params, lines)` names the lines shown as URLs do, for the toggling of
lines and the line picker, so an id URL toggles into slug ones.

The lines shown are the route's `:line`, or the ones its `:lines` names, separated by commas (`lines/2,11`, read by
`timetableLinesFromParams`, written by `stopLinesRoute`), or none for all of them; `fetchTimetableDay` passes them as `lines`, which the API takes as a
comma-separated `line`. Nothing remembers them: the URL is the view (#216), and picking a date keeps them. The grouping
switch is there for any lines, and each line's table links to the stop limited to it (`line-to`). The stop's name and its directions with their lines
(`components/stop/StopDestinations.vue`, shared with `StopPickerEntry`, which compacts the lines into groups by type
first and keeps the list to one row; the section shows every line and lets it wrap, `wrap`) are the section's, under
the `h1`, and so are the lines, changed there (above). The stop page has no header of its own. With one line shown, the
layout's heading row ends, on a phone only, where the line page is hidden, with a "Trasa" link to the line's track
(`trackRoute`), held (`useHeld`) while the next stop's tracks load, so the header doesn't shorten for a moment, and
dropped at once when a second line is ticked. That track, opened by "Trasa" (`timetable-line` with `?track=`), is the
page's `?track=` when that track runs through the stop, otherwise the line's first track through it, main before side
(`chooseTrack` over the line's tracks among the stop's tracks the stop page emits, which `fetchStopTracks` asks for at
version `^1.1` to get their `kind`). The date comes
from `?date=` (`timetableDateFromQuery`) and picking one pushes it (`timetableDateQuery`). A provider with
`timetable: null` gets a message instead of the timetable. `StopDetailsDialog` links to `timetable-stop` by name with
only the stop's slug; vue-router takes the provider from the current route. Its "Kierunki" lists every destination of
the stop, shortened runs included, so the dialog loads the stop's details itself (the default `destinations=all`)
rather than taking the main ones of the `StopPickerEntry` it opens from, which it shows until they load.

**Which stop a run leaves from**, in a multi-stop timetable: the per-line views have a block per line and stop
(`buildLineLists` and `buildLineTimetables` group by both, ordered by symbol, then stop; a day of one stop has one block
per line, as before), and given `show-stops` (`StopTimetable`'s) a block's heading names its stop after the
destination (`TimetableLineHeading`'s `stop`); the combined views name the stop under the destination in the tooltip
of a run tapped, and in its `aria-label`. Story: `Timetable/StopTimetable` › Several Stops.

The view is remembered app-wide in the `timetable-settings` store, once for every page: `view` stays `null` until a
rider picks one, and until then every stop shows hour rows, whole or limited to any lines (remembering a view per kind
of page was confusing in use, and choosing lines shouldn't change it). `grouping` defaults to `line`. The page has the section background of the departures board
(`@utility section-surface`, shared with `UiSection`), so the page's drawing doesn't show through the timetable.

## Style

Prettier (`printWidth: 120`, `arrowParens: avoid`) + ESLint 10 (flat config, `eslint.config.mjs`). Source files
carry the AGPL license header.

## Stylesheets

Component styles are scoped plain CSS processed by Tailwind (ADR 0035), on design tokens (ADR 0034); parents don't
style inside child components (ADR 0036). There is no Sass and no PostCSS.

- **A component's styles** are a `<style scoped>` block without `lang`, starting with `@reference
  "@styles/tailwind.css"` (Tailwind's theme and utilities, without emitting them), then `@apply`, tokens
  (`var(--radius-md)`, `--spacing(2)`), `@variant md` / `max-md`, `color-mix()` and native nesting (`& .day`,
  `&.selected`, `&:hover`). Vite's esbuild lowers the nesting and adds prefixes for `build.target` (Safari 16.4 has no
  nesting), so nothing else processes CSS. Tailwind doesn't process Sass at all (`@apply` in SCSS passes through
  unexpanded), and CSS Modules don't get Tailwind processing in this setup.
- **Class names are short** (`.day`, `.selected`, `.tools`), not BEM: scoping keeps them apart. A class still matches
  global rules of the same name, so component classes avoid the global class names (`btn`, `badge`, `alert`,
  `form-control`, `input-group`, `page-container`, the base element styles) and Tailwind utility names (`hidden`,
  `grid`, `outline`…), in case utilities are ever generated again. A variant whose natural name is a utility goes into
  a `data-` attribute (`UiPin`'s `data-variant`).
- **Templates carry no utilities**, and Tailwind scans no sources (`source(none)`, no `@source`): it generates no
  utility classes, `@apply` resolves them on its own. Stories use inline styles for their demo markup. Accessibility
  text uses the global `visually-hidden` helper.
- **Scoping in practice:** a parent styles a child's root (Vue gives it the parent's scope attribute), not its inside.
  `UiDialog` binds `$attrs.class` itself, and its popup still gets the parent's scope, so `class="popup"` from a parent
  works; its modal box doesn't (the backdrop is the root), so a modal's content sizes its own wrapper. A component
  without a single root (`UiHelp`, teleported `UiSheet`) can't be styled from outside at all. Content passed into a
  slot is styled by whoever wrote it; a component styling content parents put in its slot uses `:slotted()` with a
  comment (`UiHelp` with `help-figure` / `help-image`). Leaflet's `LIcon` copies its slot's markup with the scope
  attributes, so scoped styles still apply to map markers. Tests checking that an element has no attributes must
  ignore `data-v-*`; tests and scripts must not find elements by class names that styles may rename (UiDialog's
  backdrop click compares the event target instead).
- **Modern CSS, nested**: rules nest under their component's selectors (`& .day`, `&.selected`), never repeat a
  flat selector at the top level. Use logical properties (`margin-inline`, `padding-block`, `margin-inline-start`),
  `:not(:last-child)` rather than setting a property and undoing it, `:is()` rather than listing selector
  combinations, `translate` / `rotate` rather than `transform`, and transitions that name their properties.
- **Layout by the container's width** uses container queries: `DeparturesList` is `container: departures /
  inline-size`, and a departure lays itself out with `@container departures (width >= 576px)`.
- **Tokens and shared looks** are in `styles/tailwind.css`: `@theme static` blocks (static, so tokens only component
  styles read are emitted; Tailwind's default `--text-*` etc. are only emitted when a utility uses them, which is why
  the text scale is declared there) and `@utility` definitions (`focus-ring`, `app-bar-control`, `app-nav-item`,
  `app-nav-item-active`, `ui-control*`, `ui-control-segment`, `section-surface`, `ui-section-header`, `ui-popup`, `list-underlined`,
  `list-header`, `stop-entry-list`, `stop-list-inline`, `no-scrollbars`, `settings-field*`).

`styles/tailwind.css` is the one entry point, imported by `src/app.ts` and `.storybook/preview.js` (which adds
`styles/global/storybook.css` for the icon catalogue). It imports Tailwind (`@tailwindcss/vite`) with its preflight
and the global CSS, then defines the tokens and utilities:

- `styles/global/base.css`: what the components expect on top of preflight (body typography, heading sizes, block
  margins, links, inline images, form labels, the page's background, the loading logo of `main.not-ready`) and the
  `fade` / `tooltip` transitions.
- `styles/global/components.css`: the classes kept from Bootstrap, with only the variants in use, until they become
  components (#181): `btn` (`-primary`, `-danger`, `-sm`, `-xs`, `-action`), `badge` (`-pill`, `-warning`, `-danger`,
  `-dark`), `alert` (`-info`, `-warning`, `-danger`, underlined in the kind's colour), `form-group`, `form-control`
  (`-sm`, `--framed`, `.is-invalid`), `invalid-feedback`, `input-group` (`-sm`, `-append`, `-text`, `btn-addon`), plus
  `stretched-link` and `page-container` (Bootstrap's container widths).

Popups (`UiDialog`, `UiTooltip`, `UiSelect`) are positioned by `positionFloating()`/`useFloating()` in
`src/composables/useFloating.ts`, over `@floating-ui/dom`. It sets `data-placement` (`UiDialog`'s arrow styles key
on it) and, for responsive dialogs below 560 px, `data-narrow` with a full-width layout.
`UiDialog` adds `--ui-popup-arrow-size` to the distance from the reference, so the arrow has room.

Gotchas:

- Spacing follows Tailwind's scale (`--spacing(4)` is 1rem, `--spacing(6)` is 1.5rem), not Bootstrap's.
- Tailwind 4 needs Chrome/Edge 111, Safari 16.4 and Firefox 128, which is the app's `build.target`.

## Checks

`task lint:front` runs `npm run check:format` (Prettier), `npm run lint` (ESLint, errors fail, warnings don't) and
`npm run check:types` (`vue-tsc` for the app including `.vue` templates, plain `tsc` for `server/`); `task test:front`
runs Vitest. CI runs the same scripts in the `test-front` job, which the Release workflow requires next to `test`.

Vite does not type check, so a broken type only shows up in these checks (`vue-tsc` 3 also checks templates).

TypeScript is 6: version 7 (the native compiler) is not supported by typescript-eslint and has no API for `vue-tsc`
yet. TypeScript 6 turns `strict` on by default; the code was written without it, so both `tsconfig.json` files set
`"strict": false` (turning it on reports about 170 errors). Module declarations for untyped imports (icons, images,
`.vue` files) are in `src/types/webpack.d.ts`.

## State: stores and persistence

State lives in Pinia **setup stores** (`defineStore("id", () => {...})`) in `src/stores`. Components use them through
`useXxxStore()` and `storeToRefs`. Ids: `favourites`, `departures-settings`, `messages-settings`, `history`,
`timetable-settings`, `selection`, `network`, `departures`, `messages`. `fetching.ts` holds the fetching state shared by `departures` and
`messages`.

The API client (`src/api/client/shared.ts`) is store-free. It reaches the network and provider state through
`bindClientContext` (`src/api/context.ts`); binding triggers one node update. Importing the client creates no store.

### Persistence (`src/stores/persistence`)

- `storage.ts`: `UserStateStorage` (`load` / `save` / `remove`, all async, JSON values, `load` returns a copy).
- `browser.ts` `BrowserStorage` (over `localStorage` / `sessionStorage`) and `memory.ts` `MemoryStorage` (tests).
- `storages.ts`: `storages.local` and `storages.session`, which touch `window` on first use. `replaceStorages()`
  swaps them in tests.
- `plugin.ts`: `persistence()` Pinia plugin. A store opts in with `persist: { key, storage, pick?, restore? }` and
  gets `$hydrated`, a promise that resolves once the saved state is applied (default `pick` is the whole state,
  default `restore` is `$patch(saved)`). Saving is debounced (500 ms) and starts only after loading succeeded; a
  failed load is logged and leaves that store unsaved for the session, so defaults never overwrite unreadable
  data. Pending saves are flushed when the page gets hidden (`flushPersistence()`).
- `migrations.ts`: key-agnostic runner over a `UserStateStorage`. Applied names are kept in
  `localStorage["migrations"]`, recorded only after a migration succeeds. A failure stops the runner, goes to
  Sentry, and the app still starts. Migrations run before the client context is bound, so an API request in one
  passes bound params like `provider` itself, and sets a low `maxRetries` so a failure doesn't hold up startup (the
  balanced client otherwise retries for about 30 s). A migration may reach `storages.session` too (the old
  `sessionStorage["vuex"]` is removed that way).

Saved keys: `favourites`, `departures-settings`, `messages-settings`, `timetable-settings`, `history` in
`localStorage`; `selection` in
`sessionStorage`. `test/stores/persistence/format.test.ts` pins the exact JSON of each.

### Startup order (`src/app.ts`)

1. Create Pinia with `persistence()`.
2. `migrate(...)` over a `BrowserStorage(localStorage)` (before any store exists).
3. Bind the client context to the `network` and `selection` stores.
4. Create the saved stores and await their `$hydrated`.
5. Mount.

### How to add

- **A store**: `src/stores/<id>.ts` with `defineStore("<id>", () => ...)`, state as refs, getters as computeds,
  actions as functions; add `test/stores/<id>.test.ts` with a fresh `createPinia()`.
- **A saved store**: pass `persist: { key, storage: storages.local | storages.session }` in the store options
  (third argument of `defineStore`), use `pick` / `restore` when the saved shape differs from the state (e.g.
  dates), add the store to the awaited list in `app.ts` and its key to `format.test.ts`. Stores never touch
  `localStorage` directly.
- **A storage backend**: implement `UserStateStorage` and run `describeUserStateStorage` from
  `test/stores/persistence/storage.contract.ts` against it (see `browser.test.ts`). The backend must pass the
  whole contract.
- **A migration**: append `{ name: "<yyyymmddhhmm>_<what>", up(storage) }` to `migrations` in `migrations.ts`
  (never reorder or edit applied ones) and cover it in `migrations.test.ts`. Any change to a saved shape needs one,
  and an update of `format.test.ts`.

### Component tests

Vitest with `// @vitest-environment happy-dom` and `@vue/test-utils`, in `test/components/**` and `test/pages/**`.
Create a store with `createPinia()` + `setActivePinia()`, set up the state through the store, and mount with
`global.plugins: [pinia]`. Stub icons and library wrappers (`stubs: { UiIcon: true }`, maps, `autoUpdate` of
`@floating-ui/dom`). Assert on what is rendered, what is emitted and which store state changes. For saved stores,
use `replaceStorages` with `MemoryStorage` instead of the browser. API calls are stubbed at the client level (see
`test/api/client.test.ts`).

## API nodes and load balancing

`src/api/loadbalancer.ts` keeps a list of available nodes (the `network` store, refreshed every 60s) and picks
a node that exposes the requested endpoint and satisfies a `require` predicate (e.g. minimum version), falling
back to the default API. Endpoint names in `src/api/endpoints.ts` mirror the Symfony route names (`v1_stop_list`,
...), so renaming a route or changing its version is a cross-stack change.

The balanced client (`src/api/client/balanced.ts`) retries a failed request up to `maxRetries` times (5 by default,
waiting 3 s more each time, about 30 s), marking the node failed, and resolves to `undefined` when all of them fail.
An answer of 4xx other than 408 and 429 (a stop or line the provider doesn't have) is thrown at once instead, without
retrying or blaming the node, so a page can tell "not found" apart (`isNotFound` in `src/timetable/fetch.ts`).

Node side and endpoint versioning: [../api/federation.md](../api/federation.md).
