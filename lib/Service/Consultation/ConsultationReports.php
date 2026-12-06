<?php

/**
 * Dossiq consultation reports.
 *
 * The two Adviseringsbeheer reports over the stored advice requests: the
 * waiting requests due within the warning offset, and per advisory body the
 * late share against the bottleneck threshold.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/consultation-management/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use OCA\Dossiq\Kernel\Contracts\ConsultationReportsInterface;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use Override;

/**
 * Reads the due-soon list and the bottleneck report.
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
class ConsultationReports implements ConsultationReportsInterface {

	/**
	 * Constructor.
	 *
	 * @param ConsultationRepository       $repository The stored advice requests.
	 * @param ConsultationTerms            $terms      The Adviseringsbeheer settings, applied.
	 * @param ConsultationTaskListing|null $tasks      The consultations from their tasks (advice-onto-task 4.3).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConsultationRepository $repository,
		private readonly ConsultationTerms $terms,
		private readonly ?ConsultationTaskListing $tasks = null,
	) {
	}//end __construct()

	/**
	 * The waiting consultations whose deadline is within the warning offset.
	 *
	 * Read from the task store when `advice_store` names it, from the rows
	 * otherwise or when the engine cannot be asked (advice-onto-task 4.3).
	 *
	 * @param callable|null $mayRead Keeps a request the caller may see; asked of each before the list is built.
	 *
	 * @return array{results: array<int, array<string, mixed>>, warningOffsetDays: int} The list and the offset used.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advice-requests-due-within-the-warning-offset-are-listed
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
	 */
	#[Override]
	public function getDueSoonConsultations(?callable $mayRead = null): array {
		$waiting = ($this->tasks?->waiting() ?? $this->repository->getWaitingConsultations());
		if ($mayRead !== null) {
			$waiting = array_values(array_filter($waiting, $mayRead));
		}

		return [
			'results' => $this->terms->dueSoon(consultations: $waiting),
			'warningOffsetDays' => $this->terms->warningOffsetDays(),
		];
	}//end getDueSoonConsultations()

	/**
	 * Per advisory body, the late share over the last 30 days against the bottleneck threshold.
	 *
	 * Over the task store when `advice_store` names it, the rows otherwise.
	 *
	 * @return array{threshold: float, windowDays: int, bodies: array<int, array<string, mixed>>} The report.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#requirement-the-department-reports-read-the-store-the-setting-names-req-adv-task-06
	 */
	#[Override]
	public function getBottlenecks(): array {
		$days   = ConsultationTerms::BOTTLENECK_WINDOW_DAYS;
		$recent = ($this->tasks?->recent(days: $days) ?? $this->repository->getRecentConsultations(days: $days));

		return $this->terms->bottlenecks(consultations: $recent);
	}//end getBottlenecks()
}//end class
