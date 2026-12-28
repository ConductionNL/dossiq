<?php

/**
 * A case worker takes note of a negative advice, which releases the case it held.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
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
 *
 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\ConsultationService;
use OCA\Dossiq\Service\CaseDateNormaliser;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\RequiresObjectService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Records that a case worker took note of a negative advice and lists what still waits.
 *
 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
 */
class NegativeAdviceAcknowledgement {

	use SearchesObjects;
	use RequiresObjectService;

	/**
	 * Constructor.
	 *
	 * @param SettingsService              $settingsService Settings service.
	 * @param LoggerInterface              $logger          Logger.
	 * @param ConsultationService $consultations   Reads a consultation and the ones on a case.
	 * @param ConsultationStatusRules      $rules           The blocking rule.
	 * @param ConsultationRecords          $records         Holds the settlement of the obligation the advice kept open.
	 * @param CaseDateNormaliser           $dates           The one date write path.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ConsultationService $consultations,
		private readonly ConsultationStatusRules $rules,
		private readonly ConsultationRecords $records,
		private readonly CaseDateNormaliser $dates,
	) {
	}//end __construct()

	/**
	 * A case worker takes note of a negative advice, which releases the case it held.
	 *
	 * Records who and when on the request, then settles the obligation the
	 * unacknowledged advice kept open.
	 *
	 * @param string $consultationId The consultation UUID.
	 * @param string $userId         The case worker taking note.
	 *
	 * @return array<string, mixed> The acknowledgement: id, who and when.
	 *
	 * @throws \RuntimeException If the request holds no unacknowledged negative advice.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function acknowledge(string $consultationId, string $userId): array {
		$stored = $this->consultations->getConsultation(consultationId: $consultationId);
		if ($stored === null) {
			throw new RuntimeException('Consultation not found');
		}

		if ($this->rules->negativeAdviceAwaitsAcknowledgement(consultation: $stored) === false) {
			throw new RuntimeException('No negative advice awaits acknowledgement');
		}

		$objectService = $this->requireObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('consultation_schema');
		$changes       = [
			'negativeAdviceAcknowledgedBy' => $userId,
			'negativeAdviceAcknowledgedAt' => $this->dates->nowAsMoment(),
		];

		$this->patchObjectAsArrayUnscoped(objectService: $objectService, target: [$register, $schema], id: $consultationId, changes: $changes);
		$this->records->settlement->settle(
			consultationId: $consultationId,
			newStatus: (string)($stored['status'] ?? ''),
			stored: array_merge($stored, $changes)
		);

		$this->logger->info(
			'Consultation ' . $consultationId . ' negative advice acknowledged by ' . $userId,
			['app' => AppIdentity::APP_ID],
		);

		return ['id' => $consultationId] + $changes;
	}//end acknowledge()

	/**
	 * The requests on a case that hold a negative advice no case worker has acknowledged yet.
	 *
	 * @param string $caseId The parent case UUID.
	 *
	 * @return array<int, array<string, mixed>> The pending requests: `id` and `adviceAuthority`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#scenario-negative-advice-blocks-case-progression
	 */
	public function pending(string $caseId): array {
		$pending = [];
		foreach ($this->consultations->getConsultationsForCase(caseId: $caseId) as $consultation) {
			if ($this->rules->negativeAdviceAwaitsAcknowledgement(consultation: $consultation) === false) {
				continue;
			}

			$pending[] = [
				'id'              => (string)($consultation['id'] ?? $consultation['consultationId'] ?? ''),
				'adviceAuthority' => (string)($consultation['adviceAuthority'] ?? ''),
			];
		}

		return $pending;
	}//end pending()
}//end class
