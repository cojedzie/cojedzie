# 0031. Non-passenger tracks are stored, and hidden by the API

- **Status:** Accepted
- **Date:** 2026-11-09
- **Applies to:** `api/src/Entity/TrackEntity.php`, `api/src/Dto/Track.php`, `api/src/Provider/**`,
  `api/src/Controller/Api/**`, the importers of tracks and trips, `api/src/DataImport/MainTrackDerivation.php`,
  `api/src/Repository/TrackEntityRepository.php`

## Context

Providers publish more tracks than riders take. ZTM Gdańsk marks each trip with a `type`: `MAIN` for the track riders
know as the line in one direction, side variants (shortened runs), and `NON_PASSENGER` for runs to and from the
depot. The importer stores every track the same way, so depot runs show up wherever tracks do: in a stop's
destinations, in the line's tracks and in the timetable. The timetable line page (#141) needs a list of a line's
tracks with the main ones first and without depot runs, and every other rider-facing feature should leave depot runs
out as well.

Not every operator names its main tracks: in the Trójmiasto feed only ZTM Gdańsk's own trips have a type, the other
agencies' (Gdynia's among them) come as `UNKNOWN`, so half the lines (93 of 186 on 2026-12-30) had no main track. Their
line page offered a menu of every run instead of two directions, and a stop showed no main destinations for them.

## Considered options

1. **Drop non-passenger trips at import**: simplest, nothing downstream can show them. The data is gone, so the
   departure history and statistics can't tell a depot run from a missing one, and reversing the choice needs a
   re-import.
2. **Store a track kind, and hide non-passenger tracks in the API**: one column; the data stays for internal use, and
   the rule is enforced in one place per endpoint family.
3. **Store a track kind, and let clients filter**: every client (our frontend, federated hub, third parties) has to
   repeat the rule.

For lines whose provider names no main track:

1. **Leave them without one**: true to the data, but the line page and destinations stay unusable for half the lines.
2. **Guess in controllers or the frontend**: every reader repeats the rule, and it needs the trips, which a listing of
   tracks doesn't load.
3. **Derive them in the import, after the trips are in**: one place, the API serves them like any other main track,
   and the import stays the only writer of the kind.

## Decision

We will store the kind of every track and hide non-passenger tracks in the API (option 2):

- A track has a kind: `main`, `side` or `non-passenger`. Providers fill it from their data; a provider that can't
  tell leaves it unset, which counts as `side`.
- A line usually has one main track per direction. This is not enforced: data may have none or several.
- Rider-facing endpoints (tracks, stop destinations, timetable, departures and anything added later) leave out
  non-passenger tracks and the trips on them by default.
- The importer keeps importing non-passenger trips and tracks.
- When no track of a line is main by the provider, the import derives its main tracks once the trips are in: the track
  with the most trips, and the most-run track going back, its origin and destination swapped (compared by stop name).
  Without such a track, the most-run one ending somewhere else; a line with a single destination gets one main track.
  Only tracks and trips valid now or later count; ties go to the track with more stops, then the lower id, and without
  any trips the stops decide. `non-passenger` tracks are never chosen, a line with a main track from the provider is
  left as it is. Only tracks with stops count, as a track without them has no destination. A derived main track is
  marked in the track's metadata ([ADR 0049](0049-import-metadata-of-entities-is-a-json-bag.md)) and derived anew by
  every import, so a changed timetable can change the choice.

## Consequences

- Depot runs disappear from the app without a frontend change, and their data stays available for history and
  diagnostics.
- Every endpoint that returns tracks, trips or entries on them has to apply the filter; a new endpoint that forgets
  it leaks depot runs.
- The Track DTO carries the kind, so clients can order tracks (main first) without guessing from stop counts.
- Every line with a passenger track has a main one, so clients can rely on it; a derived main track can be a guess
  riders wouldn't make (a line whose busiest run is a shortened one), which a provider naming its main tracks fixes.
- Until the derivation runs, the lines it covers have no main track: the track importer writes the provider's kind,
  and an import whose schedule fails leaves them so until the next one.

## Compliance

- Tracks have a kind column; importers set it from the provider's data, never from heuristics in controllers. The
  only heuristic is the derivation of main tracks above, run by the import after the trips.
- An importer writing a track from the provider's data resets its metadata.
- Rider-facing endpoints exclude `non-passenger` tracks and their trips by default; the exclusion is a shared
  requirement or repository rule, not code repeated per controller.
- No importer skips non-passenger trips or tracks.
- Nothing assumes exactly one main track per direction.
