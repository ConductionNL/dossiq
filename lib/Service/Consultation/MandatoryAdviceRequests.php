<?php

/**
 * Dossiq mandatory advice requests.
 *
 * The advice requests a case type marks mandatory, placed on a case of the
 * type once it is received (board DqCaseType: "Een verplicht advies maakt
 * dossiq aan zodra de zaak bestaat").
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\AdvisoryBodyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ConsultationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\MandatoryAdviceRequestsInterface;
use Override;
use Throwable;

/**
 * Places the mandatory advice requests of a case type on a received case.
 *
 * 🔑 ONE REQUEST PER ADVICE TYPE, HOWEVER OFTEN IT RUNS. The placing runs from
 * a queued job, and a job can run twice (a retry, a second receipt event).
 * An advice type whose subject is already on the case is left alone, so a
 * second run places only what the first could not.
 *
 * 🔑 THE BLOCKING IS NOT HERE. A request placed with `mandatory: true` holds
 * the step to the decision through the consultation's own obligation
 * (ConsultationService::placeAdviceObligation); this class only makes sure the
 * request exists.
 *
 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
 */
class MandatoryAdviceRequests implements MandatoryAdviceRequestsInterface {

	/**
	 * Constructor.
	 *
	 * @param CaseTypeResolverInterface    $resolver      The effective case type, the parent's list where it is silent.
	 * @param ConsultationServiceInterface $consultations Reads and places the advice requests of a case.
	 * @param AdvisoryBodyServiceInterface $bodies        The registry of advisory bodies.
	 *
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	public function __construct(
		private readonly CaseTypeResolverInterface $resolver,
		private readonly ConsultationServiceInterface $consultations,
		private readonly AdvisoryBodyServiceInterface $bodies,
	) {
	}//end __construct()

	/**
	 * Place the mandatory advice requests the case type names on a received case.
	 *
	 * @param string            $caseId     The case UUID.
	 * @param string            $caseTypeId The case type UUID.
	 * @param DateTimeImmutable $today      The day the terms count from.
	 *
	 * @return array<int, string> The advice types placed now.
	 *
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	#[Override]
	public function placeFor(string $caseId, string $caseTypeId, DateTimeImmutable $today): array {
		$mandatory = $this->mandatoryTypes(caseTypeId: $caseTypeId);
		if ($mandatory === []) {
			return [];
		}

		$present = $this->subjectsOn(caseId: $caseId);
		$placed  = [];
		foreach ($mandatory as $adviceType) {
			$name = trim((string) $adviceType['name']);
			if (in_array(mb_strtolower($name), $present, true) === true) {
				continue;
			}

			$this->consultations->createConsultation(data: $this->request(caseId: $caseId, adviceType: $adviceType, today: $today));
			$present[] = mb_strtolower($name);
			$placed[]  = $name;
		}

		return $placed;
	}//end placeFor()

	/**
	 * The advice types of the case type that are mandatory and named.
	 *
	 * @param string $caseTypeId The case type UUID.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function mandatoryTypes(string $caseTypeId): array {
		$caseType = $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		$types    = ($caseType['adviceTypes'] ?? []);
		if (is_array($types) === false) {
			return [];
		}

		return array_values(
			array_filter(
				$types,
				static fn (mixed $entry): bool => is_array($entry) === true
					&& ($entry['mandatory'] ?? false) === true
					&& trim((string) ($entry['name'] ?? '')) !== ''
			)
		);
	}//end mandatoryTypes()

	/**
	 * The subjects of the advice requests already on the case, lower case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, string> The subjects.
	 */
	private function subjectsOn(string $caseId): array {
		$subjects = [];
		foreach ($this->consultations->getConsultationsForCase(caseId: $caseId) as $consultation) {
			$subjects[] = mb_strtolower(trim((string) ($consultation['subject'] ?? '')));
		}

		return $subjects;
	}//end subjectsOn()

	/**
	 * The advice request for one mandatory advice type.
	 *
	 * @param string               $caseId     The case UUID.
	 * @param array<string, mixed> $adviceType The case type's entry.
	 * @param DateTimeImmutable    $today      The day the term counts from.
	 *
	 * @return array<string, mixed> The consultation data.
	 */
	private function request(string $caseId, array $adviceType, DateTimeImmutable $today): array {
		$name   = trim((string) $adviceType['name']);
		$bodyId = trim((string) ($adviceType['advisoryBody'] ?? ''));
		$body   = null;
		if ($bodyId !== '') {
			$body = $this->bodies->findById(id: $bodyId);
		}

		$data = [
			'parentCase'          => $caseId,
			'subject'             => $name,
			'questionFormulation' => $name,
			'adviceAuthority'     => trim((string) ($body['name'] ?? '')),
			'mandatory'           => true,
			'latestResponseDate'  => $this->deadline(term: (string) ($adviceType['defaultTerm'] ?? ''), today: $today),
		];
		if ($data['adviceAuthority'] === '') {
			// The request needs an authority; a body that cannot be read leaves the advice type's own name.
			$data['adviceAuthority'] = $name;
		}

		if ($body !== null) {
			$data['advisoryBodyId'] = $bodyId;
		}

		return $data;
	}//end request()

	/**
	 * The deadline the default term gives, or '' for the instance's default term.
	 *
	 * @param string            $term  The ISO 8601 period (P4W, P10D).
	 * @param DateTimeImmutable $today The day it counts from.
	 *
	 * @return string The date (Y-m-d), or ''.
	 */
	private function deadline(string $term, DateTimeImmutable $today): string {
		if (preg_match('/^P(\d+W|\d+D)$/', $term) !== 1) {
			return '';
		}

		try {
			return $today->add(new DateInterval($term))->format('Y-m-d');
		} catch (Throwable) {
			return '';
		}
	}//end deadline()
}//end class
