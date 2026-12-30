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

namespace App\Tests\Entity;

use App\Entity\Metadata;
use App\Entity\TrackEntity;
use PHPUnit\Framework\TestCase;

final class MetadataTest extends TestCase
{
    public function testChangesAreCopiesLeavingTheOriginal(): void
    {
        $metadata = new Metadata(['kept' => 1]);

        $changed = $metadata->with('added', true)->without('kept');

        $this->assertSame(['kept' => 1], $metadata->all());
        $this->assertSame(['added' => true], $changed->all());
    }

    public function testMissingKeyGivesTheDefault(): void
    {
        $metadata = new Metadata(['null' => null]);

        $this->assertSame('default', $metadata->get('missing', 'default'));
        $this->assertFalse($metadata->has('missing'));
        $this->assertTrue($metadata->has('null'));
    }

    public function testEntityKeepsWhatItWasGiven(): void
    {
        $track = new TrackEntity();
        $this->assertTrue($track->getMetadata()->isEmpty());

        $track->setMetadata(new Metadata(['flag' => true]));
        $this->assertSame(['flag' => true], $track->getMetadata()->all());

        $track->setMetadata(new Metadata());
        $this->assertTrue($track->getMetadata()->isEmpty());
    }
}
