<?php

/**
 * Dossiq TriageItemActs
 *
 * Puts a triage item to sleep and fans a submission out, a refusal answered at its own status.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\IntakeFanOutInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Log\LoggerInterface;

/**
 * Puts a triage item to sleep and fans a submission out, a refusal answered at its own status.
 *
 * @spec openspec/specs/kcc-routing/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class TriageItemActs {

	use TranslatesRefusals;

	/**
	 * Constructor.
	 *
	 * @param TriageSleepInterface  $sleep  The triage sleep.
	 * @param IntakeFanOutInterface $fanOut One submission, several cases.
	 * @param LoggerInterface       $logger Logger, for the refusals; protected because only TranslatesRefusals reads it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly TriageSleepInterface $sleep,
		private readonly IntakeFanOutInterface $fanOut,
		protected readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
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
