<template>
    <!-- the stops chosen, each with its directions and lines: a multi-stop timetable's, made to be shared with the
         departures page (#361) -->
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
    </section>
</template>

<script setup lang="ts">
import { useId } from "vue";
import type { RouteLocationRaw } from "vue-router";
import type { Line, StopWithDestinations } from "@/model";
import { stopName } from "@/timetable/model";
import StopDestinations from "@/components/stop/StopDestinations.vue";
import StopLabel from "@/components/stop/StopLabel.vue";
import UiIcon from "@/components/ui/UiIcon.vue";
import UiTooltip from "@/components/ui/UiTooltip.vue";

defineOptions({ name: "ChosenStops" });

/** A stop as the URL names it, with the stop once it is loaded; `missing` when the provider has no such stop */
export type ChosenStop = { param: string; stop: StopWithDestinations | null; missing?: boolean };

defineProps<{
    stops: ChosenStop[];
    /** Makes the stops' lines links to where this leads (the timetable limited to the line) */
    lineTo?: (line: Line, toggle?: boolean) => RouteLocationRaw;
    /** The ids or slugs of the lines shown, marked current */
    current?: string[];
}>();

/** `remove`: the stop, as the URL names it, to leave out */
const emit = defineEmits<{ remove: [param: string] }>();

const titleId = useId();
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
</style>
