<template>
    <!-- the search, then the recent stops and every line until something is typed, the lines and stops found after;
         from md the layout shows every line in the right column instead -->
    <div class="timetable-start">
        <ui-section title="Rozkłady jazdy">
            <input
                class="form-control form-control--framed"
                type="search"
                :value="query"
                placeholder="Linia lub przystanek"
                aria-label="Linia lub przystanek"
                @input="query = ($event.target as HTMLInputElement).value"
            />
        </ui-section>

        <template v-if="query.length === 0">
            <ui-section v-if="history.all.length > 0" title="Ostatnio wybierane" aria-label="Ostatnio wybierane">
                <stop-picker-history>
                    <template #primary-action="{ stop }">
                        <timetable-stop-link :stop="stop" />
                    </template>
                </stop-picker-history>
            </ui-section>
            <line-board :lines="allLines" :failed="allLinesFailed" :line-to="lineTo" class="board" />
        </template>

        <ui-section v-if="lines.length > 0" title="Linie" aria-label="Linie">
            <ul class="found-lines">
                <li v-for="{ line, ends } in lines" :key="line.id">
                    <component
                        :is="lineTo ? RouterLink : 'div'"
                        v-bind="lineTo ? { to: lineTo(line) } : {}"
                        class="found-line"
                    >
                        <line-symbol :line="line" />
                        <span v-if="ends" class="ends">{{ ends }}</span>
                    </component>
                </li>
            </ul>
        </ui-section>

        <ui-section v-if="query.length >= MIN_STOP_QUERY" title="Przystanki" aria-label="Przystanki">
            <div v-if="!found" class="loading">
                <ui-icon icon="spinner" />
            </div>
            <p v-else-if="found.failed" class="message">Nie udało się wyszukać przystanków.</p>
            <p v-else-if="found.groups.length === 0" class="message">Brak przystanków dla „{{ found.query }}”</p>
            <!-- a group's name is only a heading: timetables are of single stops -->
            <div v-for="group in found.groups" v-else :key="group.name" class="group">
                <h3 class="heading">{{ group.name }}</h3>
                <ul class="group-stops">
                    <li v-for="stop in group.stops" :key="stop.id">
                        <stop-picker-entry :stop="stop">
                            <template #primary-action>
                                <timetable-stop-link :stop="stop" remember />
                            </template>
                        </stop-picker-entry>
                    </li>
                </ul>
            </div>
        </ui-section>
    </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, type PropType, ref, shallowRef, watch } from "vue";
import { RouterLink, useRouter } from "vue-router";
import api from "@/api";
import { useHistoryStore } from "@/stores/history";
import { type Line, lineParam } from "@/model";
import type { FoundLine } from "@/timetable";
import { searchLines } from "@/components/line/search";
import LineBoard from "@/components/line/LineBoard.vue";
import LineSymbol from "@/components/line/LineSymbol.vue";
import { type FoundStopGroup, searchStopGroups } from "@/components/stop-picker/search";
import StopPickerEntry from "@/components/stop-picker/StopPickerEntry.vue";
import StopPickerHistory from "@/components/stop-picker/StopPickerHistory.vue";
import TimetableStopLink from "@/components/timetable/TimetableStopLink.vue";
import UiIcon from "@/components/ui/UiIcon.vue";
import UiSection from "@/components/ui/UiSection.vue";

// the timetable's start: the search, lines by symbol opening a line's page and stops by name opening a stop's
// timetable, and until something is typed the recent stops and every line
defineOptions({ name: "TimetableStartPage" });

defineProps({
    /** Every line of the provider, which the layout loads; `null` while they load */
    allLines: { type: Array as PropType<Line[] | null>, default: null },
    /** Every line couldn't be loaded: the search and the recent stops work all the same */
    allLinesFailed: Boolean,
});

/** Stops are searched from this many characters, as on the departures page. */
const MIN_STOP_QUERY = 3;
/** Lines are searched from the first character, as short symbols ("2", "N") are whole ones. */
const MIN_LINE_QUERY = 1;
const DEBOUNCE = 400;

type Found = { query: string; groups: FoundStopGroup[]; failed: boolean };

const history = useHistoryStore();
const router = useRouter();

const query = ref("");
/**
 * The stops found for a recent query, kept while a longer one is searched so they don't flicker away; `null` below
 * the threshold, until the first answer
 */
const found = shallowRef<Found | null>(null);

/**
 * The lines found for a recent query with their ends, kept while the next one is searched; empty below the threshold,
 * until the first answer, or when the search failed
 */
const lines = shallowRef<FoundLine[]>([]);

async function searchLinesFor(searched: string) {
    let result: FoundLine[];
    try {
        result = await searchLines(api, searched);
    } catch {
        result = [];
    }

    // a late answer to an older query is dropped
    if (searched === query.value) {
        lines.value = result;
    }
}

async function searchStopsFor(searched: string) {
    let result: Found;
    try {
        result = { query: searched, groups: await searchStopGroups(api, searched), failed: false };
    } catch {
        result = { query: searched, groups: [], failed: true };
    }

    // a late answer to an older query is dropped
    if (searched === query.value) {
        found.value = result;
    }
}

let timeout: ReturnType<typeof setTimeout> | undefined;
watch(query, current => {
    clearTimeout(timeout);

    if (current.length < MIN_LINE_QUERY) {
        lines.value = [];
    }

    if (current.length < MIN_STOP_QUERY) {
        found.value = null;
    }

    if (current.length >= MIN_LINE_QUERY) {
        timeout = setTimeout(() => {
            searchLinesFor(current);
            if (current.length >= MIN_STOP_QUERY) {
                searchStopsFor(current);
            }
        }, DEBOUNCE);
    }
});

onBeforeUnmount(() => clearTimeout(timeout));

// a line opens its page, which picks the direction; a router without the page (Storybook's, a test's) gets the lines
// without links
const lineTo = router.hasRoute("timetable-line")
    ? (line: Line) => ({ name: "timetable-line", params: { line: lineParam(line) } })
    : undefined;
</script>

<style scoped>
@reference "@styles/tailwind.css";

/* from md the layout shows every line next to the search */
.board {
    @variant md {
        display: none;
    }
}

.found-lines {
    @apply list-underlined;

    & > li {
        padding: 0;
    }
}

/* a row like a stop's: the symbol, then the line's ends */
.found-line {
    display: flex;
    align-items: center;
    gap: --spacing(2);
    padding: --spacing(2) --spacing(1);
    color: inherit;
    text-decoration: none;

    &:is(a):hover {
        background: var(--color-hover-primary);
    }
}

.ends {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.heading {
    @apply list-header;
}

.loading {
    padding: --spacing(6);
    text-align: center;
}

.message {
    color: var(--color-muted);
}

.group:not(:last-child) {
    margin-block-end: --spacing(4);
}

.group-stops {
    @apply stop-entry-list;
}
</style>
