<?php

/**
 * The Beroep case type of the bezwaar-beroep package carries its nine court-proceedings status types, in order.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/beroep-escalation/spec.md#scenario-beroep-status-types-are-seeded
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class BeroepPackageStatusTypesTest extends TestCase {

	/**
	 * The status types of the Beroep case type, in their order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function beroepStatusTypes(): array {
		$path = __DIR__ . '/../../../lib/Settings/packages/bezwaar-beroep/case-type.json';
		$data = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		$beroepIds = [];
		foreach ($data['caseType'] as $caseType) {
			if ($caseType['identifier'] === 'beroep') {
				$beroepIds[] = $caseType['id'];
			}
		}

		$statusTypes = array_values(array_filter($data['statusTypes'], static fn(array $status): bool => in_array($status['caseType'], $beroepIds, true)));
		usort($statusTypes, static fn(array $left, array $right): int => $left['order'] <=> $right['order']);

		return $statusTypes;
	}//end beroepStatusTypes()

	/**
	 * The Beroep case type has nine status types.
	 *
	 * @return void
	 */
	public function testTheBeroepCaseTypeHasNineStatusTypes(): void {
		$this->assertCount(9, self::beroepStatusTypes());
	}//end testTheBeroepCaseTypeHasNineStatusTypes()

	/**
	 * The status types run from the appeal received to the settlement, in the order of the court proceedings.
	 *
	 * @return void
	 */
	public function testTheStatusTypesFollowTheCourtProceedingsTimeline(): void {
		$names = array_column(self::beroepStatusTypes(), 'name');

		$this->assertSame(
			[
				'Beroep ontvangen',
				'Verweerschrift in voorbereiding',
				'Verweerschrift ingediend',
				'Zitting gepland',
				'Zitting afgerond',
				'Uitspraak ontvangen',
				'Afgehandeld',
				'Ingetrokken',
				'Schikking',
			],
			$names
		);
	}//end testTheStatusTypesFollowTheCourtProceedingsTimeline()

	/**
	 * Only the three ways a Beroep ends are final.
	 *
	 * @return void
	 */
	public function testOnlyTheEndingStatusTypesAreFinal(): void {
		$final = [];
		foreach (self::beroepStatusTypes() as $status) {
			if ($status['isFinal'] === true) {
				$final[] = $status['name'];
			}
		}

		$this->assertSame(['Afgehandeld', 'Ingetrokken', 'Schikking'], $final);
	}//end testOnlyTheEndingStatusTypesAreFinal()
}//end class
