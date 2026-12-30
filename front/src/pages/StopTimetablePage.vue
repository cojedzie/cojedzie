<template>
    <article class="stop-timetable-page">
        <!-- the stop and the line are named by the page's heading, the stop's lines under it; on a phone, where the
             line page is hidden next to the stop, a line at a stop adds the way to it -->
        <header v-if="lineId && shownRoute" class="header">
            <router-link :to="shownRoute" class="route-link">
                <ui-icon icon="destination" />
                Trasa
            </router-link>
        </header>

        <template v-if="ready">
            <p v-if="!range" class="no-timetable">Ten przewoźnik nie udostępnia rozkładu jazdy.</p>
            <p v-else-if="failed" class="failed">Nie udało się wczytać rozkładu jazdy.</p>
            <stop-timetable
                v-else
                v-model:date="date"
                v-model:view="view"
                v-model:grouping="settings.grouping"
                :departures="departures"
                :loading="loading"
                :time-zone="provider.timezone"
                :range="range"
                :line-fixed="lines.length === 1"
                :now="seenAt"
                :line-to="lineId ? undefined : lineAtStop"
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
    isLineParam,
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
    chooseTrack,
    fetchLineDetails,
    fetchStopTracks,
    fetchTimetableDay,
    lineIds,
    linesOfStop,
    lineParams,
    stopLinesRoute,
    timetableDateFromQuery,
    timetableDateQuery,
    timetableLinesFromParams,
    toggleLine,
    unknownLineParams,
    type FormerLines,
} from "@/timetable";
import { Temporal } from "@/time";
import { BREADCRUMB_HOLD_MS } from "@/composables/useBreadcrumbs";
import { useHeld } from "@/composables/useHeld";
import { useToday } from "@/composables/useToday";
import { useRecentTimetablesStore } from "@/stores/recent-timetables";
import { useSelectionStore } from "@/stores/selection";
import { useTimetableSettingsStore } from "@/stores/timetable-settings";
import StopTimetable from "@/components/timetable/StopTimetable.vue";
import UiIcon from "@/components/ui/UiIcon.vue";

defineOptions({ name: "StopTimetablePage" });

/** `stop`: the stop loaded, so the layout can name it; `tracks`: the tracks through it, the lines the layout lists */
const emit = defineEmits<{ stop: [stop: StopWithDestinations]; tracks: [stop: Stop, tracks: Track[]] }>();

const route = useRoute();
const router = useRouter();
const today = useToday();
const settings = useTimetableSettingsStore();
const { provider } = storeToRefs(useSelectionStore());

const providerId = computed(() => route.params.provider as string);
/** The stop as the URL names it: by its slug, or by its id until the page replaces it */
const stopName = computed(() => route.params.stop as string);
const lineId = computed(() => route.params.line as string | undefined);
/** The lines shown as the URL names them: the line of a line at a stop, the ones a stop's timetable is limited to
 * (`:lines`), or none for all of them */
const namedLines = computed(() => timetableLinesFromParams(route.params));
/** The lines of the stop, once its tracks are loaded */
const stopLines = computed(() => linesOfStop(tracks.value ?? []).map(({ line }) => line));
/** The lines the URL names by a slug they had before they were renamed, as the API resolved them */
const formerLines = shallowRef<FormerLines>({});
/** The lines shown, named by their slugs wherever the stop's lines tell them */
const lines = computed(() => lineParams(namedLines.value, stopLines.value, formerLines.value));
/** The ids of the lines shown, which the API is asked for */
const shownIds = computed(() => lineIds(namedLines.value, stopLines.value, formerLines.value));

// on a stop's lines, each line's table leads to the line at the stop, or toggles it among the lines shown (a shift,
// ctrl or cmd click), on the same day
const lineAtStop = (line: Line, toggle = false): RouteLocationRaw =>
    stopLinesRoute(
        providerId.value,
        stop.value ? stopParam(stop.value) : stopName.value,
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

// until a view is picked, a stop's lines read best as a list, one line's day as hour rows, like the one printed at
// the stop; the view picked is remembered for both
const view = computed({
    get: () => settings.view ?? (lineId.value ? "hours" : "list"),
    set: view => settings.update({ view }),
});

const stop = shallowRef<StopWithDestinations | null>(null);
const tracks = shallowRef<Track[] | null>(null);

/** The stop's id, once it is loaded */
const stopId = computed(() => stop.value?.id);

watch(
    [stopName, ready],
    async ([name, ready], _, onCleanup) => {
        // the URL naming the stop loaded by its slug instead of its id is the same page
        if (stop.value && isStopParam(stop.value, name)) {
            nameBySlug(stop.value);
            return;
        }

        let current = true;
        onCleanup(() => (current = false));

        stop.value = null;
        tracks.value = null;

        if (!ready) {
            return;
        }

        // the header lists only the main destinations, like the stop lists; 1.4 takes the stop's slug, a former one, or
        // its id
        const details = await api.get("v1_stop_details", {
            version: "^1.4",
            params: { stop: name },
            query: { destinations: "main" },
        });
        const loaded = details.data as StopWithDestinations;

        if (!current) {
            return;
        }

        const stopTracks = await fetchStopTracks(api, loaded.id);
        const known = linesOfStop(stopTracks).map(({ line }) => line);
        // lines named by none of the stop's lines' slugs or ids may be named by a slug they had before
        const former = await fetchFormerLines(unknownLineParams(namedLines.value, known));

        if (!current) {
            return;
        }

        formerLines.value = former;
        stop.value = loaded;
        tracks.value = stopTracks;
        emit("stop", loaded);
        emit("tracks", loaded, stopTracks);
        nameBySlug(loaded);
    },
    { immediate: true },
);

/**
 * The lines the params name by a slug they had before they were renamed, as the API resolves them. A param the API
 * doesn't know, or fails to answer about, stays as it is, like a line the stop doesn't have.
 */
async function fetchFormerLines(params: string[]): Promise<FormerLines> {
    const found = await Promise.all(params.map(param => fetchLineDetails(api, param).catch(() => null)));

    return Object.fromEntries(params.flatMap((param, index) => (found[index] ? [[param, found[index]]] : [])));
}

/**
 * A stop or lines opened by their ids (a link from a node without slugs, an old bookmark) or by slugs they had before
 * they were renamed get their slug URL in place of it
 */
function nameBySlug(loaded: Stop) {
    const stopped = canonicalStopParams(route.params, loaded);
    const lined = canonicalLineParams(stopped ?? route.params, stopLines.value, formerLines.value);
    const params = lined ?? stopped;

    if (params) {
        void router.replace({ name: route.name, params, query: route.query, hash: route.hash });
    }
}

const recent = useRecentTimetablesStore();

// every timetable opened is remembered, from a link too, once the stop and its lines are known; another day of it is
// the same timetable
watch([stop, () => shownIds.value.join(",")], ([loaded, shown]) => {
    if (!loaded) {
        return;
    }

    const ids = shown ? shown.split(",") : [];
    const chosen = linesOfStop(tracks.value ?? []).filter(({ line }) => ids.includes(line.id));

    // lines the stop doesn't have aren't a timetable to come back to
    if (ids.length > 0 && chosen.length === 0) {
        return;
    }

    recent.record(providerId.value, { stops: [loaded], lines: chosen });
});

/** The day shown; the previous one stays while the next loads, so the page keeps its height and its scroll */
const departures = shallowRef<Departure[]>([]);
/** A day is being fetched */
const loading = ref(true);
const failed = ref(false);
/** When the day shown was fetched, only when it is today: the timetable scrolls to that time */
const seenAt = shallowRef<Temporal.Instant | undefined>();

// dates, ranges and lists of lines are new objects whenever the route or the provider's details change, only another
// day or other lines refetch
watch(
    [stopId, () => shownIds.value.join(","), () => date.value.toString(), tracks, () => range.value !== null],
    async ([stop, shownLines, day, tracks, hasTimetable], _, onCleanup) => {
        let current = true;
        onCleanup(() => (current = false));

        loading.value = true;

        if (!tracks || !hasTimetable) {
            return;
        }

        try {
            const shown = Temporal.PlainDate.from(day);
            const entries = await fetchTimetableDay(
                api,
                { stop, lines: shownLines ? shownLines.split(",") : [], date: shown },
                tracks,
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

// the line's track at this stop, as the line page shows it: the one in the URL when it runs through this stop,
// otherwise the line's first track through it, main before side; all the stop's tracks run through it
const track = computed(() => {
    const lineTracks = (tracks.value ?? []).filter(track => isLineParam(track.line, lineId.value));
    return chooseTrack(lineTracks, { query: route.query.track });
});

// the line page on that track
const trackRoute = computed((): RouteLocationRaw | null => {
    const shown = track.value;

    if (!shown || !router.hasRoute("timetable-line")) {
        return null;
    }

    return {
        name: "timetable-line",
        params: { provider: providerId.value, line: lineParam(shown.line) },
        query: { track: shown.id },
    };
});

// like the heading, the link stays while the next stop's tracks load, rather than leaving the page shorter for a moment
const shownRoute = useHeld(trackRoute, BREADCRUMB_HOLD_MS);
</script>

<style scoped>
@reference "@styles/tailwind.css";

.stop-timetable-page {
    @apply section-surface;
}

/* on a phone only, from md the line page is next to the stop; as far from the timetable as the page's header is from
   the columns */
.header {
    display: flex;
    margin-block-end: --spacing(6);
    font-size: var(--text-sm);

    @variant md {
        display: none;
    }
}

/* a 44px tap target */
.route-link {
    display: inline-flex;
    gap: --spacing(1);
    align-items: center;
    min-block-size: --spacing(11);
    margin-inline-start: auto;
}

.no-timetable,
.failed {
    margin-block-start: --spacing(4);
    color: var(--color-muted);
}
</style>
