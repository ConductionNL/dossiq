<?php

/**
 * Dossiq TriageQueueView
 *
 * The awake triage queue, with its previews, suggested cases and channels.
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
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseMatchSuggestionInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeLogInterface;
use OCA\Dossiq\Kernel\Contracts\TriageChannelInterface;
use OCA\Dossiq\Kernel\Contracts\TriageSleepInterface;
use OCA\Dossiq\Service\Intake\MessagePreview;

/**
 * Reads one page of the triage queue for an intake worker.
 *
 * @spec openspec/specs/semantic-case-intake/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
 */
class TriageQueueView {

	/**
	 * How many triage items one page of the queue holds.
	 */
	private const PAGE_SIZE = 100;

	/**
	 * Constructor.
	 *
	 * @param IntakeLogInterface           $log         The triage queue.
	 * @param TriageSleepInterface         $sleep       The triage sleep.
	 * @param CaseMatchSuggestionInterface $suggestions The case each queued message probably belongs to.
	 * @param TriageChannelInterface       $channels    The channel each queued message came in on.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function __construct(
		private readonly IntakeLogInterface $log,
		private readonly TriageSleepInterface $sleep,
		private readonly CaseMatchSuggestionInterface $suggestions,
		private readonly TriageChannelInterface $channels,
	) {
	}//end __construct()

	/**
	 * The awake items, narrowed to a suggestion and a channel, with the counts the queue shows.
	 *
	 * @param string $suggestion The suggestion filter, or ''.
	 * @param string $channel    The channel filter, or ''.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int, sleeping: int, channels: mixed}
	 *
	 * @spec openspec/specs/semantic-case-intake/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	public function page(string $suggestion, string $channel): array {
		$items = $this->sleepableItems();
		$awake = $this->sleep->awake(queue: $items);
		$lens = $this->channels->annotate(
			items: $this->suggestions->narrow(
				items: $this->suggestions->annotate(items: (new MessagePreview())->annotate(items: array_values($awake))),
				suggestion: $suggestion
			)
		);
		$results = $this->channels->narrow(items: $lens, channel: $channel);

		return [
			'results' => $results,
			'total' => count($results),
			'sleeping' => (count($items) - count($awake)),
			'channels' => $this->channels->facet(items: $lens),
		];
	}//end page()

	/**
	 * Every triage log item whose outcome can sleep, a page per outcome.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/intake-from-a-channel/spec.md
	 */
	private function sleepableItems(): array {
		$items = [];
		foreach (TriageSleepInterface::SLEEPABLE_OUTCOMES as $outcome) {
			$items = array_merge(
				$items,
				$this->log->search(filters: ['outcome' => $outcome, '_limit' => self::PAGE_SIZE])
			);
		}

		return $items;
	}//end sleepableItems()
}//end class
