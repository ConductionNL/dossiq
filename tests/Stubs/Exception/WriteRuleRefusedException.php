<?php

/**
 * Test stub for OCA\OpenRegister\Exception\WriteRuleRefusedException.
 *
 * OpenRegister raises it when an update changes a `readOnly` or an
 * `immutable` property, carrying `[{property, rule, message}]`
 * (openregister#12172). dossiq reads it by its violations to answer a second
 * successor pointer on a signed beschikking with its own 409, and a catch
 * cannot be exercised without a class to throw. The signature mirrors the
 * real one; it extends the ValidationException stub as the real one does.
 * Self-skips when the real class is present.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

if (class_exists('\\OCA\\OpenRegister\\Exception\\WriteRuleRefusedException', false) === false) {
	class WriteRuleRefusedException extends ValidationException {

		public const RULE_READ_ONLY = 'readOnly';

		public const RULE_IMMUTABLE = 'immutable';

		/**
		 * Constructor.
		 *
		 * @param string                                                       $message    The refusal.
		 * @param list<array{property: string, rule: string, message: string}> $violations Which property broke which rule.
		 */
		public function __construct(
			string $message,
			private readonly array $violations,
		) {
			parent::__construct(message: $message);
		}

		/**
		 * Which property broke which rule.
		 *
		 * @return list<array{property: string, rule: string, message: string}>
		 */
		public function getViolations(): array {
			return $this->violations;
		}
	}
}
