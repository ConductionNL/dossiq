<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Listener
 * @package   OCA\Dossiq\Listener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Service\Objection\ConcludedObjectionDecision;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Writes the decision app's conclusion back onto the decision on an objection it was raised as.
 *
 * A published decision on an objection waits as `awaiting-decidesk`; adopted, it becomes
 * `published`, rejected or withdrawn, a draft again (T08 path 3, on the decision-document core).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
 */
class ObjectionDecisionOutcomeListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ConcludedObjectionDecision $decisions Moves the decision on the core.
	 */
	public function __construct(
		private readonly ConcludedObjectionDecision $decisions,
	) {
	}//end __construct()

	/**
	 * Handle a decision app's DecisionConcludedEvent.
	 *
	 * @param Event $event The event (duck-typed: the decision app is optional).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/procedures-are-configuration-dossiq/tasks.md#T10
	 */
	#[Override]
	public function handle(Event $event): void {
		$this->decisions->record(
			conclusion: [
				'schema' => $this->read(event: $event, getter: 'getSubjectSchema'),
				'subjectId' => $this->read(event: $event, getter: 'getSubjectId'),
				'decisionId' => $this->read(event: $event, getter: 'getDecisionId'),
				'status' => strtolower($this->read(event: $event, getter: 'getStatus')),
			]
		);
	}//end handle()

	/**
	 * A getter of the event as a trimmed string, or '' when it has none.
	 *
	 * @param Event  $event  The event.
	 * @param string $getter The getter.
	 *
	 * @return string
	 */
	private function read(Event $event, string $getter): string {
		if (method_exists($event, $getter) === false) {
			return '';
		}

		return trim((string)($event->{$getter}() ?? ''));
	}//end read()
}//end class
