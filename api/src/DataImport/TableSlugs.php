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

namespace App\DataImport;

use App\Service\IdUtils;
use App\Service\Slugger;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Gives every row of a provider in a table its slug, from the columns it is made of. Its `slug` column is unique per
 * provider, so the slugs are made for all of the provider's rows at once (not only the ones an import wrote), with
 * `Slugger::unique()` settling clashes by id. A slug a row loses becomes its alias (`<table>_slug_alias`), so links
 * with it keep working.
 */
final readonly class TableSlugs
{
    private const int BATCH_SIZE = 100;

    /**
     * Slugs a table's rows never get, the next suffix taking their place. A stop's page is `/:provider/timetable/:stop`,
     * next to the line pages under `/:provider/timetable/lines/`, so no stop may be called `lines`.
     *
     * @var array<string, list<string>>
     */
    private const array RESERVED = [
        'stop' => ['lines'],
    ];

    public function __construct(
        private Connection $connection,
        private Slugger $slugger = new Slugger(),
        private IdUtils $ids = new IdUtils(),
    ) {
    }

    /**
     * Writes the slugs that changed. Opens no transaction, the caller decides its boundary.
     *
     * @param string ...$columns the columns a row's slug is made of, in order; a row whose columns give an empty slug
     *                           is named by its provider-local id
     *
     * @return int number of rows whose slug changed
     */
    public function update(string $table, string $providerId, string ...$columns): int
    {
        $rows = $this->connection->createQueryBuilder()
            ->select('id', 'slug', ...$columns)
            ->from($table)
            ->where('provider_id = :provider_id')
            ->setParameter('provider_id', $providerId)
            ->executeQuery()
            ->fetchAllAssociativeIndexed();

        $bases = array_map(
            fn (array $row) => $this->slugger->slug(...array_map(fn (string $column) => $row[$column], $columns)),
            $rows,
        );

        foreach ($bases as $id => $base) {
            $bases[$id] = $base !== '' ? $base : $this->slugger->slug($this->ids->strip($id));
        }

        $changed = array_filter(
            $this->slugger->unique($bases, self::RESERVED[$table] ?? []),
            fn (string $slug, string|int $id) => $rows[$id]['slug'] !== $slug,
            ARRAY_FILTER_USE_BOTH,
        );

        // a slug may move from one row to another, so the old ones go first: the unique index allows any number of nulls
        foreach (array_chunk(array_keys($changed), self::BATCH_SIZE) as $batch) {
            $this->connection->executeStatement(
                "UPDATE {$table} SET slug = NULL WHERE provider_id = :provider_id AND id IN (:ids)",
                [
                    'provider_id' => $providerId,
                    'ids'         => array_map(strval(...), $batch),
                ],
                ['ids' => ArrayParameterType::STRING],
            );
        }

        foreach ($changed as $id => $slug) {
            $this->connection->update($table, ['slug' => $slug], ['id' => (string) $id, 'provider_id' => $providerId]);
        }

        $former = [];
        foreach (array_keys($changed) as $id) {
            if ($rows[$id]['slug'] !== null) {
                $former[$id] = $rows[$id]['slug'];
            }
        }

        $this->keepFormer($table, $providerId, $former);

        return count($changed);
    }

    /**
     * Makes the slugs the rows had their aliases. An alias is keyed by the provider-scoped slug, so a slug two rows
     * had in turn is an alias of the last one; a row's current slug always wins over an alias when looked up.
     *
     * @param array<string|int, string> $former the former slug of each row whose slug changed and had one
     */
    private function keepFormer(string $table, string $providerId, array $former): void
    {
        $aliases = [];
        foreach ($former as $id => $slug) {
            $aliases[$this->ids->generate($providerId, $slug)] = (string) $id;
        }

        foreach (array_chunk(array_keys($aliases), self::BATCH_SIZE) as $batch) {
            $this->connection->executeStatement(
                "DELETE FROM {$table}_slug_alias WHERE id IN (:ids)",
                ['ids' => $batch],
                ['ids' => ArrayParameterType::STRING],
            );
        }

        foreach ($aliases as $alias => $id) {
            $this->connection->insert("{$table}_slug_alias", ['id' => $alias, "{$table}_id" => $id]);
        }
    }
}
