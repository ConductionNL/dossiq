<?php

/**
 * TimelineAudiencePayload coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Timeline;

use OCA\Dossiq\Service\Timeline\TimelineAudiencePayload;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A timeline entry that keeps audience groups.
 */
class AudienceKeepingEntryStub {

	/**
	 * The audience groups.
	 *
	 * @return array<int, string>
	 */
	public function audienceGroupList(): array {
		return [];
	}//end audienceGroupList()
}//end class

/**
 * A timeline entry that cannot keep audience groups.
 */
class AudienceLessEntryStub {
}//end class

/**
 * The payload with audience groups, depending on what OpenRegister's entry can keep.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Timeline\TimelineAudiencePayload::class)]
class TimelineAudiencePayloadCoverageTest extends TestCase {

	/**
	 * Without groups the payload is returned unchanged, even when the entry cannot keep them.
	 *
	 * @return void
	 */
	public function testNoGroupsReturnsThePayloadUnchanged(): void {
		$payload = new TimelineAudiencePayload(entryClass: 'OCA\\Nowhere\\Missing');

		$this->assertSame(expected: ['a' => 1], actual: $payload->withGroups(data: ['a' => 1], groups: []));
	}//end testNoGroupsReturnsThePayloadUnchanged()

	/**
	 * Groups on an entry class that does not exist cannot be kept.
	 *
	 * @return void
	 */
	public function testMissingEntryClassRefusesGroups(): void {
		$payload = new TimelineAudiencePayload(entryClass: 'OCA\\Nowhere\\Missing');

		$this->assertNull(actual: $payload->withGroups(data: ['a' => 1], groups: ['g']));
	}//end testMissingEntryClassRefusesGroups()

	/**
	 * Groups on an entry without the audience accessor cannot be kept.
	 *
	 * @return void
	 */
	public function testEntryWithoutAudienceRefusesGroups(): void {
		$payload = new TimelineAudiencePayload(entryClass: AudienceLessEntryStub::class);

		$this->assertNull(actual: $payload->withGroups(data: ['a' => 1], groups: ['g']));
	}//end testEntryWithoutAudienceRefusesGroups()

	/**
	 * Groups on an entry that keeps them land, reindexed, in the payload.
	 *
	 * @return void
	 */
	public function testGroupsAreAddedReindexed(): void {
		$payload = new TimelineAudiencePayload(entryClass: AudienceKeepingEntryStub::class);

		$this->assertSame(
			expected: ['a' => 1, 'audienceGroups' => ['admin', 'staff']],
			actual: $payload->withGroups(data: ['a' => 1], groups: [3 => 'admin', 7 => 'staff'])
		);
	}//end testGroupsAreAddedReindexed()
}//end class
