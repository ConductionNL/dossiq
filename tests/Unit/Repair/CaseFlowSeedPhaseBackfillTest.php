<?php

/**
 * The phase backfill gives a stored status the phase its seed declares, and nothing else.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/seed-status-phases-backfill/spec.md#requirement-a-seeded-status-without-a-phase-gets-the-seeds-phase
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use OCA\Dossiq\Repair\CaseFlowSeedPhaseBackfill;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * CaseFlowSeedPhaseBackfill::pending over plain seed and row arrays.
 */
#[CoversClass(\OCA\Dossiq\Repair\CaseFlowSeedPhaseBackfill::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
class CaseFlowSeedPhaseBackfillTest extends TestCase {

	/**
	 * A seed entry that is not a status (a stray string, null or an object) is skipped, and the real ones still count.
	 *
	 * @return void
	 */
	public function testASeedEntryThatIsNotAStatusIsSkipped(): void {
		$pending = (new CaseFlowSeedPhaseBackfill())->pending(
			statusTypes: ['Ontvangen', null, new \ArrayObject(['name' => 'Bezwaar', 'phase' => 'objection']), ['name' => 'Ontvangen', 'phase' => 'intake'], ['name' => 'Besluit', 'phase' => 'decision']],
			rows: [
				['id' => 's-1', 'name' => 'Ontvangen', 'caseType' => 'ct-1'],
				['id' => 's-2', 'name' => 'Besluit', 'caseType' => 'ct-1'],
				['id' => 's-3', 'name' => 'Bezwaar', 'caseType' => 'ct-1'],
			],
			caseTypeId: 'ct-1'
		);

		self::assertSame(['s-1' => 'intake', 's-2' => 'decision'], $pending, 'only array entries of the seed declare a phase');
	}//end testASeedEntryThatIsNotAStatusIsSkipped()

	/**
	 * Rows of another case type, rows that already carry a phase and rows the seed gives no phase are left alone.
	 *
	 * @return void
	 */
	public function testOnlyTheCaseTypesOwnPhaselessRowsArePending(): void {
		$pending = (new CaseFlowSeedPhaseBackfill())->pending(
			statusTypes: [['name' => 'Ontvangen', 'phase' => 'intake'], ['name' => 'Afgerond', 'phase' => ''], ['name' => 'Besluit', 'phase' => 'decision']],
			rows: [
				['uuid' => 's-1', 'name' => 'Ontvangen', 'caseType' => 'ct-1'],
				['id' => 's-2', 'name' => 'Ontvangen', 'caseType' => 'ct-2'],
				['id' => 's-3', 'name' => 'Besluit', 'caseType' => 'ct-1', 'phase' => 'review'],
				['id' => 's-4', 'name' => 'Afgerond', 'caseType' => 'ct-1'],
				['name' => 'Besluit', 'caseType' => 'ct-1'],
			],
			caseTypeId: 'ct-1'
		);

		self::assertSame(['s-1' => 'intake'], $pending);
	}//end testOnlyTheCaseTypesOwnPhaselessRowsArePending()
}//end class
