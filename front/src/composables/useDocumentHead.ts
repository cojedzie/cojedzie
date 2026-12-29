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

import { onScopeDispose, toValue, watchEffect, type MaybeRefOrGetter } from "vue";

export type DocumentHead = {
    title: string;
    /** The absolute canonical URL, none while the page doesn't know it yet */
    canonical: string | null;
};

/**
 * Sets the document's title and `<link rel="canonical">` from `head`, following it as it changes; restores the
 * title and removes the link when the scope ends.
 */
export function useDocumentHead(head: MaybeRefOrGetter<DocumentHead>) {
    const previousTitle = document.title;
    let link: HTMLLinkElement | null = null;

    watchEffect(() => {
        const { title, canonical } = toValue(head);

        document.title = title;

        if (canonical === null) {
            link?.remove();
            link = null;
            return;
        }

        if (!link) {
            link = document.createElement("link");
            link.rel = "canonical";
            document.head.appendChild(link);
        }

        link.href = canonical;
    });

    onScopeDispose(() => {
        document.title = previousTitle;
        link?.remove();
        link = null;
    });
}
