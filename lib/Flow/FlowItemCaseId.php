<?php

/**
 * Reads the case id off a flow item's case payload.
 *
 * @category Flow
 * @package  OCA\Dossiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * Reads the case id off a flow item.
 *
 * @spec openspec/specs/automatic-actions-surface/spec.md
 */
final class FlowItemCaseId {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The translator for the refusal.
	 *
	 * @spec openspec/specs/automatic-actions-surface/spec.md
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The case id (`id`, else `uuid`) of an item's case.
	 *
	 * @param array<string, mixed> $case The item's `json` payload.
	 *
	 * @return string The trimmed, non-empty case id.
	 *
	 * @throws UnexpectedValueException When the payload names no case.
	 *
	 * @spec openspec/specs/automatic-actions-surface/spec.md
	 */
	public function caseIdOf(array $case): string {
		$caseId = trim((string)($case['id'] ?? ($case['uuid'] ?? '')));
		if ($caseId === '') {
			throw new UnexpectedValueException($this->l10n->t('The step needs a case.'));
		}

		return $caseId;
	}//end caseIdOf()
}//end class
