<?php

/**
 * The pay action a case type names as its portal fee's payAction.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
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
 * @spec openspec/changes/portal-fee-pay-action/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use OCA\Dossiq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

class CitizenManifestPayFeeTest extends TestCase {
	public function testAResidentIsOfferedThePayActionAtSubstantialTrust(): void {
		foreach (['client', 'citizen'] as $audience) {
			$contribution = (new PortalContributionProvider())->getContribution(['audience' => $audience]);
			$actions = array_column($contribution['actions'], null, 'id');
			$action = ($actions[CitizenManifest::PAY_FEE_ACTION] ?? null);

			$this->assertNotNull($action, $audience . ' is offered payFee');
			$this->assertSame('/index.php/apps/dossiq/api/portal/fee/pay', $action['endpoint']);
			$this->assertSame('POST', $action['method']);
			$this->assertSame('substantial', $action['minTrust'], 'a fee needs a substantial session');
			$this->assertSame(['reference', 'amount', 'currency', 'description', 'returnUrl'], $action['fields'], 'the body portaliq builds');
			$this->assertArrayNotHasKey('type', $action, 'an endpoint action: portaliq writes nothing itself');
			$this->assertArrayNotHasKey('theme', $action, 'not something a resident starts from a theme page');
		}
	}//end testAResidentIsOfferedThePayActionAtSubstantialTrust()

	public function testASupplierIsNotOfferedIt(): void {
		$supplier = (new PortalContributionProvider())->getContribution(['audience' => 'supplier']);

		$this->assertNotContains(CitizenManifest::PAY_FEE_ACTION, array_column(($supplier['actions'] ?? []), 'id'));
	}//end testASupplierIsNotOfferedIt()

	/**
	 * @spec openspec/changes/portal-fee-pay-action/tasks.md#5-1
	 */
	public function testAResidentsPortalCanReadTheFeeStateLive(): void {
		foreach (['client', 'citizen'] as $audience) {
			$contribution = (new PortalContributionProvider())->getContribution(['audience' => $audience]);
			$actions = array_column($contribution['actions'], null, 'id');
			$action = ($actions[CitizenManifest::FEE_STATUS_ACTION] ?? null);

			$this->assertNotNull($action, $audience . ' is offered feeStatus');
			$this->assertSame('/index.php/apps/dossiq/api/portal/fee/status', $action['endpoint']);
			$this->assertSame('POST', $action['method']);
			$this->assertSame('substantial', $action['minTrust'], 'the same trust as paying');
			$this->assertSame(['reference'], $action['fields']);
			$this->assertArrayNotHasKey('theme', $action);
		}

		$supplier = (new PortalContributionProvider())->getContribution(['audience' => 'supplier']);
		$this->assertNotContains(CitizenManifest::FEE_STATUS_ACTION, array_column(($supplier['actions'] ?? []), 'id'));
	}//end testAResidentsPortalCanReadTheFeeStateLive()
}//end class
