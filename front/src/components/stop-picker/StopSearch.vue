<template>
    <!-- stops only, found by name: a stop or a whole name at once is added to the ones chosen -->
    <div class="stop-search">
        <input
            ref="field"
            class="form-control form-control--framed"
            type="search"
            :value="query"
            placeholder="Nazwa przystanku"
            aria-label="Nazwa przystanku"
            @input="query = ($event.target as HTMLInputElement).value"
        />

        <p v-if="query.length < MIN_QUERY" class="message">Wpisz co najmniej {{ MIN_QUERY }} znaki nazwy.</p>
        <div v-else-if="!found" class="loading">
            <ui-icon icon="spinner" />
        </div>
        <p v-else-if="found.failed" class="message">Nie udało się wyszukać przystanków.</p>
        <p v-else-if="found.groups.length === 0" class="message">Brak przystanków dla „{{ found.query }}”</p>
        <div v-for="group in found.groups" v-else :key="group.name" class="group">
            <div class="group-header">
                <h3 class="group-name">{{ group.name }}</h3>
                <button
                    v-if="addable(group.stops).length > 1"
                    type="button"
                    class="btn btn-action all"
                    :aria-label="`Wybierz wszystkie: ${group.name}`"
                    @click="emit('select', addable(group.stops))"
                >
                    <ui-icon icon="add-all" />
                    wybierz wszystkie
                </button>
            </div>
            <ul class="group-stops">
                <li v-for="stop in group.stops" :key="stop.id">
                    <stop-picker-entry :stop="stop">
                        <template #primary-action>
                            <button
                                type="button"
                                class="btn btn-action stretched-link"
                                :disabled="isChosen(stop)"
                                :aria-label="
                                    isChosen(stop) ? `${stopName(stop)}, już wybrany` : `Dodaj: ${stopName(stop)}`
                                "
                                @click="emit('select', [stop])"
                            >
                                <ui-icon icon="add" />
                            </button>
                        </template>
                    </stop-picker-entry>
                </li>
            </ul>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, watch } from "vue";
import api from "@/api";
import type { Stop, StopWithDestinations } from "@/model";
import { stopName } from "@/timetable/model";
import { type FoundStopGroup, searchStopGroups } from "@/components/stop-picker/search";
import StopPickerEntry from "@/components/stop-picker/StopPickerEntry.vue";
import UiIcon from "@/components/ui/UiIcon.vue";

// the search of stops to add to the ones chosen (a multi-stop timetable's, #159), made to be shared with the
// departures page (#361): it only finds and emits, the page decides what choosing does
defineOptions({ name: "StopSearch" });

/** Stops are searched from this many characters, as on the departures page and the timetable search */
const MIN_QUERY = 3;
const DEBOUNCE = 400;

/** `chosen`: the stops already chosen, which can't be added again */
const props = withDefaults(defineProps<{ chosen?: Stop[] }>(), { chosen: () => [] });

/** `select`: the stops to add, one or the whole name's not chosen yet */
const emit = defineEmits<{ select: [stops: StopWithDestinations[]] }>();

type Found = { query: string; groups: FoundStopGroup[]; failed: boolean };

const query = ref("");
/** The stops found for a recent query, kept while a longer one is searched so they don't flicker away */
const found = shallowRef<Found | null>(null);

const isChosen = (stop: Stop) => props.chosen.some(chosen => chosen.id === stop.id);
const addable = (stops: StopWithDestinations[]) => stops.filter(stop => !isChosen(stop));

async function search(searched: string) {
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

    if (current.length < MIN_QUERY) {
        found.value = null;
        return;
    }

    timeout = setTimeout(() => search(current), DEBOUNCE);
});

onBeforeUnmount(() => clearTimeout(timeout));

// it opens to be typed in
const field = useTemplateRef<HTMLInputElement>("field");
onMounted(() => field.value?.focus());
</script>

<style scoped>
@reference "@styles/tailwind.css";

.stop-search {
    display: flex;
    flex-direction: column;
    gap: --spacing(3);
}

.loading {
    padding: --spacing(6);
    text-align: center;
}

.message {
    margin: 0;
    color: var(--color-muted);
    font-size: var(--text-sm);
}

.group-header {
    @apply list-header;

    justify-content: space-between;
}

.group-name {
    margin: 0;
    font-size: inherit;
}

/* "wybierz wszystkie" at the end of the name's heading, as in the departures page's search */
.all {
    display: inline-flex;
    gap: --spacing(1);
    align-items: center;
    margin-block: calc(--spacing(2) * -1);
    font-size: var(--text-sm);
}

.group-stops {
    @apply stop-entry-list;
}
</style>
