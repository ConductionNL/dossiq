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
 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\BackgroundJob\MandatoryAdviceJob;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Service\Intake\ReceiptMoment;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;

/**
 * Queues the mandatory advice requests of a freshly received case.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
 */
class MandatoryAdviceOnReceiptListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param IJobList                          $jobList      The background job queue.
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Resolves the schema slug from a payload.
	 * @param ReceiptMoment                     $receipt      Whether an event is a case's receipt.
	 *
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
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
	 * @spec openspec/changes/case-type-advice-types/specs/consultation-management/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$payload = $this->receipt->receivedObject(event: $event, for: self::class);
		if ($payload === null || $this->slugResolver->resolveFromPayload(payload: $payload) !== 'case') {
			return;
		}

		$caseId     = (string) ($payload['id'] ?? ($payload['uuid'] ?? ''));
		$caseTypeId = (string) ($payload['caseType'] ?? '');
		if ($caseId === '' || $caseTypeId === '') {
			return;
		}

		$this->jobList->add(MandatoryAdviceJob::class, ['caseId' => $caseId, 'caseTypeId' => $caseTypeId]);
	}//end handle()
}//end class
