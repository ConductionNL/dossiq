<?php

/**
 * Dossiq IntakeTriageActs
 *
 * The four acts an intake worker performs: refuse, judge admissibility, sleep and fan out.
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
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\AdmissibilityJudgementInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Kernel\Contracts\RefusalOutcomeInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs one intake act and answers it, a refusal as its own status and a failure as a 500.
 *
 * @spec openspec/specs/kcc-routing/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeTriageActs {

	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param RefusalOutcomeInterface         $refusal       Refusal as an outcome of routing.
	 * @param AdmissibilityJudgementInterface $admissibility The admissibility verdict at intake.
	 * @param TriageSleepInterface            $sleep         The triage sleep.
	 * @param IntakeFanOutInterface           $fanOut        One submission, several cases.
	 * @param LoggerInterface                 $logger        Logger.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly RefusalOutcomeInterface $refusal,
		private readonly AdmissibilityJudgementInterface $admissibility,
		private readonly TriageSleepInterface $sleep,
		private readonly IntakeFanOutInterface $fanOut,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Refuse a case at intake as the handler; a refusal or a failure is answered as such.
	 *
	 * @param string $caseId The case.
	 * @param string $reason Why it is refused.
	 * @param IUser  $user   The handler refusing it.
	 *
	 * @return JSONResponse The refusal record, or the refusal of the refusal.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function refuseCase(string $caseId, string $reason, IUser $user): JSONResponse {
		try {
			$record = $this->refusal->refuse(
				caseId: $caseId,
				reason: $reason,
				refusedBy: $user->getUID()
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'refuse case ' . $caseId, e: $e);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: refusing case ' . $caseId . ' failed: ' . $e->getMessage()
			);

			return new JSONResponse(
				['message' => 'The case was not refused.', 'error' => 'refusal-failed'],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try

		return new JSONResponse($record);
	}//end refuseCase()

	/**
	 * Record the verdict; a refusal or a failure is answered as such.
	 *
	 * @param string                                              $caseId    The case.
	 * @param array{verdict: string, reason: string, user: IUser} $judgement The verdict, why, and the handler judging.
	 *
	 * @return JSONResponse What was recorded, or the refusal.
	 *
	 * @spec openspec/specs/besluitvorming-leaf/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function recordAdmissibility(string $caseId, array $judgement): JSONResponse {
		try {
			$recorded = $this->admissibility->judge(
				caseId: $caseId,
				verdict: $judgement['verdict'],
				reason: $judgement['reason'],
				judgedBy: $judgement['user']->getUID(),
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'judge admissibility of case ' . $caseId, e: $e);
		} catch (Throwable $e) {
			return $this->admissibilityFailed(caseId: $caseId, e: $e);
		}//end try

		return new JSONResponse($recorded);
	}//end recordAdmissibility()

	/**
	 * Log a verdict that could not be recorded, and answer it.
	 *
	 * @param string    $caseId The case.
	 * @param Throwable $e      What went wrong.
	 *
	 * @return JSONResponse The 500.
	 */
	private function admissibilityFailed(string $caseId, Throwable $e): JSONResponse {
		$this->logger->error(
			'Dossiq: judging admissibility of case ' . $caseId . ' failed: ' . $e->getMessage()
		);

		return new JSONResponse(
			['message' => 'The verdict was not recorded.', 'error' => 'admissibility-failed'],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end admissibilityFailed()

	/**
	 * Put the triage item to sleep as the caller; a refusal is answered as such.
	 *
	 * @param string                               $entryId The triage item.
	 * @param array{until: string, reason: string} $sleep   Until when, and why.
	 * @param string                               $actorId Who puts it to sleep.
	 *
	 * @return JSONResponse The sleeping item, or the refusal.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function sleepUntil(string $entryId, array $sleep, string $actorId): JSONResponse {
		try {
			$record = $this->sleep->sleep(
				entryId: $entryId,
				until: $sleep['until'],
				reason: $sleep['reason'],
				actorId: $actorId
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'sleep triage item ' . $entryId, e: $e);
		}

		return new JSONResponse($record);
	}//end sleepUntil()

	/**
	 * Fan the submission out over the case types its form names; a refusal is answered as such.
	 *
	 * @param string                                                        $caseTypeId The form's case type.
	 * @param array{submission: array<string, mixed>, submissionId: string} $form       The submission, and its id.
	 *
	 * @return JSONResponse What was opened, or the refusal.
	 *
	 * @spec openspec/specs/kcc-routing/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function submitFanOut(string $caseTypeId, array $form): JSONResponse {
		try {
			$result = $this->fanOut->submit(
				formCaseTypeId: $caseTypeId,
				submission: $form['submission'],
				submissionId: $form['submissionId']
			);
		} catch (RefusedException $e) {
			return $this->refused(op: 'fan out submission ' . $form['submissionId'], e: $e);
		}

		return new JSONResponse($result);
	}//end submitFanOut()
}//end class
