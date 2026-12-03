<?php

/**
 * The KvK set leaves newly received cases in the team queue.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-kvk-set-unassigned-queue/specs/example-sets/spec.md#requirement-the-kvk-set-leaves-newly-received-cases-in-the-team-queue
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Cases without a handler wait in a group, just received.
 *
 * @spec openspec/changes/archive/2026-11-30-kvk-set-unassigned-queue/specs/example-sets/spec.md#requirement-the-kvk-set-leaves-newly-received-cases-in-the-team-queue
 */
class KvkExampleSetQueueTest extends TestCase {

	/**
	 * At least three cases wait unassigned in a group, in status Ontvangen.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-kvk-set-unassigned-queue/specs/example-sets/spec.md#requirement-the-kvk-set-leaves-newly-received-cases-in-the-team-queue
	 */
	public function testNewCasesWaitInTheQueue(): void {
		$set = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/kvk.json'), true);
		self::assertIsArray(actual: $set, message: 'The KvK set must parse.');

		$queued = [];
		foreach ((array)$set['objects'] as $object) {
			if ($object['schema'] !== 'case' || isset($object['data']['assignee']) === true) {
				continue;
			}

			$data = $object['data'];
			self::assertNotEmpty(actual: ($data['assignedGroup'] ?? ''), message: $object['key'] . ' has no handler and no group.');
			self::assertSame(expected: '{{lookup:status-ontvangen}}', actual: $data['status'], message: $object['key']);
			self::assertSame(expected: 'Ontvangen', actual: $object['lookups']['status-ontvangen']['where']['name'], message: $object['key']);
			$queued[] = $data['identifier'];
		}

		sort($queued);
		// HR-2026-0380 is Sanne's since board LpTeamLead (openspec kvk-team-caseload); 0401 and 0414 are hers since board LpStart (openspec specs/example-sets, Sanne's work queue reads as the start page board), 0400 and 0407 wait in the queue.
		self::assertSame(expected: ['HR-2026-0400', 'HR-2026-0407', 'HR-2026-0411', 'HR-2026-0413'], actual: $queued);
	}//end testNewCasesWaitInTheQueue()
}//end class
