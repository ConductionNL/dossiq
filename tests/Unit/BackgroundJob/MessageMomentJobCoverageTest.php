<?php

/**
 * MessageMomentJob: the run in the system scope, and a failing send.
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
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The run clears the session for the system scope and restores it; a send that throws is logged.
 */
#[UsesClass(\OCA\Dossiq\Service\Support\ReferenceId::class)]
#[UsesClass(\OCA\Dossiq\Service\Transitions\ActionResult::class)]
#[UsesClass(\OCA\Dossiq\Service\Notification\MomentTemplates::class)]
#[CoversClass(\OCA\Dossiq\BackgroundJob\MessageMomentJob::class)]
class MessageMomentJobCoverageTest extends TestCase {

	/**
	 * The templates the handler was asked to send.
	 *
	 * @var array<int, string>
	 */
	private array $sent = [];

	/**
	 * Build the job.
	 *
	 * @param SettingsService                     $settings    The settings service.
	 * @param IUserSession                        $userSession The session.
	 * @param SendTemplateMessageHandlerInterface|null $sender The sender.
	 * @param LoggerInterface|null                $logger      The logger.
	 *
	 * @return MessageMomentJob
	 */
	private function job(SettingsService $settings, IUserSession $userSession, ?SendTemplateMessageHandlerInterface $sender = null, ?LoggerInterface $logger = null): MessageMomentJob {
		$cases = $this->createMock(originalClassName: CaseStatusStore::class);
		$cases->method('loadCase')->willReturn(value: ['id' => 'case-1', 'caseType' => ['id' => 'ct-1']]);
		$service = $this->createMock(originalClassName: EmailTemplateServiceInterface::class);
		$service->method('listTemplates')->willReturn(value: [['id' => 't-1', 'moment' => 'm', 'channel' => 'email']]);
		if ($sender === null) {
			$sender = $this->createMock(originalClassName: SendTemplateMessageHandlerInterface::class);
			$sender->method('handle')->willReturnCallback(
				callback: function (array $actionConfig): ActionResult {
					$this->sent[] = $actionConfig['emailTemplate'];
					return new ActionResult(succeeded: true);
				}
			);
		}

		return new MessageMomentJob(
			time: $this->createMock(originalClassName: ITimeFactory::class),
			cases: $cases,
			templates: new MomentTemplates(templates: $service, fallback: $this->createMock(originalClassName: InstanceNoticeFallback::class)),
			sender: $sender,
			settings: $settings,
			userSession: $userSession,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)),
		);
	}//end job()

	/**
	 * Invoke the protected run().
	 *
	 * @param MessageMomentJob $job      The job.
	 * @param mixed            $argument The argument.
	 *
	 * @return void
	 */
	private function runJob(MessageMomentJob $job, mixed $argument): void {
		(new ReflectionMethod($job, 'run'))->invoke($job, $argument);
	}//end runJob()

	/**
	 * A session that records the volatile users set, and returns the given previous user.
	 *
	 * @param IUser             $previous The user before the run.
	 * @param array<int, mixed> $set      The users set, by reference.
	 *
	 * @return IUserSession
	 */
	private function session(IUser $previous, array &$set): IUserSession {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(value: $previous);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			callback: static function ($user) use (&$set): void {
				$set[] = $user;
			}
		);
		return $session;
	}//end session()

	/**
	 * Without OpenRegister's object service the job sends directly, with the session cleared and restored.
	 *
	 * @return void
	 */
	public function testRunWithoutObjectServiceSendsDirectly(): void {
		$previous = $this->createMock(originalClassName: IUser::class);
		$set = [];
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: null);

		$this->runJob(job: $this->job(settings: $settings, userSession: $this->session(previous: $previous, set: $set)), argument: ['caseId' => 'case-1', 'moment' => 'm', 'occurrence' => 'o']);

		$this->assertSame(expected: ['t-1'], actual: $this->sent);
		$this->assertSame(expected: [null, $previous], actual: $set);
	}//end testRunWithoutObjectServiceSendsDirectly()

	/**
	 * An object service with runAsSystem runs the send inside it, and the session is restored.
	 *
	 * @return void
	 */
	public function testRunSendsInsideRunAsSystem(): void {
		$previous = $this->createMock(originalClassName: IUser::class);
		$set = [];
		$objectService = new class {
			/**
			 * How often runAsSystem was called.
			 *
			 * @var int
			 */
			public int $calls = 0;

			/**
			 * Run the callable.
			 *
			 * @param callable $fn The callable.
			 *
			 * @return mixed
			 */
			public function runAsSystem(callable $fn): mixed {
				$this->calls++;
				return $fn();
			}
		};
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: $objectService);

		$this->runJob(job: $this->job(settings: $settings, userSession: $this->session(previous: $previous, set: $set)), argument: ['caseId' => 'case-1', 'moment' => 'm', 'occurrence' => 'o']);

		$this->assertSame(expected: 1, actual: $objectService->calls);
		$this->assertSame(expected: ['t-1'], actual: $this->sent);
		$this->assertSame(expected: [null, $previous], actual: $set);
	}//end testRunSendsInsideRunAsSystem()

	/**
	 * An object service without runAsSystem falls back to a direct send.
	 *
	 * @return void
	 */
	public function testRunWithObjectServiceWithoutRunAsSystemSendsDirectly(): void {
		$previous = $this->createMock(originalClassName: IUser::class);
		$set = [];
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn(value: new \stdClass());

		$this->runJob(job: $this->job(settings: $settings, userSession: $this->session(previous: $previous, set: $set)), argument: ['caseId' => 'case-1', 'moment' => 'm', 'occurrence' => 'o']);

		$this->assertSame(expected: ['t-1'], actual: $this->sent);
		$this->assertSame(expected: [null, $previous], actual: $set);
	}//end testRunWithObjectServiceWithoutRunAsSystemSendsDirectly()

	/**
	 * A sender that throws is logged as a warning and counts as not sent.
	 *
	 * @return void
	 */
	public function testAThrowingSendIsLoggedAndNotCounted(): void {
		$set = [];
		$sender = $this->createMock(originalClassName: SendTemplateMessageHandlerInterface::class);
		$sender->method('handle')->willThrowException(exception: new RuntimeException('smtp down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Dossiq message moment: the template was not sent',
			['template' => 't-1', 'error' => 'smtp down']
		);
		$job = $this->job(
			settings: $this->createMock(originalClassName: SettingsService::class),
			userSession: $this->session(previous: $this->createMock(originalClassName: IUser::class), set: $set),
			sender: $sender,
			logger: $logger
		);

		$this->assertSame(expected: [], actual: $job->send(argument: ['caseId' => 'case-1', 'moment' => 'm', 'occurrence' => 'o']));
	}//end testAThrowingSendIsLoggedAndNotCounted()
}//end class
