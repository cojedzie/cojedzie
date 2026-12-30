# API tests (`api/`)

Two suites. PHPUnit (`api/tests/`, not `tests/Behat`) for units. Behat (`api/features/`) for the **API contract**,
i.e. what consumers (the frontend) may rely on, decided in
[ADR 0001](../../../adr/0001-behavioural-tests-with-behat.md). CI runs both on every push (job `test` in
`.github/workflows/ci.yml`; `@wip` scenarios excluded).

```bash
task test:api                                  # PHPUnit
task test:behat                                # Behat, fresh test database each run
task test:behat -- features/departures         # one area
task test:behat -- --tags='~@wip'              # what CI runs
task test:clickhouse                           # PHPUnit group clickhouse, needs the clickhouse service
```

PHPUnit tests that need a real ClickHouse server carry `#[Group('clickhouse')]` and are excluded by default
(`phpunit.xml.dist`); see [departure-history.md](departure-history.md#testing). HTTP calls to providers go through
HttpClient, so tests use `MockHttpClient`.

Both tasks pass `APP_ENV=test` to the container: compose loads `api/.env.local` into its environment, and
`KernelTestCase` prefers the environment over `phpunit.xml.dist`, so a local `APP_ENV=dev` would boot the wrong
kernel ("Could not find service test.service_container").

Logs go to `api/var/log/<env>-<date>.log`, a file a day: the test kernel keeps the last 2 at `info` (no debug
queries, a run writes kilobytes), the dev stack the last 3 at `debug`. Unrotated, they grew to gigabytes and filled the
disk. Tests that check what was logged give the code a logger of their own (Monolog's `TestHandler`).

`task test:behat` deletes `api/var/db/test.db` and rebuilds it from the **SQLite migrations**, so a broken
migration fails the run (that's how two SQLite migration bugs were found). Every scenario then runs in a
transaction that is rolled back (`dama/doctrine-test-bundle`, using savepoints, which DBAL 4 always enables).
`ApiClient` clears the entity manager before each request, as a fresh request would. Without that, every fixture
entity is still in the identity map and fully loaded, so lazy relations (and the id-only references they become,
see `features/contract/nested-references.feature`) never happen in tests.

## Layout

| Path | What |
|---|---|
| `api/behat.dist.php` | Config (PHP only, Behat 4). Strict: undefined steps fail. Register new contexts here. |
| `api/features/<area>/` | Domain scenarios (`stop-search/`, `departures/`). No URLs, JSON paths or status codes. |
| `api/features/contract/` | HTTP-level scenarios: status codes, response fields, parameter errors. |
| `api/tests/Behat/Context/` | Step definitions (attributes). Contexts never use each other. |
| `api/tests/Behat/Support/` | Shared per-scenario services: `ApiClient`, `TestData`, `FrozenTime`, the fake provider. |
| `api/config/services_test.yaml` | Test-only services: everything in `tests/Behat`, `TestProvider` tag, `MockClock` as `clock`, a Mercure `MockHub` that discards updates. |

## The fake `test` provider

`TestProvider` (identifier `test`, "Test City") exists only in the `test` environment.

- Stops, lines and tracks are stored in the test database by `TestData` and read through the **real** generic
  Doctrine repositories, so name filters and `embed=destinations` run the production code.
- Departures go through `App\Provider\Database\RealtimeTimetableDepartureRepository`, the same joining ZTM uses:
  the timetable is real trips in the test database (written by `TestData::trip()`, read by
  `GenericTimetableRepository`), and `InMemoryDepartureRepository` is the live source with the scenario's estimates.
  So ordering, past departures, `limit` and matching estimates to the timetable run production code. ZTM-specific
  parts (its TRISTAR departures API) are covered by `tests/ZtmGdansk/ZtmGdanskDepartureRepositoryTest` instead.
- A departure row's `display` becomes the trip's destination stop (`destination-<slug>`); a live headsign can
  differ via the optional `live display` column, and the timetable's destination wins when both exist.
- Entity ids are `test::<id>`; the API returns `<id>`. Use readable ids (`brama-wyzynna-01`). `TestData::stop()` gives
  a stop the slug of its name and variant (`Slugger::slug()`, no clash handling); a readable id can equal it, so
  scenarios about slugs use numeric ids.

## Writing scenarios

- Data goes in tables in domain words:
  - `Given there are stops:` (`id | name | variant`)
  - `Given line 6 runs through "a, b, c"` (creates the line and a track; destinations come from tracks)
  - `Given line 6 ran through "a, b" until "11:00"` / `Given line 6 will run through "a, b" from "13:00"`: a track
    valid only until / from that time (`HH:MM` like the tables), for the valid-now filter of track listings
  - `Given there are tracks:` (`line | kind | stops`, kind `main`/`side`/`non-passenger`); `When I list tracks
    through stop "a"`, `Then I should see tracks:` (`line | kind | destination`, in order). Tracks of the other
    steps are `side`; departures and timetable entries take an optional `kind` column for their track.
  - `Given trips of line 6 on "2026-11-16" call at:` (header: the stop ids of the line's first track, in order; a row
    per trip, `HH:MM` on that day, which is also its service day); `When I list the stops of line 6 with travel
    times [on "2026-11-16"]`, `Then I should see travel times:` (`stop | travel time`, seconds, empty for `null`, in
    the track's order: the API doesn't order track stops). `TestData::run()` adds a trip along any track,
    `firstTrackOf()` gives a line's first track.
  - `Given there are lines:` (`symbol | type | night`, night `yes`/`no`); `When I list lines`, `When I list lines
    "8, 111"` (by id), `When I search for lines with symbol "1"`, `Then I should see lines "10, 111"` (symbols in order,
    `""` for none), `When I look up line "N1"`
  - `Given there are departures:` (`stop | line | scheduled | estimated | display [| live display]`): timetable
    entries; a non-empty estimate also adds a live departure
  - `Given there are live departures not in the timetable:` (same columns): live data without a timetable entry
  - `Then I should see departures:` (`line | stop | scheduled | estimated | delay [| state]`): the state is compared
    only when the table has a column for it
  - `Given there are timetable entries:` (`line | stop | departure | service day | display`): departure as
    `Y-m-d H:i` local, service day optional (defaults to the departure's local date); `Given line 6 leaves "a" every
    10 minutes from "05:00" to "23:50" on "2026-11-16"`. `When I ask for the timetable of "stops/a/timetable" with
    query:` (`name | value`, URL-encoded, so `+01:00` survives); `Then I should see timetable entries:` (`line | stop
    | scheduled | service day`; `line` is the line's id, as entries carry references) or `Then I should see 1000
    timetable entries`, and `Then the first timetable entry should be line 6 at "2026-11-16 21:40"`. Two lines
    every 2 minutes for a day give 1140 entries, more than a page. The test provider's zone is
    `Europe/Warsaw`.
  - `Given the departure history recorded line "8" leaving stop "a" scheduled at "2026-11-13 12:30" estimated at
    "2026-11-13 12:34" observed at "2026-11-13 11:59"` records into `InMemoryDepartureHistory`, which
    `config/services_test.yaml` aliases as the `DepartureHistory` of the test environment (enabled, emptied before
    each scenario); the history's ids are the DTO ids (`8`, `a`), not `test::8`. `Then the timetable entry of line "8"
    at "2026-11-13 12:30" should be "realtime"` (also `should be estimated at "…"`, `should have no estimate`). The
    estimate max age is the default of one minute. `/departures` doesn't read the history, so it has no such steps.
- `FrozenTime::moment('Y-m-d H:i')` is a local date and time in the scenario's zone, for tables spanning several days
  (the timetable steps use it); `localDateTime()` formats an API timestamp back the same way.
- `Given the current time is "2026-10-25 12:00" in "Europe/Warsaw"` freezes `MockClock` and Carbon. Times in
  tables are `HH:MM` in that zone, taken as the nearest such moment around now, so `00:05` at 23:55 is the next
  day.
- Empty cell = `null` (estimate, delay). Delay is in seconds.
- `Then no item should have the field "travelTime"` checks a field is left out of every item.
- `When I look up stop "1001"` (by id or slug), `Then I should see stop "1001" with the slug "brama-wyzynna-01"` (in a
  stop, a list of stops or stop groups).
- `Given the next import renames stops:` (`id | name | variant`) and `Given the next import renames line "N1" to "N2"`
  (the line keeps its id) change the rows and run the real `TableSlugs` for the test provider, as an import does, so
  former slugs become aliases.
- Contract scenarios send other requests with `When I send a "POST" request to "<path>" with body:` (a JSON
  PyString), `... with header "<name>": "<value>"` or without either. `Given I authenticate as "<user>" with
  password "<password>"` adds HTTP Basic credentials to every following request of the scenario.
- Federation: `Given a federated server "<uuid>" allowed at "<url>" with secret "<secret>"` and
  `Given the server "<uuid>" has an open connection "<uuid>" at "<url>"`. Doctrine fixtures are never loaded.
- Gherkin trims table cells, so leading or trailing spaces in a cell never reach a step. Put such values in a
  step string or URL-encode them in a path (`stops?name=%20Oliwa%20`).
- Assertions compare whole tables in order and print the actual JSON on failure (Behat 4 doesn't show PHPUnit
  diffs: `behat/phpunit-assertions-extension` 1.0 is incompatible with Behat 4.0).
- A scenario that exposes a bug is written first and fails. Mark it `@wip` only until its fix lands.
- ADR 0001: changed endpoint behaviour needs a scenario. Shared parameters are covered once for all endpoints in
  `features/contract/parameter-errors.feature` and `filter-values.feature`; add rows when an endpoint gets a
  limit or field filter binding.

## Contract decisions pinned by scenarios

- Unknown provider → 404 everywhere.
- Unknown stop or trip id on a detail endpoint (`stops/{stop}`, `trips/{id}`) → 404, not `200 null`.
- Malformed `limit`/`offset` (not a non-negative integer), unknown filter operators (`name:bogus`) and departures
  without any `stop` → 400. `limit` above the maximum is clamped; `limit=0` → empty list.
- Unknown and repeated stop ids in `stop[]` are ignored.
- List parameters (`stop`, `id`, related filters) accept `a,b` and `a[]=..`; a nested list (`stop[][]=..`) or a
  list where one value is expected (`limit[]=1`) → 400.
- A JSON body that doesn't parse or isn't an object → 400.
- CORS allows `CORS_ALLOW_ORIGIN` plus the hub by its exact origin (`%env(origin_regex:FEDERATION_HUB)%`).
  `tests/bootstrap.php` pins `CORS_ALLOW_ORIGIN`, because the container's env may allow any origin.
- Federation endpoints: no or wrong credentials → 401 with `WWW-Authenticate: Basic realm="Co Jedzie federation"`;
  a URL outside the server's registered prefix or another server's connection → 403; a missing or non-http(s)
  URL → 400.
- Name filters ignore case including Polish letters (SQLite gets a Unicode `LOWER()` from
  `App\Doctrine\SqliteUnicodeMiddleware`), match `%`/`_` literally (`ESCAPE '!'`) and trim the value.
- Stop groups come back ordered by stop id.
