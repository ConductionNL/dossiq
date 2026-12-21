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
 * @spec openspec/changes/archive/2026-11-29-portal-contact-channel-follows-the-resident/specs/portal-contribution/spec.md#requirement-a-notice-to-a-requester-who-asked-for-post-becomes-a-print-and-post-task-req-portal-025
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\GeneratedDocumentFilerInterface;
use OCA\Dossiq\Service\AssigneeResolver;
use OCA\Dossiq\Service\Notification\PaperLetter;
use OCA\Dossiq\Service\Notification\PaperPostChannel;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Task\EngineTaskGateway;
use OCA\Filinq\Event\DocumentGenerationRequestedEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use OCA\Dossiq\Tests\Support\FunctionShadow;

/**
 * @covers \OCA\Dossiq\Service\Notification\PaperPostChannel
 * @covers \OCA\Dossiq\Service\Notification\PaperLetter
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
	 * The letters filed, as the filer was called.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $filed = [];

	/**
	 * The engine double.
	 *
	 * @var EngineTaskGateway&MockObject
	 */
	private EngineTaskGateway&MockObject $tasks;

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
	 * Build the engine double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->requests = [];
		$this->tasksWritten = [];
		$this->filed = [];
		$this->tasks = $this->createMock(originalClassName: EngineTaskGateway::class);
		$this->tasks->method('mirrorImport')->willReturnCallback(function (array $task, string $caseId): string {
			$this->tasksWritten[] = [$task, $caseId];
			return 'task-1';
		});
	}//end setUp()

	/**
	 * The channel over the doubles, with Filinq answering as given.
	 *
	 * @param array<string, mixed>|null $filinqResult What Filinq answers, or null for no answer.
	 *
	 * @return PaperPostChannel
	 */
	private function channel(?array $filinqResult = ['fileId' => 42, 'mime' => 'application/pdf']): PaperPostChannel {
		$events = $this->createMock(originalClassName: IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (object $event) use ($filinqResult): void {
			if ($event instanceof DocumentGenerationRequestedEvent) {
				$this->requests[] = $event->getRequest();
				if ($filinqResult !== null) {
					$event->setResult(result: $filinqResult);
				}
			}
		});
		$filer = $this->createMock(originalClassName: GeneratedDocumentFilerInterface::class);
		$filer->method('file')->willReturnCallback(function (string $caseId, int $fileId, string $title, string $mime, array $metadata): array {
			$this->filed[] = ['caseId' => $caseId, 'fileId' => $fileId, 'title' => $title, 'mime' => $mime, 'metadata' => $metadata];
			return ['id' => 'doc-1'];
		});
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? '')
		);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf(format: $text, values: $params));

		return new PaperPostChannel(
			tasks: $this->tasks,
			letters: new PaperLetter(events: $events, filer: $filer, settings: $settings),
			assignees: new AssigneeResolver(logger: new NullLogger()),
			l10n: $l10n,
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

		self::assertNull(actual: $answer);
		self::assertSame(expected: [], actual: $this->requests);
		self::assertSame(expected: [], actual: $this->tasksWritten);
	}//end testACaseWithoutPostIsNotOffered()

	/**
	 * The notice becomes a letter on the case and a task for its handler.
	 *
	 * @return void
	 */
	public function testThePostNoticeBecomesALetterAndAPrintTask(): void {
		$answer = $this->channel()->deliver(case: $this->postCase(), notice: $this->notice);

		self::assertTrue(condition: $answer['sent']);
		self::assertSame(expected: 'print-task:task-1', actual: $answer['messageId']);
		self::assertCount(expectedCount: 1, haystack: $this->requests);
		self::assertSame(expected: 'pdf', actual: $this->requests[0]['format']);
		self::assertSame(expected: 'Wij hebben uw aanvraag ontvangen.', actual: $this->requests[0]['template']);
		self::assertSame(expected: 'case-1', actual: $this->requests[0]['object']['id']);

		$filed = $this->filed[0];
		self::assertSame(expected: ['case-1', 42, 'Ontvangstbevestiging van uw aanvraag'], actual: [$filed['caseId'], $filed['fileId'], $filed['title']]);
		self::assertTrue(condition: $this->filed[0]['metadata'][GeneratedDocumentFilerInterface::FILED_BY_CALLER]);
		self::assertSame(expected: 'outgoing', actual: $this->filed[0]['metadata']['direction']);

		[$task, $caseId] = $this->tasksWritten[0];
		self::assertSame(expected: 'case-1', actual: $caseId);
		self::assertSame(expected: 'Print and post: Ontvangstbevestiging van uw aanvraag', actual: $task['title']);
		self::assertSame(expected: ['available', 'jan', 'behandelaars'], actual: [$task['status'], $task['assignee'], $task['assigneeGroup']]);
		self::assertSame(expected: 'doc-1', actual: $task['metadata']['dossiq']['paperPost']['letter']);
		self::assertSame(
			expected: ['ontvangstbevestiging', 'acknowledgement', 42],
			actual: [
				$task['metadata']['dossiq']['paperPost']['template'],
				$task['metadata']['dossiq']['paperPost']['moment'],
				$task['metadata']['dossiq']['paperPost']['fileId'],
			]
		);
		self::assertArrayNotHasKey(key: 'onceKey', array: $task);
	}//end testThePostNoticeBecomesALetterAndAPrintTask()

	/**
	 * Without a letter, no task is written and the channel refuses.
	 *
	 * @return void
	 */
	public function testNoLetterIsARefusalAndNoTask(): void {
		$answer = $this->channel(filinqResult: null)->deliver(case: $this->postCase(), notice: $this->notice);

		self::assertFalse(condition: $answer['sent']);
		self::assertSame(expected: 'paper-post-no-letter', actual: $answer['reasonCode']);
		self::assertSame(expected: [], actual: $this->tasksWritten);
		self::assertSame(expected: [], actual: $this->filed);
	}//end testNoLetterIsARefusalAndNoTask()

	/**
	 * A task the engine does not write is a refusal, not a send.
	 *
	 * @return void
	 */
	public function testAnUnwrittenTaskIsARefusal(): void {
		$this->tasks = $this->createMock(originalClassName: EngineTaskGateway::class);
		$this->tasks->method('mirrorImport')->willReturn(value: '');
		$this->tasks->method('lastError')->willReturn(value: 'engine down');

		$answer = $this->channel()->deliver(case: $this->postCase(), notice: $this->notice);

		self::assertFalse(condition: $answer['sent']);
		self::assertSame(expected: 'paper-post-no-task', actual: $answer['reasonCode']);
		self::assertStringContainsString(needle: 'engine down', haystack: $answer['reason']);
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

		self::assertSame(expected: 'print-task:task-1', actual: $first['messageId']);
		self::assertSame(expected: 'dossiq:paper-post:case-1:ack-1', actual: $this->tasksWritten[0][0]['onceKey']);
		self::assertTrue(condition: $second['sent']);
		self::assertTrue(condition: $second['duplicate']);
		self::assertCount(expectedCount: 1, haystack: $this->tasksWritten);
		self::assertCount(expectedCount: 1, haystack: $this->requests);
	}//end testADedupedNoticeWritesOneTask()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without filinq's request event no letter is asked for and the maker refuses.
	 *
	 * @return void
	 */
	public function testWithoutFilinqNoLetterIsMade(): void {
		FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === PaperLetter::REQUEST_EVENT ? false : \class_exists($class, $autoload)));
		$events = $this->createMock(originalClassName: IEventDispatcher::class);
		$events->expects($this->never())->method('dispatchTyped');
		$letters = new PaperLetter(events: $events, filer: $this->createMock(originalClassName: GeneratedDocumentFilerInterface::class), settings: $this->createMock(originalClassName: SettingsService::class));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Filinq is not installed, so no letter for post can be made.');

		$letters->make(case: $this->postCase(), notice: ['body' => 'Beste'], title: 'Brief');
	}//end testWithoutFilinqNoLetterIsMade()
}//end class
