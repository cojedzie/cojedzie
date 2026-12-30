<template>
    <!-- every line of the network, by vehicle type, so a rider recognises a line rather than knowing what to type -->
    <ui-section title="Wszystkie linie" aria-label="Wszystkie linie" :aria-busy="!lines && !failed">
        <p v-if="failed" class="message">Nie udało się wczytać linii.</p>
        <div v-else-if="!lines" class="loading">
            <ui-icon icon="spinner" />
        </div>
        <div v-for="group in groups" v-else :key="group.type" class="group">
            <h3 class="heading">{{ TYPE_NAMES[group.type] }}</h3>
            <ul class="tiles">
                <li v-for="line in group.lines" :key="line.id">
                    <component
                        :is="lineTo ? RouterLink : 'span'"
                        v-bind="lineTo ? { to: lineTo(line) } : {}"
                        class="tile"
                        :aria-label="`Linia ${line.symbol}`"
                    >
                        <!-- the group names the type, so the tile shows only the number; a night line keeps its dark badge -->
                        <line-symbol :line="line" simple />
                    </component>
                </li>
            </ul>
        </div>
    </ui-section>
</template>

<script setup lang="ts">
import { computed, type PropType } from "vue";
import { RouterLink, type RouteLocationRaw } from "vue-router";
import type { Line, LineType } from "@/model";
import { groupLinesByType } from "@/timetable";
import LineSymbol from "@/components/line/LineSymbol.vue";
import UiIcon from "@/components/ui/UiIcon.vue";
import UiSection from "@/components/ui/UiSection.vue";

defineOptions({ name: "LineBoard" });

const props = defineProps({
    /** Every line of the provider; `null` while they load */
    lines: { type: Array as PropType<Line[] | null>, default: null },
    /** The lines couldn't be loaded */
    failed: Boolean,
    /** Where a line's tile leads; without it the tiles aren't links */
    lineTo: { type: Function as PropType<(line: Line) => RouteLocationRaw>, default: undefined },
});

const TYPE_NAMES: Record<LineType, string> = {
    tram: "Tramwaje",
    trolleybus: "Trolejbusy",
    bus: "Autobusy",
    train: "Pociągi",
    other: "Inne",
    unknown: "Pozostałe",
};

const groups = computed(() => groupLinesByType(props.lines ?? []));
</script>

<style scoped>
@reference "@styles/tailwind.css";

.heading {
    @apply list-header;
}

.group:not(:last-child) {
    margin-block-end: --spacing(4);
}

/* tiles of one width, as many as fit in a row */
.tiles {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(--spacing(16), 1fr));
    gap: --spacing(1);
    margin: 0;
    padding: 0;
    list-style: none;
}

/* a 44px tap target at least */
.tile {
    @apply focus-ring;

    display: flex;
    align-items: center;
    justify-content: center;
    min-inline-size: --spacing(11);
    block-size: 100%;
    min-block-size: --spacing(11);
    border-radius: var(--radius-sm);
    color: inherit;
    text-decoration: none;

    &:is(a):hover {
        background: var(--color-hover-primary);
    }
}

.loading {
    padding: --spacing(6);
    text-align: center;
}

.message {
    color: var(--color-muted);
}
</style>
