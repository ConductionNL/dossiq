<?php

/**
 * AcknowledgementTimelineLines unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Exception\NoticeNotSentException;
use OCA\Dossiq\Service\CaseTypeAcknowledgement;
use OCA\Dossiq\Service\Notification\AcknowledgementTimelineLines;
use OCA\Dossiq\Service\Notification\RequesterNoticeSender;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The acknowledgement's sent line is public; its not-sent line is internal.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
#[UsesClass(\OCA\Dossiq\Exception\NoticeNotSentException::class)]
#[CoversClass(\OCA\Dossiq\Service\Notification\AcknowledgementTimelineLines::class)]
class AcknowledgementTimelineLinesTest extends TestCase {

	/**
	 * The sent line names channel, recipient, template and the transport's moment, and the portal reads it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheSentLineIsPublic(): void {
		$timeline = $this->createMock(originalClassName: CaseTimeline::class);
		$timeline->expects($this->once())->method('record')->with(
			'c-1',
			TimelineKinds::ACKNOWLEDGEMENT,
			'Ontvangstbevestiging verzonden',
			[
				'channel' => 'portal',
				'recipient' => 'a@example.nl',
				'template' => CaseTypeAcknowledgement::TEMPLATE,
				'sentAt' => '2026-11-29T10:00:00+00:00',
			],
			CaseTimeline::PUBLIC_ENTRY,
		)->willReturn('tl-1');

		(new AcknowledgementTimelineLines(timeline: $timeline))->sent(
			caseId: 'c-1',
			met: ['channel' => 'portal', 'recipient' => 'a@example.nl', 'sentAt' => '2026-11-29T10:00:00+00:00', 'attempts' => 1],
		);
	}//end testTheSentLineIsPublic()

	/**
	 * The not-sent line carries the reason and how many channels were tried, and stays internal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testTheNotSentLineIsInternal(): void {
		$timeline = $this->createMock(originalClassName: CaseTimeline::class);
		$timeline->expects($this->once())->method('record')->with(
			'c-1',
			TimelineKinds::ACKNOWLEDGEMENT,
			'Ontvangstbevestiging niet verzonden',
			[
				'template' => CaseTypeAcknowledgement::TEMPLATE,
				'reasonCode' => 'no-transport',
				'reason' => 'No channel took it.',
				'channelsTried' => 2,
			],
			CaseTimeline::INTERNAL,
		)->willReturn('tl-2');

		(new AcknowledgementTimelineLines(timeline: $timeline))->notSent(
			caseId: 'c-1',
			notice: new NoticeNotSentException(reasonCode: 'no-transport', reason: 'No channel took it.', delivery: ['channelsTried' => ['portal', 'email']]),
		);
	}//end testTheNotSentLineIsInternal()

	/**
	 * The sent receipt writes a contact moment flagged automatic, so the contact log leaves it out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contact-log-skips-automatic/spec.md
	 */
	public function testTheReceiptContactMomentIsFlaggedAutomatic(): void {
		$timeline = $this->createMock(originalClassName: CaseTimeline::class);
		$moments = $this->createMock(originalClassName: \OCA\Dossiq\Kernel\Contracts\ContactMomentServiceInterface::class);
		$moments->expects($this->once())->method('createContactMoment')->with(
			$this->callback(
				static fn (array $data): bool => $data['automatic'] === true
					&& $data['case'] === 'c-1'
					&& $data['direction'] === 'outbound'
					&& $data['notificationChannel'] === 'email'
			)
		)->willReturn([]);

		(new AcknowledgementTimelineLines(timeline: $timeline, contactMoments: $moments))->sent(
			caseId: 'c-1',
			met: ['channel' => RequesterNoticeSender::CHANNEL_EMAIL, 'recipient' => 'a@example.nl', 'sentAt' => '2026-11-29T10:00:00+00:00'],
		);
	}//end testTheReceiptContactMomentIsFlaggedAutomatic()

	/**
	 * A contact moment that cannot be saved does not undo the receipt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contact-log-skips-automatic/spec.md
	 */
	public function testAFailedContactMomentDoesNotFailTheReceipt(): void {
		$moments = $this->createMock(originalClassName: \OCA\Dossiq\Kernel\Contracts\ContactMomentServiceInterface::class);
		$moments->method('createContactMoment')->willThrowException(new \RuntimeException('down'));

		(new AcknowledgementTimelineLines(timeline: $this->createMock(originalClassName: CaseTimeline::class), contactMoments: $moments))->sent(
			caseId: 'c-1',
			met: ['channel' => 'portal', 'recipient' => 'a@example.nl', 'sentAt' => 'x'],
		);

		$this->addToAssertionCount(1);
	}//end testAFailedContactMomentDoesNotFailTheReceipt()
}//end class
