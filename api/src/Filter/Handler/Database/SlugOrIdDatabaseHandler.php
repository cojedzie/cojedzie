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

namespace App\Filter\Handler\Database;

use App\Event\HandleDatabaseRequirementEvent;
use App\Event\HandleRequirementEvent;
use App\Filter\Handler\ModifierHandler;
use App\Filter\Requirement\SlugOrIdConstraint;
use App\Service\IdUtils;

/**
 * Keeps the record of the provider whose slug the value is; when there is none, the one it is a former slug of; and
 * when it is neither, the one whose id it is. Works on any entity with a `slug` field (meta `entity`, under the `alias`
 * one); former slugs are looked up in the entity's aliases (meta `slugAliases`, an entity keyed by the provider-scoped
 * slug, with a `target`), when it has them.
 */
final readonly class SlugOrIdDatabaseHandler implements ModifierHandler
{
    public function __construct(
        private IdUtils $ids,
    ) {
    }

    #[\Override]
    public function process(HandleRequirementEvent $event)
    {
        if (!$event instanceof HandleDatabaseRequirementEvent) {
            return;
        }

        /** @var SlugOrIdConstraint $constraint */
        $constraint = $event->getRequirement();
        $builder    = $event->getBuilder();
        $meta       = $event->getMeta();
        $alias      = $meta['alias'];
        $provider   = $meta['provider'];

        // no record has the value as its slug
        $noSlug = sprintf(
            'NOT EXISTS (SELECT %1$s_slugged.id FROM %2$s %1$s_slugged'
            . ' WHERE %1$s_slugged.provider = :%1$s_slug_provider AND %1$s_slugged.slug = :%1$s_slug)',
            $alias,
            $meta['entity'],
        );

        // ids and aliases are both provider-scoped, so the same parameter matches either
        $named = sprintf('%1$s.id = :%1$s_slug_id', $alias);
        if (isset($meta['slugAliases'])) {
            $named = sprintf(
                '(%1$s.id IN (SELECT IDENTITY(%1$s_former.target) FROM %2$s %1$s_former'
                . ' WHERE %1$s_former.id = :%1$s_slug_id)'
                . ' OR (%1$s.id = :%1$s_slug_id AND NOT EXISTS (SELECT %1$s_aliased.id FROM %2$s %1$s_aliased'
                . ' WHERE %1$s_aliased.id = :%1$s_slug_id)))',
                $alias,
                $meta['slugAliases'],
            );
        }

        $builder
            ->andWhere(sprintf(
                '((%1$s.provider = :%1$s_slug_provider AND %1$s.slug = :%1$s_slug) OR (%2$s AND %3$s))',
                $alias,
                $named,
                $noSlug,
            ))
            ->setParameter("{$alias}_slug_provider", $provider)
            ->setParameter("{$alias}_slug", $constraint->value)
            ->setParameter("{$alias}_slug_id", $this->ids->generate($provider, $constraint->value))
        ;
    }
}
