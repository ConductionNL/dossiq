<?php

/**
 * PaperPostChannel duplicate-check failure and title fallback tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\Notification\PaperLetter;
use OCA\Dossiq\Service\Notification\PaperPostChannel;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * An engine that cannot say whether a task exists still gets one; a letter without subject takes its template.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Notification\PaperPostChannel::class)]
class PaperPostChannelCoverageTest extends TestCase {

	/**
	 * A notice whose duplicate check throws is handed over, titled by its template.
	 *
	 * @return void
	 */
	public function testAnUnanswerableDuplicateCheckStillHandsOver(): void {
		$tasks = $this->createMock(originalClassName: EngineTaskGateway::class);
		$tasks->expects($this->once())
			->method('keyTaken')
			->with('dossiq:paper-post:case-1:ack-1')
			->willThrowException(new RuntimeException('engine down'));
		$tasks->expects($this->once())
			->method('mirrorImport')
			->with(
				$this->callback(
					callback: static fn (array $task): bool => $task['title'] === 'Print and post: ontvangstbevestiging'
						&& $task['onceKey'] === 'dossiq:paper-post:case-1:ack-1'
				),
				'case-1'
			)
			->willReturn('task-7');

		$letters = $this->createMock(originalClassName: PaperLetter::class);
		$letters->expects($this->once())
			->method('make')
			->with($this->anything(), $this->anything(), 'ontvangstbevestiging')
			->willReturn(['id' => 'doc-1', 'fileId' => 42]);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$channel = new PaperPostChannel(
			tasks: $tasks,
			letters: $letters,
			assignees: $this->createMock(originalClassName: AssigneeResolver::class),
			l10n: $l10n
		);

		$answer = $channel->deliver(
			case: ['id' => 'case-1', 'communicationChannel' => PaperPostChannel::CASE_CHANNEL],
			notice: ['template' => 'ontvangstbevestiging', 'subject' => '  ', 'dedupeKey' => 'ack-1']
		);

		$this->assertTrue(condition: $answer['sent']);
		$this->assertSame(expected: PaperPostChannel::MESSAGE_PREFIX . 'task-7', actual: $answer['messageId']);
		$this->assertArrayNotHasKey(key: 'duplicate', array: $answer);
	}//end testAnUnanswerableDuplicateCheckStillHandsOver()
}//end class
