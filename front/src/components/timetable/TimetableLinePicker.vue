<template>
    <button
        ref="button"
        type="button"
        class="picker"
        :aria-label="label"
        aria-haspopup="dialog"
        :aria-expanded="open ? 'true' : 'false'"
        @click="open = !open"
    >
        <span v-if="chosen.length > 0" class="symbols">
            <line-symbol v-for="line in chosen" :key="line.id" :line="line" size="large" />
        </span>
        <template v-else>wszystkich linii</template>
        <ui-icon icon="chevron-down" />
    </button>
    <teleport to="#popups">
        <ui-dialog
            v-if="open"
            :reference="button"
            arrow
            flush
            placement="bottom-start"
            class="lines-popup"
            aria-label="Linie na tym przystanku"
            @leave="leave"
            @keydown.esc="close"
        >
            <form ref="content" class="content" @submit.prevent="apply" @focusout="focusOut">
                <fieldset class="lines">
                    <legend class="title">Linie na tym przystanku</legend>
                    <ul class="rows">
                        <li v-for="{ line, direction } in lines" :key="line.id">
                            <label class="row">
                                <input v-model="ticked" type="checkbox" :value="line.id" class="check" />
                                <span class="visually-hidden">Linia</span>
                                <line-symbol :line="line" />
                                <span class="direction">{{ direction }}</span>
                            </label>
                        </li>
                    </ul>
                </fieldset>
                <button type="submit" class="btn btn-primary apply">Pokaż wybrane</button>
                <hr class="divider" />
                <router-link :to="allTo" class="row all" @click="open = false">Wszystkie linie razem</router-link>
            </form>
        </ui-dialog>
    </teleport>
</template>

<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from "vue";
import type { RouteLocationRaw } from "vue-router";
import type { Line } from "@/model";
import type { StopLine } from "@/timetable";
import { usePopupFocus } from "@/composables/usePopupFocus";
import LineSymbol from "@/components/line/LineSymbol.vue";
import UiDialog from "@/components/ui/UiDialog.vue";
import UiIcon from "@/components/ui/UiIcon.vue";

// the lines a stop's timetable shows, in the page's heading, limiting it to other lines of the same stop or showing
// all of them together
defineOptions({ name: "TimetableLinePicker" });

const props = defineProps<{
    /** The lines shown, ticked when the popup opens; none when all of the stop's lines are */
    chosen: Line[];
    /** The stop's lines, with where they mainly go from it */
    lines: StopLine[];
    /** Where "Wszystkie linie razem" leads: the whole stop's timetable */
    allTo: RouteLocationRaw;
}>();

/** `choose`: the lines ticked when the rider applies them, in the popup's order; none for all of them */
const emit = defineEmits<{ choose: [lines: Line[]] }>();

const button = useTemplateRef<HTMLButtonElement>("button");
const content = useTemplateRef<HTMLElement>("content");
const open = ref(false);

/** The ids of the lines ticked, from the lines shown each time the popup opens */
const ticked = ref<string[]>([]);
watch(open, isOpen => {
    if (isOpen) {
        ticked.value = props.chosen.map(line => line.id);
    }
});

const label = computed(() => {
    if (props.chosen.length === 0) {
        return "Wszystkie linie, wybierz linie";
    }

    const symbols = props.chosen.map(line => line.symbol).join(", ");
    return props.chosen.length === 1 ? `Linia ${symbols}, zmień linię` : `Linie ${symbols}, zmień linie`;
});

const close = usePopupFocus(
    open,
    () => content.value,
    () => button.value,
);

/** The lines ticked, in the popup's order */
const tickedLines = () => props.lines.map(({ line }) => line).filter(line => ticked.value.includes(line.id));

function apply() {
    close();
    emit("choose", tickedLines());
}

// leaving the popup, by a click or by moving the focus out of it, applies the lines ticked as "Pokaż wybrane" does,
// unless they are the ones shown already; the focus stays where the rider took it
function leave(event?: Event) {
    if (!open.value) {
        return;
    }

    // a click on the button closes the popup, it doesn't open it again
    if (event && button.value?.contains(event.target as Node)) {
        event.stopPropagation();
    }

    open.value = false;

    const shown = props.chosen.map(line => line.id);
    const changed = ticked.value.length !== shown.length || ticked.value.some(id => !shown.includes(id));

    if (changed) {
        emit("choose", tickedLines());
    }
}

// a click outside is the dialog's `leave`; with no element taking the focus, it is one too
function focusOut(event: FocusEvent) {
    const to = event.relatedTarget as Node | null;

    if (to && !content.value?.contains(to)) {
        leave();
    }
}
</script>

<style scoped>
@reference "@styles/tailwind.css";

/* the symbols in the heading, a button only by its chevron and hover */
.picker {
    @apply focus-ring;

    display: inline-flex;
    align-items: center;
    gap: --spacing(1.5);
    margin: calc(--spacing(1) * -1) calc(--spacing(1.5) * -1);
    padding: --spacing(1) --spacing(1.5);
    border: 0;
    border-radius: var(--radius-lg);
    background: transparent;
    color: inherit;
    font: inherit;
    cursor: pointer;

    &:hover,
    &[aria-expanded="true"] {
        background: var(--color-hover);
    }
}

/* several lines wrap in a narrow heading */
.symbols {
    display: inline-flex;
    flex-wrap: wrap;
    gap: --spacing(1.5);
}

/* under the button from md, across the page on a phone */
.lines-popup {
    /* flush: the padding is the content's, inside this width */
    inline-size: --spacing(78);
    font-size: var(--text-sm);
    font-weight: normal;
    line-height: 1;

    @variant max-md {
        inline-size: calc(100vw - --spacing(8));
    }
}

/* the rows' highlights reach close to the popup's edges, a popup's usual padding would leave a frame around them */
.content {
    display: flex;
    flex-direction: column;
    padding: --spacing(1.5);
}

.lines {
    min-inline-size: 0;
    margin: 0;
    padding: 0;
    border: 0;
}

.title {
    margin: --spacing(1) 0 --spacing(1.5);
    padding-inline: --spacing(2);
    color: var(--color-muted);
    font-size: var(--text-xs);
    font-weight: bold;
}

/* the boxes and the symbols in columns of their own, so the directions line up */
.rows {
    display: grid;
    grid-template-columns: auto auto 1fr;
    margin: 0;
    padding: 0;
    list-style: none;
    gap: --spacing(0.5);

    & li {
        display: grid;
        grid-column: 1 / -1;
        grid-template-columns: subgrid;
    }

    & .row {
        display: grid;
        grid-column: 1 / -1;
        grid-template-columns: subgrid;
    }
}

/* compact rows in bold, set apart by the list's gap; 44px tap targets on a phone */
.row {
    display: flex;
    align-items: center;
    gap: --spacing(2.5);
    /* directions wrapped onto several lines keep off the highlight's edges */
    padding: --spacing(1.5) --spacing(2);
    border-radius: var(--radius-sm);
    color: var(--color-body);
    text-decoration: none;
    font-weight: bold;
    cursor: pointer;

    &:is(:hover, :focus-visible, :has(:focus-visible)) {
        background: var(--color-hover);
        color: var(--color-body);
        text-decoration: none;
    }

    &.all {
        min-block-size: --spacing(8);
    }

    &:has(:checked) {
        background: var(--color-hover-primary);
    }

    @variant max-md {
        min-block-size: --spacing(11);
    }
}

.check {
    @apply focus-ring;

    inline-size: --spacing(4);
    block-size: --spacing(4);
    margin: 0;
    accent-color: var(--color-primary);
}

/* under the lines, across the popup */
.apply {
    margin-block-start: --spacing(1.5);
    font-size: var(--text-sm);
    font-weight: bold;

    @variant max-md {
        min-block-size: --spacing(11);
    }
}

/* between the lines and all of them */
.divider {
    margin: --spacing(1.5) 0;
    border: 0;
    border-block-start: 1px dotted var(--color-divider);
}
</style>
