<template>
    <!-- the stops chosen, each with its directions and lines, and the way to add more: a multi-stop timetable's, made to
         be shared with the departures page (#361) -->
    <section class="chosen-stops" :aria-labelledby="titleId">
        <h2 :id="titleId" class="title">Przystanki</h2>
        <ul class="stops">
            <li v-for="entry in stops" :key="entry.param" class="stop">
                <div class="description">
                    <stop-label v-if="entry.stop" :stop="entry.stop" class="name" />
                    <span v-else-if="entry.missing" class="name missing">
                        Nie znaleziono przystanku „{{ entry.param }}”
                    </span>
                    <span v-else class="name pending">Przystanek</span>
                    <stop-destinations
                        v-if="entry.stop?.destinations?.length"
                        :destinations="entry.stop.destinations"
                        :line-to="lineTo"
                        :current="current"
                        wrap
                        class="destinations"
                    />
                </div>
                <!-- the last one stays: a timetable is of a stop at least -->
                <button
                    v-if="stops.length > 1"
                    type="button"
                    class="btn btn-action remove"
                    :aria-label="`Usuń przystanek ${entry.stop ? stopName(entry.stop) : entry.param}`"
                    @click="emit('remove', entry.param)"
                >
                    <ui-tooltip>Usuń przystanek</ui-tooltip>
                    <ui-icon icon="remove-stop" />
                </button>
            </li>
        </ul>

        <button
            ref="add-button"
            type="button"
            class="btn btn-action add"
            aria-haspopup="dialog"
            :aria-expanded="adding ? 'true' : 'false'"
            @click="adding = !adding"
        >
            <ui-icon icon="increment" />
            Dodaj przystanek
        </button>
        <teleport to="#popups">
            <!-- a sheet on a phone, a popup by the button from md -->
            <component
                :is="desktop ? UiDialog : UiSheet"
                v-if="adding"
                v-bind="desktop ? { reference: addButton, arrow: true, placement: 'bottom-start' } : {}"
                title="Dodaj przystanek"
                class="search-popup"
                @leave="adding = false"
            >
                <stop-search :chosen="chosen" @select="add" />
            </component>
        </teleport>
    </section>
</template>

<script setup lang="ts">
import { computed, ref, useId, useTemplateRef } from "vue";
import { useMediaQuery } from "@vueuse/core";
import type { RouteLocationRaw } from "vue-router";
import type { Line, StopWithDestinations } from "@/model";
import { stopName } from "@/timetable/model";
import StopDestinations from "@/components/stop/StopDestinations.vue";
import StopLabel from "@/components/stop/StopLabel.vue";
import StopSearch from "@/components/stop-picker/StopSearch.vue";
import UiDialog from "@/components/ui/UiDialog.vue";
import UiIcon from "@/components/ui/UiIcon.vue";
import UiSheet from "@/components/ui/UiSheet.vue";
import UiTooltip from "@/components/ui/UiTooltip.vue";

defineOptions({ name: "ChosenStops" });

/** A stop as the URL names it, with the stop once it is loaded; `missing` when the provider has no such stop */
export type ChosenStop = { param: string; stop: StopWithDestinations | null; missing?: boolean };

const props = defineProps<{
    stops: ChosenStop[];
    /** Makes the stops' lines links to where this leads (the timetable limited to the line) */
    lineTo?: (line: Line, toggle?: boolean) => RouteLocationRaw;
    /** The ids or slugs of the lines shown, marked current */
    current?: string[];
}>();

/** `remove`: the stop, as the URL names it, to leave out; `add`: the stops found to add */
const emit = defineEmits<{ remove: [param: string]; add: [stops: StopWithDestinations[]] }>();

const titleId = useId();
const desktop = useMediaQuery("(min-width: 768px)");
const addButton = useTemplateRef<HTMLButtonElement>("add-button");
const adding = ref(false);

/** The stops loaded, which the search can't add again */
const chosen = computed(() => props.stops.flatMap(({ stop }) => (stop ? [stop] : [])));

// picking a stop adds it and closes the search
function add(stops: StopWithDestinations[]) {
    adding.value = false;
    emit("add", stops);
}
</script>

<style scoped>
@reference "@styles/tailwind.css";

/* the stops under the page's heading, titled like a list's header */
.title {
    margin: 0 0 --spacing(1);
    color: var(--color-muted);
    font-size: var(--text-sm);
    font-weight: var(--font-weight-medium);
}

.stops {
    display: flex;
    flex-direction: column;
    gap: --spacing(3);
    margin: 0;
    padding: 0;
    list-style: none;
}

.stop {
    display: flex;
    gap: --spacing(2);
    align-items: flex-start;
}

.description {
    flex: 1;
    min-inline-size: 0;
}

.name {
    font-size: var(--text-lg);
    font-weight: var(--font-weight-medium);
}

.pending,
.missing {
    color: var(--color-muted);
}

.destinations {
    margin-block-start: --spacing(1);
    font-size: var(--text-sm);
}

/* 44px tap targets on a phone */
.remove {
    flex-shrink: 0;
    min-inline-size: --spacing(11);
    min-block-size: --spacing(11);

    @variant md {
        min-inline-size: auto;
        min-block-size: auto;
    }
}

.add {
    display: inline-flex;
    gap: --spacing(1);
    align-items: center;
    min-block-size: --spacing(11);
    margin-block-start: --spacing(2);
    font-size: var(--text-sm);

    @variant md {
        min-block-size: auto;
    }
}

/* the popup is wide enough for a stop's row with its destinations */
.search-popup {
    @variant md {
        inline-size: min(28rem, calc(100vw - --spacing(8)));
    }
}
</style>
