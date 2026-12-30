<template>
    <div class="heading" :style="{ '--line-color': `var(--color-line-${line.type})` }">
        <h3 class="symbol">
            <router-link v-if="lineTo" v-slot="{ href, navigate }" :to="lineTo(line)" custom>
                <a :href="href" class="link" :aria-label="`Linia ${line.symbol}`" @click="follow($event, navigate)">
                    <line-symbol :line="line" />
                </a>
            </router-link>
            <line-symbol v-else :line="line" />
        </h3>
        <!-- where the line goes: its main headsign at the stop -->
        <span class="headsign"><slot /></span>
        <!-- in a multi-stop timetable, the stop the runs leave from -->
        <stop-label v-if="stop" :stop="stop" truncate class="stop" />
    </div>
</template>

<script lang="ts" setup>
import { type RouteLocationRaw, useRouter } from "vue-router";
import type { Line, Stop } from "@/model";
import LineSymbol from "@/components/line/LineSymbol.vue";
import StopLabel from "@/components/stop/StopLabel.vue";

defineOptions({ name: "TimetableLineHeading" });

const props = defineProps<{
    line: Line;
    /** The stop the line's runs leave from, named when the timetable is of several stops */
    stop?: Stop;
    /** Makes the line a link to where this leads (its timetable at the stop); with `toggle`, where a shift, ctrl or cmd
     * click leads (the line toggled among the lines shown) */
    lineTo?: (line: Line, toggle?: boolean) => RouteLocationRaw;
}>();

const router = useRouter();

function follow(event: MouseEvent, navigate: (event: MouseEvent) => unknown) {
    if (props.lineTo && (event.shiftKey || event.ctrlKey || event.metaKey)) {
        event.preventDefault();
        void router.push(props.lineTo(props.line, true));
    } else {
        void navigate(event);
    }
}
</script>

<style scoped>
@reference "@styles/tailwind.css";

/* a line's timetable at the stop: its symbol and where it goes, underlined in the line's colour */
.heading {
    display: flex;
    align-items: center;
    gap: --spacing(2);
    padding-block-end: --spacing(2);
    border-block-end: 2px solid var(--line-color, currentColor);
}

.symbol {
    margin: 0;
    font-size: var(--text-base);
    line-height: 1;
}

/* the line's symbol as a link to its timetable, tinted when hovered */
.link {
    @apply focus-ring;

    display: inline-flex;
    margin: calc(--spacing(0.5) * -1);
    padding: --spacing(0.5);
    border-radius: var(--radius-sm);
    color: inherit;
    text-decoration: none;

    &:hover {
        background: var(--color-hover);
        color: inherit;
        text-decoration: none;
    }
}

.headsign {
    flex: 1;
    min-inline-size: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* the stop at the end of the row, after where the line goes */
.stop {
    flex-shrink: 1;
    min-inline-size: 0;
    color: var(--color-muted);
    font-size: var(--text-sm);
}
</style>
