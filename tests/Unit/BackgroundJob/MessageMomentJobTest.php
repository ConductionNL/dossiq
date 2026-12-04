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
 * @spec openspec/changes/message-template-sent-on-its-moment/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\BackgroundJob;

use OCA\Dossiq\BackgroundJob\MessageMomentJob;
use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SendTemplateMessageHandlerInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Transitions\ActionResult;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Which templates the job sends, and with which claim.
 *
 * @covers \OCA\Dossiq\BackgroundJob\MessageMomentJob
 * @uses \OCA\Dossiq\Service\Support\ReferenceId
 * @uses \OCA\Dossiq\Service\Transitions\ActionResult
 */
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
	 *
	 * @return MessageMomentJob
	 */
	private function job(array $templates, bool $succeeds = true): MessageMomentJob {
		$cases = $this->createMock(CaseStatusStore::class);
		$cases->method('loadCase')->willReturn(['id' => 'case-1', 'caseType' => ['id' => 'ct-1'], 'status' => 'st-2']);
		$service = $this->createMock(EmailTemplateServiceInterface::class);
		$service->method('listTemplates')->with('ct-1')->willReturn($templates);
		$sender = $this->createMock(SendTemplateMessageHandlerInterface::class);
		$sender->method('handle')->willReturnCallback(
			function (array $actionConfig) use ($succeeds): ActionResult {
				$this->sent[] = [$actionConfig['emailTemplate'], $actionConfig['onceKey']];
				return new ActionResult(succeeded: $succeeds, error: $succeeds === true ? null : 'no_recipient');
			}
		);

		return new MessageMomentJob(
			time: $this->createMock(ITimeFactory::class),
			cases: $cases,
			templates: $service,
			sender: $sender,
			settings: $this->createMock(SettingsService::class),
			userSession: $this->createMock(IUserSession::class),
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

		$this->assertSame(['t-status', 't-box', 't-none'], $job->send(argument: ['caseId' => 'case-1', 'moment' => 'status-changed', 'occurrence' => 'st-2']));
		$this->assertSame(
			[
				['t-status', 'message-moment:status-changed:t-status:st-2'],
				['t-box', 'message-moment:status-changed:t-box:st-2'],
				['t-none', 'message-moment:status-changed:t-none:st-2'],
			],
			$this->sent
		);
	}//end testSendsTheTemplatesOnTheMomentByEmail()

	/**
	 * A send the handler refuses is not counted as sent.
	 *
	 * @return void
	 */
	public function testARefusedSendIsNotCounted(): void {
		$job = $this->job(templates: [['id' => 't-closed', 'moment' => 'case-closed', 'channel' => 'email']], succeeds: false);

		$this->assertSame([], $job->send(argument: ['caseId' => 'case-1', 'moment' => 'case-closed', 'occurrence' => '']));
		$this->assertCount(1, $this->sent);
	}//end testARefusedSendIsNotCounted()

	/**
	 * Without a case or a moment nothing is sent.
	 *
	 * @return void
	 */
	public function testNothingWithoutACaseOrAMoment(): void {
		$job = $this->job(templates: [['id' => 't-status', 'moment' => 'status-changed', 'channel' => 'email']]);

		$this->assertSame([], $job->send(argument: ['caseId' => '', 'moment' => 'status-changed']));
		$this->assertSame([], $job->send(argument: ['caseId' => 'case-1']));
		$this->assertSame([], $job->send(argument: 'case-1'));
		$this->assertSame([], $this->sent);
	}//end testNothingWithoutACaseOrAMoment()
}//end class
