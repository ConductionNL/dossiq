<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-assessment/spec.md#requirement-a-case-is-decided-from-its-assessments-in-one-dialog-req-das-003
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\DecisionDocument;

use OCA\Dossiq\Service\DecisionDocument\LocalDecisionRecord;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Whether a case records that its document search found nothing, through LocalDecisionRecord.
 */
#[CoversClass(LocalDecisionRecord::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Assessment\DocumentSearchOutcome::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\DecisionDocument\CaseDecisionLink::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\DecisionDocument\DecisionRecordComposer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\DecisionDocument\PublicationReadiness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Dossiq\Service\Support\CaseReadAndPatch::class)]
class LocalDecisionRecordCoverageTest extends TestCase {

	/**
	 * A case recording "nothing found" with a note says so.
	 *
	 * @return void
	 */
	public function testACaseRecordingNothingFoundWithANoteSaysSo(): void {
		$record = $this->record(cases: ['case-1' => ['documentSearchOutcome' => 'nothing_found', 'documentSearchNote' => 'Archief doorzocht']]);

		$this->assertTrue($record->recordsNothingFound(caseId: 'case-1'));
	}//end testACaseRecordingNothingFoundWithANoteSaysSo()

	/**
	 * A case without the note, or with another outcome, records nothing.
	 *
	 * @return void
	 */
	public function testACaseWithoutTheNoteRecordsNothing(): void {
		$record = $this->record(cases: [
			'case-1' => ['documentSearchOutcome' => 'nothing_found', 'documentSearchNote' => ' '],
			'case-2' => ['documentSearchOutcome' => 'found', 'documentSearchNote' => 'x'],
		]);

		$this->assertFalse($record->recordsNothingFound(caseId: 'case-1'));
		$this->assertFalse($record->recordsNothingFound(caseId: 'case-2'));
	}//end testACaseWithoutTheNoteRecordsNothing()

	/**
	 * A case that cannot be read records nothing, rather than throwing.
	 *
	 * @return void
	 */
	public function testAnUnreadableCaseRecordsNothing(): void {
		$this->assertFalse($this->record(cases: [])->recordsNothingFound(caseId: 'case-9'));
		$this->assertFalse($this->record(cases: null)->recordsNothingFound(caseId: 'case-1'));
	}//end testAnUnreadableCaseRecordsNothing()

	/**
	 * The case the decision is assembled on carries the id it was asked by; an
	 * unreadable case is refused.
	 *
	 * @return void
	 */
	public function testTheCaseIsReadWithTheIdItWasAskedBy(): void {
		$record = $this->record(cases: ['case-1' => ['id' => 'stored-id', 'title' => 'Bezwaar']]);

		$this->assertSame(['id' => 'case-1', 'title' => 'Bezwaar'], $record->caseOf(caseId: 'case-1'));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('case_not_found');
		$this->record(cases: [])->caseOf(caseId: 'case-9');
	}//end testTheCaseIsReadWithTheIdItWasAskedBy()

	/**
	 * A record over cases held in memory.
	 *
	 * @param array<string, array<string, mixed>>|null $cases The cases by id, or null when OpenRegister is absent.
	 *
	 * @return LocalDecisionRecord The record.
	 */
	private function record(?array $cases): LocalDecisionRecord {
		$objectService = null;
		if ($cases !== null) {
			$objectService = new class($cases) {
				/**
				 * Constructor.
				 *
				 * @param array<string, array<string, mixed>> $cases The cases by id.
				 */
				public function __construct(private readonly array $cases) {
				}

				/**
				 * A case, or null when absent.
				 *
				 * @param string $id      The id.
				 * @param mixed  $options The options.
				 *
				 * @return array<string, mixed>|null The case.
				 */
				public function find(string $id, mixed $options = null): ?array {
					return ($this->cases[$id] ?? null);
				}
			};
		}

		$config = ['register' => 'dossiq', 'case_schema' => 'case'];
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new LocalDecisionRecord(settingsService: $settings, logger: new NullLogger());
	}//end record()
}//end class
