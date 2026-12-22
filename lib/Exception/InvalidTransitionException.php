<?php

/**
 * Dossiq refused-transition exception.
 *
 * The `invalid_transition` refusal, carrying the states the declared
 * lifecycle does allow from where the object stands, so the answer can name
 * them instead of only saying no.
 *
 * @category Exception
 * @package  OCA\Dossiq\Exception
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

namespace OCA\Dossiq\Exception;

use RuntimeException;

/**
 * A move the declared lifecycle does not allow, with the moves it does.
 *
 * Its message stays `invalid_transition`, so every caller that answers that
 * code keeps answering it.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class InvalidTransitionException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $allowedNext The states the object may move to now.
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function __construct(private readonly array $allowedNext=[]) {
		parent::__construct(message: 'invalid_transition');
	}//end __construct()

	/**
	 * The states the object may move to now.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function allowedNext(): array {
		return $this->allowedNext;
	}//end allowedNext()

	/**
	 * The allowed next states as a sentence to append to the refusal's message.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md#scenario-invalid-state-transition-is-rejected
	 */
	public function allowedNextSentence(): string {
		if ($this->allowedNext === []) {
			return '. No next state is allowed now.';
		}

		return '. Allowed next states: ' . implode(', ', $this->allowedNext) . '.';
	}//end allowedNextSentence()
}//end class
