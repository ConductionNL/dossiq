<?php

/**
 * Dossiq acknowledgement: the two lines it writes on the case timeline.
 *
 * Moved out of {@see \OCA\Dossiq\Service\AcknowledgementService} with the
 * bodies unchanged: the public line once a transport took the
 * acknowledgement, and the internal line when none did.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/burger-notifications/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Kernel\Contracts\ContactMomentServiceInterface;
use OCA\Dossiq\Service\CaseTypeAcknowledgement;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;
use Throwable;

/**
 * Writes the acknowledgement's sent and not-sent lines on the case timeline.
 *
 * @spec openspec/specs/burger-notifications/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class AcknowledgementTimelineLines {

	/**
	 * Constructor.
	 *
	 * @param CaseTimeline $timeline The one seam that writes a timeline entry.
	 * @param ContactMomentServiceInterface|null $contactMoments Writes the receipt's contact moment, flagged automatic; none, none is written.
	 */
	public function __construct(
		private readonly CaseTimeline $timeline,
		private readonly ?ContactMomentServiceInterface $contactMoments = null,
	) {
	}//end __construct()

	/**
	 * The public line: the acknowledgement went out.
	 *
	 * PUBLIC, because the acknowledgement is the one message on this path
	 * the applicant has already received. Withholding its own line from
	 * the timeline the portal reads would tell a citizen nothing was sent
	 * on the very act the law requires be sent to them. Written only after a
	 * transport took it, with the transport's own moment.
	 *
	 * @param string               $caseId The case UUID.
	 * @param array<string, mixed> $met    The met duty (`channel`, `recipient`, `sentAt`).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-the-acknowledgement-duty-is-met-only-when-the-acknowledgement-went-out-req-wrn-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function sent(string $caseId, array $met): void {
		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::ACKNOWLEDGEMENT,
			message: 'Ontvangstbevestiging verzonden',
			options: ['fields' => self::sentFields(met: $met), 'visibility' => CaseTimeline::PUBLIC_ENTRY],
		);

		$this->recordContactMoment(caseId: $caseId, met: $met);
	}//end sent()

	/**
	 * The fields of the public line: the transport, the recipient, the
	 * template and the transport's own moment.
	 *
	 * @param array<string, mixed> $met The met duty (`channel`, `recipient`, `sentAt`).
	 *
	 * @return array<string, mixed> The line's fields.
	 */
	private static function sentFields(array $met): array {
		return [
			'channel' => (string)$met['channel'],
			'recipient' => (string)$met['recipient'],
			'template' => CaseTypeAcknowledgement::TEMPLATE,
			'sentAt' => $met['sentAt'],
		];
	}//end sentFields()

	/**
	 * Write the receipt's contact moment, flagged as sent by the system.
	 *
	 * The flag keeps it out of the contact log while the conversation still shows it. A failure
	 * here never undoes the receipt, which already went out.
	 *
	 * @param string               $caseId The case UUID.
	 * @param array<string, mixed> $met    The met duty.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contact-log-skips-automatic/spec.md
	 */
	private function recordContactMoment(string $caseId, array $met): void {
		if ($this->contactMoments === null) {
			return;
		}

		try {
			$this->contactMoments->createContactMoment($this->receiptMoment(caseId: $caseId, met: $met));
		} catch (Throwable) {
			// The receipt is sent and on the timeline; a missing contact moment must not fail it.
			return;
		}
	}//end recordContactMoment()

	/**
	 * The receipt's contact moment, flagged as sent by the system.
	 *
	 * @param string               $caseId The case UUID.
	 * @param array<string, mixed> $met    The met duty.
	 *
	 * @return array<string, mixed> The contact moment fields.
	 *
	 * @spec openspec/specs/contact-log-skips-automatic/spec.md
	 */
	private function receiptMoment(string $caseId, array $met): array {
		$channel = 'webformulier';
		if ((string)$met['channel'] === RequesterNoticeSender::CHANNEL_EMAIL) {
			$channel = 'email';
		}

		return [
			'case' => $caseId,
			'notificationChannel' => $channel,
			'direction' => 'outbound',
			'kccEmployeeId' => 'system',
			'nature' => 'informatieverzoek',
			'summary' => 'Ontvangstbevestiging verzonden',
			'automatic' => true,
		];
	}//end receiptMoment()

	/**
	 * The internal line: the acknowledgement went out through no transport.
	 *
	 * INTERNAL, never public: the citizen's timeline must not read that we
	 * confirmed receipt, and telling them we tried and failed is not what the
	 * portal is for. The handler reads why on the case.
	 *
	 * @param string                 $caseId The case UUID.
	 * @param NoticeNotSentException $notice What the sender answered.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-the-acknowledgement-duty-is-met-only-when-the-acknowledgement-went-out-req-wrn-003
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function notSent(string $caseId, NoticeNotSentException $notice): void {
		$this->timeline->record(
			caseId: $caseId,
			kind: TimelineKinds::ACKNOWLEDGEMENT,
			message: 'Ontvangstbevestiging niet verzonden',
			options: ['fields' => self::notSentFields(notice: $notice), 'visibility' => CaseTimeline::INTERNAL],
		);
	}//end notSent()

	/**
	 * The fields of the internal line: the template, why the sender refused
	 * and how many channels it tried.
	 *
	 * @param NoticeNotSentException $notice What the sender answered.
	 *
	 * @return array<string, mixed> The line's fields.
	 */
	private static function notSentFields(NoticeNotSentException $notice): array {
		$delivery = $notice->getDelivery();

		return [
			'template' => CaseTypeAcknowledgement::TEMPLATE,
			'reasonCode' => $notice->getReasonCode(),
			'reason' => $notice->getMessage(),
			'channelsTried' => count((array)($delivery['channelsTried'] ?? [])),
		];
	}//end notSentFields()
}//end class
