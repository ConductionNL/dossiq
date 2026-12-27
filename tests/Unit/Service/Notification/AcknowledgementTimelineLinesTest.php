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
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use OCA\Dossiq\Service\Timeline\TimelineKinds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The acknowledgement's sent line is public; its not-sent line is internal.
 *
 * @uses   \OCA\Dossiq\Exception\NoticeNotSentException
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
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
}//end class
