<?php

/**
 * The tenant's `<groupId>:<level>` clearance map reads as a map and as OpenRegister's clearances.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/document-clearance-declared-on-the-schema/specs/document-clearance/spec.md#requirement-a-documents-clearance-rule-is-declared-on-its-schema-req-dcl-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\ClearanceGroupMap;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see ClearanceGroupMap}.
 */
class ClearanceGroupMapTest extends TestCase {

	/**
	 * Well-formed pairs read as group to level, spaces trimmed.
	 *
	 * @return void
	 */
	public function testPairsReadAsGroupToLevel(): void {
		$this->assertSame(
			expected: ['juristen' => 'geheim', 'vergunningen' => 'vertrouwelijk'],
			actual: (new ClearanceGroupMap())->parse(raw: ' juristen : geheim , vergunningen:vertrouwelijk')
		);
	}//end testPairsReadAsGroupToLevel()

	/**
	 * An empty value, a pair without a colon, an empty group and an unknown level grant nothing.
	 *
	 * @return void
	 */
	public function testMalformedPairsGrantNothing(): void {
		$map = new ClearanceGroupMap();

		$this->assertSame(expected: [], actual: $map->parse(raw: ''));
		$this->assertSame(
			expected: ['ok' => 'intern'],
			actual: $map->parse(raw: 'nocolon,:geheim,typo:geheimm,ok:intern')
		);
	}//end testMalformedPairsGrantNothing()

	/**
	 * A group named twice keeps the last level written.
	 *
	 * @return void
	 */
	public function testTheLastLevelOfAGroupWins(): void {
		$this->assertSame(expected: ['a' => 'geheim'], actual: (new ClearanceGroupMap())->parse(raw: 'a:intern,a:geheim'));
	}//end testTheLastLevelOfAGroupWins()

	/**
	 * The map reads as OpenRegister's `clearances` list, a numeric group id kept as text.
	 *
	 * @return void
	 */
	public function testTheMapReadsAsOpenRegisterClearances(): void {
		$this->assertSame(
			expected: [['group' => 'juristen', 'level' => 'geheim'], ['group' => '42', 'level' => 'intern']],
			actual: (new ClearanceGroupMap())->clearances(raw: 'juristen:geheim,42:intern')
		);
		$this->assertSame(expected: [], actual: (new ClearanceGroupMap())->clearances(raw: ''));
	}//end testTheMapReadsAsOpenRegisterClearances()
}//end class
