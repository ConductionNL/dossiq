<?php

/**
 * The case a DSO intake record becomes.
 *
 * Pins DsoIntakeCasePayload::payloadFor: the payload's keys in order, the
 * title and its fallbacks, the procedure type from the record's own or its
 * raw request's activities, the start day and received moment, the optional
 * description and initial status, the journal entry, and the refusal when no
 * mapped case type resolves.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dso;

use OCA\Dossiq\Service\CaseType\CaseTypeReferenceResolver;
use OCA\Dossiq\Service\Dso\DsoIntakeCasePayload;
use OCA\Dossiq\Service\Lifecycle\CaseJournal;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Dso\DsoIntakeCasePayload::class)]
#[UsesClass(\OCA\Dossiq\Service\Dso\DsoUnmappedActivities::class)]
class DsoIntakeCasePayloadTest extends TestCase {

	/**
	 * The journal entries appended.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $entries = [];

	/**
	 * A full record: every field, in order.
	 *
	 * @return void
	 */
	public function testAFullRecordBecomesTheWholeCase(): void {
		$case = $this->payload(initialStatus: 'st-1')->payloadFor('va-1', [
			'mappedCaseTypes' => [['reference' => ' unknown '], 'ct-ref'],
			'mappedTitle' => ' Dakkapel ',
			'mappedSummary' => ' Een dakkapel aan de achterzijde ',
			'submissionDate' => '2026-09-01T10:15:00+02:00',
			'rawRequest' => ['activiteiten' => [['regelkwalificatie' => 'uitgebreide']]],
		]);

		self::assertSame(['title', 'caseType', 'dsoStatus', 'procedureType', 'permitApplicationRef', 'startDate', 'receivedAt', 'description', 'status'], array_slice(array_keys($case), 0, 9));
		self::assertSame('Omgevingsvergunning: Dakkapel', $case['title']);
		self::assertSame('ct-uuid', $case['caseType']);
		self::assertSame('submitted', $case['dsoStatus']);
		self::assertSame('uitgebreide', $case['procedureType']);
		self::assertSame('va-1', $case['permitApplicationRef']);
		self::assertSame('2026-09-01', $case['startDate']);
		self::assertSame('Een dakkapel aan de achterzijde', $case['description']);
		self::assertSame('st-1', $case['status']);
		self::assertSame([['type' => 'dsoIntake', 'note' => 'Zaak aangemaakt vanuit DSO vergunningaanvraag va-1.']], $this->entries);
	}//end testAFullRecordBecomesTheWholeCase()

	/**
	 * A bare record: the fallbacks and no optional fields.
	 *
	 * @return void
	 */
	public function testABareRecordFallsBack(): void {
		$case = $this->payload(initialStatus: '')->payloadFor('va-2', ['caseType' => 'ct-ref', 'title' => ' ', 'indieningsdatum' => 'gisteren', 'activiteiten' => [['regelkwalificatie' => 'regulier']]]);

		self::assertSame('Omgevingsvergunning: va-2', $case['title']);
		self::assertSame('reguliere', $case['procedureType']);
		self::assertSame(date('Y-m-d'), $case['startDate']);
		self::assertArrayNotHasKey('receivedAt', $case);
		self::assertArrayNotHasKey('description', $case);
		self::assertArrayNotHasKey('status', $case);

		self::assertSame('Omgevingsvergunning: Eigen titel', $this->payload(initialStatus: '')->payloadFor('va-3', ['caseType' => 'ct-ref', 'title' => 'Eigen titel'])['title']);
	}//end testABareRecordFallsBack()

	/**
	 * No mapped case type resolves: refused, naming the references.
	 *
	 * @return void
	 */
	public function testARecordWithoutAResolvingCaseTypeIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No dossiq case type answers to the activity mapping of vergunningaanvraag va-4 (mappedCaseTypes: nope, also-nope)');

		$this->payload(initialStatus: '')->payloadFor('va-4', ['mappedCaseTypes' => ['nope'], 'caseType' => ' also-nope ']);
	}//end testARecordWithoutAResolvingCaseTypeIsRefused()

	/**
	 * Nothing maps, but a triage case type is configured: the case opens on it,
	 * says it waits for triage and journals the unmapped activities (#3457).
	 *
	 * @return void
	 */
	public function testAnUnmappedRecordOpensATriageCase(): void {
		$record = [
			'mappedCaseTypes' => [],
			'mappedTitle' => 'Experiment',
			'activityUnmapped' => true,
			'mappedActivities' => [['activityName' => 'Experimenteel gebruik 2025', 'mapped' => false]],
		];

		$case = $this->payload(initialStatus: 'st-t')->payloadFor('va-7', $record, ' ct-ref ');

		self::assertSame('Te beoordelen DSO-verzoek: Experiment', $case['title']);
		self::assertSame('ct-uuid', $case['caseType']);
		self::assertSame('st-t', $case['status']);
		self::assertSame('dsoTriage', $this->entries[1]['type']);
		self::assertStringContainsString('Experimenteel gebruik 2025', $this->entries[1]['note']);
		self::assertSame(['Experimenteel gebruik 2025'], $this->payload(initialStatus: '')->unmappedActivities($record));
	}//end testAnUnmappedRecordOpensATriageCase()

	/**
	 * A triage case type that does not resolve still refuses: no case on a guessed type.
	 *
	 * @return void
	 */
	public function testATriageCaseTypeThatDoesNotResolveIsRefused(): void {
		$this->expectException(RuntimeException::class);

		$this->payload(initialStatus: '')->payloadFor('va-8', ['mappedCaseTypes' => ['nope']], 'gone');
	}//end testATriageCaseTypeThatDoesNotResolveIsRefused()

	/**
	 * A mixed record opens its mapped case, and names only the unmapped activities.
	 *
	 * @return void
	 */
	public function testAMixedRecordOpensItsMappedCaseAndNamesTheRest(): void {
		$record = [
			'mappedCaseTypes' => ['ct-ref'],
			'activityUnmapped' => true,
			'mappedActivities' => [
				['activityName' => 'Bouwen', 'mapped' => true],
				['activityId' => 'exp-2025', 'mapped' => false],
			],
		];

		$case = $this->payload(initialStatus: '')->payloadFor('va-9', $record, 'ct-ref');

		self::assertSame('Omgevingsvergunning: va-9', $case['title']);
		self::assertSame(['exp-2025'], $this->payload(initialStatus: '')->unmappedActivities($record));
		self::assertSame([], $this->payload(initialStatus: '')->unmappedActivities(['caseType' => 'ct-ref', 'activiteiten' => [['naam' => 'x']]]));
	}//end testAMixedRecordOpensItsMappedCaseAndNamesTheRest()

	/**
	 * The payload builder over a resolver that knows only `ct-ref`.
	 *
	 * @param string $initialStatus The case type's initial status.
	 *
	 * @return DsoIntakeCasePayload
	 */
	/**
	 * More than three activities is the extended procedure, whatever each one is qualified as.
	 *
	 * @return void
	 */
	public function testMoreThanThreeActivitiesIsTheExtendedProcedure(): void {
		$regulier = ['regelkwalificatie' => 'regulier'];

		self::assertSame('uitgebreide', $this->payload(initialStatus: '')->payloadFor('va-5', ['caseType' => 'ct-ref', 'activiteiten' => [$regulier, $regulier, $regulier, $regulier]])['procedureType']);
		self::assertSame('reguliere', $this->payload(initialStatus: '')->payloadFor('va-6', ['caseType' => 'ct-ref', 'activiteiten' => [$regulier, $regulier, $regulier]])['procedureType']);
	}//end testMoreThanThreeActivitiesIsTheExtendedProcedure()

	/**
	 * Activity fields that are not lists, and entries that are not activities, count as none.
	 *
	 * @return void
	 */
	public function testActivitiesInNoListFormCountAsNone(): void {
		self::assertSame('reguliere', $this->payload(initialStatus: '')->payloadFor('va-7', ['caseType' => 'ct-ref', 'activiteiten' => 'uitgebreide', 'rawRequest' => 'uitgebreide'])['procedureType']);
		self::assertSame('reguliere', $this->payload(initialStatus: '')->payloadFor('va-8', ['caseType' => 'ct-ref', 'activiteiten' => ['uitgebreide']])['procedureType']);
	}//end testActivitiesInNoListFormCountAsNone()

	/**
	 * A stamp shaped like a moment that is no real moment claims no receipt time.
	 *
	 * @return void
	 */
	public function testAnImpossibleSubmissionMomentClaimsNoReceipt(): void {
		$case = $this->payload(initialStatus: '')->payloadFor('va-9', ['caseType' => 'ct-ref', 'submissionDate' => '2026-13-45T10:00']);

		self::assertArrayNotHasKey('receivedAt', $case);
	}//end testAnImpossibleSubmissionMomentClaimsNoReceipt()

	private function payload(string $initialStatus): DsoIntakeCasePayload {
		$caseTypes = $this->createMock(CaseTypeReferenceResolver::class);
		$caseTypes->method('resolve')->willReturnCallback(static fn (string $reference): array => ($reference === 'ct-ref' ? ['id' => 'ct-uuid'] : []));
		$caseTypes->method('idOf')->willReturn('ct-uuid');
		$caseTypes->method('initialStatusOf')->willReturn($initialStatus);

		$journal = $this->createMock(CaseJournal::class);
		$journal->method('append')->willReturnCallback(
			function (array $case, array $entry): array {
				$this->entries[] = $entry;
				return $case;
			}
		);

		return new DsoIntakeCasePayload(caseTypes: $caseTypes, journal: $journal);
	}//end payload()
}//end class
