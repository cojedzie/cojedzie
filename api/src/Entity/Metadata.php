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

/**
 * Values the import keeps about an entity for its own use, by key, like a parameter bag. The rest of the app doesn't
 * read them, see MetadataAwareInterface.
 *
 * It is a value: with() and without() return a changed copy, so an entity sees a change only through
 * setMetadata(), which is what Doctrine tracks.
 */
final readonly class Metadata
{
    /**
     * @param array<string, mixed> $values JSON-serializable
     */
    public function __construct(
        private array $values = [],
    ) {
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    /**
     * @param mixed $value JSON-serializable
     */
    public function with(string $key, mixed $value): self
    {
        return new self([...$this->values, $key => $value]);
    }

    public function without(string $key): self
    {
        $values = $this->values;
        unset($values[$key]);

        return new self($values);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }
}
