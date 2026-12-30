<template>
    <div ref="group" class="toggle-group" :class="[variant, size, { animated, wrap }]" role="group" :aria-label="label">
        <div v-if="thumb" class="thumb" :style="thumb" aria-hidden="true" />
        <button
            v-for="option in options"
            ref="buttons"
            :key="String(option.value)"
            type="button"
            class="option"
            :class="{ selected: option.value === modelValue }"
            :aria-pressed="option.value === modelValue ? 'true' : 'false'"
            @click="modelValue = option.value"
        >
            <slot name="option" :option="option" :selected="option.value === modelValue">
                <ui-icon v-if="option.icon" :icon="option.icon" />
                <span class="caption">{{ option.label }}</span>
            </slot>
        </button>
        <slot name="after" />
    </div>
</template>

<script lang="ts" setup generic="T">
import { nextTick, ref, useTemplateRef, watch } from "vue";
import { useResizeObserver } from "@vueuse/core";
import type { PredefinedIcon } from "@/icons";
import UiIcon from "@/components/ui/UiIcon.vue";

export type UiToggleGroupOption<T> = { value: T; label: string; icon?: PredefinedIcon };

defineOptions({ name: "UiToggleGroup" });

/**
 * `option`: what an option shows instead of its icon and label, e.g. a line's symbol before it; put the text in a
 * `.caption` so it is cut or wrapped like the label. `after`: more of the group after its options, e.g. a menu of the
 * choices that don't fit; a `ui-control-segment`
 */
defineSlots<{
    option?: (props: { option: UiToggleGroupOption<T>; selected: boolean }) => unknown;
    after?: () => unknown;
}>();

const props = withDefaults(
    defineProps<{
        options: UiToggleGroupOption<T>[];
        /** Names the choice for screen readers, e.g. "Widok" */
        label: string;
        /** `primary` fills the selected option with the blue gradient, `normal` with black */
        variant?: "normal" | "primary";
        size?: "small" | "normal" | "large";
        /** Long labels wrap onto more lines instead of being cut, the options as tall as the tallest */
        wrap?: boolean;
    }>(),
    { variant: "normal", size: "normal" },
);

const modelValue = defineModel<T>({ required: true });

const group = useTemplateRef<HTMLElement>("group");
const buttons = useTemplateRef<HTMLButtonElement[]>("buttons");

// The thumb sits under the selected option and slides to the next one, like the switch's does. Options differ in
// width, so it takes the size and place of the selected button.
const thumb = ref<{ insetInlineStart: string; inlineSize: string }>();
// the thumb shows up in place at first, it slides only once it is there
const animated = ref(false);

function place() {
    const index = props.options.findIndex(option => option.value === modelValue.value);
    const button = buttons.value?.[index];

    if (!button || !group.value) {
        thumb.value = undefined;
        return;
    }

    // measured to the fraction of a pixel: a stretched group's buttons aren't whole pixels wide, and the offsets'
    // rounding would leave the thumb a pixel off its button
    const outer = group.value.getBoundingClientRect();
    const inner = button.getBoundingClientRect();

    thumb.value = {
        insetInlineStart: `${inner.left - outer.left - group.value.clientLeft}px`,
        inlineSize: `${inner.width}px`,
    };
}

watch([modelValue, () => props.options], () => nextTick(place));
useResizeObserver(group, () => {
    place();
    requestAnimationFrame(() => (animated.value = thumb.value !== undefined));
});
</script>

<style scoped>
@reference "@styles/tailwind.css";

.toggle-group {
    @apply ui-control;

    position: relative;
    isolation: isolate;

    &.primary {
        @apply ui-control-primary;
    }

    &.small {
        @apply ui-control-small;
    }

    &.large {
        @apply ui-control-large;
    }

    & .thumb {
        position: absolute;
        z-index: -1;
        /* the group's padding: the thumb sits inside it, as the buttons do */
        inset-block: 2px;
        border-radius: calc(var(--ui-control-radius) - 2px);
        background: var(--ui-control-fill);
    }

    &.animated .thumb {
        transition-property: inset-inline-start, inline-size;
        transition-duration: var(--duration-normal);
        transition-timing-function: var(--ease-in-out);

        @media (prefers-reduced-motion: reduce) {
            transition: none;
        }
    }

    & .option {
        @apply ui-control-segment;

        flex: 1 1 auto;
        min-inline-size: 0;

        &.selected {
            color: white;

            &:hover:not(:disabled) {
                background-color: transparent;
            }
        }
    }

    /* until the thumb is in place, the selected option is filled itself */
    &:not(.animated) .option.selected {
        &,
        &:hover:not(:disabled) {
            background: var(--ui-control-fill);
        }
    }

    /* deep: a caption may come from the `option` slot */
    & :deep(.caption) {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    /* the buttons stretch to the row's height, so a wrapped label makes every option taller, not just its own */
    &.wrap .option {
        /* the options share the row evenly: sized by their labels, a long one would squeeze the other into breaking
           its words */
        flex: 1 1 0;
        padding-block: --spacing(1);
    }

    /* deep, as above: the `option` slot's caption wraps too */
    &.wrap :deep(.caption) {
        /* a word longer than the option breaks too, nothing is cut */
        overflow-wrap: break-word;
        white-space: normal;
    }
}
</style>
