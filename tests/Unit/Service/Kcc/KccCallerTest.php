<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Kcc;

use OCA\Dossiq\Service\Kcc\KccCaller;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The caller of the KCC services: an agent holds their own records, a caller who sees every agent holds them all.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[CoversClass(\OCA\Dossiq\Service\Kcc\KccCaller::class)]
class KccCallerTest extends TestCase {

	/**
	 * An agent holds a record that names them, not one that names another agent or nobody.
	 *
	 * @return void
	 */
	public function testAnAgentHoldsOnlyTheirOwnRecords(): void {
		$caller = new KccCaller(agentId: 'agent-a', seesEveryAgent: false);

		self::assertTrue(condition: $caller->holds(ownerRef: 'agent-a'));
		self::assertFalse(condition: $caller->holds(ownerRef: 'agent-b'));
		self::assertFalse(condition: $caller->holds(ownerRef: ''));
		self::assertFalse(condition: $caller->seesEveryAgent());
	}//end testAnAgentHoldsOnlyTheirOwnRecords()

	/**
	 * A caller who sees every agent holds every record, also one that names nobody.
	 *
	 * @return void
	 */
	public function testACallerWhoSeesEveryAgentHoldsEveryRecord(): void {
		$caller = new KccCaller(agentId: 'teamlead', seesEveryAgent: true);

		self::assertTrue(condition: $caller->holds(ownerRef: 'agent-b'));
		self::assertTrue(condition: $caller->holds(ownerRef: ''));
		self::assertTrue(condition: $caller->seesEveryAgent());
	}//end testACallerWhoSeesEveryAgentHoldsEveryRecord()

	/**
	 * A list is narrowed to the agent's own records on the named field; a caller who sees every agent's is not.
	 *
	 * @return void
	 */
	public function testAListIsScopedToTheAgentUnlessTheySeeEveryAgent(): void {
		$query = ['register' => 7, 'status' => 'open'];

		self::assertSame(
			expected: ['register' => 7, 'status' => 'open', 'preferredAgent' => 'agent-a'],
			actual: (new KccCaller(agentId: 'agent-a', seesEveryAgent: false))->scoped(query: $query, ownerField: 'preferredAgent')
		);
		self::assertSame(
			expected: $query,
			actual: (new KccCaller(agentId: 'teamlead', seesEveryAgent: true))->scoped(query: $query, ownerField: 'preferredAgent')
		);
	}//end testAListIsScopedToTheAgentUnlessTheySeeEveryAgent()
}//end class
