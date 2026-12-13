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
 * Keeps the record of the provider whose slug the value is, or when there is none, the one whose id it is. Works on
 * any entity with a `slug` field (meta `entity`, under the `alias` one).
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
        $alias      = $event->getMeta()['alias'];
        $entity     = $event->getMeta()['entity'];
        $provider   = $event->getMeta()['provider'];
        $slugged    = "{$alias}_slugged";

        $builder
            ->andWhere(sprintf(
                '((%1$s.provider = :%1$s_slug_provider AND %1$s.slug = :%1$s_slug)'
                . ' OR (%1$s.id = :%1$s_slug_id AND NOT EXISTS (SELECT %3$s.id FROM %2$s %3$s'
                . ' WHERE %3$s.provider = :%1$s_slug_provider AND %3$s.slug = :%1$s_slug)))',
                $alias,
                $entity,
                $slugged,
            ))
            ->setParameter("{$alias}_slug_provider", $provider)
            ->setParameter("{$alias}_slug", $constraint->value)
            ->setParameter("{$alias}_slug_id", $this->ids->generate($provider, $constraint->value))
        ;
    }
}
