<?php

/**
 * OpenRegister's edges-lifecycle save path, in memory, for the engine's unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Kernel\Contracts\OpenRegisterCaseMovesInterface;
use OCA\Dossiq\Lifecycle\CaseMoveAftermath;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Lifecycle\CaseMoveStamp;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use ReflectionProperty;

/**
 * Does on a move what OpenRegister does under the case's edges block: runs
 * `CaseMoveStamp` on the payload, saves it, and after the commit runs what the
 * `CaseMoveEffects` listener runs, keeping its outcome in `CaseMoveNotes`.
 * The guard is not re-run: the engine judged the move before asking.
 */
final class FakeOpenRegisterMoves implements OpenRegisterCaseMovesInterface {

	/**
	 * The notes the engine and this fake share.
	 *
	 * @var CaseMoveNotes
	 */
	public readonly CaseMoveNotes $notes;

	/**
	 * Whether a move off the edges is announced, as one that follows a declared transition is.
	 *
	 * @var boolean
	 */
	public bool $announcesOffEdgeMoves = false;

	/**
	 * What a move off the edges throws, as OpenRegister's lifecycle refusing it; null moves.
	 *
	 * @var \Throwable|null
	 */
	public ?\Throwable $refusesOffEdgeMoves = null;

	/**
	 * Every call, as [method, caseId, edge or status, inputs or reason, user].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public array $calls = [];

	/**
	 * The engine's ledger.
	 *
	 * @var CaseMoveLedger|null
	 */
	private ?CaseMoveLedger $ledger = null;

	/**
	 * The engine's declarations.
	 *
	 * @var CaseDeclarations|null
	 */
	private ?CaseDeclarations $declarations = null;

	/**
	 * The engine's template loader.
	 *
	 * @var WorkflowTemplateLoader|null
	 */
	private ?WorkflowTemplateLoader $templates = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->notes = new CaseMoveNotes();
	}//end __construct()

	/**
	 * Use the collaborators the engine was built with, and answer the engine.
	 *
	 * @param ComposedCaseMoves $engine The engine under test.
	 *
	 * @return ComposedCaseMoves
	 */
	public function bindTo(ComposedCaseMoves $engine): ComposedCaseMoves {
		$this->ledger       = (new ReflectionProperty($engine, 'ledger'))->getValue($engine);
		$this->declarations = (new ReflectionProperty($engine, 'declarations'))->getValue($engine);
		$this->templates    = (new ReflectionProperty($engine, 'templateLoader'))->getValue($engine);

		return $engine;
	}//end bindTo()

	/**
	 * {@inheritDoc}
	 */
	public function move(string $caseId, string $edgeId, array $inputs = [], ?string $userId = null): array {
		$this->calls[] = ['move', $caseId, $edgeId, $inputs, $userId];

		return $this->alongTheEdge(caseId: $caseId, edgeId: $edgeId, inputs: $inputs);
	}//end move()

	/**
	 * {@inheritDoc}
	 */
	public function moveAsSystem(string $caseId, string $edgeId, array $inputs = []): array {
		$this->calls[] = ['moveAsSystem', $caseId, $edgeId, $inputs, null];

		return $this->alongTheEdge(caseId: $caseId, edgeId: $edgeId, inputs: $inputs);
	}//end moveAsSystem()

	/**
	 * {@inheritDoc}
	 */
	public function moveOffTheEdges(string $caseId, string $toStatus, string $reason): array {
		$this->calls[] = ['moveOffTheEdges', $caseId, $toStatus, $reason, null];
		if ($this->refusesOffEdgeMoves !== null) {
			throw $this->refusesOffEdgeMoves;
		}

		$case = ($this->ledger->load(caseId: $caseId) ?? ['id' => $caseId]);
		[$saved] = $this->ledger->save(case: $case, toStatus: $toStatus);

		if ($this->announcesOffEdgeMoves === true) {
			// As OpenRegister does for a save that follows a declared transition:
			// it is announced, and the move listener records it.
			$move = (($this->notes->takeMove(caseId: $caseId) ?? []) + ['toStatus' => $toStatus]);
			$outcome = (new CaseMoveAftermath(declarations: $this->declarations, specReader: new TransitionSpecReader(), ledger: $this->ledger))
				->follow(caseId: $caseId, case: $saved, transition: [], move: $move);
			$this->notes->keepOutcome(caseId: $caseId, outcome: $outcome);
		}

		return $saved;
	}//end moveOffTheEdges()

	/**
	 * {@inheritDoc}
	 */
	public function offeredMoves(string $caseId): ?array {
		return null;
	}//end offeredMoves()

	/**
	 * Stamp, save, then the listener's aftermath.
	 *
	 * @param string               $caseId The case.
	 * @param string               $edgeId The edge.
	 * @param array<string, mixed> $inputs The edge's inputs.
	 *
	 * @return array<string, mixed> The saved case, with its new version under @self.
	 */
	private function alongTheEdge(string $caseId, string $edgeId, array $inputs): array {
		$move = ($this->notes->takeMove(caseId: $caseId) ?? []);
		$case = ($this->ledger->load(caseId: $caseId) ?? ['id' => $caseId]);
		$readVersion = (int)(($case['@self']['version'] ?? ($case['version'] ?? 0)));
		$toStatus = (string)($move['toStatus'] ?? '');

		$stamped = (new CaseMoveStamp(ledger: $this->ledger, declarations: $this->declarations))->stamp(
			case: $case,
			caseId: $caseId,
			toStatus: $toStatus,
			resultTypeId: (isset($inputs['resultType']) === true ? (string)$inputs['resultType'] : null),
		);
		[$saved, $version] = $this->ledger->save(case: $stamped, toStatus: $toStatus, readVersion: $readVersion);

		$transition = ($this->templates->getTransitionForCase(case: $case, transitionId: $edgeId) ?? []);
		$outcome = (new CaseMoveAftermath(declarations: $this->declarations, specReader: new TransitionSpecReader(), ledger: $this->ledger))
			->follow(caseId: $caseId, case: $saved, transition: $transition, move: $move);
		$this->notes->keepOutcome(caseId: $caseId, outcome: $outcome);

		$saved['@self'] = (($saved['@self'] ?? []) + ['version' => $version]);
		$saved['@self']['version'] = $version;

		return $saved;
	}//end alongTheEdge()
}//end class
