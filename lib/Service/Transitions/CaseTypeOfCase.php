<?php

/**
 * The case type a case names, however the payload carries it
 *
 * A reference arrives as a plain uuid on a flat read and as an object on an
 * extended one, and reading only the first shape would quietly answer '' on
 * every extended payload: a rule keyed on the case type would then apply to
 * nothing, with nothing to see. Shared by the lifecycle path
 * ({@see \OCA\Dossiq\Lifecycle\CaseActionList}) and the transition engine
 * ({@see PaymentFirstRule}), so both read the case type the same way.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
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
 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

/**
 * Reads the case type uuid off a case payload.
 *
 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
 */
final class CaseTypeOfCase {
	/**
	 * The case type uuid the case names.
	 *
	 * @param array<string, mixed> $case The case payload.
	 *
	 * @return string The case type uuid, '' when the case names none.
	 *
	 * @spec openspec/specs/financial-integration/spec.md#requirement-a-case-type-decides-whether-an-unpaid-case-proceeds-req-fee-04
	 */
	public function idOf(array $case): string {
		$caseType = ($case['caseType'] ?? '');
		if (is_array($caseType) === true) {
			$caseType = ($caseType['id'] ?? ($caseType['@self']['id'] ?? ''));
		}

		return trim((string)$caseType);
	}//end idOf()
}//end class
