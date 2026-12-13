import { Meta, StoryObj } from "@storybook/vue3-vite";
import { fn, userEvent, within } from "storybook/test";
import TimetableLinePicker from "./TimetableLinePicker.vue";
import { lines } from "./timetable.fixtures";

const stopLines = [
    { line: lines.six, direction: "Łostowice" },
    { line: lines.eight, direction: "Jelitkowo" },
    { line: lines.bus, direction: "Przymorze Wielkie" },
    { line: lines.night, direction: "Oliwa" },
];

export default {
    title: "Timetable/Line Picker",
    component: TimetableLinePicker,
    args: {
        chosen: [lines.eight],
        lines: stopLines,
        allTo: { name: "timetable-stop", params: { provider: "trojmiasto", stop: "s1" } },
        onChoose: fn(),
    },
    argTypes: { chosen: { control: false }, lines: { control: false }, allTo: { control: false } },
    render: args => ({
        components: { TimetableLinePicker },
        setup: () => ({ args }),
        // in a heading, as the timetable's layout shows it
        template: `
            <h1 style="display: flex; align-items: center; gap: 0.75rem; margin: 0; font-size: 1.875rem; font-weight: 500">
                Rozkład linii <timetable-line-picker v-bind="args" />
            </h1>
        `,
    }),
    play: async ({ canvasElement }) => {
        await userEvent.click(within(canvasElement).getByRole("button", { name: /zmień lini/ }));
    },
} satisfies Meta<typeof TimetableLinePicker>;

type Story = StoryObj<typeof TimetableLinePicker>;

/** The stop's lines with where they go from it, the line shown ticked, and all of them together */
export const Open: Story = {};

/** A stop's timetable limited to several lines: all of them in the heading, ticked in the popup */
export const SeveralLines: Story = { args: { chosen: [lines.six, lines.bus] } };

/** Another line ticked, before "Pokaż wybrane" applies both */
export const TickingAnother: Story = {
    play: async ({ canvasElement }) => {
        await userEvent.click(within(canvasElement).getByRole("button", { name: /zmień lini/ }));
        await userEvent.click(within(canvasElement.ownerDocument.body).getByRole("checkbox", { name: /Linia\s+6/ }));
    },
};

/** Across the page on a phone, each row a 44px tap target */
export const Phone: Story = { globals: { viewport: { value: "mobile2", isRotated: false } } };
