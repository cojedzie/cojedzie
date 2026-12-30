import { Meta, StoryObj } from "@storybook/vue3-vite";
import LineBoard from "./LineBoard.vue";
import type { Line, LineType } from "@/model";

const line = (symbol: string, type: LineType, night = false): Line => ({
    id: `l${symbol}`,
    slug: symbol.toLowerCase(),
    symbol,
    type,
    night,
    fast: false,
    $type: "vnd.cojedzie.line",
});

/** A network like Trójmiasto's, in no particular order: the board sorts it */
const network: Line[] = [
    ..."2 3 4 5 6 7 8 9 10 11 12".split(" ").map(symbol => line(symbol, "tram")),
    ..."21 23 24 25 26 27 28 29 30 31".split(" ").map(symbol => line(symbol, "trolleybus")),
    ..."100 101 102 103 104 105 106 108 110 111 112 113 115 116 117 118 120 122 123 124 126 127 130 131 132 136 138 139 140 141 142 143 144 148 149 150 154 155 156 157 158 162 164 168 169 171 174 175 178 179 181 184 186 189 199 200 201 205 207 210 227 232 283"
        .split(" ")
        .map(symbol => line(symbol, "bus")),
    ..."N1 N3 N4 N5 N6 N8 N9 N11 N13 N14".split(" ").map(symbol => line(symbol, "bus", true)),
    line("T8", "bus"),
];

export default {
    title: "Timetable/Line Board",
    component: LineBoard,
    args: {
        lines: network,
        lineTo: (line: Line) => ({ name: "timetable-line", params: { provider: "trojmiasto", line: line.slug } }),
    },
    argTypes: { lines: { control: false }, lineTo: { control: false } },
    render: args => ({
        components: { LineBoard },
        setup: () => ({ args }),
        template: `<div style="max-inline-size: 48rem"><line-board v-bind="args" /></div>`,
    }),
} satisfies Meta<typeof LineBoard>;

type Story = StoryObj<typeof LineBoard>;

/** Every line by type, numbers before letters, each tile a link to the line's page */
export const Network: Story = {};

/** Under the search on a phone, each tile a 44px tap target at least */
export const Phone: Story = { globals: { viewport: { value: "mobile2", isRotated: false } } };

export const Loading: Story = { args: { lines: null } };

/** The search and the recent stops work all the same */
export const Failed: Story = { args: { lines: null, failed: true } };
