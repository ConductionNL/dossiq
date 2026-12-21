<?php

/**
 * Unit tests for FreeFormMove when OpenRegister refuses the move.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use OCA\Dossiq\Service\Transitions\ActingUser;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\ClosingResultRemover;
use OCA\Dossiq\Service\Transitions\FreeFormMove;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A free-form close OpenRegister refuses leaves no ending and no result behind.
 *
 * Found by dossiq-api-flows: on a case type without a status lifecycle,
 * POST /api/case/{id}/transition-freeform into a final status answered 409
 * lifecycle-off-edge-refused, yet the case kept the end date and the result
 * the close had saved before the move, and the result object stayed.
 *
 * @covers \OCA\Dossiq\Service\Transitions\FreeFormMove
 *
 * @spec openspec/specs/status-transition-engine/spec.md#REQ-STE-12
 */
class FreeFormMoveRefusalTest extends TestCase {

	/**
	 * The case as loaded before the move.
	 */
	private const BEFORE = [
		'id'       => 'case-1',
		'caseType' => 'ct-1',
		'status'   => 'st-open',
		'title'    => 'Dakkapel zonder vergunning',
		'endDate'  => null,
		'result'   => null,
	];

	/**
	 * Every case the ledger saved, with the status it was saved under.
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string}>
	 */
	private array $saves = [];

	/**
	 * The results removed.
	 *
	 * @var array<int, string>
	 */
	private array $removed = [];

	/**
	 * The warnings logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Build the move over doubles; OpenRegister refuses every move off the edges.
	 *
	 * @param bool               $removeFails Whether removing the written result fails.
	 * @param CaseMoveNotes|null $notes       The notes the move is handed to the listener through.
	 *
	 * @return FreeFormMove
	 */
	private function move(bool $removeFails = false, ?CaseMoveNotes $notes = null): FreeFormMove {
		$authorizer = $this->createMock(originalClassName: TransitionAuthorizer::class);
		$authorizer->method('isAdmin')->willReturn(true);

		$ledger = $this->createMock(originalClassName: CaseMoveLedger::class);
		// The stored case after the save, plus a note a listener wrote in between.
		$ledger->method('load')->willReturnOnConsecutiveCalls(
			self::BEFORE,
			array_merge(self::BEFORE, ['endDate' => '2026-12-10', 'result' => 'result-9', 'archiveNomination' => 'vernietigen', 'note' => 'van de listener'])
		);
		$ledger->method('settleEnding')->willReturnCallback(
			static fn (array $case): array => array_merge($case, ['endDate' => '2026-12-10', 'result' => 'result-9', 'archiveNomination' => 'vernietigen'])
		);
		$ledger->method('save')->willReturnCallback(
			function (array $case, string $toStatus): array {
				$this->saves[] = [$case, $toStatus];
				return [$case, 1];
			}
		);

		$declarations = $this->createMock(originalClassName: CaseDeclarations::class);
		$declarations->method('stamp')->willReturnArgument(0);

		$moves = $this->createMock(originalClassName: OpenRegisterCaseMovesInterface::class);
		$moves->method('moveOffTheEdges')->willThrowException(new RuntimeException('lifecycle-off-edge-refused'));

		$actingUser = $this->createMock(originalClassName: ActingUser::class);
		$actingUser->method('uid')->willReturn('admin');

		$results = $this->createMock(originalClassName: ClosingResultRemover::class);
		$results->method('remove')->willReturnCallback(
			function (string $resultId) use ($removeFails): void {
				if ($removeFails === true) {
					throw new RuntimeException('locked');
				}

				$this->removed[] = $resultId;
			}
		);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message): void {
				$this->warnings[] = $message;
			}
		);

		return new FreeFormMove(
			authorizer: $authorizer,
			processOwnedStatus: $this->createMock(originalClassName: ProcessOwnedStatusRule::class),
			declarations: $declarations,
			ledger: $ledger,
			moves: $moves,
			actingUser: $actingUser,
			logger: $logger,
			notes: $notes,
			results: $results,
		);
	}//end move()

	/**
	 * Run the refused close and hand back the refusal.
	 *
	 * @param FreeFormMove $move The move.
	 *
	 * @return RuntimeException The refusal the caller heard.
	 */
	private function refusedClose(FreeFormMove $move): RuntimeException {
		try {
			$move->execute(caseId: 'case-1', toStatusId: 'st-closed', comment: null, userId: 'admin', resultTypeId: 'rt-1');
		} catch (RuntimeException $e) {
			return $e;
		}

		self::fail(message: 'The refused move was not reported.');
	}//end refusedClose()

	/**
	 * 🔴 The case gets back its own end date and result, keeps what a listener wrote, and stays in its status.
	 *
	 * @return void
	 */
	public function testARefusedCloseIsPutBack(): void {
		$refusal = $this->refusedClose(move: $this->move());

		self::assertSame(expected: 'lifecycle-off-edge-refused', actual: $refusal->getMessage());
		self::assertCount(expectedCount: 2, haystack: $this->saves);
		self::assertSame(expected: '2026-12-10', actual: $this->saves[0][0]['endDate']);

		[$restored, $status] = $this->saves[1];
		self::assertSame(expected: 'st-open', actual: $status);
		self::assertNull(actual: $restored['endDate']);
		self::assertNull(actual: $restored['result']);
		self::assertArrayNotHasKey(key: 'archiveNomination', array: $restored);
		self::assertSame(expected: 'van de listener', actual: $restored['note']);
		self::assertSame(expected: ['result-9'], actual: $this->removed);
	}//end testARefusedCloseIsPutBack()

	/**
	 * The listener is handed the move as recorded: from the case's status, to the target, by the administrator.
	 *
	 * @return void
	 */
	public function testTheListenerIsHandedTheMoveFromTheCasesStatus(): void {
		$kept  = [];
		$notes = $this->createMock(originalClassName: CaseMoveNotes::class);
		$notes->method('keepMove')->willReturnCallback(
			static function (string $caseId, array $move) use (&$kept): void {
				$kept[] = [$caseId, $move];
			}
		);

		$this->refusedClose(move: $this->move(notes: $notes));

		self::assertCount(expectedCount: 1, haystack: $kept);
		[$caseId, $move] = $kept[0];
		self::assertSame(expected: 'case-1', actual: $caseId);
		self::assertSame(expected: 'st-open', actual: $move['fromStatus']);
		self::assertSame(expected: 'st-closed', actual: $move['toStatus']);
		self::assertSame(expected: 'admin', actual: $move['actor']);
		self::assertNull(actual: $move['comment']);
	}//end testTheListenerIsHandedTheMoveFromTheCasesStatus()

	/**
	 * A result that cannot be removed is logged, and the caller still hears the refusal.
	 *
	 * @return void
	 */
	public function testAResultThatCannotBeRemovedIsLogged(): void {
		$refusal = $this->refusedClose(move: $this->move(removeFails: true));

		self::assertSame(expected: 'lifecycle-off-edge-refused', actual: $refusal->getMessage());
		self::assertSame(expected: [], actual: $this->removed);
		self::assertCount(expectedCount: 1, haystack: $this->warnings);
	}//end testAResultThatCannotBeRemovedIsLogged()
}//end class
