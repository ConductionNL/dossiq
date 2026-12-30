<?php

/**
 * Dossiq DSO samenwerking actions.
 *
 * The writes on the samenwerking of a DSO case: starting a samenwerkverzoek on
 * a case, and answering one behind the per-object guard (the samenwerkverzoek
 * the caller may answer is looked up and authorised first). Split out of
 * {@see \OCA\Dossiq\Controller\DsoController}; guarding the case a
 * samenwerkverzoek starts on is {@see GuardedCaseActions}.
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

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ActiveOrganisationProfileInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\DsoObjectRepositoryInterface;
use OCA\Dossiq\Kernel\Contracts\SamenwerkverzoekServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCP\IUser;

/**
 * The samenwerkverzoek writes of a DSO case.
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class CooperationRequestActions {

	/**
	 * Constructor.
	 *
	 * @param DsoObjectRepositoryInterface     $repository       The OpenRegister read collaborator.
	 * @param SamenwerkverzoekServiceInterface $samenwerkService The samenwerkverzoek service.
	 * @param ActiveOrganisationProfileInterface|null $organisation The handler's active organisation, the initiating
	 *        competent authority when the case names none.
	 * @param CaseTimelineInterface|null $timeline The case history a started collaboration is recorded on.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly DsoObjectRepositoryInterface $repository,
		private readonly SamenwerkverzoekServiceInterface $samenwerkService,
		private readonly ?ActiveOrganisationProfileInterface $organisation = null,
		private readonly ?CaseTimelineInterface $timeline = null,
	) {
	}//end __construct()

	/**
	 * The samenwerkverzoek the user may answer, or null when it does not exist.
	 *
	 * The guard throws `Not authorized` when the user may not answer it,
	 * which the controller answers as a 403.
	 *
	 * @param string $samenwerkId The samenwerkverzoek.
	 * @param IUser  $user        The caller.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function mutableSamenwerk(string $samenwerkId, IUser $user): ?array {
		$samenwerkverzoek = $this->repository->findSamenwerkverzoek(samenwerkId: $samenwerkId);
		if ($samenwerkverzoek === null) {
			return null;
		}

		$this->samenwerkService->authorizeSamenwerkMutation(user: $user);
		return $samenwerkverzoek;
	}//end mutableSamenwerk()

	/**
	 * Start the samenwerkverzoek the body asks for, as the case's competent authority, and record it on the case history.
	 *
	 * @param string               $caseId The case.
	 * @param array<string, mixed> $body   The request body: requestedCompetentAuthority and rationale.
	 * @param array<string, mixed> $case   The case, as the caller read it.
	 *
	 * @return array<string, mixed> The samenwerkverzoek.
	 *
	 * @throws RefusedException When nobody can be named the initiating authority (422).
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	public function startSamenwerking(string $caseId, array $body, array $case = []): array {
		$requested = (string)($body['requestedCompetentAuthority'] ?? '');
		$started = $this->samenwerkService->initiateSamenwerking(
			caseId: $caseId,
			aangezochtGezag: $requested,
			rationale: (string)($body['rationale'] ?? ''),
			initiator: $this->initiator(case: $case),
		);

		$this->recordRequested(caseId: $caseId, requested: $requested);

		return $started;
	}//end startSamenwerking()

	/**
	 * Record on the case history that collaboration was requested through the DSO.
	 *
	 * @param string $caseId    The case.
	 * @param string $requested The requested competent authority.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 */
	private function recordRequested(string $caseId, string $requested): void {
		$this->timeline?->record(
			caseId: $caseId,
			kind: TimelineKindsInterface::MESSAGE,
			message: 'Collaboration requested through the DSO from ' . $requested,
			options: [
				'fields' => ['direction' => 'outbound', 'channel' => 'dso', 'subject' => 'Collaboration requested', 'counterpart' => $requested],
			],
		);
	}//end recordRequested()

	/**
	 * The competent authority that starts the collaboration: the one the case names, else the handler's organisation.
	 *
	 * The samenwerkverzoek schema requires it, and nothing else on the request says who asks.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The OIN or name of the initiating authority.
	 *
	 * @throws RefusedException When neither the case nor the active organisation names one (422).
	 *
	 * @spec openspec/changes/archive/2026-12-04-vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	private function initiator(array $case): string {
		$named = trim((string)($case['competentAuthority'] ?? ''));
		if ($named === '') {
			$named = trim((string)($this->organisation?->read()['name'] ?? ''));
		}

		if ($named === '') {
			throw new RefusedException(
				rule: 'collaboration-initiator-unknown',
				sentence: 'Neither the case nor your organisation names a competent authority, so no collaboration can be started.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		return $named;
	}//end initiator()

	/**
	 * Answer a samenwerkverzoek as the body says.
	 *
	 * @param string               $samenwerkId The samenwerkverzoek.
	 * @param array<string, mixed> $body        The request body: accept and advice.
	 *
	 * @return array<string, mixed> The updated samenwerkverzoek.
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T07
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function answerSamenwerking(string $samenwerkId, array $body): array {
		return $this->samenwerkService->respondToSamenwerking(
			samenwerkId: $samenwerkId,
			accept: (bool)($body['accept'] ?? false),
			advies: (string)($body['advice'] ?? '')
		);
	}//end answerSamenwerking()
}//end class
