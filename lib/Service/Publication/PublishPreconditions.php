<?php

/**
 * Dossiq Publish Preconditions
 *
 * What must hold before a case outcome is published, read before anything
 * goes out: every required page has been seen, every disclosable file could
 * be read and none is under an access exception, and a case with nothing to
 * disclose has recorded so. It answers the refusal, never publishes.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Publication
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Publication;

use OCA\Dossiq\Kernel\Contracts\PagesSeenInterface;
use OCA\Dossiq\Service\Assessment\NothingToDisclose;

/**
 * The refusals a publish earns before it is delivered.
 *
 * Both collaborators are optional, as they were on the publisher: without the
 * pages-seen reader nothing waits for a page, and without the nothing-to-disclose
 * reader an empty disclosable set is refused.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class PublishPreconditions {

	/**
	 * Says whether the disclosable documents may go out.
	 *
	 * @var DisclosableDocumentCheck
	 */
	private readonly DisclosableDocumentCheck $documentCheck;

	/**
	 * Constructor.
	 *
	 * @param PagesSeenInterface|null $pagesSeen         The pages seen per document; publishing waits for the
	 *                                                   required ones.
	 * @param NothingToDisclose|null  $nothingToDisclose Whether the case records that nothing can be made public.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly ?PagesSeenInterface $pagesSeen = null,
		private readonly ?NothingToDisclose $nothingToDisclose = null,
	) {
		$this->documentCheck = new DisclosableDocumentCheck();
	}//end __construct()

	/**
	 * The in-scope documents with required pages nobody has seen yet.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, list<int>> The unseen pages by document; empty without the pages-seen reader.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 * @spec openspec/specs/document-review/spec.md#requirement-nothing-is-decided-or-published-before-the-required-pages-are-seen-req-wrt-005
	 */
	public function unseenPages(string $caseId): array {
		return ($this->pagesSeen?->unseenInCase(caseId: $caseId) ?? []);
	}//end unseenPages()

	/**
	 * The refusal the delivery earns, or null when it may go out.
	 *
	 * A file that could not be read or is under an access exception is refused
	 * first; an empty disclosable set is refused unless the case records that
	 * nothing can be made public, in which case the decision goes out alone.
	 *
	 * @param array<string, mixed> $case     The case.
	 * @param string               $caseId   The case UUID.
	 * @param array<string, mixed> $delivery The delivery: `documents` and `assessments`.
	 *
	 * @return array<string, mixed>|null The refusal.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function deliveryRefusal(array $case, string $caseId, array $delivery): ?array {
		$refusal = $this->documentCheck->refusal(documents: $delivery['documents']);
		if ($refusal !== null) {
			return $refusal;
		}

		if (count($delivery['documents']) === 0
			&& $this->nothingToDisclose?->recorded(case: $case, caseId: $caseId, assessments: $delivery['assessments']) !== true
		) {
			return ['available' => false, 'reason' => 'no_publishable_documents'];
		}

		return null;
	}//end deliveryRefusal()
}//end class
