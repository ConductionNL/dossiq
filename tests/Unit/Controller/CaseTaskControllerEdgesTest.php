<?php

/**
 * CaseTaskController edge-case unit tests
 *
 * The defaults of a completion (non-array data, empty outcome), a missing task,
 * a task on no case, an engine that cannot be read (503), a gesture that fails
 * unexpectedly (500), and the named and unnamed refusals.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/task-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use LogicException;
use OCA\Dossiq\Controller\CaseTaskController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTaskActionsInterface;
use OCA\Dossiq\Kernel\Contracts\TaskAttachmentServiceInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Edge cases of the case task controller.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseTaskController::class)]
class CaseTaskControllerEdgesTest extends TestCase {

	/** @var IRequest&MockObject */
	private IRequest $request;

	/** @var CaseTaskActionsInterface&MockObject */
	private CaseTaskActionsInterface $tasks;

	/** @var TaskAttachmentServiceInterface&MockObject */
	private TaskAttachmentServiceInterface $attachments;

	/** @var CaseAccessQuestionInterface&MockObject */
	private CaseAccessQuestionInterface $caseAccess;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var IUser&MockObject */
	private IUser $user;

	private CaseTaskController $controller;

	/**
	 * Build the controller with a signed-in user allowed on every case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->tasks = $this->createMock(CaseTaskActionsInterface::class);
		$this->attachments = $this->createMock(TaskAttachmentServiceInterface::class);
		$this->caseAccess = $this->createMock(CaseAccessQuestionInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->caseAccess->method('allowsHandle')->willReturn(true);

		$this->controller = new CaseTaskController(
			$this->request,
			$this->tasks,
			$this->attachments,
			$this->caseAccess,
			$this->userSession,
			$this->logger,
		);
	}//end setUp()

	/**
	 * Non-array data becomes [] and an empty outcome becomes 'done'.
	 *
	 * @return void
	 */
	public function testCompleteDefaultsDataAndOutcome(): void {
		$this->request->method('getParam')->willReturnMap([
			['data', [], 'not-an-array'],
			['outcome', 'done', ''],
		]);
		$this->tasks->method('find')->with('t-1')->willReturn(['id' => 't-1', 'objectUuid' => 'case-1']);
		$this->tasks->expects($this->once())
			->method('complete')
			->with('t-1', [], 'done', 'alice')
			->willReturn(['completed' => true]);

		$response = $this->controller->complete('t-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['completed' => true], $response->getData());
	}//end testCompleteDefaultsDataAndOutcome()

	/**
	 * A task the engine does not know answers 404 task_not_found, and nothing runs.
	 *
	 * @return void
	 */
	public function testMissingTaskIs404(): void {
		$this->tasks->method('find')->willReturn(null);
		$this->tasks->expects($this->never())->method('claim');
		$this->caseAccess->expects($this->never())->method('allowsHandle');

		$response = $this->controller->claim('t-x');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'That task could not be found', 'error' => 'task_not_found'], $response->getData());
	}//end testMissingTaskIs404()

	/**
	 * A task on no case answers 404 case_not_found.
	 *
	 * @return void
	 */
	public function testTaskWithoutCaseIs404(): void {
		$this->tasks->method('find')->willReturn(['id' => 't-1', 'objectUuid' => '']);
		$this->tasks->expects($this->never())->method('claim');

		$response = $this->controller->claim('t-1');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['message' => 'That task is not on a case', 'error' => 'case_not_found'], $response->getData());
	}//end testTaskWithoutCaseIs404()

	/**
	 * An engine that throws on read answers 503 and logs the failure.
	 *
	 * @return void
	 */
	public function testUnreadableEngineIs503AndLogged(): void {
		$this->tasks->method('find')->willThrowException(new LogicException('engine down'));
		$this->logger->expects($this->once())
			->method('error')
			->with(
				'CaseTaskController: the task engine could not be read',
				['exception' => 'engine down', 'task' => 't-9']
			);

		$response = $this->controller->claim('t-9');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(
			['message' => 'The task engine could not be reached', 'error' => 'storage_unavailable'],
			$response->getData()
		);
	}//end testUnreadableEngineIs503AndLogged()

	/**
	 * A non-Runtime failure of the gesture answers 500 and is logged with the case.
	 *
	 * @return void
	 */
	public function testUnexpectedGestureFailureIs500AndLogged(): void {
		$this->attachments->method('release')->willThrowException(new LogicException('boom'));
		$this->logger->expects($this->once())
			->method('error')
			->with('CaseTaskController: the gesture failed', ['exception' => 'boom', 'caseId' => 'case-1']);

		$response = $this->controller->detach('case-1', 't-1', 'f-1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['message' => 'That could not be done', 'error' => 'task_action_failed'], $response->getData());
	}//end testUnexpectedGestureFailureIs500AndLogged()

	/**
	 * A required_field refusal answers 400 naming the field, and the refusal is logged.
	 *
	 * @return void
	 */
	public function testRequiredFieldRefusalNamesTheField(): void {
		$this->attachments->method('release')->willThrowException(new RuntimeException('required_field:reason'));
		$this->logger->expects($this->once())
			->method('info')
			->with('CaseTaskController: gesture refused', ['code' => 'required_field:reason', 'caseId' => 'case-1']);

		$response = $this->controller->detach('case-1', 't-1', 'f-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(
			['message' => 'Fill in reason before completing this task', 'error' => 'required_field', 'field' => 'reason'],
			$response->getData()
		);
	}//end testRequiredFieldRefusalNamesTheField()

	/**
	 * An unresolvable_effect refusal answers 409 naming the effect.
	 *
	 * @return void
	 */
	public function testUnresolvableEffectIs409(): void {
		$this->attachments->method('release')->willThrowException(new RuntimeException('unresolvable_effect:sendMail'));

		$response = $this->controller->detach('case-1', 't-1', 'f-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('unresolvable_effect', $response->getData()['error']);
		$this->assertSame('sendMail', $response->getData()['effect']);
		$this->assertStringContainsString('should run sendMail', $response->getData()['message']);
	}//end testUnresolvableEffectIs409()

	/**
	 * An empty refusal code answers 400 with the generic message and 'refused'.
	 *
	 * @return void
	 */
	public function testEmptyRefusalCodeFallsBack(): void {
		$this->attachments->method('release')->willThrowException(new RuntimeException(''));

		$response = $this->controller->detach('case-1', 't-1', 'f-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['message' => 'That could not be done', 'error' => 'refused'], $response->getData());
	}//end testEmptyRefusalCodeFallsBack()

	/**
	 * A mapped refusal code answers its mapped status.
	 *
	 * @return void
	 */
	public function testMappedRefusalStatus(): void {
		$this->attachments->method('release')->willThrowException(new RuntimeException('storage_unavailable'));

		$response = $this->controller->detach('case-1', 't-1', 'f-1');

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['message' => 'storage_unavailable', 'error' => 'storage_unavailable'], $response->getData());
	}//end testMappedRefusalStatus()
}//end class
