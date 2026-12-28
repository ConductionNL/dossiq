<?php

/**
 * MessageMomentJob: the case type's templates on the reached moment go out, once.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\MessageMomentJob;
use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SendTemplateMessageHandlerInterface;
use OCA\Dossiq\Service\Notification\InstanceNoticeFallback;
use OCA\Dossiq\Service\Notification\MomentTemplates;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\ActionResult;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Which templates the job sends, and with which claim.
 */
#[CoversClass(\OCA\Dossiq\BackgroundJob\MessageMomentJob::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActionResult::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\MomentTemplates::class)]
class MessageMomentJobTest extends TestCase {

	/**
	 * The handler calls, as `[template, onceKey]`.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $sent = [];

	/**
	 * A job over one case of case type ct-1 and the given templates.
	 *
	 * @param array<int, array<string, mixed>> $templates The case type's active templates.
	 * @param bool                             $succeeds  Whether the handler succeeds.
	 * @param InstanceNoticeFallback|null      $fallback  The instance text sender.
	 *
	 * @return MessageMomentJob
	 */
	private function job(array $templates, bool $succeeds = true, ?InstanceNoticeFallback $fallback = null): MessageMomentJob {
		$cases = $this->createMock(originalClassName: CaseStatusStore::class);
		$cases->method('loadCase')->willReturn(value: ['id' => 'case-1', 'caseType' => ['id' => 'ct-1'], 'status' => 'st-2']);
		$service = $this->createMock(originalClassName: EmailTemplateServiceInterface::class);
		$service->method('listTemplates')->with('ct-1')->willReturn(value: $templates);
		$sender = $this->createMock(originalClassName: SendTemplateMessageHandlerInterface::class);
		$sender->method('handle')->willReturnCallback(
			callback: function (array $actionConfig) use ($succeeds): ActionResult {
				$this->sent[] = [$actionConfig['emailTemplate'], $actionConfig['onceKey']];
				$error = 'no_recipient';
				if ($succeeds === true) {
					$error = null;
				}

				return new ActionResult(succeeded: $succeeds, error: $error);
			}
		);

		return new MessageMomentJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			cases: $cases,
			templates: new MomentTemplates(templates: $service, fallback: ($fallback ?? $this->createMock(originalClassName: InstanceNoticeFallback::class))),
			sender: $sender,
			settings: $this->createMock(originalClassName: SettingsService::class),
			userSession: $this->createMock(originalClassName: IUserSession::class),
			logger: new NullLogger(),
		);
	}//end job()

	/**
	 * Only the templates on this moment that go by e-mail are sent, each claimed once per occurrence.
	 *
	 * @return void
	 */
	public function testSendsTheTemplatesOnTheMomentByEmail(): void {
		$job = $this->job(
			templates: [
				['id' => 't-status', 'moment' => 'status-changed', 'channel' => 'email'],
				['id' => 't-box', 'moment' => 'status-changed', 'channel' => 'mailbox-then-email'],
				['id' => 't-none', 'moment' => 'status-changed'],
				['id' => 't-portal', 'moment' => 'status-changed', 'channel' => 'portal'],
				['id' => 't-decision', 'moment' => 'decision-made', 'channel' => 'email'],
				['id' => 't-hand', 'channel' => 'email'],
			]
		);

		$this->assertSame(
			expected: ['t-status', 't-box', 't-none'],
			actual: $job->send(argument: ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-2'])
		);
		$this->assertSame(
			expected: [
				['t-status', 'message-moment:status-changed:t-status:st-2'],
				['t-box', 'message-moment:status-changed:t-box:st-2'],
				['t-none', 'message-moment:status-changed:t-none:st-2'],
			],
			actual: $this->sent
		);
	}//end testSendsTheTemplatesOnTheMomentByEmail()

	/**
	 * A send the handler refuses is not counted as sent.
	 *
	 * @return void
	 */
	public function testARefusedSendIsNotCounted(): void {
		$job = $this->job(templates: [['id' => 't-closed', 'moment' => 'case-closed', 'channel' => 'email']], succeeds: false);

		$this->assertSame(expected: [], actual: $job->send(argument: ['caseId' => 'case-1', 'moment' => 'case-closed', 'occurrence' => '']));
		$this->assertCount(expectedCount: 1, haystack: $this->sent);
	}//end testARefusedSendIsNotCounted()

	/**
	 * Without a case or a moment nothing is sent.
	 *
	 * @return void
	 */
	public function testNothingWithoutACaseOrAMoment(): void {
		$job = $this->job(templates: [['id' => 't-status', 'moment' => 'status-changed', 'channel' => 'email']]);

		$this->assertSame(expected: [], actual: $job->send(argument: ['caseId' => '', 'moment' => 'status-changed']));
		$this->assertSame(expected: [], actual: $job->send(argument: ['caseId' => 'case-1']));
		$this->assertSame(expected: [], actual: $job->send(argument: 'case-1'));
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testNothingWithoutACaseOrAMoment()

	/**
	 * Without a template on the moment, on any channel, the instance text is asked for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	public function testNoTemplateOnTheMomentAsksForTheInstanceText(): void {
		$fallback = $this->createMock(originalClassName: InstanceNoticeFallback::class);
		$fallback->expects($this->once())->method('send')
			->with($this->callback(callback: static fn (array $case): bool => $case['id'] === 'case-1'), 'status-changed', 'st-2')
			->willReturn(value: true);
		$job = $this->job(templates: [['id' => 't-decision', 'moment' => 'decision-made', 'channel' => 'email']], fallback: $fallback);

		$this->assertSame(
			expected: ['instance:status-changed'],
			actual: $job->send(argument: ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-2'])
		);
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testNoTemplateOnTheMomentAsksForTheInstanceText()

	/**
	 * A template of the case type on the moment wins, even on a channel this path does not send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	public function testATemplateOnTheMomentWinsOverTheInstanceText(): void {
		$fallback = $this->createMock(originalClassName: InstanceNoticeFallback::class);
		$fallback->expects($this->never())->method('send');

		$this->assertSame(
			expected: [],
			actual: $this->job(templates: [['id' => 't-portal', 'moment' => 'status-changed', 'channel' => 'portal']], fallback: $fallback)
				->send(argument: ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-2'])
		);
		$this->assertSame(
			expected: ['t-status'],
			actual: $this->job(templates: [['id' => 't-status', 'moment' => 'status-changed', 'channel' => 'email']], fallback: $fallback)
				->send(argument: ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-2'])
		);
	}//end testATemplateOnTheMomentWinsOverTheInstanceText()

	/**
	 * An instance text that was not sent, or a failing one, counts as nothing sent.
	 *
	 * @return void
	 */
	public function testAnInstanceTextNotSentCountsAsNothing(): void {
		$declined = $this->createMock(originalClassName: InstanceNoticeFallback::class);
		$declined->method('send')->willReturn(value: false);
		$failing = $this->createMock(originalClassName: InstanceNoticeFallback::class);
		$failing->method('send')->willThrowException(exception: new \RuntimeException('down'));
		$argument = ['caseId' => 'case-1', 'moment' => 'decision-made', 'occurrence' => 'd-1'];

		$this->assertSame(expected: [], actual: $this->job(templates: [], fallback: $declined)->send(argument: $argument));
		$this->assertSame(expected: [], actual: $this->job(templates: [], fallback: $failing)->send(argument: $argument));
	}//end testAnInstanceTextNotSentCountsAsNothing()
}//end class
