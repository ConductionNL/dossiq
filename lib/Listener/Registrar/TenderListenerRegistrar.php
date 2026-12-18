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

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\LateSubmissionAdmissionGuard;
use OCA\Dossiq\Listener\PublishedTenderFactsRecorder;
use OCA\Dossiq\Listener\SubmissionClosingDateMarker;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The listeners a tender's records are saved through: a submission's
 * timeliness, the reason a late one needs, and the values a confirmed notice
 * published.
 *
 * A registrar of its own because `ObjectListenerRegistrar` sat at the
 * coupling ceiling; it is called from the place the submission listeners were
 * registered, so the order of every binding stays as it was.
 *
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */
final class TenderListenerRegistrar {

	/**
	 * Register the tender listeners.
	 *
	 * The marker writes whether a submission came in on time for its case's
	 * closing date (on the create only: what came in on time stays on time),
	 * the guard admits a late one only with a reason, and a contract notice
	 * that becomes confirmed keeps the tender's watched facts (REQ-PPP-004).
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#requirement-req-ppp-004
	 */
	public function register(IRegistrationContext $context): void {
		(new PreSaveBlock())->register(context: $context, event: ObjectCreatingEvent::class, listener: SubmissionClosingDateMarker::class);
		(new PreSaveBlock())->register(context: $context, event: ObjectUpdatingEvent::class, listener: LateSubmissionAdmissionGuard::class);
		(new PreSaveBlock())->register(context: $context, event: ObjectCreatingEvent::class, listener: PublishedTenderFactsRecorder::class);
		(new PreSaveBlock())->register(context: $context, event: ObjectUpdatingEvent::class, listener: PublishedTenderFactsRecorder::class);
	}//end register()
}//end class
