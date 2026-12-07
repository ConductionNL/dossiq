<?php

/**
 * What an obligation of one kind blocks on one case, as its case type declares it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Obligations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-case-type-advice-types/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Obligations;

use OCA\Dossiq\Kernel\Contracts\PauseReasonReaderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the `blocks` a case type declares for an obligation kind, for one case.
 *
 * An intake obligation already takes its `blocks` from the case type's
 * `obligationKinds`. A mandatory advice request placed its obligation without
 * them, so it could only ever withhold the closing statuses and a case type
 * could not make it withhold the step to the decision (consultation-management,
 * "Mandatory consultation blocks case completion"; found by the live pass of
 * case-type-advice-types 4.1).
 *
 * @spec openspec/changes/archive/2026-12-07-case-type-advice-types/tasks.md
 */
class DeclaredObligationBlocks {
	/**
	 * Constructor.
	 *
	 * @param PauseReasonReaderInterface $caseTypes   Reads the case type row behind a case.
	 * @param ObligationDeclaration      $declaration What an obligation kind declares.
	 * @param LoggerInterface            $logger      Structured logger.
	 */
	public function __construct(
		private readonly PauseReasonReaderInterface $caseTypes,
		private readonly ObligationDeclaration $declaration,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The statuses an obligation of this kind blocks on this case, or [] when its type declares no such kind.
	 *
	 * An empty answer leaves the obligation as it was placed, blocking the
	 * closing statuses. A case type that cannot be read gives the same answer:
	 * placing an advice request must not fail on it.
	 *
	 * @param string $caseId The case.
	 * @param string $kind   The obligation kind.
	 *
	 * @return array<int, string> Status ids, or the token `closing`.
	 *
	 * @spec openspec/changes/archive/2026-12-07-case-type-advice-types/tasks.md
	 */
	public function forCase(string $caseId, string $kind): array {
		if (trim($caseId) === '' || trim($kind) === '') {
			return [];
		}

		try {
			$caseType = $this->caseTypes->caseTypeForCase(caseId: $caseId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq obligations: the case type could not be read, the obligation blocks the closing statuses',
				['case' => $caseId, 'kind' => $kind, 'exception' => $e->getMessage()]
			);
			return [];
		}

		$declared = ($this->declaration->kindsFor(caseType: $caseType)[trim($kind)] ?? null);
		if ($declared === null) {
			return [];
		}

		return $declared['blocks'];
	}//end forCase()
}//end class
