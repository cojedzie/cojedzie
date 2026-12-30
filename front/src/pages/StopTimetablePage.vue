<template>
    <article class="stop-timetable-page">
        <template v-if="ready">
            <p v-if="!range" class="no-timetable">Ten przewoźnik nie udostępnia rozkładu jazdy.</p>
            <p v-else-if="failed" class="failed">Nie udało się wczytać rozkładu jazdy.</p>
            <p v-else-if="nothingFound" class="failed">
                {{ stopNames.length > 1 ? "Nie znaleziono tych przystanków." : "Nie znaleziono przystanku." }}
            </p>
            <stop-timetable
                v-else
                v-model:date="date"
                v-model:view="view"
                v-model:grouping="settings.grouping"
                :departures="departures"
                :loading="loading"
                :time-zone="provider.timezone"
                :range="range"
                :now="seenAt"
                :line-to="lineAtStop"
                :show-stops="stopNames.length > 1"
            />
        </template>
    </article>
</template>

<script setup lang="ts">
import { computed, ref, shallowRef, watch } from "vue";
import { type RouteLocationRaw, useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import api from "@/api";
import {
    convertTimetableRange,
    isStopParam,
    lineParam,
    stopParam,
    type Departure,
    type Line,
    type Stop,
    type StopWithDestinations,
    type Track,
} from "@/model";
import {
    canonicalLineParams,
    canonicalStopParams,
    fetchLineDetails,
    fetchStopTracks,
    fetchTimetableDay,
    isNotFound,
    lineIds,
    linesOfStop,
    lineParams,
    stopLinesRoute,
    timetableDateFromQuery,
    timetableDateQuery,
    timetableLinesFromParams,
    timetableStopsFromParams,
    toggleLine,
    unknownLineParams,
    type FormerLines,
} from "@/timetable";
import { Temporal } from "@/time";
import { useToday } from "@/composables/useToday";
import { useSelectionStore } from "@/stores/selection";
import { useTimetableSettingsStore } from "@/stores/timetable-settings";
import StopTimetable from "@/components/timetable/StopTimetable.vue";

defineOptions({ name: "StopTimetablePage" });

/**
 * `stops`: the stops loaded, so the layout can name them, and the params naming none the provider has; `tracks`: the
 * tracks through them, the lines the layout lists
 */
const emit = defineEmits<{
    stops: [stops: StopWithDestinations[], missing: string[]];
    tracks: [stops: Stop[], tracks: Track[]];
}>();

const route = useRoute();
const router = useRouter();
const today = useToday();
const settings = useTimetableSettingsStore();
const { provider } = storeToRefs(useSelectionStore());

const providerId = computed(() => route.params.provider as string);
/** The stops as the URL names them, by their slugs, or by their ids until the page replaces them; several in a
 * multi-stop timetable */
const stopNames = computed(() => timetableStopsFromParams(route.params));
/** The lines shown as the URL names them: the ones a stop's timetable is limited to (`:lines`), or none for all of
 * them */
const namedLines = computed(() => timetableLinesFromParams(route.params));
/** The lines of the stops, once their tracks are loaded */
const stopLines = computed(() => linesOfStop(tracks.value ?? []).map(({ line }) => line));
/** The lines the URL names by a slug they had before they were renamed, as the API resolved them */
const formerLines = shallowRef<FormerLines>({});
/** The lines shown, named by their slugs wherever the stop's lines tell them */
const lines = computed(() => lineParams(namedLines.value, stopLines.value, formerLines.value));
/** The ids of the lines shown, which the API is asked for */
const shownIds = computed(() => lineIds(namedLines.value, stopLines.value, formerLines.value));

/** The stops as the URLs name them, by their slugs once loaded */
const stopParams = computed(() =>
    stopNames.value.map(name => {
        const found = loaded.value.find(({ stop }) => isStopParam(stop, name));

        return found ? stopParam(found.stop) : name;
    }),
);

// each line's table leads to the stops limited to the line, or toggles it among the lines shown (a shift, ctrl or cmd
// click), on the same day
const lineAtStop = (line: Line, toggle = false): RouteLocationRaw =>
    stopLinesRoute(
        providerId.value,
        stopParams.value,
        toggle ? toggleLine(lines.value, lineParam(line), stopLines.value.map(lineParam)) : [lineParam(line)],
        typeof route.query.date === "string" ? route.query.date : undefined,
    );

// the provider's details are loaded by the timetable's layout, nothing is asked of the API before they are
const ready = computed(() => provider.value?.id === providerId.value);
const range = computed(() => (provider.value?.timetable ? convertTimetableRange(provider.value.timetable) : null));

const date = computed({
    get: () => timetableDateFromQuery(route.query.date, today.value, range.value),
    set: date => {
        const query = { ...route.query };
        delete query.date;
        void router.push({ query: { ...query, ...timetableDateQuery(date, today.value) } });
    },
});

// until a view is picked, hour rows, like the timetable printed at the stop, whatever the lines shown, so choosing them
// doesn't change the view; the view picked is remembered for every stop
const view = computed({
    get: () => settings.view ?? "hours",
    set: view => settings.update({ view }),
});

type LoadedStop = { stop: StopWithDestinations; tracks: Track[] };

/** The stops found, each with its tracks, in the URL's order; empty until they are loaded */
const loaded = shallowRef<LoadedStop[]>([]);
/** The tracks through the stops, once they are loaded */
const tracks = shallowRef<Track[] | null>(null);
/** The params naming no stop of the provider's; the others are shown */
const missing = shallowRef<string[]>([]);

/** The stops or the day failed to load */
const failed = ref(false);
/** None of the stops the URL names is the provider's */
const nothingFound = computed(() => tracks.value !== null && loaded.value.length === 0);

/** The stops' ids, once they are loaded */
const stopIds = computed(() => loaded.value.map(({ stop }) => stop.id).join(","));

watch(
    [() => stopNames.value.join(","), ready],
    async ([, ready], _, onCleanup) => {
        const names = stopNames.value;

        // the URL naming the stops loaded by their slugs instead of their ids is the same page
        if (
            tracks.value &&
            names.length === loaded.value.length + missing.value.length &&
            names.every(
                name => missing.value.includes(name) || loaded.value.some(({ stop }) => isStopParam(stop, name)),
            )
        ) {
            nameBySlug();
            return;
        }

        let current = true;
        onCleanup(() => (current = false));

        // a stop added to the ones shown keeps what was loaded of the others
        const before = loaded.value;
        tracks.value = null;
        failed.value = false;

        if (!ready) {
            loaded.value = [];
            return;
        }

        let found: (LoadedStop | null)[];
        try {
            found = await Promise.all(
                names.map(name => before.find(({ stop }) => isStopParam(stop, name)) ?? fetchStop(name)),
            );
        } catch (error) {
            if (current) {
                console.error("Failed to fetch the stops", error);
                loaded.value = [];
                failed.value = true;
            }
            return;
        }

        const stops = found.filter((stop): stop is LoadedStop => stop !== null);
        const stopTracks = uniqueTracks(stops.flatMap(({ tracks }) => tracks));
        const known = linesOfStop(stopTracks).map(({ line }) => line);
        // lines named by none of the stops' lines' slugs or ids may be named by a slug they had before
        const former = await fetchFormerLines(unknownLineParams(namedLines.value, known));

        if (!current) {
            return;
        }

        formerLines.value = former;
        loaded.value = stops;
        missing.value = names.filter((_, index) => found[index] === null);
        tracks.value = stopTracks;
        emit(
            "stops",
            stops.map(({ stop }) => stop),
            missing.value,
        );
        emit(
            "tracks",
            stops.map(({ stop }) => stop),
            stopTracks,
        );
        nameBySlug();
    },
    { immediate: true },
);

/** A stop with the tracks through it, `null` when the provider has no such stop */
async function fetchStop(name: string): Promise<LoadedStop | null> {
    try {
        // the header lists only the main destinations, like the stop lists; 1.4 takes the stop's slug, a former one,
        // or its id
        const details = await api.get("v1_stop_details", {
            version: "^1.4",
            params: { stop: name },
            query: { destinations: "main" },
        });
        const stop = details.data as StopWithDestinations;

        return { stop, tracks: await fetchStopTracks(api, stop.id) };
    } catch (error) {
        if (isNotFound(error)) {
            return null;
        }

        throw error;
    }
}

/** The tracks, each once: two stops of a combination are often on the same track */
function uniqueTracks(tracks: Track[]): Track[] {
    return [...new Map(tracks.map(track => [track.id, track])).values()];
}

/**
 * The lines the params name by a slug they had before they were renamed, as the API resolves them. A param the API
 * doesn't know, or fails to answer about, stays as it is, like a line the stop doesn't have.
 */
async function fetchFormerLines(params: string[]): Promise<FormerLines> {
    const found = await Promise.all(params.map(param => fetchLineDetails(api, param).catch(() => null)));

    return Object.fromEntries(params.flatMap((param, index) => (found[index] ? [[param, found[index]]] : [])));
}

/**
 * Stops or lines opened by their ids (a link from a node without slugs, an old bookmark) or by slugs they had before
 * they were renamed get their slug URL in place of it
 */
function nameBySlug() {
    const stopped = canonicalStopParams(
        route.params,
        loaded.value.map(({ stop }) => stop),
    );
    const lined = canonicalLineParams(stopped ?? route.params, stopLines.value, formerLines.value);
    const params = lined ?? stopped;

    if (params) {
        void router.replace({ name: route.name, params, query: route.query, hash: route.hash });
    }
}

/** The day shown; the previous one stays while the next loads, so the page keeps its height and its scroll */
const departures = shallowRef<Departure[]>([]);
/** A day is being fetched */
const loading = ref(true);
/** When the day shown was fetched, only when it is today: the timetable scrolls to that time */
const seenAt = shallowRef<Temporal.Instant | undefined>();

// dates, ranges and lists of lines are new objects whenever the route or the provider's details change, only another
// day or other lines refetch
watch(
    [stopIds, () => shownIds.value.join(","), () => date.value.toString(), tracks, () => range.value !== null],
    async ([stops, shownLines, day, tracks, hasTimetable], _, onCleanup) => {
        let current = true;
        onCleanup(() => (current = false));

        loading.value = true;

        if (!tracks || !hasTimetable || stops === "") {
            return;
        }

        try {
            const shown = Temporal.PlainDate.from(day);
            const entries = await fetchTimetableDay(
                api,
                { stop: stops.split(","), lines: shownLines ? shownLines.split(",") : [], date: shown },
                tracks,
                loaded.value.map(({ stop }) => stop),
            );

            if (current) {
                departures.value = entries;
                failed.value = false;
                loading.value = false;
                seenAt.value = shown.equals(today.value) ? Temporal.Now.instant() : undefined;
            }
        } catch (error) {
            if (current) {
                console.error("Failed to fetch the timetable", error);
                failed.value = true;
                loading.value = false;
            }
        }
    },
    { immediate: true },
);
</script>

<style scoped>
@reference "@styles/tailwind.css";

.stop-timetable-page {
    @apply section-surface;
}

.no-timetable,
.failed {
    margin-block-start: --spacing(4);
    color: var(--color-muted);
}
</style>
