<?php
/*
 * Copyright (C) 2022 Kacper Donat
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

namespace App\Controller\Api\v1;

use App\Controller\Controller;
use App\Dto\CollectionResult;
use App\Dto\Stop;
use App\Dto\Track;
use App\Dto\TrackStop;
use App\Filter\Binding\Http\FieldFilterParameterBinding;
use App\Filter\Binding\Http\ImportFilterParameterBinding;
use App\Filter\Binding\Http\LimitParameterBinding;
use App\Filter\Binding\Http\ParameterBinding;
use App\Filter\Binding\Http\ParameterBindingGroup;
use App\Filter\Binding\Http\ParameterBindingProvider;
use App\Filter\Binding\Http\RelatedFilterParameterBinding;
use App\Filter\Binding\Http\TravelTimesParameterBinding;
use App\Filter\Requirement\FieldFilterOperator;
use App\Filter\Requirement\IncludeTravelTimes;
use App\Filter\Requirement\Requirement;
use App\Provider\TrackRepository;
use App\Service\TravelTimes;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/{provider}/track-stops', name: 'track_stops_')]
#[OA\Tag(name: 'Tracks')]
#[OA\Parameter(ref: '#/components/parameters/provider')]
class TrackStopsController extends Controller
{
    /**
     * List track stops.
     *
     * @param list<Requirement> $requirements
     */
    #[Route(name: 'list', methods: ['GET'])]
    #[RelatedFilterParameterBinding(
        parameter: 'stop',
        resource: Stop::class,
        documentation: [
            'description' => 'Select only records related to the specified stop.',
        ]
    )]
    #[ParameterBindingProvider([self::class, 'getParameterBindings'])]
    #[OA\Response(
        response: 200,
        description: 'List of track stops matching given criteria.',
        content: [
            new OA\MediaType(
                mediaType: 'application/vnd.cojedzie.collection+json',
                schema: new OA\Schema(ref: new Model(type: CollectionResult::class)),
            ),
            new OA\JsonContent(
                type: 'array',
                items: new OA\Items(ref: new Model(type: TrackStop::class)),
            ),
        ],
    )]
    public function list(
        TrackRepository $trackRepository,
        array $requirements
    ): Response {
        $stops = $trackRepository->stops(...$requirements);

        return self::withTravelTimes(
            $this->apiResponseFactory->createResponse($stops, context: [
                'groups' => $this->apiResponseFactory->extractGroupsFromRequirements($requirements),
            ]),
            $requirements,
        );
    }

    /**
     * Lets clients and proxies keep a response with travel times: they change only with an import, and computing
     * them reads every trip of the track's day.
     *
     * @param list<Requirement> $requirements
     */
    public static function withTravelTimes(Response $response, array $requirements): Response
    {
        if (array_any($requirements, fn (Requirement $requirement) => $requirement instanceof IncludeTravelTimes)) {
            $response->setPublic();
            $response->setMaxAge(TravelTimes::MAX_AGE);
        }

        return $response;
    }

    public static function getParameterBindings(): ParameterBinding
    {
        return new ParameterBindingGroup(
            new RelatedFilterParameterBinding(
                parameter: 'track',
                resource: Track::class,
                from: ['attributes', 'query'],
                documentation: [
                    'description' => 'Select only records related to the specified track.',
                ]
            ),
            new FieldFilterParameterBinding(
                parameter: 'order',
                field: 'order',
                documentation: fn (FieldFilterOperator $operator) => [
                    'description' => sprintf(
                        'Select only records where the position on the track %s specified value.',
                        FieldFilterParameterBinding::mapOperatorToDescription($operator)
                    ),
                    'schema' => [
                        'type'    => 'integer',
                        'minimum' => 0,
                    ],
                ],
                operators: FieldFilterParameterBinding::ORDINAL_OPERATORS
            ),
            new ImportFilterParameterBinding(),
            new TravelTimesParameterBinding(),
            new LimitParameterBinding(),
        );
    }
}
