<?php

/**
 * Dossiq closing edge inputs.
 *
 * What a case's status edge asks the handler for when OpenRegister lists it:
 * a closing edge asks for the result, out of the case type's own results, so
 * the stage strip offers a picker instead of meeting the refusal.
 *
 * @category Lifecycle
 * @package  OCA\Dossiq\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Service\Transitions\TransitionDeclarations;
use OCP\IL10N;

/**
 * The inputs one status edge asks for: the result on a closing edge, nothing otherwise.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class ClosingEdgeInputs {

	/**
	 * The edge input a closing move carries its result in (the case schema's edges defaults).
	 */
	public const RESULT_INPUT = 'resultType';

	/**
	 * Constructor.
	 *
	 * @param TransitionDeclarations $moves Whether an edge closes the case, and with which results
	 * @param IL10N|null             $l10n  Labels the result input; without it the label is English
	 */
	public function __construct(
		private readonly TransitionDeclarations $moves,
		private readonly ?IL10N $l10n = null,
	) {
	}//end __construct()

	/**
	 * The inputs the edge asks for on this case.
	 *
	 * @param array<string, mixed> $transition The edge, as the case's template lists it
	 * @param array<string, mixed> $case       The case
	 *
	 * @return list<array{field: string, required: bool, label: string, options?: list<array{value: string, label: string}>}>
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function asked(array $transition, array $case): array {
		$choice = $this->moves->closingChoice(transition: $transition, case: $case);
		if ($choice['closesCase'] === false) {
			return [];
		}

		$input = ['field' => self::RESULT_INPUT, 'required' => true, 'label' => ($this->l10n?->t('Result') ?? 'Result')];
		$options = [];
		foreach ($choice['resultTypes'] as $result) {
			$options[] = ['value' => $result['id'], 'label' => $result['name']];
		}

		if ($options !== []) {
			$input['options'] = $options;
		}

		return [$input];
	}//end asked()
}//end class
