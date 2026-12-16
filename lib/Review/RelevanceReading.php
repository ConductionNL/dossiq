<?php

/**
 * Dossiq document review: reading relevance marks, and which documents still need one or a verdict.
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
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Review;

/**
 * Reads a document's relevance from a case's reviews, and picks the documents still unmarked or in scope without a verdict.
 *
 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
 */
final class RelevanceReading {

	/**
	 * The relevance of a document as its review holds it, `unmarked` without one.
	 *
	 * @param array<string, array<string, mixed>> $reviews     The case's reviews, by document.
	 * @param string                              $documentRef The document.
	 *
	 * @return string One of DocumentRelevance::RELEVANCES.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	public function relevanceOf(array $reviews, string $documentRef): string {
		$relevance = (string)(($reviews[$documentRef] ?? [])['relevance'] ?? DocumentRelevance::UNMARKED);
		if (in_array($relevance, DocumentRelevance::RELEVANCES, true) === false) {
			return DocumentRelevance::UNMARKED;
		}

		return $relevance;
	}//end relevanceOf()

	/**
	 * The documents still unmarked, or in scope without a verdict.
	 *
	 * @param array<int, int|string> $documentIds The case's documents.
	 * @param array<string, mixed>   $known       Whether reviews can be read (`available`), the case's reviews
	 *                                            (`reviews`) and the assessed documents as keys (`assessed`).
	 *
	 * @return list<string> The outstanding document ids.
	 *
	 * @spec openspec/specs/document-review/spec.md#requirement-relevance-is-marked-apart-from-the-verdict-and-reported-req-wrt-001
	 */
	public function among(array $documentIds, array $known): array {
		$outstanding = [];
		foreach ($documentIds as $docId) {
			$docId = (string)$docId;
			$relevance = DocumentRelevance::IN_SCOPE;
			if ($known['available'] === true) {
				$relevance = $this->relevanceOf(reviews: $known['reviews'], documentRef: $docId);
			}

			$needsVerdict = ($relevance === DocumentRelevance::IN_SCOPE && isset($known['assessed'][$docId]) === false);
			if ($relevance === DocumentRelevance::UNMARKED || $needsVerdict === true) {
				$outstanding[] = $docId;
			}
		}

		return $outstanding;
	}//end among()
}//end class
