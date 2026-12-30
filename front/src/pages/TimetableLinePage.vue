<template>
    <!-- another line's route stays, dimmed, until the next one comes: the page keeps its height and its scroll -->
    <article class="line-page" :class="{ busy: loading && settled }" :aria-busy="loading ? 'true' : undefined">
        <div v-if="!settled" class="loading">
            <ui-icon icon="spinner" />
        </div>
        <p v-else-if="failed" class="message">Nie udało się wczytać linii.</p>
        <p v-else-if="!found" class="message">Nie znaleziono linii.</p>
        <p v-else-if="found.tracks.length === 0" class="message">Ta linia nie ma żadnej trasy.</p>
        <section v-else-if="track" class="route" aria-label="Trasa">
            <div class="direction">
                <track-direction-switch v-model="track" :tracks="found.tracks" />
            </div>
            <!-- a long route scrolls on its own next to the timetable, see `.stops` -->
            <div ref="stops" class="stops">
                <track-stop-rail :track="track" :current="stopId" :travel-times="travelTimes" />
            </div>
        </section>
    </article>
</template>

<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, useTemplateRef, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import api from "@/api";
import { convertTimetableRange, isLineParam, isStopParam, stopParam, type Line, type Stop, type Track } from "@/model";
import {
    canonicalLineParams,
    chooseTrack,
    fetchLine,
    fetchTravelTimes,
    pairedStop,
    timetableDateFromQuery,
    type LineWithTracks,
} from "@/timetable";
import { useToday } from "@/composables/useToday";
import { useSelectionStore } from "@/stores/selection";
import TrackDirectionSwitch from "@/components/track/TrackDirectionSwitch.vue";
import TrackStopRail from "@/components/track/TrackStopRail.vue";
import UiIcon from "@/components/ui/UiIcon.vue";

// a line's route: its tracks to pick from and the stops of the one picked, each opening the line's timetable there;
// the side column of a line's page and of the stops opened from it, so it stays next to them
defineOptions({ name: "TimetableLinePage" });

const props = defineProps<{
    /** The line shown, named as URLs name lines (its slug, an id or a former slug): the layout's, which on a stop can
     * be another than the lines the stop shows */
    line: string;
}>();

/** `line`: the line loaded, so the layout can name it */
const emit = defineEmits<{ line: [line: Line] }>();

const route = useRoute();
const router = useRouter();
const { provider } = storeToRefs(useSelectionStore());

const providerId = computed(() => route.params.provider as string);
const lineId = computed(() => props.line);
const stopId = computed(() => route.params.stop as string | undefined);

// the provider's details are loaded by the timetable's layout, nothing is asked of the API before they are
const ready = computed(() => provider.value?.id === providerId.value);

/** The line and its tracks; `null` when there is no such line */
const found = shallowRef<LineWithTracks | null>(null);
/** A line is being fetched */
const loading = ref(true);
/** Something is shown: a line, or why there is none; it stays while the next line loads */
const settled = ref(false);
const failed = ref(false);

watch(
    [lineId, ready],
    async ([id, ready], _, onCleanup) => {
        let current = true;
        onCleanup(() => (current = false));

        // the page is on its way out when the route has no line anymore
        if (!id) {
            return;
        }

        // the URL naming the line loaded by its slug instead of its id is the same page
        if (found.value && isLineParam(found.value.line, id)) {
            nameBySlug(found.value.line, id);
            return;
        }

        loading.value = true;

        if (!ready) {
            return;
        }

        try {
            const line = await fetchLine(api, id);

            if (current) {
                found.value = line;
                failed.value = false;
                settled.value = true;
                loading.value = false;

                if (line) {
                    emit("line", line.line);
                    nameBySlug(line.line, id);
                }
            }
        } catch (error) {
            if (current) {
                console.error("Failed to fetch the line", error);
                failed.value = true;
                settled.value = true;
                loading.value = false;
            }
        }
    },
    { immediate: true },
);

/**
 * A line's page opened by its id (a link from a node without slugs, an old bookmark) or a slug it had before it was
 * renamed gets its slug URL in place of it; on a stop the stop's page names its lines
 */
function nameBySlug(loaded: Line, named: string) {
    if (route.name !== "timetable-line") {
        return;
    }

    const params = canonicalLineParams(route.params, [loaded], { [named]: loaded });

    if (params) {
        void router.replace({ name: route.name, params, query: route.query, hash: route.hash });
    }
}

// a track picked replaces the URL's, so trying directions doesn't fill the history; with a stop open it moves to the
// track's stop on the same spot, when the track comes by
const track = computed({
    get: () => chooseTrack(found.value?.tracks ?? [], { query: route.query.track, stop: stopId.value }),
    set: (next: Track | undefined) => {
        if (!next) {
            return;
        }

        const query = { ...route.query, track: next.id };
        const open = openStop();
        const paired = open && pairedStop(open, next);

        void router.replace(
            paired ? { name: route.name, params: { ...route.params, stop: stopParam(paired) }, query } : { query },
        );
    },
});

// the travel times of the track shown on the timetable's day; none until they come, or when they can't be had
const today = useToday();
const date = computed(() => {
    const range = provider.value?.timetable ? convertTimetableRange(provider.value.timetable) : null;

    return timetableDateFromQuery(route.query.date, today.value, range);
});
const travelTimes = shallowRef<(number | null)[]>([]);

watch(
    [() => track.value?.id, () => date.value.toString(), ready],
    async ([id, day, ready], previous, onCleanup) => {
        let current = true;
        onCleanup(() => (current = false));

        // the times of another track or day would be wrong next to this one's stops
        if (id !== previous?.[0] || day !== previous?.[1]) {
            travelTimes.value = [];
        }

        if (!id || !ready) {
            return;
        }

        try {
            const times = await fetchTravelTimes(api, id, date.value);

            if (current) {
                travelTimes.value = times;
            }
        } catch (error) {
            // the route stays usable without them
            console.error("Failed to fetch the travel times", error);
        }
    },
    { immediate: true },
);

/** The open stop, as the line's tracks know it */
function openStop(): Stop | undefined {
    const id = stopId.value;

    return id === undefined
        ? undefined
        : found.value?.tracks.flatMap(track => track.stops ?? []).find(stop => isStopParam(stop, id));
}

// a route shown anew (a line loaded, another direction) starts at the open stop, when it scrolls on its own and the
// stop is out of sight; only the route's box scrolls, never the page
const stops = useTemplateRef<HTMLElement>("stops");
watch(
    () => track.value?.id,
    async () => {
        await nextTick();

        const box = stops.value;
        const current = box?.querySelector("[aria-current=page]");

        if (!box || !current || box.scrollHeight <= box.clientHeight) {
            return;
        }

        const shown = box.getBoundingClientRect();
        const stop = current.getBoundingClientRect();

        if (stop.top < shown.top || stop.bottom > shown.bottom) {
            box.scrollTop += stop.top - shown.top - (shown.height - stop.height) / 2;
        }
    },
);
</script>

<style scoped>
@reference "@styles/tailwind.css";

/*
 * from md the route fits the height it is given next to the timetable, down to the direction switch: its stops
 * scroll on their own, so picking one never needs the page scrolled
 */
.line-page {
    @apply section-surface;

    @variant md {
        display: flex;
        flex-direction: column;
        min-block-size: 0;
    }
}

.route {
    display: flex;
    flex-direction: column;
    gap: --spacing(3);
    min-block-size: 0;
}

.stops {
    @variant md {
        overflow-y: auto;
        overscroll-behavior: contain;
    }
}

/* the switch keeps to one row: its directions shorten, it doesn't widen the page */
.direction {
    display: flex;
    min-inline-size: 0;
}

.loading {
    padding: --spacing(6);
    text-align: center;
}

.busy {
    opacity: var(--opacity-muted);
    transition: opacity var(--duration-normal) var(--ease-in-out);
}

.message {
    margin-block-start: --spacing(4);
    color: var(--color-muted);
}
</style>
