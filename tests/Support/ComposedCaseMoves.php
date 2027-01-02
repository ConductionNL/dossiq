<?php

/**
 * Test fixture: a case's status moves, composed the way the app's callers compose them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Lifecycle\OpenRegisterMoveHandoff;
use OCA\Dossiq\Service\Lifecycle\ProcessOwnedStatusRule;
use OCA\Dossiq\Service\Transitions\ActingUser;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\CaseStatusPanel;
use OCA\Dossiq\Service\Transitions\FreeFormMove;
use OCA\Dossiq\Service\Transitions\GuardedMove;
use OCA\Dossiq\Service\Transitions\GuardRegistry;
use OCA\Dossiq\Service\Transitions\StatusMoveRequest;
use OCA\Dossiq\Service\Transitions\TransitionAsk;
use OCA\Dossiq\Service\Transitions\TransitionAuthorizer;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * The panel, the guarded move, the free-form move and the history over one set
 * of collaborators, so a test drives the same graph the controller, the bulk
 * action and the assistant's tools each take a part of.
 */
final class ComposedCaseMoves {

	/**
	 * The status panel.
	 *
	 * @var CaseStatusPanel
	 */
	private readonly CaseStatusPanel $panel;

	/**
	 * The guarded move.
	 *
	 * @var GuardedMove
	 */
	private readonly GuardedMove $guardedMove;

	/**
	 * The free-form move.
	 *
	 * @var FreeFormMove
	 */
	private readonly FreeFormMove $freeForm;

	/**
	 * Constructor.
	 *
	 * @param WorkflowTemplateLoader  $templateLoader     Active workflowTemplate loader
	 * @param GuardRegistry           $guardRegistry      Guard registry
	 * @param TransitionAuthorizer    $authorizer         OR-RBAC group gate
	 * @param TransitionSpecReader    $specReader         Guard/action shape reader
	 * @param IUserSession            $userSession        Current session
	 * @param LoggerInterface         $logger             Logger
	 * @param ProcessOwnedStatusRule  $processOwnedStatus Refuses a hand-set status the process owns
	 * @param CaseDeclarations        $declarations       What the case declares
	 * @param CaseMoveLedger          $ledger             Reads and writes of the store
	 * @param OpenRegisterMoveHandoff $openRegister       OpenRegister's moves and the notes
	 */
	public function __construct(
		private readonly WorkflowTemplateLoader $templateLoader,
		GuardRegistry $guardRegistry,
		private readonly TransitionAuthorizer $authorizer,
		TransitionSpecReader $specReader,
		IUserSession $userSession,
		LoggerInterface $logger,
		ProcessOwnedStatusRule $processOwnedStatus,
		private readonly CaseDeclarations $declarations,
		private readonly CaseMoveLedger $ledger,
		OpenRegisterMoveHandoff $openRegister,
	) {
		$actingUser = new ActingUser(session: $userSession);
		$this->panel = new CaseStatusPanel(
			templateLoader: $templateLoader,
			declarations: $declarations,
			ledger: $ledger,
			actingUser: $actingUser,
		);
		$this->guardedMove = new GuardedMove(
			templates: $templateLoader,
			declarations: $declarations,
			authorizer: $authorizer,
			guardRegistry: $guardRegistry,
			specReader: $specReader,
			ledger: $ledger,
			logger: $logger,
			openRegister: $openRegister,
			actingUser: $actingUser,
		);
		$this->freeForm = new FreeFormMove(
			authorizer: $authorizer,
			processOwnedStatus: $processOwnedStatus,
			declarations: $declarations,
			ledger: $ledger,
			moves: $openRegister->moves,
			actingUser: $actingUser,
			logger: $logger,
			notes: $openRegister->notes,
		);
	}//end __construct()

	/**
	 * As CaseStatusPanel::getAvailableTransitions().
	 *
	 * @param string      $caseId Case UUID
	 * @param string|null $userId Explicit user UID
	 *
	 * @return array<string, mixed>
	 */
	public function getAvailableTransitions(string $caseId, ?string $userId = null): array {
		return $this->panel->getAvailableTransitions(caseId: $caseId, userId: $userId);
	}//end getAvailableTransitions()

	/**
	 * As GuardedMove::execute().
	 *
	 * @param string      $caseId       Case UUID
	 * @param string      $transitionId Transition id
	 * @param string|null $comment      Comment
	 * @param string|null $userId       Explicit user UID
	 * @param string|null $resultTypeId ResultType for a closing transition
	 *
	 * @return array<string, mixed>
	 */
	public function execute(string $caseId, string $transitionId, ?string $comment, ?string $userId = null, ?string $resultTypeId = null): array {
		return $this->guardedMove->execute(caseId: $caseId, request: new StatusMoveRequest(target: $transitionId, comment: $comment, userId: $userId, resultTypeId: $resultTypeId));
	}//end execute()

	/**
	 * As GuardedMove::executeAsked().
	 *
	 * @param TransitionAsk $ask     The move as asked
	 * @param string|null   $comment Comment
	 *
	 * @return array<string, mixed>
	 */
	public function executeAsked(TransitionAsk $ask, ?string $comment): array {
		return $this->guardedMove->executeAsked(ask: $ask, comment: $comment);
	}//end executeAsked()

	/**
	 * As FreeFormMove::execute().
	 *
	 * @param string      $caseId     Case UUID
	 * @param string      $toStatusId Target status
	 * @param string|null $comment    Comment
	 * @param string|null $userId     Explicit user UID
	 *
	 * @return array<string, mixed>
	 */
	public function executeFreeForm(string $caseId, string $toStatusId, ?string $comment, ?string $userId = null): array {
		return $this->freeForm->execute(caseId: $caseId, request: new StatusMoveRequest(target: $toStatusId, comment: $comment, userId: $userId));
	}//end executeFreeForm()

	/**
	 * As CaseStatusPanel::replay().
	 *
	 * @param string $caseId Case UUID
	 *
	 * @return array<string, mixed>
	 */
	public function replay(string $caseId): array {
		return $this->panel->replay(caseId: $caseId);
	}//end replay()

	/**
	 * As TransitionAuthorizer::isAdmin().
	 *
	 * @param string $userId UID
	 *
	 * @return bool
	 */
	public function isAdmin(string $userId): bool {
		return $this->authorizer->isAdmin(userId: $userId);
	}//end isAdmin()
}//end class
