<?php

/**
 * Dossiq document review: the verdicts on a case's documents and the grounds they cite.
 *
 * @category Review
 * @package  OCA\Dossiq\Review
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-assessment/spec.md#requirement-a-case-answers-its-document-verdicts-and-the-grounds-cited-req-cdv-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Review;

use OCA\Dossiq\Kernel\Contracts\DocumentVerdictsInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentAssessmentServiceInterface;
use OCA\Dossiq\Service\Assessment\OutstandingDocuments as DocumentTitles;
use OCA\Dossiq\Disclosure\DisclosureRefusalGrounds;
use OCP\IL10N;
use Throwable;
use Override;

/**
 * Counts the verdicts on a case's documents and lists every ground they cite.
 *
 * The assessment records live in the configured assessment schema; which of
 * their fields holds the verdict and the cited grounds, and which verdict
 * marks a document as partly withheld, is configuration.
 *
 * @spec openspec/specs/document-assessment/spec.md#requirement-a-case-answers-its-document-verdicts-and-the-grounds-cited-req-cdv-001
 */
class DocumentVerdicts implements DocumentVerdictsInterface {

	/**
	 * The verdict of a document nobody assessed yet.
	 */
	public const OPEN = 'open';

	/**
	 * The verdict of a document assessed in an assessment the caller may not read (REQ-WSA-004).
	 */
	public const ASSESSED_BY_ANOTHER = 'assessed-by-another';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface              $settingsService The settings and OpenRegister access.
	 * @param DocumentAssessmentServiceInterface $assessments     The documents of a case under review.
	 * @param DocumentTitles               $titles          The title of a document.
	 * @param DisclosureRefusalGrounds            $grounds         The label of a cited ground.
	 * @param IL10N                        $l10n            The translations.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly DocumentAssessmentServiceInterface $assessments,
		private readonly DocumentTitles $titles,
		private readonly DisclosureRefusalGrounds $grounds,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The verdicts of one case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed> `documents`, `assessed`, `remaining`, `counts` per verdict and `grounds`.
	 *
	 * @spec openspec/specs/document-assessment/spec.md#requirement-a-case-answers-its-document-verdicts-and-the-grounds-cited-req-cdv-001
	 */
	#[Override]
	public function forCase(string $caseId): array {
		$scope    = $this->reviewScope(caseId: $caseId);
		$counts   = $this->verdictCounts(caseId: $caseId, scope: $scope);
		$assessed = (int)array_sum($counts);

		return [
			'documents' => count($scope['documents']),
			'assessed' => $assessed,
			'remaining' => max(0, (count($scope['documents']) - $assessed)),
			'counts' => $counts,
			'grounds' => $this->groundRows(cited: $this->citedGrounds(caseId: $caseId, scope: $scope)),
		];
	}//end forCase()

	/**
	 * The documents under review and the configured assessment fields.
	 *
	 * @param string $caseId The case uuid.
	 *
	 * @return array{documents: array<int, string>, verdictField: string, groundsField: string, partial: string}
	 */
	private function reviewScope(string $caseId): array {
		return [
			'documents' => $this->assessments->getDocumentsUnderReview(caseId: $caseId),
			'verdictField' => $this->settingsService->getConfigValue('document_verdict_field', 'classification'),
			'groundsField' => $this->settingsService->getConfigValue('document_grounds_field', 'weigeringsgronden'),
			'partial' => $this->settingsService->getConfigValue('document_partial_verdict', 'deels_openbaar'),
		];
	}//end reviewScope()

	/**
	 * How many documents under review carry each verdict.
	 *
	 * The counts include assessments the caller may not read itself (REQ-WSA-004),
	 * as the outstanding count does.
	 *
	 * @param string                                                    $caseId The case uuid.
	 * @param array{documents: array<int, string>, verdictField: string} $scope  The documents and the verdict field.
	 *
	 * @return array<string, int> The count per verdict.
	 */
	private function verdictCounts(string $caseId, array $scope): array {
		$counts = [];
		$rows   = new CaseAssessmentRows(settingsService: $this->settingsService);
		foreach ($rows->verdictsForCase(caseId: $caseId, verdictField: $scope['verdictField']) as $row) {
			if ($row['verdict'] === '' || in_array($row['documentRef'], $scope['documents'], true) === false) {
				continue;
			}

			$counts[$row['verdict']] = (($counts[$row['verdict']] ?? 0) + 1);
		}

		return $counts;
	}//end verdictCounts()

	/**
	 * The grounds cited on documents under review, from what the caller may read.
	 *
	 * @param string                                                                                    $caseId The case uuid.
	 * @param array{documents: array<int, string>, verdictField: string, groundsField: string, partial: string} $scope  The documents and the assessment fields.
	 *
	 * @return array<string, list<array{documentRef: string, partial: bool}>> The citing documents per ground code.
	 */
	private function citedGrounds(string $caseId, array $scope): array {
		$cited = [];
		foreach ($this->assessmentRows(caseId: $caseId) as $row) {
			$documentRef = (string)($row['documentRef'] ?? '');
			$verdict     = (string)($row[$scope['verdictField']] ?? '');
			if ($verdict === '' || in_array($documentRef, $scope['documents'], true) === false) {
				continue;
			}

			foreach ($this->codesOf(value: ($row[$scope['groundsField']] ?? [])) as $code) {
				$cited[$code][] = ['documentRef' => $documentRef, 'partial' => ($verdict === $scope['partial'])];
			}
		}

		return $cited;
	}//end citedGrounds()

	/**
	 * Each document under review with its verdict, `open` while it has none.
	 *
	 * The verdict is read from the assessments the caller may read, as {@see self::forCase()}. A
	 * document assessed only in assessments the caller may not read (the case type hides another
	 * reviewer's verdict) is not open: it answers {@see self::ASSESSED_BY_ANOTHER}, without the
	 * classification, grounds or author of that assessment (REQ-WSA-004).
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, string> The verdict per document id.
	 *
	 * @spec openspec/specs/files-review-row-verdict/spec.md#requirement-each-document-row-carries-its-verdict
	 * @spec openspec/changes/archive/2026-12-02-woo-request-scoped-access/tasks.md#4-hiding-another-reviewers-verdict
	 */
	#[Override]
	public function byDocument(string $caseId): array {
		$verdictField = $this->settingsService->getConfigValue('document_verdict_field', 'classification');

		$assessedByAnyone = $this->assessedDocuments(caseId: $caseId, verdictField: $verdictField);
		$verdicts = [];
		foreach ($this->latestAssessments(caseId: $caseId) as $documentRef => $row) {
			if ($row !== null) {
				$verdicts[$documentRef] = (string)$row[$verdictField];
				continue;
			}

			$verdicts[$documentRef] = self::OPEN;
			if (isset($assessedByAnyone[(string)$documentRef]) === true) {
				$verdicts[$documentRef] = self::ASSESSED_BY_ANOTHER;
			}
		}

		return $verdicts;
	}//end byDocument()

	/**
	 * The documents of the case that carry a verdict in any assessment, whoever recorded it.
	 *
	 * Only the document references are kept: what the hidden assessments say stays unread.
	 *
	 * @param string $caseId       The case UUID.
	 * @param string $verdictField The field that holds the verdict.
	 *
	 * @return array<string, true> The assessed document ids, as keys.
	 */
	private function assessedDocuments(string $caseId, string $verdictField): array {
		$rows = new CaseAssessmentRows(settingsService: $this->settingsService);
		$assessed = [];
		foreach ($rows->verdictsForCase(caseId: $caseId, verdictField: $verdictField) as $row) {
			if ($row['verdict'] !== '') {
				$assessed[$row['documentRef']] = true;
			}
		}

		return $assessed;
	}//end assessedDocuments()

	/**
	 * Each document under review with the codes of the grounds its verdict cites, none while it has no verdict.
	 *
	 * Reads the same assessments as {@see self::byDocument()}, so it names the same documents.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, list<string>> The cited ground codes per document id.
	 *
	 * @spec openspec/specs/files-review-row-verdict/spec.md#requirement-each-document-row-carries-its-verdict
	 */
	#[Override]
	public function groundsByDocument(string $caseId): array {
		$groundsField = $this->settingsService->getConfigValue('document_grounds_field', 'weigeringsgronden');

		return array_map(
			fn (?array $row): array => $this->codesOf(value: ($row[$groundsField] ?? [])),
			$this->latestAssessments(caseId: $caseId)
		);
	}//end groundsByDocument()

	/**
	 * Each document under review with its last assessment that holds a verdict, null while it has none.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, array<string, mixed>|null> The assessment per document id.
	 */
	private function latestAssessments(string $caseId): array {
		$documents = $this->assessments->getDocumentsUnderReview(caseId: $caseId);
		$verdictField = $this->settingsService->getConfigValue('document_verdict_field', 'classification');

		$latest = array_fill_keys(array_map('strval', $documents), null);
		foreach ($this->assessmentRows(caseId: $caseId) as $row) {
			$documentRef = (string)($row['documentRef'] ?? '');
			if ((string)($row[$verdictField] ?? '') !== '' && array_key_exists($documentRef, $latest) === true) {
				$latest[$documentRef] = $row;
			}
		}

		return $latest;
	}//end latestAssessments()

	/**
	 * The ground codes an assessment cites, trimmed, without empty entries.
	 *
	 * @param mixed $value The stored grounds field.
	 *
	 * @return list<string> The codes.
	 */
	private function codesOf(mixed $value): array {
		$codes = array_map(static fn (mixed $code): string => trim((string)$code), (array)$value);

		return array_values(array_filter($codes, static fn (string $code): bool => $code !== ''));
	}//end codesOf()

	/**
	 * Every cited ground in code order, with its label and the documents citing it.
	 *
	 * @param array<string, list<array{documentRef: string, partial: bool}>> $cited The citations per code.
	 *
	 * @return list<array{code: string, label: string, documentList: string}> The grounds.
	 */
	private function groundRows(array $cited): array {
		uksort($cited, 'strnatcmp');
		$rows = [];
		foreach ($cited as $code => $citations) {
			$names = [];
			foreach ($citations as $citation) {
				$title = $this->titles->titleOf(documentId: $citation['documentRef']);
				if ($citation['partial'] === true) {
					$title = $this->l10n->t('%s (partly)', [$title]);
				}

				$names[] = $title;
			}

			$rows[] = [
				'code' => (string)$code,
				'label' => $this->labelOf(code: (string)$code),
				'documentList' => implode(', ', $names),
			];
		}

		return $rows;
	}//end groundRows()

	/**
	 * A ground's label, or '' when the list of grounds cannot be read or does not know the code.
	 *
	 * @param string $code The ground's code.
	 *
	 * @return string The label.
	 */
	private function labelOf(string $code): string {
		try {
			return (string)($this->grounds->byCode(code: $code)['label'] ?? '');
		} catch (Throwable) {
			return '';
		}
	}//end labelOf()

	/**
	 * The case's assessments the caller may read.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, array<string, mixed>> The assessments.
	 */
	private function assessmentRows(string $caseId): array {
		return (new CaseAssessmentRows(settingsService: $this->settingsService))->forCase(caseId: $caseId);
	}//end assessmentRows()
}//end class
