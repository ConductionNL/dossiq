<?php

/**
 * Dossiq decision record composer.
 *
 * What a decision record says about its case: the case's title, and the
 * case's assessments tallied by classification with the distinct grounds
 * they cite. A case whose title cannot be read costs the record its title,
 * not the decision.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;

/**
 * Composes the case-derived fields of a decision record.
 *
 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
 */
class DecisionRecordComposer {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The case and assessment schemas.
	 * @param LoggerInterface $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The case's title and its assessments, tallied.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param string $register      The dossiq register.
	 * @param string $caseId        The case UUID.
	 *
	 * @return array{caseTitle: string, assessmentCount: int, summary: array<string, int>, weigeringsgronden: array<int, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-06-13-woo-case-type/tasks.md#task-7
	 */
	public function compose(object $objectService, string $register, string $caseId): array {
		$store = ['objectService' => $objectService, 'register' => $register];
		$assessments = $this->collectAssessments(store: $store, caseId: $caseId);

		return [
			'caseTitle' => $this->readCaseTitle(store: $store, caseId: $caseId),
			'assessmentCount' => count($assessments),
		] + $this->summariseAssessments(assessments: $assessments);
	}//end compose()

	/**
	 * The title of the case, or '' when it cannot be read.
	 *
	 * A case that cannot be read costs the summary its title, not the decision.
	 *
	 * @param array{objectService: object, register: string} $store  The OpenRegister ObjectService and the dossiq register.
	 * @param string                                         $caseId The case UUID.
	 *
	 * @return string The title.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function readCaseTitle(array $store, string $caseId): string {
		try {
			$case = $this->findCase(store: $store, caseId: $caseId);
		} catch (\Throwable $e) {
			$this->logTitleUnreadable(caseId: $caseId, error: $e->getMessage());
			return '';
		}

		$title = $case['title'] ?? '';
		if (is_string($title) === false) {
			return '';
		}

		return $title;
	}//end readCaseTitle()

	/**
	 * The case as an array; null when the case schema is not configured or the case is missing.
	 *
	 * @param array{objectService: object, register: string} $store  The OpenRegister ObjectService and the dossiq register.
	 * @param string                                         $caseId The case UUID.
	 *
	 * @return array<string, mixed>|null The case.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function findCase(array $store, string $caseId): ?array {
		$caseSchema = $this->settingsService->getConfigValue('case_schema');
		if ($caseSchema === '') {
			return null;
		}

		return $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $caseSchema,
			id: $caseId,
		);
	}//end findCase()

	/**
	 * Log that the case title could not be read.
	 *
	 * @param string $caseId The case UUID.
	 * @param string $error  The failure message.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function logTitleUnreadable(string $caseId, string $error): void {
		$this->logger->warning(
			'DecisionRecordComposer: the case title could not be read for the decision summary',
			['app' => AppIdentity::APP_ID, 'caseId' => $caseId, 'error' => $error],
		);
	}//end logTitleUnreadable()

	/**
	 * Fetch all assessment objects belonging to a case.
	 *
	 * @param array{objectService: object, register: string} $store  OpenRegister object service and the configured register
	 * @param string                                         $caseId The case UUID
	 *
	 * @return array<int, array<string, mixed>> Assessment rows, empty when the schema is not configured
	 */
	private function collectAssessments(array $store, string $caseId): array {
		$assessmentSchema = $this->settingsService->getConfigValue('woo_assessment_schema');
		if (empty($assessmentSchema) === true) {
			return [];
		}

		// The is_array() guard the inline version carried here is dead code:
		// searchObjectsAsArrays() is declared `: array`. Dropped rather than
		// inverted, because phpstan rejects it in either direction.
		return $this->searchObjectsAsArrays(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $assessmentSchema,
			filters: ['caseRef' => $caseId, '_limit' => 500],
		);
	}//end collectAssessments()

	/**
	 * Tally assessments by classification and collect the distinct weigeringsgronden.
	 *
	 * @param array<int, array<string, mixed>> $assessments Assessment rows
	 *
	 * @return array{summary: array<string, int>, weigeringsgronden: array<int, mixed>} Counts per classification plus distinct grounds
	 */
	private function summariseAssessments(array $assessments): array {
		$summary = [
			'openbaar' => 0,
			'deels_openbaar' => 0,
			'niet_openbaar' => 0,
		];

		$weigeringsgronden = [];
		foreach ($assessments as $assessment) {
			$summary = $this->tallied(summary: $summary, assessment: $assessment);
			$weigeringsgronden = $this->withGrounds(known: $weigeringsgronden, assessment: $assessment);
		}

		return [
			'summary' => $summary,
			'weigeringsgronden' => $weigeringsgronden,
		];
	}//end summariseAssessments()

	/**
	 * The tally with this assessment's classification counted.
	 *
	 * @param array<string, int>   $summary    Counts per classification so far.
	 * @param array<string, mixed> $assessment One assessment row.
	 *
	 * @return array<string, int> The counts.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function tallied(array $summary, array $assessment): array {
		$classification = $assessment['classification'] ?? null;
		if ($classification !== null && isset($summary[$classification]) === true) {
			$summary[$classification]++;
		}

		return $summary;
	}//end tallied()

	/**
	 * The distinct grounds so far plus those this assessment names.
	 *
	 * @param array<int, mixed>    $known      The grounds collected so far.
	 * @param array<string, mixed> $assessment One assessment row.
	 *
	 * @return array<int, mixed> The grounds, each once.
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	private function withGrounds(array $known, array $assessment): array {
		foreach (($assessment['weigeringsgronden'] ?? []) as $code) {
			if (in_array($code, $known, true) === false) {
				$known[] = $code;
			}
		}

		return $known;
	}//end withGrounds()
}//end class
