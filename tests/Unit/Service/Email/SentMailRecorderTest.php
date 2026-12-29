<?php

/**
 * SentMailRecorder Unit Tests
 *
 * A sent mail is stored on its case first, then its line goes on the case
 * timeline as a public entry naming the stored document.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Email
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Email;

use OCA\Dossiq\Service\Email\CaseEmailRepository;
use OCA\Dossiq\Service\Email\SentMailRecorder;
use OCA\Dossiq\Service\Timeline\CaseTimeline;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for SentMailRecorder.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Email\SentMailRecorder::class)]
#[UsesClass(\OCA\Dossiq\Service\Email\SentCaseMail::class)]
final class SentMailRecorderTest extends TestCase {

	/**
	 * The calls on the repository and the timeline, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * A recorder whose repository stores the mail under the given id.
	 *
	 * @param mixed $messageId What the repository answers for the stored mail.
	 *
	 * @return SentMailRecorder
	 */
	private function recorder(mixed $messageId): SentMailRecorder {
		$repository = $this->createMock(CaseEmailRepository::class);
		$repository->method('recordSentEmail')->willReturnCallback(
			function (array $mail) use ($messageId) {
				$this->calls[] = ['document', ...array_values($mail)];
				return $messageId;
			}
		);
		$timeline = $this->createMock(CaseTimeline::class);
		$timeline->method('record')->willReturnCallback(
			function (...$args): string {
				$this->calls[] = ['timeline', ...$args];
				return 'entry-1';
			}
		);

		return new SentMailRecorder(repository: $repository, timeline: $timeline);
	}//end recorder()

	/**
	 * The document is stored before the line, and the line names it.
	 *
	 * @return void
	 */
	public function testTheMailIsStoredThenItsLineNamesTheDocument(): void {
		$id = $this->recorder(messageId: 'msg-1')->record(
			caseId: 'case-1',
			sent: [
				'fromAddress' => 'zaken@gemeente.test',
				'to' => 'anna@example.test',
				'subject' => 'Uw aanvraag',
				'body' => 'Tekst',
				'delivery' => 'sent-not-filed',
			],
		);

		$this->assertSame(expected: 'msg-1', actual: $id);
		$this->assertSame(
			expected: [
				['document', 'case-1', 'zaken@gemeente.test', 'anna@example.test', 'Uw aanvraag', 'Tekst'],
				[
					'timeline',
					'case-1',
					'mail-uitgaand',
					'Uw aanvraag',
					[
						'fields' => [
							'recipient' => 'anna@example.test',
							'subject' => 'Uw aanvraag',
							'documentId' => 'msg-1',
							'delivery' => 'sent-not-filed',
							'sender' => 'zaken@gemeente.test',
						],
						'visibility' => 'public',
					],
				],
			],
			actual: $this->calls
		);
	}//end testTheMailIsStoredThenItsLineNamesTheDocument()

	/**
	 * A mail whose sender is not known here is still stored and named on the line, with an empty sender.
	 *
	 * @return void
	 */
	public function testAnUnknownSenderIsRecordedEmpty(): void {
		$id = $this->recorder(messageId: 'msg-2')->record(
			caseId: 'case-2',
			sent: ['fromAddress' => '', 'to' => 'b@example.test', 'subject' => 'S', 'body' => 'B', 'delivery' => 'queued'],
		);

		$this->assertSame(expected: 'msg-2', actual: $id);
		$this->assertSame(expected: 'msg-2', actual: $this->calls[1][4]['fields']['documentId']);
		$this->assertSame(expected: 'queued', actual: $this->calls[1][4]['fields']['delivery']);
		$this->assertSame(expected: '', actual: $this->calls[1][4]['fields']['sender']);
	}//end testAnUnknownSenderIsRecordedEmpty()

	/**
	 * A timeline that answers no entry (its write failed and was logged) does not undo the recorded mail.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-history-surface/spec.md
	 */
	public function testAFailedTimelineWriteStillAnswersTheRecordedMail(): void {
		$repository = $this->createMock(CaseEmailRepository::class);
		$repository->method('recordSentEmail')->willReturn('msg-3');
		$timeline = $this->createMock(CaseTimeline::class);
		$timeline->expects($this->once())->method('record')->willReturn('');

		$id = (new SentMailRecorder(repository: $repository, timeline: $timeline))->record(
			caseId: 'case-3',
			sent: ['fromAddress' => 'z@example.test', 'to' => 'c@example.test', 'subject' => 'S', 'body' => 'B', 'delivery' => 'sent-not-filed'],
		);

		$this->assertSame(expected: 'msg-3', actual: $id);
	}//end testAFailedTimelineWriteStillAnswersTheRecordedMail()
}//end class
