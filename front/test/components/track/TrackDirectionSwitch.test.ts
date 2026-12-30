// @vitest-environment happy-dom
import { describe, expect, it } from "vitest";
import { mount } from "@vue/test-utils";
import TrackDirectionSwitch from "@/components/track/TrackDirectionSwitch.vue";
import { tracks } from "@/components/track/track.fixtures";

const global = { stubs: { UiIcon: true, teleport: true } };

describe("TrackDirectionSwitch", () => {
    it("is the line's direction, each option the line's symbol and where it goes", () => {
        const wrapper = mount(TrackDirectionSwitch, {
            props: { tracks: tracks.tram, modelValue: tracks.tram[0] },
            global,
        });

        const group = wrapper.get("[role=group]");
        const options = group.findAll("button[aria-pressed]");

        expect(group.attributes("aria-label")).toBe("Kierunek");
        expect(options.map(option => [option.find(".line-symbol").text(), option.find(".caption").text()])).toEqual([
            ["6", "Jelitkowo"],
            ["6", "Łostowice Świętokrzyska"],
        ]);
    });
});
