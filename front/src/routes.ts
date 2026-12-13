import { createRouter, createWebHistory, RouteRecordRaw } from "vue-router";
import { lineCrumb, stopCrumb } from "@/components/timetable/breadcrumbs";

export const routes: RouteRecordRaw[] = [
    { path: "/:provider", name: "departures", component: () => import("@/pages/MainPage.vue") },
    {
        // the page's columns: the search or the line page on the left (`side`), a stop's timetable on the right; the
        // pages under it keep the navigation entry active
        path: "/:provider/timetable",
        name: "timetable",
        component: () => import("@/pages/TimetablePage.vue"),
        meta: { breadcrumb: { label: () => "Rozkład", icon: "calendar" } },
        // the timetable on a stop, for lines: `/:stop`, `/:stop/lines/8`, `/:stop/lines/2,8`; `lines` shares the
        // stop's level, its static segment ranks before `:stop` and no stop has the slug `lines` (ADR 0045)
        children: [
            {
                // the line page alone on the left, its right column waits for a stop
                path: "lines/:line",
                name: "timetable-line",
                components: { side: () => import("@/pages/TimetableLinePage.vue") },
                // the line page shows the track it was left on
                meta: { breadcrumb: { ...lineCrumb, parent: "timetable", query: ["track"] } },
            },
            {
                path: ":stop",
                name: "timetable-stop",
                component: () => import("@/pages/StopTimetablePage.vue"),
                meta: { breadcrumb: { ...stopCrumb, parent: "timetable" } },
            },
            {
                // one line at the stop (no comma), next to the line's page: the same line page instance stays on the
                // left while its stops are opened
                path: ":stop/lines/:line([^,/]+)",
                name: "timetable-stop-line",
                // a line at a stop is under the line's page, its sibling in the router
                meta: { breadcrumb: { ...stopCrumb, parent: "timetable-line" } },
                components: {
                    default: () => import("@/pages/StopTimetablePage.vue"),
                    side: () => import("@/pages/TimetableLinePage.vue"),
                },
            },
            {
                // the stop limited to several lines separated by commas (`2,8`), next to the search
                path: ":stop/lines/:lines([^/]*,[^/]*)",
                name: "timetable-stop-lines",
                component: () => import("@/pages/StopTimetablePage.vue"),
                meta: { breadcrumb: { ...stopCrumb, parent: "timetable" } },
            },
        ],
    },
    { path: "/", name: "providers", component: () => import("@/pages/ProviderChooserPage.vue") },
];

export const router = createRouter({
    routes,
    history: createWebHistory(),
});
