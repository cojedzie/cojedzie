# DTOs and Entities

Two parallel models:

- **Entities** (`src/Entity`, `*Entity`) — Doctrine persistence model, filled by data importers. Global across
  providers.
- **DTOs** (`src/Dto`) — the public API model. Repositories return DTOs, controllers serialize DTOs, and
  requirements reference DTOs. Entities never leave the repository layer.

Providers that don't use the DB (live departures, messages) build DTOs directly and never touch entities.

## Identifiers

| | Entity id | DTO id |
|---|---|---|
| Format | `<provider>::<local id>`, e.g. `trojmiasto::1234` | `1234` (provider-local) |
| Source | `ReferableEntityTrait` (`#[ORM\Id]` string) | `Dto\ReferableTrait` |

`Service/IdUtils` converts between them: `generate($provider, $id)` adds the prefix, `strip($id)` / `of($entity)`
removes it. Every boundary crossing has to do this: DB handlers call `generate` on incoming ids and
converters call `of` on outgoing ones. The provider comes from the route, so API URLs never contain the
prefix.

Every entity implements `Entity` (which extends `Dto\Referable`) and gets `ProviderReferenceTrait` (ManyToOne
`ProviderEntity`). Imported entities also use `ImportedTrait` (`import_id` → `ImportEntity`), which is what the
`?import=` filter queries.

## Metadata

What the import keeps about an entity for its own use, a flag or value derived from the provider's data that doesn't
deserve a column, goes in its **metadata** (ADR 0049): `MetadataAwareInterface` (`getMetadata()`, `setMetadata()`)
with `MetadataTrait`, a nullable JSON `metadata` column, `NULL` when empty. Only `track` has it so far.

- `Entity\Metadata` is a value, like a read-only parameter bag: `has()`, `get($key, $default)`, `all()`, `isEmpty()`,
  and `with()` / `without()` returning a changed copy. An entity sees a change only through `setMetadata()`, so
  Doctrine, which compares the stored array, notices it.
- Values are JSON-serializable; keys are named by the code that writes them, as a constant of that class.
- DTOs, converters and the API never read metadata. JSON isn't queried in SQL (it differs between SQLite, MariaDB and
  Postgres): select by other columns and read the metadata in PHP.


A **slug** stands in for the id in the frontend's URLs (`/trojmiasto/timetable/piotrkowska-02`): ASCII,
lowercase, words separated by dashes, Polish letters transliterated (`Łostowice` → `lostowice`). Stops have one
(`stop.slug`, `Stop.slug`), made of the name and the variant, or the name alone without a variant, and lines
(`line.slug`, `Line.slug`), made of the symbol (`8`, `n1`).

- `Service\Slugger::slug(...$parts)` makes it (Symfony's `AsciiSlugger` with the fixed locale `pl`, lowercased), and
  `unique($bases)` settles clashes: of the ids sharing a base slug, the first in natural order of ids (`999` before
  `1000`) keeps it, the others get the lowest free numeric suffix from 2 (`domeyki-01-2`), skipping slugs other rows
  have as their own base. The same rows always give the same slugs. ZTM has 31 such clashes (2026-10-28), streets of the
  same name in Gdańsk and Gdynia.
- `DataImport\TableSlugs::update($table, $provider, ...$columns)` writes them for **all** the provider's rows of a
  table, not only those an import wrote, as the column is unique per provider (`stop_provider_slug_idx` on
  `provider_id, slug`) and a stop missing from the feed stays until stale data is collected. Only changed slugs are
  written, first set to `NULL` (the unique index allows any number) so a slug can move between rows. A row whose columns
  give an empty slug is named by its provider-local id. It opens no transaction.
- Some slugs are **reserved** for a table (`TableSlugs::RESERVED`, passed to `unique($bases, $reserved)`): no row
  gets them, every row of that base takes a suffix (`lines-2`). Stops can't be `lines`, as stop pages
  (`/:provider/timetable/:stop`) share the URL level with the line pages (`/:provider/timetable/lines/:line`), see
  ADR 0045.
- The column is nullable: a stop or line gets its slug in the transaction that imports it, and one written by an import on an
  older image has none until the next import. Clients fall back to the id when `slug` is null or missing (older nodes).
- A slug changes when its stop is renamed or a clash appears or goes, so it is not a stable key: the API keys by id.
- **Former slugs** stay as aliases (ADR 0048): when `TableSlugs` changes a row's slug, the old one goes to
  `stop_slug_alias` / `line_slug_alias` (`StopSlugAliasEntity`, `LineSlugAliasEntity`: id `<provider>::<slug>`, `target`
  in `stop_id` / `line_id`). Keyed by the slug, an alias names the row that had it last; one equal to a current slug is
  kept, as the current slug wins anyway and the alias names the row again once that slug moves on. Aliases go with their
  row (a cascading foreign key, and `StaleDataCollector` on SQLite, which doesn't enforce it). A row whose slug was null
  (just imported, or filled by a migration) gets no alias.

## Entity graph

```
OperatorEntity ◀── LineEntity ──1:N──▶ TrackEntity ──1:N──▶ TrackStopEntity ──▶ StopEntity
                                          │  ├─ origin (1:1 TrackStopEntity, the first stop)
                                          │  └─ final (1:1 TrackStopEntity, the last stop)
                                          ◀── TripEntity ──1:N──▶ TripStopEntity ──▶ StopEntity
```

`StopEntity` is `readOnly: true`. `TrackStopEntity` and `TripStopEntity` are join entities that carry `order`,
and `TripStopEntity` also carries `arrival`/`departure`.

## Entity → DTO mapping

| Entity | DTO | Notes |
|---|---|---|
| `OperatorEntity` | `Operator` | |
| `LineEntity` | `Line` | `operator`, `tracks`; `slug` (see [Slugs](#slugs)) |
| `TrackEntity` | `Track` | `stops` (flattened from `stopsInTrack[].stop`), `line`, `origin` (= `origin.stop`, column `track.origin_id`), `destination` (= `final.stop`, column `track.final_id`); both are stored, set from the first and last of `stopsInTrack` by `setStopsInTrack()` or by the importer, so listing tracks loads no stops in track, `kind` (`TrackKind`: `main`, `side`, `non-passenger`; column `track.kind`, default `side`, ADR 0031) |
| `StopEntity` | `Stop` | lat/lon → `Location`; `slug` (see [Slugs](#slugs)); `destinations` only filled by an embed |
| `TripEntity` | `Trip` | `timetable` (from `stops`), `track`, `serviceDay` (from `service_date`, Y-m-d in the provider's zone) |
| `TrackStopEntity` | `TrackStop` | `stop`, `track`, `order`; `travelTime` only with `include=travel-time`, see [Travel times](#travel-times) |
| `TripStopEntity` | `TimetableEntry` | `arrival`, `departure`, `stop`, `order`, `track` (via trip), `trip` |
| `Federation\FederatedConnectionEntity` | `Federation\Node` | `ConnectionConverter` (also deserializes stored `Status\Aggregated`) |
| *(service)* `App\Provider\Provider` | `Dto\Provider` | `ProviderConverter` — converts the provider service, not `ProviderEntity`; `timetable` (`TimetableRange`, from `TimetableRepository::range()`), `timezone` (IANA name, from `Provider::getTimezone()`) |

`trip.service_date` (`TripEntity::getServiceDate()`, not null, indexed) is the service day the trip belongs to; its
stops may fall on the next calendar day. `Departure.serviceDay` carries it for timetable entries (null when unknown)
and `Departure.state` is `DepartureState` (`planned`, `realtime`, `departed`).

DTOs that have no entity: `Departure`, `Vehicle`, `Message`, `Destination` (stop + lines, built by
`EmbedDestinationsDatabaseHandler`), `StopGroup`, `CollectionResult`, `Links`, `Status\*`.

## Travel times

A **travel time** (`contrib/GLOSSARY.md`) is how long a track's vehicles take from its first stop to one of its stops:
`TrackStop.travelTime`, in whole seconds (like `Departure.delay`), the median over the planned trips of the track whose
service day is the date asked for (`?date=`, today in the provider's zone by default), of the trip's departure at the
stop minus its departure at the track's first stop. Clients subtract two of them for the time between two stops. It
is `null` for a stop no trip of the day calls at, so for every stop when the day has no trips of the track. Only
`/tracks/{track}/stops` and `/track-stops` include it (`include=travel-time`, serialization group
`include:travel-time`; the JSON field stays camelCase like every other); the tracks list's `embed=stops` gives `Stop`s,
which have no place for it.

- `Service\TravelTimes::median()` is the pure computation (unit-tested in `tests/Service/TravelTimesMedianTest`).
  Track stops and trip stops are numbered differently (the importer renumbers a track's stops, trip stops keep the
  feed's sequence), so they are matched by stop and, for a loop calling at a stop twice, by how many times the stop
  was called at before. A trip that doesn't call at the track's first stop is left out; an even number of trips
  gives the mean of the two middle ones, rounded.
- `TravelTimes::ofTrack()` reads the track's stops and the day's trip stops (two DQL queries with array hydration)
  and caches the result, a `Map` from the track stop's order to seconds, in the pool `cache.travel_times` (Redis,
  `cache.adapter.redis_tag_aware` at `COJEDZIE_REDIS_URL`, three days' lifetime; a tag-aware array adapter in the
  test env). The key is a hash of provider, track and date; the entry is tagged `provider.<identifier>`. A day
  without trips is cached too.
- `TravelTimes::onImportFinished()` invalidates the tags of every provider `ProviderResolver` serves when an import
  ends (`ImportFinishedEvent`, any status): one import writes all providers, and a failed or superseded one may have
  written part of a timetable (ADR 0044). The lifetime is only a fallback for an end that was missed.
- Responses that include travel times are `Cache-Control: max-age=3600, public` (`TravelTimes::MAX_AGE`, set by
  `TrackStopsController::withTravelTimes()`); short, as a request without `date` means another day after midnight.

## Converters (`src/DataConverter`)

`Converter::convert($entity, $type)` / `supports($entity, $type)`; all services tagged `app.converter`.
`AggregateConverter` is the `Converter` alias that services receive. It delegates to the first converter whose
`supports()` matches, and gives `RecursiveConverter`s itself as their parent so they can convert nested values.
Repositories call `$converter->convert($entity, Dto::class)`.

`EntityConverter` handles most entities. Three behaviours matter:

1. **Only loaded data is converted.** An uninitialized (lazy) Doctrine entity becomes a *reference DTO* (see
   below), and an uninitialized `PersistentCollection` becomes an empty `Seq`. Lazy loading is never triggered. **So
   the query decides the output shape**, and an `Embed` requirement (`GenericWithDatabaseHandler` joins and
   selects the association) is how a relation gets into the response. If a relation comes back empty or as
   `{id}` only, the query didn't fetch it.
2. **Identity cache** keyed by `class:id`, so shared objects (the same line on many tracks) are converted once.
   It's reset on `kernel.terminate` by `RequestCleanupSubscriber`, which matters with RoadRunner's long-lived
   workers. `EmbedDestinationsDatabaseHandler` clones and resets its own converter for this reason.
3. The DTO is cached **before** its relations are filled, which breaks conversion cycles.

## Reference DTOs

A DTO that stands for an object without its data, carrying only `id`:

- `ReferableTrait::reference($id)` (e.g. `Stop::reference('123')`) creates the DTO with only `id` filled and marks
  it as a reference (`isReference()`). DTOs using the trait implement `Dto\ReferableDto`.
- `ReferenceNormalizer` serializes references with group `reference`, i.e. just `{ "id": ..., "$type": ... }`;
  a DTO filled any other way serializes in full even if it has only an id (pinned by
  `tests/Serialization/ReferenceSerializationTest`).
- Users: `EntityConverter` for unloaded entities, providers for vehicles, lines and stops they only know by id, and
  bindings for `RelatedFilter`.

The reverse direction is `Service/EntityReferenceFactory::create($dto|array|Seq, $provider)`. It turns
`Line`/`Stop`/`Track` DTOs into `EntityManager::getReference()` proxies with prefixed ids, which DB handlers
bind as query parameters. Supporting another DTO in `RelatedFilter` requires adding it to its `$mapping`.

## DTO conventions

- Implement `Dto`. Add `Referable` + `ReferableTrait` if the DTO has an id, and `Fillable` + `FillTrait` for
  `createFromArray([...])` / `fill([...])`. `fill()` calls setters (`set<Name>`) or writes public properties,
  and silently ignores unknown keys.
- `#[ContentType('vnd.cojedzie.stop')]` sets the response media type (`application/vnd.cojedzie.stop+json`,
  resolved by `ContentTypeResolver`) and is also used to dispatch refs by type.
- Serialization groups: `Serialization\Serializer` always adds the `default` group, and `MetadataLoader` puts
  every property without explicit `#[Groups]` into `default`. A property in a non-default group (e.g.
  `Stop::$destinations` → `embed:destinations`, `Line` → `full`) is only serialized when a controller passes
  that group in the context. `ApiResponseFactory::extractGroupsFromRequirements()` maps each `Embed(x)` to
  group `embed:x` and each `IncludeField(x)` to group `include:x` (`TrackStop::$travelTime` →
  `include:travel-time`). Only `StopsController`, `StopGroupsController` and the track stop endpoints pass these
  groups. Check this before relying on an embed or include showing up in another endpoint's output.
- A group can also switch a relation to its reference shape for one endpoint: `#[Context(context: [GROUPS =>
  ['reference']], groups: ['timetable'])]` on `Departure::$line` and `$stop` applies only when the controller
  passes group `timetable`. Nelmio reads the same group-scoped context, so `new Model(type: Departure::class,
  groups: ['default', 'timetable'])` documents line and stop as `{id}` (a separate `Departure2` schema). A fixed
  `#[OA\Property(ref: ...)]` on the property would hide this, so such properties rely on the inferred type.
  `#[SerializeAs]` is not read by anything; the `#[Context]` next to it does the work.
- `HasRefs` / `Refs` (e.g. `Message` → `MessageRefs { stops, lines }`) serialize as `$refs`. `DtoNormalizer`
  drops empty `$`-prefixed properties. `Embed('$refs.stops')` is resolved by `RefsEmbedHandler`, which replaces
  the reference items with full DTOs loaded from the provider's repositories.
- OpenAPI schemas come from `@OA\Property` annotations on DTO properties.
- php-ds collections: a `Ds\Seq` serializes to a JSON list via `JsonSerializableNormalizer`. A `Ds\Map` needs
  `DsMapNormalizer`: its `jsonSerialize()` returns a `stdClass`, which the object normalizer empties when
  groups are set. On denormalization Symfony turns a `Seq<T>` property into a `T[]` array, so `DtoNormalizer`
  adds denormalization callbacks that wrap it back into a `Seq` (pinned by `DsCollectionSerializationTest`).
  A `@var Seq<T>` property without an explicit `#[OA\Property]` type is documented by nelmio as `oneOf`
  array/object of `T`, derived from the property-info type. `DsCollectionDescriber` only covers bare
  `Seq`/`Map`/`Set` models (`type: array`, `items: {type: object}`). Collection conventions:
  [collections.md](collections.md).
