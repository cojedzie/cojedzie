<template>
    <div class="page-container timetable-page">
        <header class="header">
            <!-- the start has nowhere to go back to -->
            <ui-breadcrumbs v-if="route.name !== 'timetable'" :crumbs="crumbs" class="trail" />
            <!-- what the page is about, a line at a stop naming both; on the search its own section's title says it -->
            <h1 class="heading" :class="{ 'visually-hidden': !onLineRoute && !route.params.stop }">
                <template v-if="route.params.stop">
                    Rozkład na
                    <stop-label v-if="headingStop" :stop="headingStop" />
                    <template v-else>przystanku</template>
                    <template v-if="onLineRoute || shownLines.length > 0 || stopLines.length > 0">
                        dla
                        <!-- the lines shown switch to others of the stop's lines, all of them to a few -->
                        <timetable-line-picker
                            v-if="onLineRoute ? pickedLines.length > 0 : stopLines.length > 0"
                            :chosen="pickedLines"
                            :lines="stopLines"
                            :all-to="wholeStop"
                            @choose="choose"
                        />
                        <template v-else>linii</template>
                    </template>
                </template>
                <template v-else-if="onLineRoute">
                    Rozkład linii
                    <line-symbol v-if="headingLine" :line="headingLine" size="large" />
                </template>
                <template v-else>Rozkłady jazdy</template>
            </h1>
            <!-- the stop's lines, under its name, each leading where the line picker does -->
            <stop-destinations
                v-if="route.params.stop && headingStop?.destinations?.length"
                :destinations="headingStop.destinations"
                :line-to="lineAtStop"
                :current="shownLines"
                wrap
                class="destinations"
            />
        </header>
        <div ref="columns" class="columns" :class="{ 'with-main': stopOpen }">
            <!-- the route's side view (the line page), otherwise the search, kept across routes with its query -->
            <!-- from md the side view never makes the page longer: it fills the column the main view makes as tall as it
                 needs, sticks under the app's header and scrolls on its own, see `.side` -->
            <div class="column side">
                <div class="side-frame">
                    <div class="side-pane">
                        <router-view v-slot="{ Component }" name="side">
                            <component :is="Component" v-if="Component" @line="line = $event" />
                            <timetable-start-page v-else :all-lines="allLines" :all-lines-failed="allLinesFailed" />
                        </router-view>
                    </div>
                </div>
            </div>
            <div class="column main">
                <router-view v-slot="{ Component }">
                    <component
                        :is="Component"
                        v-if="Component"
                        @stop="stop = $event"
                        @tracks="(stop: Stop, tracks: Track[]) => (stopTracks = { stop, tracks })"
                    />
                    <p v-else-if="onLine" class="hint">
                        Wybierz przystanek na trasie linii
                        <line-symbol v-if="line && isLineParam(line, route.params.line)" :line="line" />
                    </p>
                    <!-- from md every line fills the column while no line or stop is open, the search next to it -->
                    <line-board v-else :lines="allLines" :failed="allLinesFailed" :line-to="lineTo" class="board" />
                </router-view>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref, shallowRef, useTemplateRef, watch } from "vue";
import { type RouteLocationRaw, useRoute, useRouter } from "vue-router";
import {
    isLineParam,
    isStopParam,
    lineParam,
    type Line,
    type Stop,
    type StopWithDestinations,
    type Track,
} from "@/model";
import api from "@/api";
import {
    canonicalTimetablePath,
    fetchLines,
    lineParams,
    linesOfStop,
    timetableTitle,
    stopLinesRoute,
    timetableLinesFromParams,
    toggleLine,
} from "@/timetable";
import { BREADCRUMB_HOLD_MS, useBreadcrumbs } from "@/composables/useBreadcrumbs";
import { useHeightWhileBusy } from "@/composables/useHeightWhileBusy";
import { useDocumentHead } from "@/composables/useDocumentHead";
import { useHeld } from "@/composables/useHeld";
import { useSelectionStore } from "@/stores/selection";
import LineBoard from "@/components/line/LineBoard.vue";
import LineSymbol from "@/components/line/LineSymbol.vue";
import StopDestinations from "@/components/stop/StopDestinations.vue";
import StopLabel from "@/components/stop/StopLabel.vue";
import TimetableLinePicker from "@/components/timetable/TimetableLinePicker.vue";
import UiBreadcrumbs from "@/components/ui/UiBreadcrumbs.vue";
import TimetableStartPage from "@/pages/TimetableStartPage.vue";

defineOptions({ name: "TimetablePage" });

const route = useRoute();
const router = useRouter();
const selection = useSelectionStore();

// the timetable's days and hours are the provider's, its details are needed before anything is shown
void selection.loadProvider(route.params.provider as string);

// on a phone a stop's timetable stands alone, otherwise the left column does
const stopOpen = computed(() => route.params.stop !== undefined);
const onLine = computed(() => route.name === "timetable-line");

// the columns load on their own: switching the line, one of them could shorten the page before the other grows it
useHeightWhileBusy(useTemplateRef("columns"));

/** The line the line page loaded, named by the hint and the breadcrumbs without fetching it again */
const line = shallowRef<Line | null>(null);
/** The stop the stop's timetable loaded, named by the breadcrumbs */
const stop = shallowRef<StopWithDestinations | null>(null);
/** The tracks through the stop the stop's timetable loaded, their lines listed by the line picker */
const stopTracks = shallowRef<{ stop: Stop; tracks: Track[] } | null>(null);

/**
 * Every line of the provider, for the start's line board: loaded once the start is shown (no line open), and once per
 * provider; `null` while loading
 */
const allLines = shallowRef<Line[] | null>(null);
/** Every line couldn't be loaded; the board says so, the search works all the same */
const allLinesFailed = ref(false);
let allLinesOf: string | undefined;

watch(
    () => [route.params.provider as string, route.params.line !== undefined] as const,
    async ([provider, lineOpen]) => {
        if (lineOpen || allLinesOf === provider) {
            return;
        }

        allLinesOf = provider;
        allLines.value = null;
        allLinesFailed.value = false;

        try {
            const lines = await fetchLines(api);
            // a late answer for another provider is dropped
            if (allLinesOf === provider) {
                allLines.value = lines;
            }
        } catch {
            if (allLinesOf === provider) {
                allLinesFailed.value = true;
            }
        }
    },
    { immediate: true },
);

// a line on the board opens its page, which picks the direction; a router without it (a test's) shows no links
const lineTo = router.hasRoute("timetable-line")
    ? (line: Line) => ({ name: "timetable-line", params: { line: lineParam(line) } })
    : undefined;

const crumbs = useBreadcrumbs(() => ({ line: line.value, stop: stop.value }));

const onLineRoute = computed(() => route.params.line !== undefined);

// the heading names only the line or stop its route names, and like the crumbs keeps the previous one while the next
// loads, rather than flashing a placeholder between two names
const headingLine = useHeld(
    () => (line.value && isLineParam(line.value, route.params.line) ? line.value : null),
    BREADCRUMB_HOLD_MS,
);
const headingStop = useHeld(
    () => (stop.value && isStopParam(stop.value, route.params.stop) ? stop.value : null),
    BREADCRUMB_HOLD_MS,
);

// search engines index the page once, by its slug URL: the canonical link and the title follow the stop and line the
// route names, once they are loaded (the slug is not known before)
useDocumentHead(() => {
    const stopOpened = route.params.stop !== undefined;
    const lineOpened = route.params.line !== undefined;
    const openStop = stopOpened && stop.value && isStopParam(stop.value, route.params.stop) ? stop.value : null;
    const openLine = lineOpened && line.value && isLineParam(line.value, route.params.line) ? line.value : null;
    const loaded = (!stopOpened || openStop) && (!lineOpened || openLine);

    return {
        title: timetableTitle(openStop, openLine),
        canonical: loaded
            ? window.location.origin + canonicalTimetablePath(route.params.provider as string, openStop, openLine)
            : null,
    };
});

// the line picker lists the open stop's lines once they are loaded, and switches between them on the same day
const stopLines = computed(() =>
    stopTracks.value && isStopParam(stopTracks.value.stop, route.params.stop)
        ? linesOfStop(stopTracks.value.tracks)
        : [],
);
const sameDay = computed(() => (typeof route.query.date === "string" ? route.query.date : undefined));

// one line chosen is the line at the stop, several limit the stop's timetable to them, none show all of them; always on
// the same day
const linesAtStop = (lines: string[]): RouteLocationRaw =>
    stopLinesRoute(route.params.provider as string, route.params.stop as string, lines, sameDay.value);

// a line under the stop's name leads to it alone, or toggled among the lines shown (a shift, ctrl or cmd click)
const lineAtStop = (line: Line, toggle = false): RouteLocationRaw =>
    linesAtStop(
        toggle
            ? toggleLine(
                  shownLines.value,
                  lineParam(line),
                  stopLines.value.map(({ line }) => lineParam(line)),
              )
            : [lineParam(line)],
    );
const wholeStop = computed(() => linesAtStop([]));

/** The lines the open stop's timetable shows, named as URLs name them (a line's slug, as far as the stop's lines tell
 * it): a line at a stop's line, or the ones its `:lines` limit it to; none for all of them */
const shownLines = computed((): string[] =>
    route.params.stop
        ? lineParams(
              timetableLinesFromParams(route.params),
              stopLines.value.map(({ line }) => line),
          )
        : [],
);

// the line picker shows the lines shown: a line at a stop's line as soon as it is loaded, the lines a stop is limited
// to once its lines are, none for a whole stop; a line the stop doesn't have is left out
const pickedLines = computed((): Line[] => {
    if (onLineRoute.value) {
        return headingLine.value ? [headingLine.value] : [];
    }

    return stopLines.value.map(({ line }) => line).filter(line => shownLines.value.includes(lineParam(line)));
});

const choose = (lines: Line[]) => void router.push(linesAtStop(lines.map(lineParam)));
</script>

<style scoped>
@reference "@styles/tailwind.css";

/*
 * the departures page's layout: a third on the left, two thirds on the right; on a phone the pages stand alone. The
 * trail fills the band the departures page leaves empty under the app's header, so the heading starts higher.
 */
.timetable-page {
    @variant md {
        display: flex;
        flex-direction: column;
        padding-block-start: --spacing(2);
    }
}

/* the trail and the heading above both columns, the heading's text lined up with the page */
.header {
    display: flex;
    flex-direction: column;
    margin-block-end: --spacing(6);
}

/* the crumbs' tap targets are taller than their text, this keeps the trail apart from the heading anyway */
.trail {
    margin-block-end: --spacing(2);

    @variant md {
        margin-block-end: --spacing(4);
    }
}

.heading {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: --spacing(3);
    margin: 0;
    font-size: var(--text-2xl);
    font-weight: var(--font-weight-medium);
    line-height: var(--leading-tight);

    @variant md {
        font-size: var(--text-3xl);
    }
}

.destinations {
    margin-block-start: --spacing(2);
    font-size: var(--text-sm);
}

/* from md down to the footer at least, so the side view has the window's height to fill even next to a short page */
.columns {
    display: flex;
    flex-wrap: wrap;
    margin-inline: calc(--spacing(4) * -1);

    @variant md {
        flex: 1;
    }
}

.column {
    inline-size: 100%;
    padding-inline: --spacing(4);
}

/*
 * from md the side view takes no room of its own: the frame fills the column, as tall as the main view makes it, and
 * the pane sticks in it under the app's header, no taller than the frame or the window, scrolling what doesn't fit
 */
.side {
    @variant md {
        position: relative;
        inline-size: calc(100% / 3);
    }
}

.side-frame {
    @variant md {
        position: absolute;
        inset: 0 --spacing(4);
    }
}

/* the pages' surfaces reach `--spacing(2)` past their box (`section-surface`): the pane makes room for that, or it
   would always scroll */
.side-pane {
    @variant md {
        position: sticky;
        inset-block-start: calc(var(--app-header-height) + --spacing(4));
        display: flex;
        flex-direction: column;
        max-block-size: min(calc(100% + --spacing(4)), calc(100dvh - var(--app-header-height) - --spacing(8)));
        margin: calc(--spacing(2) * -1);
        padding: --spacing(2);
        overflow-y: auto;
        overscroll-behavior: contain;
    }
}

.main {
    @variant md {
        inline-size: calc(100% * 2 / 3);
    }
}

/* on a phone the left column stands alone, without the hint or the board for the empty right column: the search
   shows the board under itself there */
.board {
    @variant max-md {
        display: none;
    }
}

.hint {
    padding-block: --spacing(16);
    color: var(--color-muted);
    text-align: center;

    @variant max-md {
        display: none;
    }
}

/* a phone shows an open stop's timetable alone */
.with-main .side {
    @variant max-md {
        display: none;
    }
}
</style>
