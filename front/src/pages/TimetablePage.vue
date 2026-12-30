<template>
    <div class="page-container timetable-page">
        <header class="header">
            <ui-breadcrumbs :crumbs="crumbs" class="trail" />
            <div class="title">
                <!-- what the page is about: a line, or the lines shown at the stops below it, the same for any number of
                     lines; on the search its own section's title says it -->
                <h1 class="heading" :class="{ 'visually-hidden': !onLineRoute && !stopOpen }">
                    <template v-if="stopOpen">
                        Rozkład dla
                        <!-- the lines shown switch to others of the stop's lines, all of them to a few -->
                        <timetable-line-picker
                            v-if="stopLines.length > 0"
                            :chosen="pickedLines"
                            :lines="stopLines"
                            :all-to="wholeStop"
                            @choose="choose"
                        />
                        <template v-else-if="shownLines.length > 0">linii</template>
                        <template v-else>wszystkich linii</template>
                    </template>
                    <template v-else-if="onLineRoute">
                        Rozkład linii
                        <line-symbol v-if="headingLine" :line="headingLine" size="large" />
                    </template>
                    <template v-else>Rozkłady jazdy</template>
                </h1>
                <!-- on a phone, where the side column is hidden next to a stop, the way to the one line's route -->
                <router-link v-if="stopOpen && shownRoute" :to="shownRoute" class="route-link">
                    <ui-icon icon="destination" />
                    Trasa
                </router-link>
            </div>
            <!-- the stops the timetable is of, each with its directions and lines, the lines leading where the line
                 picker does -->
            <section v-if="stopOpen" class="stops" aria-labelledby="timetable-stops">
                <h2 id="timetable-stops" class="stops-title">Przystanki</h2>
                <div class="stop">
                    <stop-label v-if="headingStop" :stop="headingStop" class="stop-name" />
                    <span v-else class="stop-name pending">Przystanek</span>
                    <stop-destinations
                        v-if="headingStop?.destinations?.length"
                        :destinations="headingStop.destinations"
                        :line-to="lineAtStop"
                        :current="shownLines"
                        wrap
                        class="destinations"
                    />
                </div>
            </section>
        </header>
        <div ref="columns" class="columns" :class="{ 'with-main': stopOpen }">
            <!-- a line's route or the search, as the rider came (`timetableSideLine`), not by the number of lines; the same
                 instance stays across routes, so the search keeps its query and the line page its line -->
            <!-- from md the side view never makes the page longer: it fills the column the main view makes as tall as it
                 needs, sticks under the app's header and scrolls on its own, see `.side` -->
            <div class="column side">
                <div class="side-frame">
                    <div class="side-pane">
                        <timetable-line-page v-if="sideLine" :line="sideLine" @line="line = $event" />
                        <timetable-start-page v-else />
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
                    <p v-else-if="onLineRoute" class="hint">
                        Wybierz przystanek na trasie linii
                        <line-symbol v-if="line && isLineParam(line, route.params.line)" :line="line" />
                    </p>
                    <p v-else class="hint">Wybierz przystanek albo linię</p>
                </router-view>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, shallowRef, useTemplateRef, watch } from "vue";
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
import {
    canonicalTimetablePath,
    chooseTrack,
    lineParams,
    linesOfStop,
    timetableTitle,
    stopLinesRoute,
    timetableLinesFromParams,
    timetableSideLine,
    toggleLine,
} from "@/timetable";
import { BREADCRUMB_HOLD_MS, useBreadcrumbs } from "@/composables/useBreadcrumbs";
import { useHeightWhileBusy } from "@/composables/useHeightWhileBusy";
import { useDocumentHead } from "@/composables/useDocumentHead";
import { useHeld } from "@/composables/useHeld";
import { useSelectionStore } from "@/stores/selection";
import LineSymbol from "@/components/line/LineSymbol.vue";
import StopDestinations from "@/components/stop/StopDestinations.vue";
import StopLabel from "@/components/stop/StopLabel.vue";
import TimetableLinePicker from "@/components/timetable/TimetableLinePicker.vue";
import UiBreadcrumbs from "@/components/ui/UiBreadcrumbs.vue";
import UiIcon from "@/components/ui/UiIcon.vue";
import TimetableLinePage from "@/pages/TimetableLinePage.vue";
import TimetableStartPage from "@/pages/TimetableStartPage.vue";

defineOptions({ name: "TimetablePage" });

const route = useRoute();
const router = useRouter();
const selection = useSelectionStore();

// the timetable's days and hours are the provider's, its details are needed before anything is shown
void selection.loadProvider(route.params.provider as string);

// on a phone a stop's timetable stands alone, otherwise the left column does
const stopOpen = computed(() => route.params.stop !== undefined);
const onLineRoute = computed(() => route.name === "timetable-line");

// the columns load on their own: switching the line, one of them could shorten the page before the other grows it
useHeightWhileBusy(useTemplateRef("columns"));

/** The line the line page loaded, named by the hint and the breadcrumbs without fetching it again */
const line = shallowRef<Line | null>(null);
/** The stop the stop's timetable loaded, named by the breadcrumbs */
const stop = shallowRef<StopWithDestinations | null>(null);
/** The tracks through the stop the stop's timetable loaded, their lines listed by the line picker */
const stopTracks = shallowRef<{ stop: Stop; tracks: Track[] } | null>(null);

const crumbs = useBreadcrumbs(() => ({ line: line.value, stop: stop.value }));

/** The line whose route the side column shows, `null` for the search: kept while the stop's lines change, picked anew
 * by a line's page and the search, and by the URL for a stop opened afresh (`undefined` until the first route) */
const sideLine = shallowRef<string | null>();
watch(
    () => [route.name, route.params.line, route.params.stop, route.params.lines],
    () => (sideLine.value = timetableSideLine(route, sideLine.value)),
    { immediate: true },
);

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

// the line picker lists the open stop's lines once they are loaded, and switches between them on the same day
const stopLines = computed(() =>
    stopTracks.value && isStopParam(stopTracks.value.stop, route.params.stop)
        ? linesOfStop(stopTracks.value.tracks)
        : [],
);
const sameDay = computed(() => (typeof route.query.date === "string" ? route.query.date : undefined));

// the lines chosen limit the stop's timetable to them, none show all of them; always on the same day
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
 * it): the ones its `:lines` limit it to; none for all of them */
const shownLines = computed((): string[] =>
    route.params.stop
        ? lineParams(
              timetableLinesFromParams(route.params),
              stopLines.value.map(({ line }) => line),
          )
        : [],
);

// the line picker shows the lines shown once the stop's lines are loaded, none for a whole stop; a line the stop doesn't
// have is left out
const pickedLines = computed((): Line[] =>
    stopLines.value.map(({ line }) => line).filter(line => shownLines.value.includes(lineParam(line))),
);

// "Trasa" leads to the one line's route as the line page shows it: the URL's track when it runs through the stop,
// otherwise the line's first track through it, main before side; all the stop's tracks run through it. Like the
// heading, it stays while the next stop's tracks load, rather than leaving the header shorter for a moment
const trackRoute = computed((): RouteLocationRaw | null => {
    const [only, ...others] = shownLines.value;

    if (
        only === undefined ||
        others.length > 0 ||
        !stopTracks.value ||
        !isStopParam(stopTracks.value.stop, route.params.stop)
    ) {
        return null;
    }

    const lineTracks = stopTracks.value.tracks.filter(track => isLineParam(track.line, only));
    const shown = chooseTrack(lineTracks, { query: route.query.track });

    return shown
        ? {
              name: "timetable-line",
              params: { provider: route.params.provider as string, line: lineParam(shown.line) },
              query: { track: shown.id },
          }
        : null;
});
const heldRoute = useHeld(trackRoute, BREADCRUMB_HOLD_MS);
const shownRoute = computed(() => (shownLines.value.length === 1 ? heldRoute.value : null));

// search engines index the page once, by its slug URL: the canonical link and the title follow the stop and line the
// route names, once they are loaded (the slug is not known before)
useDocumentHead(() => {
    const stopOpened = stopOpen.value;
    // a stop limited to one line is about that line too, several lines are only about the stop
    const lineOpened = onLineRoute.value || (stopOpened && shownLines.value.length === 1);
    const openStop = stopOpened && stop.value && isStopParam(stop.value, route.params.stop) ? stop.value : null;
    const lineOfPage = line.value && isLineParam(line.value, route.params.line) ? line.value : null;
    const openLine = !lineOpened ? null : onLineRoute.value ? lineOfPage : (pickedLines.value[0] ?? null);
    const loaded = (!stopOpened || openStop) && (!lineOpened || openLine);

    return {
        title: timetableTitle(openStop, openLine),
        canonical: loaded
            ? window.location.origin + canonicalTimetablePath(route.params.provider as string, openStop, openLine)
            : null,
    };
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

/* the heading, and on a phone the way to the line's route at its end */
.title {
    display: flex;
    gap: --spacing(3);
    align-items: center;
    justify-content: space-between;
}

/* on a phone only, from md the line's route is in the side column; a 44px tap target */
.route-link {
    display: inline-flex;
    flex-shrink: 0;
    gap: --spacing(1);
    align-items: center;
    min-block-size: --spacing(11);
    font-size: var(--text-sm);

    @variant md {
        display: none;
    }
}

/* the stops under the heading, titled like a list's header */
.stops {
    margin-block-start: --spacing(4);
}

.stops-title {
    margin: 0 0 --spacing(1);
    color: var(--color-muted);
    font-size: var(--text-sm);
    font-weight: var(--font-weight-medium);
}

.stop-name {
    font-size: var(--text-lg);
    font-weight: var(--font-weight-medium);
}

.pending {
    color: var(--color-muted);
}

.destinations {
    margin-block-start: --spacing(1);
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

/* on a phone the left column stands alone, without the hint for the empty right column */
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
