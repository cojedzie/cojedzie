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
declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A slug the stop had before it was renamed, so links with it keep working. Its id is the provider-scoped slug
 * (`<provider>::<slug>`), so a slug is an alias of one stop at most: the last one that had it. Written by
 * `DataImport\TableSlugs`, removed with its stop.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table('stop_slug_alias')]
class StopSlugAliasEntity
{
    public function __construct(
        #[ORM\Column(type: 'string', length: 255)]
        #[ORM\Id]
        private string $id,
        #[ORM\ManyToOne(targetEntity: StopEntity::class)]
        #[ORM\JoinColumn(name: 'stop_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private StopEntity $target,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getTarget(): StopEntity
    {
        return $this->target;
    }
}
