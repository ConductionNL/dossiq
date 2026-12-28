<?php

/**
 * Unit tests for DsoCaseSteps.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Dso
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Dso;

use OCA\Dossiq\Service\Dso\DsoCaseSteps;
use OCA\Dossiq\Service\Dso\DsoIntakeCasePayload;
use OCA\Dossiq\Service\Dso\DsoStatusChangeNotifier;
use OCA\Dossiq\Service\Lifecycle\CaseJournal;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The fields a DSO status change writes.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Service\Lifecycle\CaseJournal::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\RowList::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SessionUid::class)]
#[CoversClass(\OCA\Dossiq\Service\Dso\DsoCaseSteps::class)]
class DsoCaseStepsTest extends TestCase {

	/**
	 * Steps over a real journal acting as handler-1.
	 *
	 * @return DsoCaseSteps The steps.
	 */
	private function steps(): DsoCaseSteps {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('handler-1');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DsoCaseSteps(
			notifier: $this->createMock(originalClassName: DsoStatusChangeNotifier::class),
			intakeCases: $this->createMock(originalClassName: DsoIntakeCasePayload::class),
			journal: new CaseJournal(userSession: $session),
		);
	}//end steps()

	/**
	 * A change with a decision date and notes writes both, and the journal entry carries the note.
	 *
	 * @return void
	 */
	public function testAChangeWithDateAndNotesWritesBoth(): void {
		$change = [
			'newStatus' => 'granted',
			'oldStatus' => 'in_handling',
			'besluitdatum' => '2026-11-28',
			'notes' => 'Akkoord',
			'userId' => 'u1',
		];

		$changes = $this->steps()->statusChanges(case: ['id' => 'case-1'], change: $change);

		self::assertSame(expected: ['dsoStatus', 'besluitdatum', 'dsoNotes', CaseJournal::FIELD], actual: array_keys($changes));
		self::assertSame(expected: 'granted', actual: $changes['dsoStatus']);
		self::assertSame(expected: '2026-11-28', actual: $changes['besluitdatum']);
		self::assertSame(expected: 'Akkoord', actual: $changes['dsoNotes']);

		$entries = json_decode($changes[CaseJournal::FIELD], true);
		self::assertCount(expectedCount: 1, haystack: $entries);
		self::assertSame(
			expected: [
				'type' => 'dsoStatusChanged',
				'userId' => 'u1',
				'oldStatus' => 'in_handling',
				'newStatus' => 'granted',
				'note' => 'Akkoord',
				'by' => 'handler-1',
			],
			actual: array_diff_key($entries[0], ['at' => true])
		);
	}//end testAChangeWithDateAndNotesWritesBoth()

	/**
	 * A bare change writes the status and the journal only, after the entries the case already had.
	 *
	 * @return void
	 */
	public function testABareChangeWritesTheStatusAndTheJournal(): void {
		$case = [CaseJournal::FIELD => json_encode([['type' => 'created']])];
		$change = ['newStatus' => 'withdrawn', 'oldStatus' => 'submitted', 'besluitdatum' => null, 'notes' => null, 'userId' => 'u1'];

		$changes = $this->steps()->statusChanges(case: $case, change: $change);

		self::assertSame(expected: ['dsoStatus', CaseJournal::FIELD], actual: array_keys($changes));
		$entries = json_decode($changes[CaseJournal::FIELD], true);
		self::assertSame(expected: ['created', 'dsoStatusChanged'], actual: array_column($entries, 'type'));
		self::assertArrayNotHasKey(key: 'note', array: $entries[1]);
	}//end testABareChangeWritesTheStatusAndTheJournal()
}//end class
