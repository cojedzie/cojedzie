<?php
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

namespace App\Provider\Database;

use App\Dto\Stop;
use App\Entity\StopEntity;
use App\Entity\StopSlugAliasEntity;
use App\Filter\Handler\Database\EmbedDestinationsDatabaseHandler;
use App\Filter\Handler\Database\GenericWithDatabaseHandler;
use App\Filter\Handler\Database\SlugOrIdDatabaseHandler;
use App\Filter\Requirement\Embed;
use App\Filter\Requirement\EmbedDestinations;
use App\Filter\Requirement\Requirement;
use App\Filter\Requirement\SlugOrIdConstraint;
use App\Provider\StopRepository;
use Ds\Seq;

class GenericStopRepository extends DatabaseRepository implements StopRepository
{
    #[\Override]
    public function all(Requirement ...$requirements): Seq
    {
        $builder = $this->em
            ->createQueryBuilder()
            ->from(StopEntity::class, 'stop')
            ->select('stop')
            // without an explicit order databases differ (Postgres returns insertion order), so groups and pages would too
            ->orderBy('stop.name', 'ASC')
            ->addOrderBy('stop.id', 'ASC')
        ;

        return $this->allFromQueryBuilder($builder, $requirements, [
            'alias'       => 'stop',
            'entity'      => StopEntity::class,
            'type'        => Stop::class,
            'slugAliases' => StopSlugAliasEntity::class,
        ]);
    }

    #[\Override]
    protected static function getHandlers()
    {
        return array_merge(parent::getHandlers(), [
            EmbedDestinations::class  => EmbedDestinationsDatabaseHandler::class,
            SlugOrIdConstraint::class => SlugOrIdDatabaseHandler::class,
            Embed::class              => fn (Embed $modifier) => $modifier->getRelationship() === 'destinations'
                ? EmbedDestinationsDatabaseHandler::class
                : GenericWithDatabaseHandler::class,
        ]);
    }
}
