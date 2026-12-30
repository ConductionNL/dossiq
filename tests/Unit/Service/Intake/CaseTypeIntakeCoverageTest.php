<?php

/**
 * CaseTypeIntake malformed-configuration and flat-answer tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Intake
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
 * @spec openspec/specs/case-intake-destination/spec.md#requirement-a-case-type-may-say-what-its-intake-does-to-a-received-case
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Intake;

use OCA\Dossiq\Service\Intake\CaseTypeIntake;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Malformed configuration reads as absent; without answersAt the case itself holds the answers.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Intake\CaseTypeIntake::class)]
class CaseTypeIntakeCoverageTest extends TestCase {

	/**
	 * Non-scalar names and a copy map that is not a map are dropped.
	 *
	 * @return void
	 */
	public function testMalformedConfigurationReadsAsAbsent(): void {
		$config = (new CaseTypeIntake())->configOf(
			caseType: ['portalIntake' => ['answersAt' => ['nested'], 'copy' => 'title', 'fieldsFrom' => ['title' => ['x']], 'dossierAnswer' => 'dossier']]
		);

		$this->assertSame(expected: '', actual: $config['answersAt']);
		$this->assertSame(expected: [], actual: $config['copy']);
		$this->assertSame(expected: [], actual: $config['fieldsFrom']);
		$this->assertSame(expected: 'dossier', actual: $config['dossierAnswer']);
	}//end testMalformedConfigurationReadsAsAbsent()

	/**
	 * Without answersAt the answers are the case's own fields, and a non-scalar dossier answer is none.
	 *
	 * @return void
	 */
	public function testFlatAnswersAreTheCaseItself(): void {
		$intake = new CaseTypeIntake();
		$config = $intake->configOf(caseType: ['portalIntake' => ['dossierAnswer' => 'dossier', 'fieldsFrom' => ['title' => 'onderwerp']]]);

		$this->assertSame(expected: 'd-7', actual: $intake->dossierOf(case: ['dossier' => ' d-7 '], config: $config));
		$this->assertSame(expected: '', actual: $intake->dossierOf(case: ['dossier' => ['d-7']], config: $config));
		$this->assertSame(
			expected: ['title' => 'Dakkapel'],
			actual: $intake->changesFor(case: ['onderwerp' => 'Dakkapel'], config: $config, propertiesOf: static fn (array $answers): array => [])
		);
	}//end testFlatAnswersAreTheCaseItself()

	/**
	 * Answers that are not a map read as none, and properties that are not a list are replaced.
	 *
	 * @return void
	 */
	public function testMalformedAnswersAndPropertiesReadAsNone(): void {
		$intake = new CaseTypeIntake();
		$config = $intake->configOf(caseType: ['portalIntake' => ['answersAt' => 'aanvraag', 'properties' => true, 'dossierAnswer' => 'dossier']]);
		$asked = null;
		$entry = ['propertyDefinition' => 'pd-1', 'name' => 'oppervlakte', 'value' => '12'];

		$changes = $intake->changesFor(
			case: ['aanvraag' => 'not answers', 'properties' => 'broken'],
			config: $config,
			propertiesOf: static function (array $answers) use (&$asked, $entry): array {
				$asked = $answers;
				return [$entry];
			}
		);

		$this->assertSame(expected: [], actual: $asked);
		$this->assertSame(expected: ['properties' => [$entry]], actual: $changes);
		$this->assertSame(expected: '', actual: $intake->dossierOf(case: ['aanvraag' => 'not answers'], config: $config));
	}//end testMalformedAnswersAndPropertiesReadAsNone()
}//end class
