/*
 * Copyright (C) 2026 Kacper Donat
 *
 * @author Kacper Donat <kacper@kadet.net>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published
 * by the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

import { onScopeDispose, type Ref, watch } from "vue";

/**
 * Keeps the element at least as tall as it was while anything in it is busy (`aria-busy="true"`), and lets it go once
 * nothing is. Parts that load on their own, side by side, would otherwise leave the page shorter for a moment when the
 * first of them turns out shorter, and the browser would pull the scroll up for good, even though the page grows back
 * once the others arrive.
 */
export function useHeightWhileBusy(element: Readonly<Ref<HTMLElement | null>>): void {
    let observer: MutationObserver | undefined;

    const update = (element: HTMLElement) => {
        const busy = element.querySelector("[aria-busy=true]") !== null;

        if (busy && !element.style.minBlockSize) {
            element.style.minBlockSize = `${element.offsetHeight}px`;
        } else if (!busy && element.style.minBlockSize) {
            element.style.minBlockSize = "";
        }
    };

    watch(
        element,
        element => {
            observer?.disconnect();

            if (!element) {
                return;
            }

            observer = new MutationObserver(() => update(element));
            observer.observe(element, {
                subtree: true,
                childList: true,
                attributes: true,
                attributeFilter: ["aria-busy"],
            });
            update(element);
        },
        { immediate: true },
    );

    onScopeDispose(() => observer?.disconnect());
}
