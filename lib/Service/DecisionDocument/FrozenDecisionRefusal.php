<?php

/**
 * Dossiq Frozen Decision Refusal.
 *
 * Recognises the register's refusal of a write on a signed beschikking.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use OCA\Dossiq\Kernel\Contracts\StateMachineServiceInterface;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Exception\WriteRuleRefusedException;
use Throwable;

/**
 * Whether OpenRegister refused a write because the beschikking is frozen.
 *
 * The beschikking schema declares the freeze: its content fields are
 * `readOnly` from `signed` on, and `supersededBy` is `immutable`. OpenRegister
 * refuses the first with a stopped hook coded `state-field-read-only`, and the
 * second with a write-rule refusal naming the property and the rule. Both are
 * read by their structured fields, never by their text.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
final class FrozenDecisionRefusal {

	/**
	 * The code a per-state `readOnly` refusal carries.
	 *
	 * @var string
	 */
	public const STATE_FIELD_READ_ONLY = 'state-field-read-only';

	/**
	 * Whether the refusal is the beschikking's freeze.
	 *
	 * @param Throwable $refusal What the save threw.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function isFreeze(Throwable $refusal): bool {
		if ($refusal instanceof HookStoppedException) {
			return (($refusal->getErrors()['code'] ?? null) === self::STATE_FIELD_READ_ONLY);
		}

		// On an OpenRegister that predates WriteRuleRefusedException the class
		// is unknown and the test is simply false: the refusal stays its 400.
		if ($refusal instanceof WriteRuleRefusedException) {
			return $this->breaksWriteOnce(violations: $refusal->getViolations());
		}

		return false;
	}//end isFreeze()

	/**
	 * Whether a violation is a second value for a write-once field.
	 *
	 * @param array<int, mixed> $violations The write-rule violations.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function breaksWriteOnce(array $violations): bool {
		foreach ($violations as $violation) {
			if (is_array($violation) === true
				&& ($violation['rule'] ?? null) === 'immutable'
				&& in_array(($violation['property'] ?? null), StateMachineServiceInterface::WRITE_ONCE_FIELDS, true) === true
			) {
				return true;
			}
		}

		return false;
	}//end breaksWriteOnce()
}//end class
