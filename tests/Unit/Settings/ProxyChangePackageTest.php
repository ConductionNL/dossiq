<?php

/**
 * The proxy-change package ships a consistent change case type.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 * @spec openspec/specs/case-type-packages/spec.md
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped JSON, so a broken reference fails here and not on the demo.
 */
#[CoversNothing]
class ProxyChangePackageTest extends TestCase {

	/**
	 * The package's case type file, decoded.
	 *
	 * @return array<string, mixed> The decoded file.
	 */
	private function package(): array {
		$path = __DIR__.'/../../../lib/Settings/packages/proxy-change/case-type.json';
		return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	}//end package()

	/**
	 * A change starts as Voorgesteld and ends as Afgerond, in the order of the board.
	 *
	 * @return void
	 */
	public function testAChangeRunsFromProposedToCompleted(): void {
		$data   = $this->package();
		$status = $data['statusTypes'];
		usort($status, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

		$this->assertSame(
			['Voorgesteld', 'Akkoord klant', 'Acceptatie', 'Gepland', 'Uitvoering', 'Afgerond'],
			array_map(static fn (array $s): string => $s['name']['nl'], $status)
		);
		$this->assertSame($status[0]['id'], $data['caseType']['initialStatus']);
		$this->assertSame([false, false, false, false, false, true], array_map(static fn (array $s): bool => $s['isFinal'], $status));
	}//end testAChangeRunsFromProposedToCompleted()

	/**
	 * Every status, field, role and result points at the case type, and no id repeats.
	 *
	 * @return void
	 */
	public function testEveryPartBelongsToTheCaseType(): void {
		$data = $this->package();
		$ids  = [$data['caseType']['id']];
		foreach (['statusTypes', 'propertyDefinitions', 'roleTypes', 'resultTypes'] as $part) {
			$this->assertNotEmpty($data[$part], $part);
			foreach ($data[$part] as $row) {
				$this->assertSame($data['caseType']['id'], $row['caseType'], $part);
				$ids[] = $row['id'];
			}
		}

		$this->assertSame(count($ids), count(array_unique($ids)));
		$this->assertSame('proxy-change', $data['caseType']['identifier']);
	}//end testEveryPartBelongsToTheCaseType()
}//end class
