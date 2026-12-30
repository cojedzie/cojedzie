<template>
    <!-- the timetables opened lately, each row its stop and what it shows there; opening one leaves it in its place -->
    <ul class="recent">
        <li v-for="row in rows" :key="row.key">
            <stop-picker-entry :stop="row.stop">
                <template #primary-action>
                    <router-link
                        :to="row.to"
                        class="btn btn-action stretched-link"
                        :aria-current="row.open ? 'page' : undefined"
                        @click="recent.keepPlace(row.entry)"
                    >
                        <ui-tooltip>rozkład jazdy</ui-tooltip>
                        <ui-icon icon="timetable" />
                    </router-link>
                </template>
            </stop-picker-entry>
        </li>
    </ul>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useRoute } from "vue-router";
import {
    isRecentTimetableOpen,
    recentTimetableDestinations,
    recentTimetableKey,
    recentTimetableRoute,
    type RecentTimetable,
} from "@/timetable";
import { useRecentTimetablesStore } from "@/stores/recent-timetables";
import StopPickerEntry from "@/components/stop-picker/StopPickerEntry.vue";
import UiIcon from "@/components/ui/UiIcon.vue";
import UiTooltip from "@/components/ui/UiTooltip.vue";

defineOptions({ name: "TimetableRecentList" });

const props = defineProps<{ entries: RecentTimetable[] }>();

const recent = useRecentTimetablesStore();
const route = useRoute();

// a row names the stop, and under it the chosen lines with their directions, or the stop's main destinations
const rows = computed(() =>
    props.entries.map(entry => ({
        entry,
        key: recentTimetableKey(entry),
        stop: { ...entry.stops[0], destinations: recentTimetableDestinations(entry) },
        to: recentTimetableRoute(route.params.provider as string, entry),
        open: isRecentTimetableOpen(entry, route.params),
    })),
);
</script>

<style scoped>
@reference "@styles/tailwind.css";

.recent {
    @apply stop-entry-list;
}
</style>
