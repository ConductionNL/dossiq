<?php

/**
 * Dossiq Milestone Definition Without Status Test
 *
 * A milestone definition is valid without a status type mapping: the
 * register declares the mapping optional, and offers the two other ways a
 * milestone is reached, a workflow event and manual marking.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/milestone-tracking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The milestone schemas of register.d/65-milestone-tracking.json.
 */
final class MilestoneDefinitionWithoutStatusTest extends TestCase {
	/**
	 * The schemas of the milestone fragment.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemas(): array {
		$path = __DIR__.'/../../../lib/Settings/register.d/65-milestone-tracking.json';
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $data['components']['schemas'];
	}//end schemas()

	/**
	 * A definition with no status type mapping is valid, and can be reached by a workflow event.
	 *
	 * @return void
	 */
	public function testADefinitionNeedsNoStatusTypeMapping(): void {
		$definition = $this->schemas()['milestoneDefinition'];

		$this->assertSame(['caseType', 'identifier', 'label', 'order'], $definition['required']);
		$this->assertNotContains('mappedStatusType', $definition['required']);
		$this->assertArrayHasKey('mappedStatusType', $definition['properties']);
		$this->assertSame('string', $definition['properties']['triggerEvent']['type']);
	}//end testADefinitionNeedsNoStatusTypeMapping()

	/**
	 * A reached milestone records how it was reached: manually, by a workflow or by a status change.
	 *
	 * @return void
	 */
	public function testARecordNamesHowTheMilestoneWasReached(): void {
		$trigger = $this->schemas()['milestoneRecord']['properties']['trigger'];

		$this->assertSame(['manual', 'workflow', 'status_transition'], $trigger['enum']);
		$this->assertSame('manual', $trigger['default']);
	}//end testARecordNamesHowTheMilestoneWasReached()
}//end class
