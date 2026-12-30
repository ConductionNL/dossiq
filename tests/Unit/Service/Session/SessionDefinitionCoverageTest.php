<?php

/**
 * SessionDefinition status-before-held tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Session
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
 * @spec openspec/specs/complaint-management/spec.md#requirement-the-handler-records-a-sessions-minutes-from-the-case-req-cmp-ct-06
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Session;

use OCA\Dossiq\Service\Session\SessionDefinition;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A planned session is invited before it is held, unless the definition names both steps the same.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Session\SessionDefinition::class)]
class SessionDefinitionCoverageTest extends TestCase {

	/**
	 * A session still at its planned status passes through invited; any other status needs no extra move.
	 *
	 * @return void
	 */
	public function testAPlannedSessionIsInvitedFirst(): void {
		$definition = new SessionDefinition(config: ['key' => 'hearing', 'statuses' => ['invited' => 'opgeroepen']]);

		self::assertSame(expected: 'opgeroepen', actual: $definition->statusBeforeHeld(session: ['status' => 'planned']));
		self::assertNull(actual: $definition->statusBeforeHeld(session: ['status' => 'opgeroepen']));
		self::assertNull(actual: $definition->statusBeforeHeld(session: []));
	}//end testAPlannedSessionIsInvitedFirst()

	/**
	 * A definition whose planned and invited steps share a status needs no extra move.
	 *
	 * @return void
	 */
	public function testSamePlannedAndInvitedNeedsNoMove(): void {
		$definition = new SessionDefinition(config: ['key' => 'talk', 'statuses' => ['planned' => 'gepland', 'invited' => 'gepland']]);

		self::assertNull(actual: $definition->statusBeforeHeld(session: ['status' => 'gepland']));
	}//end testSamePlannedAndInvitedNeedsNoMove()
}//end class
