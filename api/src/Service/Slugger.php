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

namespace App\Service;

use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Makes the slugs that stand in for ids in URLs: ASCII, lowercase, words separated by dashes, Polish letters
 * transliterated ("Łostowice 02" → "lostowice-02").
 */
final readonly class Slugger
{
    private AsciiSlugger $slugger;

    public function __construct()
    {
        // a fixed locale, so the slugs don't depend on the machine's
        $this->slugger = new AsciiSlugger('pl');
    }

    /**
     * The slug of the parts read one after another, the empty ones left out.
     */
    public function slug(?string ...$parts): string
    {
        $text = implode(' ', array_filter($parts, fn (?string $part) => $part !== null && $part !== ''));

        return $this->slugger->slug($text)->lower()->toString();
    }

    /**
     * Unique slugs from base slugs that may repeat. Of the ids sharing a base, the first in natural order (999 before
     * 1000) keeps it and the others get the lowest free numeric suffix from 2 (`base-2`, `base-3`), skipping slugs
     * other ids have as their base. So the same ids and bases always give the same slugs.
     *
     * A reserved slug is given to none of them: every id of that base gets a suffix, the first `base-2`.
     *
     * @param array<string, string> $bases    base slugs by id
     * @param list<string>          $reserved slugs no id may have, e.g. ones URLs use at the same level
     *
     * @return array<string, string> slugs by id
     */
    public function unique(array $bases, array $reserved = []): array
    {
        $ids = array_map(strval(...), array_keys($bases));
        usort($ids, strnatcmp(...));

        $taken  = array_fill_keys([...array_values($bases), ...$reserved], true);
        $kept   = array_fill_keys($reserved, true);
        $result = [];

        foreach ($ids as $id) {
            $base = $bases[$id];

            if (!isset($kept[$base])) {
                $kept[$base] = true;
                $result[$id] = $base;

                continue;
            }

            for ($suffix = 2; isset($taken["{$base}-{$suffix}"]); $suffix++);

            $taken["{$base}-{$suffix}"] = true;
            $result[$id]                = "{$base}-{$suffix}";
        }

        return $result;
    }
}
