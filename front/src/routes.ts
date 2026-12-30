import { createRouter, createWebHistory, RouteRecordRaw } from "vue-router";
import { lineCrumb, stopCrumb } from "@/components/timetable/breadcrumbs";

export const routes: RouteRecordRaw[] = [
    { path: "/:provider", name: "departures", component: () => import("@/pages/MainPage.vue") },
    {
        // the page's columns: the search or the line page on the left, a stop's timetable on the right; the pages
        // under it keep the navigation entry active
        path: "/:provider/timetable",
        name: "timetable",
        component: () => import("@/pages/TimetablePage.vue"),
        meta: { breadcrumb: { label: () => "Rozkład", icon: "calendar" } },
        // the timetable on a stop, for lines: `/:stop`, `/:stop/lines/8`, `/:stop/lines/2,8`; `lines` shares the
        // stop's level, its static segment ranks before `:stop` and no stop has the slug `lines` (ADR 0045). Several
        // stops separated by commas make a multi-stop timetable (`/piotrkowska-01,piotrkowska-03`, #159)
        children: [
            {
                // the line page alone, on the left: the layout shows it (see `timetableSideLine`), so the route has
                // no view of its own and its right column waits for a stop
                path: "lines/:line",
                name: "timetable-line",
                components: {},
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
                // the stop limited to one line or several, separated by commas (`8`, `2,8`): one page whatever their
                // number, so choosing lines changes only the lines (#327)
                path: ":stop/lines/:lines",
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
