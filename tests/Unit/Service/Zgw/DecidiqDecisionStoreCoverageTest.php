<?php

/**
 * DecidiqDecisionStore routing-decision test.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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
 * @spec openspec/changes/archive/2026-11-30-brc-writes-new-besluiten-to-decidiq/specs/zgw-brc/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\ContractDecisionDelegationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Zgw\DecidiqDecisionStore;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Dossiq\Service\Zgw\DecidiqDecisionStore
 */
class DecidiqDecisionStoreCoverageTest extends TestCase {

	/**
	 * New decisions go to decidiq exactly when its decision schema is known.
	 *
	 * @return void
	 */
	public function testReceivesNewDecisionsFollowsTheSchema(): void {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->expects($this->exactly(count: 2))->method('decidiqDecisionSchemaId')->willReturnOnConsecutiveCalls('42', '');
		$store = new DecidiqDecisionStore(
			settings: $settings,
			delegation: $this->createMock(originalClassName: ContractDecisionDelegationService::class),
			dates: $this->createMock(originalClassName: CaseDateNormaliser::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
		);

		$this->assertTrue(condition: $store->receivesNewDecisions());
		$this->assertFalse(condition: $store->receivesNewDecisions());
	}//end testReceivesNewDecisionsFollowsTheSchema()
}//end class
