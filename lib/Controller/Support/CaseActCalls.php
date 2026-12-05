<?php

/**
 * The guard and the answer every act on a case goes through.
 *
 * The acts on a case are routed by two controllers: {@see \OCA\Dossiq\Controller\CaseActsController}
 * (the menu read, ending, hold, draft and incompleteness) and
 * {@see \OCA\Dossiq\Controller\CaseArchiveController} (archive and
 * unarchive). Both run the same session check and per-case guard before the
 * act, and both turn a refusal or a failure into the same answer, so that
 * part lives here once.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseActsInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Every act on a case, behind the session check and the per-case guard.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class CaseActCalls {
	use AnswersNotOnTheCase;

	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param CaseActsInterface $acts Every act on a case, behind one collaborator.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization, failing closed.
	 * @param IUserSession $userSession The current session.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly CaseActsInterface $acts,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The acts the routes call into.
	 *
	 * @return CaseActsInterface
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function acts(): CaseActsInterface {
		return $this->acts;
	}//end acts()

	/**
	 * The signed-in caller who may read the case, or the refusal.
	 *
	 * @param string $caseId The case.
	 *
	 * @return IUser|JSONResponse The caller, or 401 for nobody signed in and 403 for a caller who may not read the case.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function reader(string $caseId): IUser|JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->signInFirst();
		}

		if ($this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user) === false) {
			return $this->notOnTheCase();
		}

		return $user;
	}//end reader()

	/**
	 * Whether this caller may act on the case, not only read it.
	 *
	 * @param string $caseId The case.
	 * @param IUser $user The caller.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function mayAct(string $caseId, IUser $user): bool {
		return $this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user);
	}//end mayAct()

	/**
	 * Run one act behind the session and per-case guards.
	 *
	 * The guard runs BEFORE the act, so a refused caller never reaches a
	 * service and never learns whether the case exists.
	 *
	 * @param string $caseId The case UUID.
	 * @param callable(): array<string, mixed> $run The act.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function guarded(string $caseId, callable $run): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->signInFirst();
		}

		if ($this->mayAct(caseId: $caseId, user: $user) === false) {
			return $this->notOnTheCase();
		}

		return $this->answered(caseId: $caseId, run: $run);
	}//end guarded()

	/**
	 * Answer what a call computes, turning a refusal or a failure into its response.
	 *
	 * Callers run their own guard first.
	 *
	 * @param string $caseId The case UUID.
	 * @param callable(): array<string, mixed> $run The call.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function answered(string $caseId, callable $run): JSONResponse {
		try {
			return new JSONResponse($run());
		} catch (RefusedException $e) {
			return $this->refused(op: 'case act', e: $e);
		} catch (Throwable $e) {
			$this->logger->error(
				'CaseActsController: the act failed',
				['caseId' => $caseId, 'exception' => $e->getMessage()],
			);

			return new JSONResponse(
				['message' => $this->translated(sentence: 'The case could not be changed.'), 'error' => 'act-failed'],
				Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}//end try
	}//end answered()

	/**
	 * A sentence in the reader's language, or as written when no translator is at hand.
	 *
	 * @param string $sentence The English sentence.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function translated(string $sentence): string {
		return ($this->refusalTranslator()?->t($sentence) ?? $sentence);
	}//end translated()

	/**
	 * The 401 for a request nobody is signed in to.
	 *
	 * @return JSONResponse
	 */
	private function signInFirst(): JSONResponse {
		return new JSONResponse(['message' => 'Sign in first.', 'error' => 'not-authenticated'], Http::STATUS_UNAUTHORIZED);
	}//end signInFirst()
}//end class
