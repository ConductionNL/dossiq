<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

/**
 * A declared move as asked: which case, which transition, by whom, and the result a closing move carries.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class TransitionAsk {

	/**
	 * A move the actor confirmed after the assistant proposed it.
	 *
	 * @var string
	 */
	public const VIA_ASSISTANT = 'assistant';

	/**
	 * How the actor made the move; '' by hand.
	 *
	 * @var string
	 */
	private string $via = '';

	/**
	 * Constructor.
	 *
	 * @param string      $caseId       Case UUID.
	 * @param string      $transitionId The transition's id.
	 * @param string      $userId       The acting user's UID.
	 * @param string|null $resultTypeId The result a closing transition carries.
	 */
	public function __construct(
		public readonly string $caseId,
		public readonly string $transitionId,
		public readonly string $userId,
		public readonly ?string $resultTypeId,
	) {
	}//end __construct()

	/**
	 * This ask, made through the assistant or another way than by hand on a screen.
	 *
	 * @param string $via `assistant` when the actor confirmed the assistant's proposal.
	 *
	 * @return self A copy that carries `via`.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function withVia(string $via): self {
		$copy = clone $this;
		$copy->via = $via;

		return $copy;
	}//end withVia()

	/**
	 * How the actor made the move: '' by hand, `assistant` on confirming the assistant's proposal.
	 *
	 * @return string The via.
	 *
	 * @spec openspec/changes/capability-rows-say-the-whole-capability/specs/ai-assistance/spec.md#requirement-the-assistant-carries-out-a-case-action-after-the-handler-confirms-it-req-crs-24
	 */
	public function via(): string {
		return $this->via;
	}//end via()
}//end class
