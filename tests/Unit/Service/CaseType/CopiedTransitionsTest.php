<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseType;

use OCA\Dossiq\Service\CaseType\CopiedTransitions;
use PHPUnit\Framework\TestCase;

/**
 * A copied template's moves name the new version's statuses, stored as the JSON string the schema holds.
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md#requirement-a-new-version-carries-the-workflow-of-the-version-it-succeeds-req-zv-07
 */
class CopiedTransitionsTest extends TestCase {

	/**
	 * A stored JSON string is read, repointed and written back as a string.
	 *
	 * @return void
	 */
	public function testAStoredStringIsRepointed(): void {
		$payload = (new CopiedTransitions())->onNewStatuses(
			payload: ['transitions' => '[{"fromStatus":"old-1","toStatus":"old-2"}]'],
			statusMap: ['old-1' => 'new-1', 'old-2' => 'new-2']
		);

		$this->assertSame(expected: '[{"fromStatus":"new-1","toStatus":"new-2"}]', actual: $payload['transitions']);
	}//end testAStoredStringIsRepointed()

	/**
	 * A child without moves, or with moves that are not a list, passes as it came.
	 *
	 * @return void
	 */
	public function testAnythingElsePassesUnchanged(): void {
		$copied = new CopiedTransitions();

		$this->assertSame(expected: ['name' => 'Ontvangen'], actual: $copied->onNewStatuses(payload: ['name' => 'Ontvangen'], statusMap: ['a' => 'b']));
		$this->assertSame(expected: ['transitions' => 'not json'], actual: $copied->onNewStatuses(payload: ['transitions' => 'not json'], statusMap: []));
		$this->assertSame(
			expected: ['transitions' => '["loose",{"toStatus":"elsewhere"}]'],
			actual: $copied->onNewStatuses(payload: ['transitions' => ['loose', ['toStatus' => 'elsewhere']]], statusMap: ['a' => 'b'])
		);
	}//end testAnythingElsePassesUnchanged()
}//end class
