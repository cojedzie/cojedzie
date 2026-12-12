# Co Jedzie

Realtime public transport departures: what leaves a stop now, and what is planned to leave it.

## Language

### Providers

**Provider**:
A source of one network's data, e.g. "ZTM Gdańsk": its stops, lines, timetable and live departures.
_Avoid_: Agency, operator (an operator runs vehicles; one provider can cover several)

**Provider time zone**:
The time zone a provider's timetable is in. Days (service days, "today") are always its days, and clock times are
shown in it by default, so they match the stop's displays and printed timetables wherever the rider is.
_Avoid_: Local time (it could mean the device's or the provider's)

### Network

**Stop**:
One place where vehicles call, served in one direction, e.g. "Brama Wyżynna 01". Timetables and departures are
always about stops.
_Avoid_: Post, platform

**Stop group**:
Stops sharing a name, usually on both sides of a street or around one interchange. A way to find stops, not a place
vehicles call at.

**Track**:
The ordered stops one variant of a line runs through, ending at its destination. A line has several: one per
direction, plus shortened and depot runs.
_Avoid_: Route, variant

**Main track**:
The track of a line that riders know as the line in one direction, as opposed to its shortened or depot runs.
_Avoid_: Canonical track, default track

### Planned service

**Timetable**:
The planned service of a provider: which trips call at which stops at which times, for the days it is known.
_Avoid_: Schedule (that word means when a job runs, see ADR 0021)

**Timetable entry**:
One trip calling at one stop at a planned time.
_Avoid_: Scheduled stop

**Travel time**:
The typical planned time a track's vehicles take between two of its stops: the median over a day's trips.
_Avoid_: Run time (reads as a trip's whole length), journey time (a rider's trip from place to place)

**Multi-stop timetable**:
The timetable of several stops a rider chose together, shown as one, e.g. a tram stop and a bus stop either of which
gets them home. The choice is made for the view, not saved: opening a stop set's timetable is one way to make it.
_Avoid_: Stop set timetable, group timetable (a stop group is formed by the network)

**Service day**:
The operating day a trip belongs to, as the provider assigns it. It can run past midnight, so a trip may depart
on the calendar day after its service day.
_Avoid_: Operating date, schedule day

### Real service

**Departure**:
A vehicle leaving a stop as it really happens or is estimated to: a timetable entry seen through live data, or a
live departure without one. Always about one stop.

**Departure history**:
The record of how departures really went, one last observation per departure per stop.

### Riders

**Rider**:
Anyone using Co Jedzie, signed in or not. Everything a rider can do without an account keeps working without one.
_Avoid_: User (it could mean any rider or only one with an account)

**Account**:
A rider's identity at Co Jedzie, created by signing up. It lets the rider's data follow them between devices.
_Avoid_: User, profile

**Favourite**:
A single stop or line a rider marked to reach it quickly. It belongs to one provider.
_Avoid_: Bookmark. A favourite is never a set of stops, that is a stop set

**Stop set**:
A named set of stops of one provider, whose departures a rider opens together, e.g. "Home" with both stops of the
street outside.
_Avoid_: Favourite, stop group (a stop group is formed by the network, a stop set by the rider)
