<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Transitions\StatusPublicLabels;
use PHPUnit\Framework\TestCase;

/**
 * A handelsregister case closed as 'Afgehandeld' reads 'Afgerond' to the
 * company on the portal, as board kvk/PtOverview draws it (and as #8191 did
 * for the other shipped case types). The status name stays 'Afgehandeld', so
 * the example sets' lookups and the handler's view are unchanged.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class KvkClosedCaseReadsAfgerondTest extends TestCase {

	/**
	 * The handelsregister packages' status types.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function statusTypes(): array {
		$rows = [];
		foreach (glob(__DIR__.'/../../../lib/Settings/packages/handelsregister-*/case-type.json') as $file) {
			$package = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			$rows    = array_merge($rows, ($package['statusTypes'] ?? []));
		}

		return $rows;
	}//end statusTypes()

	/**
	 * Every closing 'Afgehandeld' reads Afgerond (nl) and Completed (en).
	 *
	 * @return void
	 */
	public function testAClosedHandelsregisterCaseReadsAfgerond(): void {
		$labels = new StatusPublicLabels();
		$closed = array_filter(
			$this->statusTypes(),
			static fn (array $row): bool => ($row['name'] ?? '') === 'Afgehandeld' && ($row['isFinal'] ?? false) === true
		);

		self::assertNotEmpty($closed);
		foreach ($closed as $row) {
			self::assertSame('Afgerond', $labels->publicLabelOf(statusType: $row), $row['id']);
			self::assertSame('Completed', $labels->publicLabelOf(statusType: $row, language: 'en'), $row['id']);
		}
	}//end testAClosedHandelsregisterCaseReadsAfgerond()

	/**
	 * Only the closing status gains a public label; the others still read their name.
	 *
	 * @return void
	 */
	public function testNoOtherStatusGainsAPublicLabel(): void {
		foreach ($this->statusTypes() as $row) {
			if (array_key_exists('publicLabel', $row) === true) {
				self::assertSame('Afgehandeld', $row['name'], $row['id']);
			}
		}
	}//end testNoOtherStatusGainsAPublicLabel()
}//end class
