<template>
    <ul class="stop-destinations" :class="{ wrapping: wrap }">
        <li v-for="destination in compacted" :key="destination.name" class="destination">
            <ul class="lines">
                <li v-for="line in destination.lines" :key="line.id">
                    <router-link
                        v-if="lineTo"
                        :to="lineTo(line)"
                        class="line"
                        :aria-label="`Linia ${line.symbol}`"
                        :aria-current="line.id === current ? 'page' : undefined"
                    >
                        <line-symbol :line="line" simple />
                    </router-link>
                    <line-symbol v-else :line="line" simple />
                </li>
            </ul>
            <span class="name">{{ destination.name }}</span>
        </li>
    </ul>
</template>

<script lang="ts" setup>
import { computed } from "vue";
import type { RouteLocationRaw } from "vue-router";
import type { Destination, Line } from "@/model";
import LineSymbol from "@/components/line/LineSymbol.vue";

defineOptions({ name: "StopDestinations" });

const props = defineProps<{
    /** Where the stop's lines go, each with the lines going there */
    destinations: Destination[];
    /** Wraps onto more rows instead of cutting the list at the end of one */
    wrap?: boolean;
    /** Makes each line a link to where this leads (its timetable at the stop); linked lines are never compacted */
    lineTo?: (line: Line) => RouteLocationRaw;
    /** The id of the line on show, its link marked current */
    current?: string;
}>();

// a few symbols say where the stop's lines go: stops of one name are one direction, and its lines of one type one
// symbol ("6, 8", "110…" for more than two); linked lines each keep their own symbol, as a link leads to one line
const compacted = computed(() => {
    const byName = new Map<string, Line[]>();
    for (const { stop, lines } of props.destinations) {
        byName.set(stop.name, [...(byName.get(stop.name) ?? []), ...(lines ?? [])]);
    }

    return [...byName.entries()].map(([name, lines]) => ({
        name,
        lines: props.lineTo ? uniqueLines(lines) : compactLines(lines),
    }));
});

function uniqueLines(lines: Line[]): Line[] {
    return lines.filter((line, index) => lines.findIndex(known => known.id === line.id) === index);
}

function compactLines(lines: Line[]): Line[] {
    const byType = new Map<string, Line[]>();
    for (const line of lines) {
        if (!byType.get(line.type)?.some(known => known.id === line.id)) {
            byType.set(line.type, [...(byType.get(line.type) ?? []), line]);
        }
    }

    return [...byType.values()].map(lines => ({
        ...lines[0],
        symbol: joinedSymbol(lines),
        night: lines.every(line => line.night),
        fast: lines.every(line => line.fast),
    }));
}

function joinedSymbol(lines: Line[]): string {
    if (lines.length > 2) {
        return `${lines[0].symbol}…`;
    }

    return lines.map(line => line.symbol).join(", ");
}
</script>

<style scoped>
@reference "@styles/tailwind.css";

.stop-destinations {
    @apply stop-list-inline;
    max-inline-size: 100%;

    &.wrapping {
        /* nothing is cut, and the links' focus rings reach past the list's edges */
        overflow: visible;
        white-space: normal;
    }
}

.destination {
    white-space: nowrap;
}

.lines {
    display: inline;
    padding: 0;

    & > li {
        display: inline-block;

        &:not(:first-child) {
            margin-inline-start: 0.25em;
        }
    }
}

/* a line's symbol as a link to its timetable, tinted when hovered and when it is the line on show */
.line {
    @apply focus-ring;

    display: inline-flex;
    padding: --spacing(0.5);
    border-radius: var(--radius-sm);
    color: inherit;
    text-decoration: none;

    &:hover {
        background: var(--color-hover);
        color: inherit;
        text-decoration: none;
    }

    &[aria-current="page"] {
        background: var(--color-hover-primary);
        /* hairline underline, as thick as a large line symbol's border */
        box-shadow: inset 0 -2px var(--color-primary);
    }
}

.name {
    margin-inline-start: --spacing(1);
}
</style>
