<?php

/**
 * Case confidentiality test.
 *
 * Which of a consumer's autorisaties read zaken, and which
 * vertrouwelijkheidaanduiding they reach, built straight on the class
 * rather than through ZrcController (ZrcCaseReadAccessTest covers that path).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\CaseConfidentiality;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\CaseConfidentiality::class)]
class CaseConfidentialityTest extends TestCase {

	/**
	 * Only the autorisaties that carry zaken.lezen read zaken, renumbered from zero.
	 *
	 * @return void
	 */
	public function testOnlyZakenLezenAutorisatiesRead(): void {
		$lezen = ['scopes' => ['zaken.aanmaken', 'zaken.lezen'], 'maxVertrouwelijkheidaanduiding' => 'intern'];

		$this->assertSame(
			expected: [$lezen],
			actual: (new CaseConfidentiality())->readAuthorisations(autorisaties: [
				['scopes' => ['zaken.aanmaken']],
				$lezen,
				['maxVertrouwelijkheidaanduiding' => 'geheim'],
			])
		);
	}//end testOnlyZakenLezenAutorisatiesRead()

	/**
	 * A maximum reaches its own level and every lower one, never a higher one; either spelling of the key counts.
	 *
	 * @return void
	 */
	public function testAMaximumReachesItsLevelAndBelow(): void {
		$gate = new CaseConfidentiality();
		$intern = [['maxVertrouwelijkheidaanduiding' => 'intern']];

		$this->assertTrue(condition: $gate->allows(lezenAuths: $intern, confidentiality: 'openbaar'));
		$this->assertTrue(condition: $gate->allows(lezenAuths: $intern, confidentiality: 'intern'));
		$this->assertFalse(condition: $gate->allows(lezenAuths: $intern, confidentiality: 'zaakvertrouwelijk'));
		$this->assertFalse(condition: $gate->allows(lezenAuths: [['max_vertrouwelijkheidaanduiding' => 'vertrouwelijk']], confidentiality: 'geheim'));
		$this->assertTrue(condition: $gate->allows(lezenAuths: [['max_vertrouwelijkheidaanduiding' => 'geheim']], confidentiality: 'geheim'));
	}//end testAMaximumReachesItsLevelAndBelow()

	/**
	 * An unknown level on the zaak reads as openbaar; no or an unknown maximum reaches every level; none at all reaches nothing.
	 *
	 * @return void
	 */
	public function testUnknownLevelsAndMissingMaximums(): void {
		$gate = new CaseConfidentiality();

		$this->assertTrue(condition: $gate->allows(lezenAuths: [['maxVertrouwelijkheidaanduiding' => 'openbaar']], confidentiality: 'onbekend'));
		$this->assertTrue(condition: $gate->allows(lezenAuths: [[]], confidentiality: 'zeer_geheim'));
		$unknownMaximum = [['maxVertrouwelijkheidaanduiding' => 'topgeheim']];
		$this->assertTrue(condition: $gate->allows(lezenAuths: $unknownMaximum, confidentiality: 'zeer_geheim'));
		$twoAutorisaties = [['maxVertrouwelijkheidaanduiding' => 'openbaar'], ['maxVertrouwelijkheidaanduiding' => 'geheim']];
		$this->assertTrue(condition: $gate->allows(lezenAuths: $twoAutorisaties, confidentiality: 'geheim'));
		$this->assertFalse(condition: $gate->allows(lezenAuths: [], confidentiality: 'openbaar'));
		$this->assertSame(expected: 8, actual: count(CaseConfidentiality::LEVELS));
	}//end testUnknownLevelsAndMissingMaximums()
}//end class
