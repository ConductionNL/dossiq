<?php

/**
 * Turns a refused act into the failure of the flow step that asked for it.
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

use OCA\Dossiq\Exception\RefusedException;
use OCP\IL10N;
use UnexpectedValueException;

/**
 * The step failure for a refused act, worded in the reader's language.
 *
 * @spec openspec/specs/automatic-actions-surface/spec.md
 */
final class FlowStepRefusal {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n The translator for the refusal's sentence.
	 *
	 * @spec openspec/specs/automatic-actions-surface/spec.md
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The step's failure: the refusal's sentence translated, or its code when it has none.
	 *
	 * @param RefusedException $e The refusal.
	 *
	 * @return UnexpectedValueException The failure to throw, with the refusal as its cause.
	 *
	 * @spec openspec/specs/automatic-actions-surface/spec.md
	 */
	public function failureOf(RefusedException $e): UnexpectedValueException {
		$sentence = $e->getSentence();
		if ($sentence === '') {
			return new UnexpectedValueException($e->getMessage(), 0, $e);
		}

		return new UnexpectedValueException($this->l10n->t($sentence), 0, $e);
	}//end failureOf()
}//end class
