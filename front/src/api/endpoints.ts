/*
 * Copyright (C) 2021 Kacper Donat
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

import { Jsonified } from "@/utils";
import { Departure, Line, Provider, Stop, StopWithDestinations, Track, TrackStop } from "@/model";
import { Trip } from "@/model/trip";
import { Message } from "@/model/message";

// TParams and tResult are used for type storage
// eslint-disable-next-line @typescript-eslint/no-unused-vars
export type Endpoint<TParams extends string, TResult = unknown> = {
    template: string;
    version: string;
};

export type EndpointCollection = { [name: string]: Endpoint<string> };

export type Endpoints = {
    v1_trip_details: Endpoint<"provider" | "id", Jsonified<Trip>>;
    v1_departure_list: Endpoint<"provider", Jsonified<Departure>[]>;
    v1_message_all: Endpoint<"provider", Jsonified<Message>[]>;
    v1_line_list: Endpoint<"provider", Jsonified<Line>[]>;
    v1_line_details: Endpoint<"provider" | "line", Jsonified<Line>>;
    v1_provider_details: Endpoint<"provider", Jsonified<Provider>>;
    v1_provider_list: Endpoint<never, Jsonified<Provider>[]>;
    v1_stop_list: Endpoint<"provider", Jsonified<Stop>[]>;
    v1_track_list: Endpoint<"provider", Jsonified<Track>[]>;
    v1_track_stops_in_track: Endpoint<"provider" | "track", Jsonified<TrackStop>[]>;
    v1_stop_group_list: Endpoint<"provider", Jsonified<{ name: string; stops: Stop[] }>[]>;
    v1_stop_details: Endpoint<"provider" | "stop", Jsonified<StopWithDestinations>>;
    v1_stop_tracks: Endpoint<"provider" | "stop", Jsonified<{ order: number; track: Track }>[]>;
    v1_stop_timetable: Endpoint<"provider" | "stop", Jsonified<Departure>[]>;
};

export type EndpointParams<TEndpoints extends EndpointCollection, TEndpoint extends keyof TEndpoints> =
    TEndpoints[TEndpoint] extends Endpoint<infer TParams, unknown> ? { [name in TParams]: string } : never;

export type EndpointResult<TEndpoints extends EndpointCollection, TEndpoint extends keyof TEndpoints> =
    TEndpoints[TEndpoint] extends Endpoint<string, infer TResult> ? TResult : never;

export const endpoints: Endpoints = {
    v1_trip_details: {
        template: "/api/v1/{provider}/trips/{id}",
        version: "1.1",
    },
    v1_departure_list: {
        template: "/api/v1/{provider}/departures",
        version: "1.0",
    },
    v1_message_all: {
        template: "/api/v1/{provider}/messages",
        version: "1.0",
    },
    v1_line_list: {
        template: "/api/v1/{provider}/lines",
        version: "1.0",
    },
    v1_line_details: {
        template: "/api/v1/{provider}/lines/{line}",
        version: "1.0",
    },
    v1_provider_details: {
        template: "/api/v1/providers/{provider}",
        version: "1.0",
    },
    v1_provider_list: {
        template: "/api/v1/providers",
        version: "1.0",
    },
    v1_stop_list: {
        template: "/api/v1/{provider}/stops",
        version: "1.0",
    },
    v1_track_list: {
        template: "/api/v1/{provider}/tracks",
        version: "1.1",
    },
    v1_track_stops_in_track: {
        template: "/api/v1/{provider}/tracks/{track}/stops",
        version: "1.0",
    },
    v1_stop_group_list: {
        template: "/api/v1/{provider}/stop-groups",
        version: "1.0",
    },
    v1_stop_details: {
        template: "/api/v1/{provider}/stops/{stop}",
        version: "1.3",
    },
    v1_stop_tracks: {
        template: "/api/v1/{provider}/stops/{stop}/tracks",
        version: "1.1",
    },
    v1_stop_timetable: {
        template: "/api/v1/{provider}/stops/{stop}/timetable",
        version: "1.0",
    },
};

export default endpoints;
