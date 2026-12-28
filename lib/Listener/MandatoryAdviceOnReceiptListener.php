<?php

/**
 * Dossiq mandatory-advice-on-receipt listener.
 *
 * Queues the placing of a case type's mandatory advice requests when a case of
 * the type is received: created as anything but a draft, or a draft sent.
 * It queues and places nothing itself: placing a request raises its decision
 * in decidesk, which fails closed, and receiving a case must not fail with it.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\MandatoryAdviceJob;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\Support\ReadsQuietEvent;
use OCA\Dossiq\Service\Intake\ReceiptMoment;
use Override;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Queues the mandatory advice requests of a freshly received case.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/consultation-management/spec.md
 */
class MandatoryAdviceOnReceiptListener implements IEventListener {

	use ReadsQuietEvent;

	/**
	 * Constructor.
	 *
	 * @param ObjectSchemaSlugResolverInterface $schemas Says which schema a payload is of.
	 * @param IJobList                          $queue   The background job queue.
	 * @param ReceiptMoment                     $receipt Whether an event is a case's receipt.
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	public function __construct(
		private readonly ObjectSchemaSlugResolverInterface $schemas,
		private readonly IJobList $queue,
		private readonly ReceiptMoment $receipt = new ReceiptMoment(),
	) {
	}//end __construct()

	/**
	 * Queue the placing for a received case that names its case type.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consultation-management/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		// A re-import asks no adviser for advice on a case that was received long ago.
		if ($this->isQuiet(event: $event) === true) {
			return;
		}

		$argument = $this->jobArgument(event: $event);
		if ($argument !== null) {
			$this->queue->add(MandatoryAdviceJob::class, $argument);
		}
	}//end handle()

	/**
	 * The job's argument for a case received now, or null for anything else.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return array{caseId: string, caseTypeId: string}|null The case and its type.
	 */
	private function jobArgument(Event $event): ?array {
		$case = $this->receipt->receivedObject(event: $event, for: self::class);
		if ($case === null || $this->schemas->resolveFromPayload(payload: $case) !== 'case') {
			return null;
		}

		$argument = [
			'caseId'     => (string) ($case['id'] ?? ($case['uuid'] ?? '')),
			'caseTypeId' => (string) ($case['caseType'] ?? ''),
		];
		if (in_array('', $argument, true) === true) {
			return null;
		}

		return $argument;
	}//end jobArgument()
}//end class
