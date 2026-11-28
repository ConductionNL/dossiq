<?php

/**
 * Dossiq IntakeLogView
 *
 * The intake log with the filter order and the junk rules beside it.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\FilterPipelineInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\JunkRulesInterface;
use OCA\Dossiq\Service\Email\InboundMessage;

/**
 * One page of the intake log, optionally narrowed by sender or outcome.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) — `InboundMessage::addressIn()` is a pure
 *  normaliser of an address, the same one the intake path writes with.
 *
 * @spec openspec/specs/inbound-mail-filters/spec.md
 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
 */
class IntakeLogView {

	/**
	 * How many entries one page of the log holds.
	 */
	private const PAGE_SIZE = 100;

	/**
	 * Constructor.
	 *
	 * @param IntakeLogInterface      $log       The intake log.
	 * @param FilterPipelineInterface $pipeline  The declared filter order.
	 * @param JunkRulesInterface      $junkRules The readable junk rules.
	 *
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeLogInterface $log,
		private readonly FilterPipelineInterface $pipeline,
		private readonly JunkRulesInterface $junkRules,
	) {
	}//end __construct()

	/**
	 * The entries, the declared filter order and the junk rules.
	 *
	 * @param string $sender  Narrow to one sender address, or ''.
	 * @param string $outcome Narrow to one outcome, or ''.
	 *
	 * @return array{results: array<int, array<string, mixed>>, filterOrder: mixed, junkRules: mixed}
	 *
	 * @spec openspec/specs/inbound-mail-filters/spec.md
	 * @spec openspec/changes/method-decomposition/specs/method-decomposition/spec.md
	 */
	public function page(string $sender, string $outcome): array {
		$filters = ['_limit' => self::PAGE_SIZE];
		if ($sender !== '') {
			$filters['sender'] = InboundMessage::addressIn(value: $sender);
		}

		if ($outcome !== '') {
			$filters['outcome'] = $outcome;
		}

		return [
			'results' => $this->log->search(filters: $filters),
			'filterOrder' => $this->pipeline->declaredOrder(),
			'junkRules' => $this->junkRules->rules(),
		];
	}//end page()
}//end class
