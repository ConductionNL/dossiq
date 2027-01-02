<?php

/**
 * The timeline audience payload carries its groups only when the timeline supports audiences.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Timeline;

use OCA\Dossiq\Service\Timeline\TimelineAudiencePayload;
use PHPUnit\Framework\TestCase;

class TimelineAudiencePayloadTest extends TestCase {

	public function testNoGroupsLeavesThePayloadAsItIs(): void {
		$payload = new TimelineAudiencePayload('NoSuchEntryClass');

		$this->assertSame(['a' => 1], $payload->withGroups(['a' => 1], []));
	}

	public function testGroupsAreRefusedWhenTheEntryClassCannotCarryThem(): void {
		$this->assertNull((new TimelineAudiencePayload('NoSuchEntryClass'))->withGroups(['a' => 1], ['g1']));
		$this->assertNull((new TimelineAudiencePayload(self::class))->withGroups(['a' => 1], ['g1']));
	}

	public function testGroupsAreAddedAsAListWhenTheEntryClassSupportsThem(): void {
		$entry = new class {
			public static function audienceGroupList(): array {
				return [];
			}
		};
		$payload = new TimelineAudiencePayload($entry::class);

		$this->assertSame(['a' => 1, 'audienceGroups' => ['g1', 'g2']], $payload->withGroups(['a' => 1], [3 => 'g1', 7 => 'g2']));
	}
}
