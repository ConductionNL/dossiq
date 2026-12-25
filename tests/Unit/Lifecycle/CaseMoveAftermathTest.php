<?php

/**
 * Unit tests for CaseMoveAftermath.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Lifecycle;

use OCA\Dossiq\Lifecycle\CaseMoveAftermath;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use PHPUnit\Framework\TestCase;

/**
 * CaseMoveAftermath retimes, records, dispatches checklist actions before the edge's own, and writes back.
 */
class CaseMoveAftermathTest extends TestCase {

	/**
	 * The steps run in order, the checklist actions first, and the written-back record comes back with the results.
	 */
	public function testFollowRunsInOrderAndAnswersRecordAndResults(): void {
		$calls = [];
		$declarations = $this->createMock(CaseDeclarations::class);
		$specReader = $this->createMock(TransitionSpecReader::class);
		$ledger = $this->createMock(CaseMoveLedger::class);

		$declarations->method('retime')->willReturnCallback(static function (string $caseId, string $toStatus) use (&$calls): void {
			$calls[] = "retime:$caseId:$toStatus";
		});
		$ledger->method('record')->willReturnCallback(static function () use (&$calls): array {
			$calls[] = 'record';
			return ['id' => 'rec-1'];
		});
		$declarations->method('checklistActions')->with('st-b', ['id' => 'case-1'], 'behandelaar')->willReturn([['type' => 'createTask']]);
		$specReader->method('extractActions')->willReturn([['type' => 'notify']]);
		$ledger->expects($this->once())->method('dispatch')
			->with([['type' => 'createTask'], ['type' => 'notify']], ['id' => 'case-1'], $this->anything(), ['id' => 'rec-1'])
			->willReturnCallback(static function () use (&$calls): array {
				$calls[] = 'dispatch';
				return [['type' => 'createTask', 'ok' => true], ['type' => 'notify', 'ok' => false]];
			});
		$ledger->method('writeBack')->willReturnCallback(static function (array $record, array $dispatched) use (&$calls): array {
			$calls[] = 'writeBack';
			return $record + ['dispatchedActions' => $dispatched];
		});

		[$record, $dispatched] = (new CaseMoveAftermath(declarations: $declarations, specReader: $specReader, ledger: $ledger))
			->follow(caseId: 'case-1', case: ['id' => 'case-1'], transition: ['id' => 'e'], move: ['toStatus' => 'st-b', 'actor' => 'behandelaar']);

		$this->assertSame(['retime:case-1:st-b', 'record', 'dispatch', 'writeBack'], $calls);
		$this->assertSame('rec-1', $record['id']);
		$this->assertCount(2, $dispatched);
	}

	/**
	 * A status without a checklist adds nothing, and the transition's own actions still run.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md#requirement-a-status-brings-its-checklist-tasks-with-it-req-ste-01
	 */
	public function testAStatusWithoutAListStillRunsTheTransitionsOwnActions(): void {
		$declarations = $this->createMock(CaseDeclarations::class);
		$specReader = $this->createMock(TransitionSpecReader::class);
		$ledger = $this->createMock(CaseMoveLedger::class);

		$declarations->method('checklistActions')->with('st-done', ['id' => 'case-1'], 'jan')->willReturn([]);
		$specReader->method('extractActions')->with(['id' => 'e'])->willReturn([['type' => 'sendEmail'], ['type' => 'notify']]);
		$ledger->method('record')->willReturn(['id' => 'rec-1']);
		$ledger->expects($this->once())->method('dispatch')
			->with([['type' => 'sendEmail'], ['type' => 'notify']], ['id' => 'case-1'], $this->anything(), ['id' => 'rec-1'])
			->willReturn([['type' => 'sendEmail', 'ok' => true], ['type' => 'notify', 'ok' => true]]);
		$ledger->method('writeBack')->willReturnArgument(0);

		[, $dispatched] = (new CaseMoveAftermath(declarations: $declarations, specReader: $specReader, ledger: $ledger))
			->follow(caseId: 'case-1', case: ['id' => 'case-1'], transition: ['id' => 'e'], move: ['toStatus' => 'st-done', 'actor' => 'jan']);

		$this->assertSame(['sendEmail', 'notify'], array_column($dispatched, 'type'));
	}
}
