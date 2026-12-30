<template>
    <ui-section title="Godziny odjazdów" aria-label="Rozkład jazdy" :aria-busy="loading ? 'true' : undefined">
        <template #actions>
            <!-- the day next to the heading from md; a phone has no room for it there -->
            <ui-date-picker v-if="desktop" v-model="date" v-bind="picker" />
            <!-- how the day is shown is set once and kept, so it waits behind the gear, out of the way of the day -->
            <ui-section-settings label="Ustawienia rozkładu" placement="bottom-end">
                <div class="settings">
                    <div class="field">
                        <span class="field-name" aria-hidden="true">Widok</span>
                        <ui-toggle-group v-model="view" :options="views" label="Widok" size="small" />
                    </div>
                    <div class="field">
                        <span class="field-name" aria-hidden="true">Grupowanie</span>
                        <ui-toggle-group v-model="grouping" :options="groupings" label="Grupowanie" size="small" />
                    </div>
                </div>
            </ui-section-settings>
        </template>

        <!-- on a phone the day comes first under the heading, across the whole width -->
        <ui-date-picker v-if="!desktop" v-model="date" v-bind="picker" class="picker" />

        <!-- the day shown before stays, dimmed, while the next loads -->
        <div ref="root" class="day" :class="{ busy: loading }">
            <p v-if="loading && departures.length === 0" class="empty">Wczytywanie rozkładu…</p>
            <p v-else-if="departures.length === 0" class="empty">Brak odjazdów w wybranym dniu</p>
            <timetable-list-per-line
                v-else-if="shown.kind === 'list-per-line'"
                :lists="shown.lists"
                :nearest="nearest"
                :line-to="lineTo"
                :show-stops="showStops"
            />
            <timetable-list-combined
                v-else-if="shown.kind === 'list-combined'"
                :entries="shown.entries"
                :nearest="nearest"
                :show-stops="showStops"
            />
            <timetable-hours-per-line
                v-else-if="shown.kind === 'hours-per-line'"
                :tables="shown.tables"
                :nearest="nearest"
                :line-to="lineTo"
                :show-stops="showStops"
            />
            <timetable-hours-combined v-else :rows="shown.rows" :nearest="nearest" :show-stops="showStops" />
        </div>
    </ui-section>
</template>

<script lang="ts" setup>
import { computed, nextTick, useTemplateRef, watch } from "vue";
import { useMediaQuery } from "@vueuse/core";
import type { RouteLocationRaw } from "vue-router";
import type { Departure, Line, TimetableRange } from "@/model";
import {
    buildCombinedTimetable,
    buildLineLists,
    buildLineTimetables,
    buildTimetableList,
    nearestEntry,
} from "@/timetable";
import { Temporal } from "@/time";
import type { UiToggleGroupOption } from "@/components/ui/UiToggleGroup.vue";
import TimetableHoursCombined from "@/components/timetable/TimetableHoursCombined.vue";
import TimetableHoursPerLine from "@/components/timetable/TimetableHoursPerLine.vue";
import TimetableListCombined from "@/components/timetable/TimetableListCombined.vue";
import TimetableListPerLine from "@/components/timetable/TimetableListPerLine.vue";
import UiDatePicker from "@/components/ui/UiDatePicker.vue";
import UiSection from "@/components/ui/UiSection.vue";
import UiSectionSettings from "@/components/ui/UiSectionSettings.vue";
import UiToggleGroup from "@/components/ui/UiToggleGroup.vue";

export type StopTimetableView = "list" | "hours";
export type StopTimetableGrouping = "line" | "combined";

defineOptions({ name: "StopTimetable" });

const props = defineProps<{
    /** The day's entries at the stop (`fetchTimetableDay`) */
    departures: Departure[];
    /** The provider's time zone, the timetable's hours are in it */
    timeZone: string;
    /** The days the timetable has, the date picker's limits */
    range?: TimetableRange;
    /** The next day is being fetched: the departures given stay shown, dimmed, until it comes, so the page keeps its
     * height and its scroll; with none it says it is loading */
    loading?: boolean;
    /** The moment the day is seen at, only when it is today: the views mark the first run not gone yet, scrolled to */
    now?: Temporal.Instant;
    /** Makes the heading of each line's table a link to where this leads (its timetable at the stop) */
    lineTo?: (line: Line, toggle?: boolean) => RouteLocationRaw;
    /** The timetable is of several stops: the views say which stop each run leaves from */
    showStops?: boolean;
}>();

/** The day shown */
const date = defineModel<Temporal.PlainDate>("date", { required: true });
const view = defineModel<StopTimetableView>("view", { default: "list" });
const grouping = defineModel<StopTimetableGrouping>("grouping", { default: "line" });

// the date sits next to the heading, small and plain, so it doesn't outweigh it
const desktop = useMediaQuery("(min-width: 768px)");
const picker = computed(() => ({ size: "small", min: props.range?.from, max: props.range?.to }) as const);

const views: UiToggleGroupOption<StopTimetableView>[] = [
    { value: "list", label: "Lista", icon: "timetable-list" },
    { value: "hours", label: "Godziny", icon: "timetable-hours" },
];
const groupings: UiToggleGroupOption<StopTimetableGrouping>[] = [
    { value: "line", label: "Linie" },
    { value: "combined", label: "Razem" },
];

const perLine = computed(() => grouping.value === "line");

// the key of the first run not gone yet; the views mark it with `data-nearest`
const nearest = computed(() => {
    if (!props.now) {
        return undefined;
    }

    const sorted = [...props.departures].sort((a, b) => Temporal.Instant.compare(a.scheduled, b.scheduled));
    return nearestEntry(
        sorted.map(departure => ({ departure })),
        props.now,
    )?.departure.key;
});

// only the view shown is built
const shown = computed(() => {
    const { departures, timeZone } = props;

    if (view.value === "list") {
        return perLine.value
            ? { kind: "list-per-line" as const, lists: buildLineLists(departures, date.value, timeZone) }
            : { kind: "list-combined" as const, entries: buildTimetableList(departures, date.value, timeZone) };
    }

    return perLine.value
        ? { kind: "hours-per-line" as const, tables: buildLineTimetables(departures, date.value, timeZone) }
        : { kind: "hours-combined" as const, rows: buildCombinedTimetable(departures, date.value, timeZone) };
});

// the first day shown and a view picked start at the current time; another stop, line or day keeps the page where
// the reader left it, and so does a minute passing
const root = useTemplateRef<HTMLElement>("root");
const scrollToNearest = async () => {
    await nextTick();
    root.value?.querySelector("[data-nearest]")?.scrollIntoView({ block: "center" });
};

let shownOnce = false;
watch(
    shown,
    () => {
        if (shownOnce || props.loading) {
            return;
        }

        shownOnce = true;
        void scrollToNearest();
    },
    { immediate: true },
);
watch([view, grouping], scrollToNearest);
</script>

<style scoped>
@reference "@styles/tailwind.css";

.busy {
    opacity: var(--opacity-muted);
    transition: opacity var(--duration-normal) var(--ease-in-out);
}

/* on a phone, across the whole width under the heading */
.picker {
    inline-size: 100%;
    margin-block-end: --spacing(2);
}

/* the names and the switches in two columns: the switches share a width, so their edges line up */
.settings {
    display: grid;
    grid-template-columns: auto auto;
    align-items: center;
    gap: --spacing(2) --spacing(4);
}

.field {
    display: contents;
}

.field-name {
    @apply settings-field-name;

    font-size: var(--text-xs);
    font-weight: bold;
}

.empty {
    margin-block-start: --spacing(4);
    color: var(--color-muted);
}
</style>
