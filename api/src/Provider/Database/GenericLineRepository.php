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

use App\Dto\Line;
use App\Entity\LineEntity;
use App\Entity\LineSlugAliasEntity;
use App\Filter\Handler\Database\SlugOrIdDatabaseHandler;
use App\Filter\Requirement\Requirement;
use App\Filter\Requirement\SlugOrIdConstraint;
use App\Provider\LineRepository;
use Ds\Seq;

class GenericLineRepository extends DatabaseRepository implements LineRepository
{
    #[\Override]
    public function all(Requirement ...$requirements): Seq
    {
        $builder = $this->em
            ->createQueryBuilder()
            ->from(LineEntity::class, 'line')
            ->select('line')
            // natural order of symbols ("3" before "10"), night lines last, id to keep pages stable
            ->orderBy('line.night', 'ASC')
            ->addOrderBy('LENGTH(line.symbol)', 'ASC')
            ->addOrderBy('line.symbol', 'ASC')
            ->addOrderBy('line.id', 'ASC')
        ;

        return $this->allFromQueryBuilder($builder, $requirements, [
            'alias'       => 'line',
            'entity'      => LineEntity::class,
            'type'        => Line::class,
            'slugAliases' => LineSlugAliasEntity::class,
        ]);
    }

    #[\Override]
    protected static function getHandlers()
    {
        return array_merge(parent::getHandlers(), [
            SlugOrIdConstraint::class => SlugOrIdDatabaseHandler::class,
        ]);
    }
}
