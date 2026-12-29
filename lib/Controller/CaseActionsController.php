<?php

/**
 * Dossiq Case Actions Controller.
 *
 * The things a handler can do TO a case from its own page, beside moving it
 * through its lifecycle:
 *
 *  - POST /api/case/{caseId}/copy            (body {title?, documents?})
 *  - GET  /api/case/{caseId}/startable-flows
 *  - POST /api/case/{caseId}/plan            (body {caseType, date, title, recurrence?, until?, count?})
 *  - GET  /api/case/{caseId}/planned
 *  - POST /api/case/{caseId}/planned/{flowId}/stop
 *
 * Every method is `#[NoAdminRequired]` and every method guards the case first.
 * Without the per-case guard these would be five ways for any signed-in user
 * to act on any case by its uuid, which is the IDOR shape ADR-005 rule 3 names.
 * The guard runs BEFORE the work, so a refused caller never learns whether the
 * case exists.
 *
 * The two reads guard on READ access and the three writes on MUTATION access,
 * deliberately: listing what you could start is not starting it, but planning
 * a follow-up, stopping a series and copying a case all change the record.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCopyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFlowActionsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Copy a case, start an allowed flow for it, and plan a follow-up.
 *
 * @spec openspec/specs/case-management/spec.md
 * @spec openspec/specs/workflow-definition-engine/spec.md
 */
class CaseActionsController extends Controller {

	/**
	 * The refusals that map to something other than 400.
	 *
	 * @var array<string, int>
	 */
	private const REFUSAL_STATUS = [
		'case_not_found' => Http::STATUS_NOT_FOUND,
		'storage_unavailable' => Http::STATUS_SERVICE_UNAVAILABLE,
		'flows_unavailable' => Http::STATUS_SERVICE_UNAVAILABLE,
		'copy_failed' => Http::STATUS_INTERNAL_SERVER_ERROR,
		'plan_failed' => Http::STATUS_INTERNAL_SERVER_ERROR,
		'stop_failed' => Http::STATUS_INTERNAL_SERVER_ERROR,
	];

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The HTTP request.
	 * @param CaseCopyServiceInterface $copyService Copies a case.
	 * @param CaseFlowActionsInterface $flowActions Starts a flow and plans a follow-up.
	 * @param CaseAccessQuestionInterface $caseAccessGuard Per-case authorization (fails closed).
	 * @param IUserSession $userSession The current session.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly CaseCopyServiceInterface $copyService,
		private readonly CaseFlowActionsInterface $flowActions,
		private readonly CaseAccessQuestionInterface $caseAccessGuard,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Copy the case into a new case of the same type.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse The new case.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[NoAdminRequired]
	public function copy(string $caseId): JSONResponse {
		$title = (string)$this->request->getParam('title', '');
		$documents = $this->flag(value: $this->request->getParam('documents', false));

		return $this->guarded(
			caseId: $caseId,
			write: true,
			run: fn (): array => $this->copyService->copy(
				caseId: $caseId,
				options: ['title' => $title, 'documents' => $documents]
			),
		);
	}//end copy()

	/**
	 * The flows this case's type allows a handler to start.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse `{results, total}`.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	#[NoAdminRequired]
	public function startableFlows(string $caseId): JSONResponse {
		return $this->guarded(
			caseId: $caseId,
			write: false,
			run: fn (): array => $this->flowActions->startableFlows(caseId: $caseId),
		);
	}//end startableFlows()

	/**
	 * Plan a follow-up case for a later date, once or as a series.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse The planned follow-up.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	#[NoAdminRequired]
	public function plan(string $caseId): JSONResponse {
		return $this->guarded(
			caseId: $caseId,
			write: true,
			run: fn (): array => $this->flowActions->plan(request: $this->planRequest(caseId: $caseId)),
		);
	}//end plan()

	/**
	 * The follow-up plan as the request gives it, for the current user.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, int|string> The plan request.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	private function planRequest(string $caseId): array {
		return [
			'caseId' => $caseId,
			'caseTypeId' => (string)$this->request->getParam('caseType', ''),
			'date' => (string)$this->request->getParam('date', ''),
			'title' => (string)$this->request->getParam('title', ''),
			'uid' => $this->currentUid(),
			'recurrence' => (string)$this->request->getParam('recurrence', ''),
			'until' => (string)$this->request->getParam('until', ''),
			'count' => (int)$this->request->getParam('count', 0),
		];
	}//end planRequest()

	/**
	 * Stop a series, leaving the cases it has already opened alone.
	 *
	 * A write, so it guards on mutation access: stopping a series is a decision
	 * about future cases, not a read of a list.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $flowId The series flow's uuid.
	 *
	 * @return JSONResponse The stopped series.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	#[NoAdminRequired]
	public function stopSeries(string $caseId, string $flowId): JSONResponse {
		return $this->guarded(
			caseId: $caseId,
			write: true,
			run: fn (): array => $this->flowActions->stopSeries(
				caseId: $caseId,
				flowId: $flowId,
				uid: $this->currentUid()
			),
		);
	}//end stopSeries()

	/**
	 * The follow-ups planned for this case that are still to come.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return JSONResponse `{results, total}`.
	 *
	 * @spec openspec/specs/workflow-definition-engine/spec.md
	 */
	#[NoAdminRequired]
	public function planned(string $caseId): JSONResponse {
		return $this->guarded(
			caseId: $caseId,
			write: false,
			run: fn (): array => $this->flowActions->planned(caseId: $caseId),
		);
	}//end planned()

	/**
	 * The signed-in user's uid.
	 *
	 * Always called from inside {@see self::guarded()}, which has already
	 * refused a request with no session, so the empty string is unreachable
	 * rather than a fallback anything relies on.
	 *
	 * @return string The uid.
	 */
	private function currentUid(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end currentUid()

	/**
	 * Read a request flag that may arrive as a JSON boolean or a query string.
	 *
	 * `(bool) 'false'` is TRUE, so a bare cast would turn every "no" into a
	 * yes — which on the copy endpoint means linking documents nobody asked
	 * for.
	 *
	 * @param mixed $value The raw parameter.
	 *
	 * @return boolean What it meant.
	 */
	private function flag(mixed $value): bool {
		return ($value === true || $value === 'true' || $value === '1' || $value === 1);
	}//end flag()

	/**
	 * Run one gesture behind the session and per-case guards.
	 *
	 * @param string $caseId The case UUID.
	 * @param boolean $write Whether the gesture writes, and so needs mutation access.
	 * @param callable(): array<string, mixed> $run The gesture.
	 *
	 * @return JSONResponse The gesture's answer, or a refusal.
	 */
	private function guarded(string $caseId, bool $write, callable $run): JSONResponse {
		$refusal = $this->refusal(caseId: $caseId, write: $write);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->ran(caseId: $caseId, run: $run);
	}//end guarded()

	/**
	 * The refusal for a caller without a session or without access to the case, or null.
	 *
	 * @param string  $caseId The case UUID.
	 * @param boolean $write  Whether the gesture writes, and so needs mutation access.
	 *
	 * @return JSONResponse|null The 401 or 403 answer, or null when the caller may go on.
	 */
	private function refusal(string $caseId, bool $write): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->allowed(caseId: $caseId, user: $user, write: $write) === false) {
			return new JSONResponse(['error' => 'Not authorized'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refusal()

	/**
	 * Run the gesture and answer with its result, or with the refusal or failure it ended in.
	 *
	 * @param string                           $caseId The case UUID, for the log line.
	 * @param callable(): array<string, mixed> $run    The gesture.
	 *
	 * @return JSONResponse The gesture's answer, or a refusal.
	 */
	private function ran(string $caseId, callable $run): JSONResponse {
		try {
			return new JSONResponse($run());
		} catch (RuntimeException $e) {
			$code = $e->getMessage();
			$status = (self::REFUSAL_STATUS[$code] ?? Http::STATUS_BAD_REQUEST);
			$this->logger->info('CaseActionsController: gesture refused', ['code' => $code, 'caseId' => $caseId]);

			return new JSONResponse(['error' => 'The case does not allow this', 'code' => $code], $status);
		} catch (\Throwable $e) {
			$this->logger->error(
				'CaseActionsController: gesture failed',
				['exception' => $e->getMessage(), 'caseId' => $caseId],
			);

			return new JSONResponse(['error' => 'Could not act on the case'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end ran()

	/**
	 * Whether this user may run this gesture on this case.
	 *
	 * @param string $caseId The case UUID.
	 * @param IUser $user The caller.
	 * @param boolean $write Whether the gesture writes.
	 *
	 * @return boolean True when the guard allows it.
	 */
	private function allowed(string $caseId, IUser $user, bool $write): bool {
		if ($write === true) {
			return $this->caseAccessGuard->allowsHandle(caseId: $caseId, user: $user);
		}

		return $this->caseAccessGuard->allowsRead(caseId: $caseId, user: $user);
	}//end allowed()
}//end class
