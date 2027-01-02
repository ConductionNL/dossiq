<?php

/**
 * Contract of ZgwRuleResults
 *
 * The public surface of ZgwRuleResults that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Dossiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Kernel\Contracts;

/**
 * Contract of ZgwRuleResults.
 *
 * @category Kernel
 * @package  OCA\Dossiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface ZgwRuleResultsInterface {

	/**
	 * The status of a refusal because the check could not run.
	 *
	 * The same status the ZGW endpoints answer when OpenRegister is absent.
	 */
	public const NOT_VERIFIED_STATUS = 503;

	/**
	 * The code of a refusal because the check could not run.
	 */
	public const NOT_VERIFIED_CODE = 'check-not-completed';

	/**
	 * Refuse because a rule could not run its check, and log which rule and which object.
	 *
	 * A lookup that ran and found nothing is an answer. A lookup that could not
	 * run is not, so the rule refuses instead of passing. The refusal carries no
	 * field errors: nothing in the request is wrong.
	 *
	 * @param string $rule The rule, as the standard names it (drc-004).
	 * @param string $object What the rule was checking.
	 * @param string $cause Why the check could not run.
	 *
	 * @return array{valid: bool, status: int, detail: string, invalidParams: array, enrichedBody: array} With `code` set.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function notVerified(string $rule, string $object, string $cause): array;

	/**
	 * Log which rule could not check which object, without building a refusal.
	 *
	 * @param string $rule The rule.
	 * @param string $object What the rule was checking.
	 * @param string $cause Why the check could not run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function logNotVerified(string $rule, string $object, string $cause): void;

	/**
	 * Build a successful validation result (pass-through).
	 *
	 * @param array $body The (possibly enriched) request body
	 *
	 * @return array{valid: bool, status: int, detail: string, enrichedBody: array}
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function isValid(array $body): array;

	/**
	 * Build a validation error result.
	 *
	 * @param int $status HTTP status code (400, 403, or 503 when the check could not run)
	 * @param string $detail Error detail message
	 * @param array $invalidParams Invalid parameter entries
	 * @param string $code Optional error code
	 *
	 * @return array{valid: bool, status: int, detail: string, invalidParams: array, enrichedBody: array}
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function error(
		int $status,
		string $detail,
		array $invalidParams = [],
		string $code = '',
	): array;

	/**
	 * Build a field-level validation error.
	 *
	 * @param string $fieldName The field name
	 * @param string $code The error code
	 * @param string $reason The error reason
	 *
	 * @return array{name: string, code: string, reason: string}
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function fieldError(string $fieldName, string $code, string $reason): array;

	/**
	 * Build a field immutability error response.
	 *
	 * @param string $fieldName The immutable field name
	 *
	 * @return array The validation error result
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function fieldImmutableError(string $fieldName): array;

	/**
	 * A 400 refusing one field: the detail for the request and the code and reason for the field.
	 *
	 * @param string $fieldName The field refused.
	 * @param string $code      The field's error code.
	 * @param string $detail    The detail of the refusal.
	 * @param string $reason    Why the field is refused.
	 *
	 * @return array{valid: bool, status: int, detail: string, invalidParams: array, enrichedBody: array}
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function fieldRefusal(string $fieldName, string $code, string $detail, string $reason): array;
}//end interface
