<?php

/**
 * A reviewer's decision on one pending anonymisation proposal: the case, the document, the decision and any edited spans.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * A reviewer's decision on one pending anonymisation proposal: the case, the document, the decision and any edited spans.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class ProposalDecision {
	/**
	 * Constructor.
	 *
	 * @param string     $caseId      The case UUID
	 * @param string     $documentRef The document UUID
	 * @param string     $decision    `'approve'` or `'reject'`
	 * @param array|null $editedSpans The reviewer-edited span list (approve only), null to approve the merged proposal as-is
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $documentRef,
		public readonly string $decision,
		public readonly ?array $editedSpans = null,
	) {
	}//end __construct()
}//end class
