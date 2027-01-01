<?php

/**
 * A DSO application's procedure type chooses its statutory term.
 *
 * A regular application runs the eight-week definition and an extended one the
 * six-month definition: the intake gives the case its procedure type, and the
 * shipped term definitions of the vth package are chosen by exactly that value.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/termijn-binding/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dso;

use OCA\Dossiq\Service\CaseType\CaseTypeReferenceResolver;
use OCA\Dossiq\Service\Dso\DsoIntakeCasePayload;
use OCA\Dossiq\Service\Lifecycle\CaseJournal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The link between an intake's procedure type and the term definition it runs.
 */
#[CoversClass(\OCA\Dossiq\Service\Dso\DsoIntakeCasePayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Dso\DsoUnmappedActivities::class)]
class DsoProcedureChoosesTermTest extends TestCase {

	/**
	 * A regular application gets the eight-week term and an extended one the six-month term.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function testRegularIntakeRunsTheEightWeekTermAndExtendedTheSixMonthTerm(): void {
		$regular  = ['regelkwalificatie' => 'reguliere'];
		$extended = ['regelkwalificatie' => 'uitgebreide'];

		$regularCase  = $this->intake(activities: [$regular]);
		$extendedCase = $this->intake(activities: [$regular, $extended]);

		self::assertSame(expected: 'reguliere', actual: $regularCase['procedureType']);
		self::assertSame(expected: 'uitgebreide', actual: $extendedCase['procedureType']);

		$regularTerm  = $this->termChosenBy(caseType: 'omgevingsvergunning', procedureType: $regularCase['procedureType']);
		$extendedTerm = $this->termChosenBy(caseType: 'omgevingsvergunning', procedureType: $extendedCase['procedureType']);

		self::assertSame(expected: [56, 8], actual: [$regularTerm['standardDurationDays'], $regularTerm['standardDurationWeeks']]);
		self::assertSame(expected: [182, 26], actual: [$extendedTerm['standardDurationDays'], $extendedTerm['standardDurationWeeks']]);
		self::assertSame(expected: 'calendarDays', actual: $regularTerm['countingMode']);
		self::assertSame(expected: 'calendarDays', actual: $extendedTerm['countingMode']);
		self::assertSame(expected: 'Ow 16.64 lid 1', actual: $regularTerm['legalBasis']);
		self::assertSame(expected: 'Ow 16.65, Awb 3:18 lid 1', actual: $extendedTerm['legalBasis']);
	}//end testRegularIntakeRunsTheEightWeekTermAndExtendedTheSixMonthTerm()

	/**
	 * Every procedure type an intake can give finds exactly one definition per permit case type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function testEachProcedureTypeFindsExactlyOneDefinitionForEachPermitCaseType(): void {
		$byCaseType = [];
		foreach ($this->definitions() as $row) {
			if (str_starts_with((string)$row['caseType'], 'omgevingsvergunning') === false) {
				continue;
			}

			$byCaseType[$row['caseType']][] = $row['whenCase']['procedureType'] ?? '';
		}

		self::assertNotEmpty(actual: $byCaseType);
		foreach ($byCaseType as $caseType => $procedureTypes) {
			sort($procedureTypes);
			self::assertSame(expected: ['reguliere', 'uitgebreide'], actual: $procedureTypes, message: $caseType);
		}
	}//end testEachProcedureTypeFindsExactlyOneDefinitionForEachPermitCaseType()

	/**
	 * Run one intake record and return the case payload.
	 *
	 * @param array<int, array<string, string>> $activities The record's activities
	 *
	 * @return array<string, mixed> The case payload
	 */
	private function intake(array $activities): array {
		$caseTypes = $this->createMock(type: CaseTypeReferenceResolver::class);
		$caseTypes->method('resolve')->willReturn(['id' => 'ct-uuid']);
		$caseTypes->method('idOf')->willReturn('ct-uuid');
		$caseTypes->method('initialStatusOf')->willReturn('');

		$journal = $this->createMock(type: CaseJournal::class);
		$journal->method('append')->willReturnCallback(static fn (array $case, array $entry): array => $case);

		$payload = new DsoIntakeCasePayload(caseTypes: $caseTypes, journal: $journal);

		return $payload->payloadFor('va-term', ['caseType' => 'ct-ref', 'activiteiten' => $activities]);
	}//end intake()

	/**
	 * The one definition a case type and procedure type choose.
	 *
	 * @param string $caseType      The case type slug
	 * @param string $procedureType The case's procedure type
	 *
	 * @return array<string, mixed> The definition row
	 */
	private function termChosenBy(string $caseType, string $procedureType): array {
		$chosen = array_values(
			array_filter(
				$this->definitions(),
				static fn (array $row): bool => $row['caseType'] === $caseType && ($row['whenCase']['procedureType'] ?? '') === $procedureType
			)
		);

		self::assertCount(expectedCount: 1, haystack: $chosen, message: $caseType . ' / ' . $procedureType);

		return $chosen[0];
	}//end termChosenBy()

	/**
	 * The shipped term definitions of the vth package.
	 *
	 * @return array<int, array<string, mixed>> The rows
	 */
	private function definitions(): array {
		$file = dirname(__DIR__, 4) . '/lib/Settings/packages/vth/seed/term-definitions.json';
		$data = json_decode((string)file_get_contents($file), true);

		return $data['rows'];
	}//end definitions()
}//end class
