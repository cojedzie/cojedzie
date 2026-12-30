<?php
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

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Stores the metadata of a MetadataAwareInterface entity in a nullable JSON column, NULL when there is none.
 */
trait MetadataTrait
{
    /**
     * @var array<string, mixed>|null
     */
    #[ORM\Column(name: 'metadata', type: Types::JSON, nullable: true)]
    private ?array $metadata = null;

    public function getMetadata(): Metadata
    {
        return new Metadata($this->metadata ?? []);
    }

    public function setMetadata(Metadata $metadata): void
    {
        $this->metadata = $metadata->isEmpty() ? null : $metadata->all();
    }
}
