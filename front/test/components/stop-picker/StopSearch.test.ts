// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { flushPromises, mount } from "@vue/test-utils";
import StopSearch from "@/components/stop-picker/StopSearch.vue";

const get = vi.hoisted(() => vi.fn());
vi.mock("@/api", () => ({ default: { get } }));

const stop = (id: string, name: string, variant: string) => ({ id, name, variant, $type: "vnd.cojedzie.stop" });
const up = stop("s1", "Piotrkowska", "01");
const down = stop("s2", "Piotrkowska", "02");
const across = stop("s3", "Piotrkowska", "03");
const alone = stop("s4", "Piotrkowo", "01");

const global = {
    stubs: {
        UiIcon: true,
        StopPickerEntry: {
            props: ["stop"],
            template: '<div class="entry"><slot name="primary-action" />{{ stop.name }} {{ stop.variant }}</div>',
        },
    },
};

async function search(chosen = [up]) {
    const wrapper = mount(StopSearch, { props: { chosen }, global });
    await wrapper.find("input").setValue("Piotr");
    await vi.advanceTimersByTimeAsync(400);
    await flushPromises();

    return wrapper;
}

describe("StopSearch", () => {
    beforeEach(() => {
        vi.useFakeTimers();
        get.mockReset();
        get.mockResolvedValue({
            data: [
                { name: "Piotrkowska", stops: [up, down, across] },
                { name: "Piotrkowo", stops: [alone] },
            ],
        });
    });

    afterEach(() => vi.useRealTimers());

    it("adds a stop found, but not one chosen already", async () => {
        const wrapper = await search();
        const buttons = wrapper.findAll(".entry button");

        expect(buttons.map(button => [button.attributes("aria-label"), button.attributes("disabled")])).toEqual([
            ["Piotrkowska 01, już wybrany", ""],
            ["Dodaj: Piotrkowska 02", undefined],
            ["Dodaj: Piotrkowska 03", undefined],
            ["Dodaj: Piotrkowo 01", undefined],
        ]);

        await buttons[1].trigger("click");
        expect(wrapper.emitted("select")).toEqual([[[down]]]);
    });

    it("adds a whole name's stops not chosen yet at once", async () => {
        const wrapper = await search();
        const all = wrapper.findAll("button.all");

        // a name of a single stop has nothing to choose all of
        expect(all.map(button => button.attributes("aria-label"))).toEqual(["Wybierz wszystkie: Piotrkowska"]);

        await all[0].trigger("click");
        expect(wrapper.emitted("select")).toEqual([[[down, across]]]);
    });
});
