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

namespace App\Provider\ZtmGdansk\DataImporter;

use App\DataImport\MainTrackDerivation;
use App\DataImport\ProgressReporterInterface;
use App\Event\DataUpdateEvent;
use App\Provider\ZtmGdansk\ZtmGdanskProvider;
use App\Service\AbstractDataImporter;
use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;

/**
 * Derives the main tracks of the lines whose agency names none, about half of them: only ZTM Gdańsk's own trips say
 * which are main. Runs after the schedule, as the choice is by trips.
 */
class ZtmGdanskMainTrackDataImporter extends AbstractDataImporter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly MainTrackDerivation $derivation,
        private readonly ClockInterface $clock,
    ) {
    }

    #[\Override]
    public function import(ProgressReporterInterface $reporter, DataUpdateEvent $event): void
    {
        $lines = $this->connection->transactional(
            fn () => $this->derivation->derive(ZtmGdanskProvider::IDENTIFIER, $this->clock->now()),
        );

        $reporter->progress(1, max: 1, comment: sprintf('OK, derived main tracks of %d lines', $lines), finished: true);
    }

    #[\Override]
    public function getDependencies(): array
    {
        return [ZtmGdanskScheduleDataImporter::class];
    }

    #[\Override]
    public function getDescription(): string
    {
        return "[ZTM Gdańsk] Derive main tracks";
    }
}
