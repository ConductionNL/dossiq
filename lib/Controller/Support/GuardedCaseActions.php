<?php

/**
 * Dossiq DSO case actions.
 *
 * The dashboard read of the DSO cases, and the writes on one case behind the
 * per-object guard: the case the caller may change is looked up and
 * authorised first, then the status transition, the beschikking or the
 * forward is handed to its service. Split out of
 * {@see \OCA\Dossiq\Controller\DsoController}, which keeps the session check,
 * the input refusals, the dashboard filters and the mapping of outcomes onto
 * responses; the samenwerkverzoek writes are {@see CooperationRequestActions}.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\BeschikkingGenerationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\DsoCaseServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DsoDoorsturenNotifierInterface;
use OCA\Dossiq\Kernel\Contracts\DsoObjectRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCP\IUser;

/**
 * The dashboard read and the guarded writes on a DSO case.
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class GuardedCaseActions {

	/**
	 * Reads optional fields of the request body.
	 *
	 * @var RequestBodyFields
	 */
	private readonly RequestBodyFields $fields;

	/**
	 * Constructor.
	 *
	 * @param DsoObjectRepositoryInterface          $repository         The OpenRegister read collaborator.
	 * @param DsoCaseServiceInterface               $dsoCaseService     The DSO case service.
	 * @param BeschikkingGenerationServiceInterface $decisionService    The beschikking generation service.
	 * @param DsoDoorsturenNotifierInterface        $doorsturenNotifier The doorsturen event dispatcher.
	 * @param CaseTimelineInterface|null            $timeline           The case history a forward is recorded on.
	 * @param CaseAccessQuestionInterface|null      $caseAccess         Asks whether a reader may read a case.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly DsoObjectRepositoryInterface $repository,
		private readonly DsoCaseServiceInterface $dsoCaseService,
		private readonly BeschikkingGenerationServiceInterface $decisionService,
		private readonly DsoDoorsturenNotifierInterface $doorsturenNotifier,
		private readonly ?CaseTimelineInterface $timeline = null,
		private readonly ?CaseAccessQuestionInterface $caseAccess = null,
	) {
		$this->fields = new RequestBodyFields();
	}//end __construct()

	/**
	 * The dashboard's DSO cases, narrowed by the filters, and by what the reader may read.
	 *
	 * @param array<string, mixed> $params  The query: the DSO statuses, the paging and the plain filters.
	 * @param array<string, string> $filters The activiteitgroep, regelkwalificatie and location filters.
	 * @param IUser|null           $reader  Who reads: only the cases they may read are kept. Null keeps all (system callers).
	 *
	 * @return array{error: string|null, results: array<int, mixed>} What OpenRegister answered.
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function dashboard(array $params, array $filters, ?IUser $reader = null): array {
		$outcome = $this->repository->fetchDashboard(
			params: $params,
			activiteitgroep: (string)($filters['activiteitgroep'] ?? ''),
			regelkwalificatie: (string)($filters['regelkwalificatie'] ?? ''),
			location: (string)($filters['location'] ?? '')
		);
		if ($reader === null || $outcome['error'] !== null) {
			return $outcome;
		}

		$outcome['results'] = $this->readableBy(reader: $reader, cases: $outcome['results']);
		return $outcome;
	}//end dashboard()

	/**
	 * The cases the reader may read; with no one to ask, none.
	 *
	 * @param IUser                $reader The signed-in caller.
	 * @param array<int, mixed>    $cases  The cases the dashboard query found.
	 *
	 * @return array<int, mixed>
	 */
	private function readableBy(IUser $reader, array $cases): array {
		if ($this->caseAccess === null) {
			return [];
		}

		$readable = [];
		foreach ($cases as $case) {
			$caseId = null;
			if (is_array($case) === true) {
				$caseId = ($case['id'] ?? null);
			}

			if (is_string($caseId) === true && $caseId !== '' && $this->caseAccess->allowsRead(caseId: $caseId, user: $reader) === true) {
				$readable[] = $case;
			}
		}

		return $readable;
	}//end readableBy()

	/**
	 * The case the user may change, or null when it does not exist.
	 *
	 * The per-object guard throws `Not authorized` when the user may not
	 * change it, which the controller answers as a 403.
	 *
	 * @param string $caseId The case.
	 * @param IUser  $user   The caller.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function mutableCase(string $caseId, IUser $user): ?array {
		$case = $this->repository->findZaak(caseId: $caseId);
		if ($case === null) {
			return null;
		}

		$this->dsoCaseService->authorizeZaakMutation(case: $case, user: $user);
		return $case;
	}//end mutableCase()

	/**
	 * Move the case to the DSO status the body asks for.
	 *
	 * @param string               $caseId The case.
	 * @param array<string, mixed> $body   The request body: newStatus, and optionally besluitdatum and notes.
	 * @param string               $userId Who moves it.
	 *
	 * @return array<string, mixed> The updated case.
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function transition(string $caseId, array $body, string $userId): array {
		return $this->dsoCaseService->transitionStatus(
			caseId: $caseId,
			newStatus: (string)($body['newStatus'] ?? ''),
			besluitdatum: $this->fields->optionalString(body: $body, key: 'besluitdatum'),
			notes: $this->fields->optionalString(body: $body, key: 'notes'),
			userId: $userId
		);
	}//end transition()

	/**
	 * Generate the beschikking the body asks for.
	 *
	 * @param string               $caseId The case.
	 * @param array<string, mixed> $body   The request body: outcome and motivation.
	 *
	 * @return array<string, mixed> The generated beschikking.
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function beschikking(string $caseId, array $body): array {
		return $this->decisionService->generateBeschikking(
			caseId: $caseId,
			outcome: (string)($body['outcome'] ?? ''),
			motivation: (string)($body['motivation'] ?? '')
		);
	}//end beschikking()

	/**
	 * Announce that the case goes to another bevoegd gezag, and record it on the case history.
	 *
	 * @param array<string, mixed> $case   The case, as read.
	 * @param string               $caseId The case id.
	 * @param array<string, mixed> $body   The request body: targetBevoegdGezag and reason.
	 * @param string               $userId Who forwards it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	public function forward(array $case, string $caseId, array $body, string $userId): void {
		$target = (string)($body['targetBevoegdGezag'] ?? '');
		$reason = (string)($body['reason'] ?? '');
		$this->doorsturenNotifier->dispatchDoorgestuurd(
			case: $case,
			caseId: $caseId,
			targetBevoegdGezag: $target,
			reason: $reason,
			userId: $userId
		);

		$message = 'Forwarded through the DSO to ' . $target;
		if (trim($reason) !== '') {
			$message .= ': ' . trim($reason);
		}

		$this->timeline?->record(
			caseId: $caseId,
			kind: TimelineKindsInterface::MESSAGE,
			message: $message,
			fields: ['direction' => 'outbound', 'channel' => 'dso', 'subject' => 'Forwarded to another competent authority', 'counterpart' => $target],
		);
	}//end forward()
}//end class
