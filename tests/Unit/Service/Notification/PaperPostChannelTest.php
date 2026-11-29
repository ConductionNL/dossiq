<?php

/**
 * A notice to a requester who asked for post: a letter on the case and a print-and-post task.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\Notification
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-018
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\GeneratedDocumentFilerInterface;
use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\Notification\PaperPostChannel;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * @covers \OCA\Dossiq\Service\Notification\PaperPostChannel
 * @uses \OCA\Dossiq\Service\AssigneeResolver
 */
final class PaperPostChannelTest extends TestCase {

	/**
	 * The generation requests Filinq was asked.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $requests = [];

	/**
	 * The tasks written, as [task, caseId].
	 *
	 * @var array<int, array{0: array<string, mixed>, 1: string}>
	 */
	private array $tasksWritten = [];

	/**
	 * The engine double.
	 *
	 * @var EngineTaskGateway&MockObject
	 */
	private EngineTaskGateway&MockObject $tasks;

	/**
	 * The filer double.
	 *
	 * @var GeneratedDocumentFilerInterface&MockObject
	 */
	private GeneratedDocumentFilerInterface&MockObject $filer;

	/**
	 * The notice every test sends.
	 *
	 * @var array<string, string>
	 */
	private array $notice = [
		'template' => 'ontvangstbevestiging',
		'subject' => 'Ontvangstbevestiging van uw aanvraag',
		'body' => 'Wij hebben uw aanvraag ontvangen.',
		'moment' => 'acknowledgement',
		'dedupeKey' => '',
	];

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->requests = [];
		$this->tasksWritten = [];
		$this->tasks = $this->createMock(EngineTaskGateway::class);
		$this->tasks->method('mirrorImport')->willReturnCallback(function (array $task, string $caseId, ?string $actor): string {
			$this->tasksWritten[] = [$task, $caseId];
			return 'task-1';
		});
		$this->filer = $this->createMock(GeneratedDocumentFilerInterface::class);
		$this->filer->method('file')->willReturn(['id' => 'doc-1']);
	}//end setUp()

	/**
	 * The channel over the doubles, with Filinq answering as given.
	 *
	 * @param array<string, mixed>|null $filinqResult What Filinq answers, or null for no answer.
	 *
	 * @return PaperPostChannel
	 */
	private function channel(?array $filinqResult = ['fileId' => 42, 'mime' => 'application/pdf']): PaperPostChannel {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (object $event) use ($filinqResult): void {
			if ($event instanceof DocumentGenerationRequestedEvent) {
				$this->requests[] = $event->getRequest();
				if ($filinqResult !== null) {
					$event->setResult($filinqResult);
				}
			}
		});
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '');
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new PaperPostChannel(
			tasks: $this->tasks,
			events: $events,
			filer: $this->filer,
			settings: $settings,
			assignees: new AssigneeResolver(logger: new NullLogger()),
			l10n: $l10n,
			logger: new NullLogger(),
		);
	}//end channel()

	/**
	 * A case whose requester asked for post.
	 *
	 * @return array<string, mixed>
	 */
	private function postCase(): array {
		return ['id' => 'case-1', 'communicationChannel' => 'post', 'assignee' => 'jan', 'assignedGroup' => 'behandelaars'];
	}//end postCase()

	/**
	 * A requester who did not ask for post is not offered paper.
	 *
	 * @return void
	 */
	public function testACaseWithoutPostIsNotOffered(): void {
		$answer = $this->channel()->deliver(case: ['id' => 'case-1', 'communicationChannel' => 'email'], notice: $this->notice);

		self::assertNull($answer);
		self::assertSame([], $this->requests);
		self::assertSame([], $this->tasksWritten);
	}//end testACaseWithoutPostIsNotOffered()

	/**
	 * The notice becomes a letter on the case and a task for its handler.
	 *
	 * @return void
	 */
	public function testThePostNoticeBecomesALetterAndAPrintTask(): void {
		$this->filer->expects(self::once())->method('file')->with(
			'case-1',
			42,
			'Ontvangstbevestiging van uw aanvraag',
			'application/pdf',
			self::callback(static fn (array $metadata): bool => ($metadata[GeneratedDocumentFilerInterface::FILED_BY_CALLER] ?? false) === true
				&& ($metadata['direction'] ?? '') === 'outgoing')
		);

		$answer = $this->channel()->deliver(case: $this->postCase(), notice: $this->notice);

		self::assertTrue($answer['sent']);
		self::assertSame('print-task:task-1', $answer['messageId']);
		self::assertCount(1, $this->requests);
		self::assertSame('pdf', $this->requests[0]['format']);
		self::assertSame('Wij hebben uw aanvraag ontvangen.', $this->requests[0]['template']);
		self::assertSame('case-1', $this->requests[0]['object']['id']);

		[$task, $caseId] = $this->tasksWritten[0];
		self::assertSame('case-1', $caseId);
		self::assertSame('Print and post: Ontvangstbevestiging van uw aanvraag', $task['title']);
		self::assertSame('available', $task['status']);
		self::assertSame('jan', $task['assignee']);
		self::assertSame('behandelaars', $task['assigneeGroup']);
		self::assertSame('doc-1', $task['metadata']['dossiq']['paperPost']['letter']);
		self::assertArrayNotHasKey('onceKey', $task);
	}//end testThePostNoticeBecomesALetterAndAPrintTask()

	/**
	 * Without a letter, no task is written and the channel refuses.
	 *
	 * @return void
	 */
	public function testNoLetterIsARefusalAndNoTask(): void {
		$answer = $this->channel(filinqResult: null)->deliver(case: $this->postCase(), notice: $this->notice);

		self::assertFalse($answer['sent']);
		self::assertSame('paper-post-no-letter', $answer['reasonCode']);
		self::assertSame([], $this->tasksWritten);
	}//end testNoLetterIsARefusalAndNoTask()

	/**
	 * A task the engine does not write is a refusal, not a send.
	 *
	 * @return void
	 */
	public function testAnUnwrittenTaskIsARefusal(): void {
		$this->tasks = $this->createMock(EngineTaskGateway::class);
		$this->tasks->method('mirrorImport')->willReturn('');
		$this->tasks->method('lastError')->willReturn('engine down');

		$answer = $this->channel()->deliver(case: $this->postCase(), notice: $this->notice);

		self::assertFalse($answer['sent']);
		self::assertSame('paper-post-no-task', $answer['reasonCode']);
		self::assertStringContainsString('engine down', $answer['reason']);
	}//end testAnUnwrittenTaskIsARefusal()

	/**
	 * The same notice twice writes one task.
	 *
	 * @return void
	 */
	public function testADedupedNoticeWritesOneTask(): void {
		$taken = false;
		$this->tasks->method('keyTaken')->willReturnCallback(static function () use (&$taken): bool {
			return $taken;
		});
		$channel = $this->channel();
		$notice = ['dedupeKey' => 'ack-1'] + $this->notice;

		$first = $channel->deliver(case: $this->postCase(), notice: $notice);
		$taken = true;
		$second = $channel->deliver(case: $this->postCase(), notice: $notice);

		self::assertSame('print-task:task-1', $first['messageId']);
		self::assertSame('dossiq:paper-post:case-1:ack-1', $this->tasksWritten[0][0]['onceKey']);
		self::assertTrue($second['sent']);
		self::assertTrue($second['duplicate']);
		self::assertCount(1, $this->tasksWritten);
		self::assertCount(1, $this->requests);
	}//end testADedupedNoticeWritesOneTask()
}//end class
