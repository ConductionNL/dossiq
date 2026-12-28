<?php

/**
 * CaseGoalController Coverage Tests
 *
 * Pins what CaseGoalControllerTest leaves out: an anonymous caller is a 401
 * on reading and on changing goals, a refusal while reading keeps its rule
 * and status, and something that breaks on any endpoint is a 500 with the
 * generic message, logged as an error naming the operation.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseGoalController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CasePlanGoalsInterface;
use OCA\Dossiq\Kernel\Contracts\PauseReasonReaderInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Anonymous, refused and broken paths of CaseGoalController.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseGoalController::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseGoalControllerCoverageTest extends TestCase {

	/**
	 * The goals store.
	 *
	 * @var CasePlanGoalsInterface&MockObject
	 */
	private CasePlanGoalsInterface&MockObject $goals;

	/**
	 * The case type reader.
	 *
	 * @var PauseReasonReaderInterface&MockObject
	 */
	private PauseReasonReaderInterface&MockObject $caseTypes;

	/**
	 * The guard, allowing everything.
	 *
	 * @var CaseAccessQuestionInterface&MockObject
	 */
	private CaseAccessQuestionInterface&MockObject $guard;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->goals = $this->createMock(originalClassName: CasePlanGoalsInterface::class);
		$this->caseTypes = $this->createMock(originalClassName: PauseReasonReaderInterface::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->guard->method('allowsRead')->willReturn(true);
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller, with or without a signed-in user.
	 *
	 * @param bool $signedIn Whether a user is in the session.
	 *
	 * @return CaseGoalController
	 */
	private function controller(bool $signedIn = true): CaseGoalController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		return new CaseGoalController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			caseAccessGuard: $this->guard,
			goals: $this->goals,
			caseTypes: $this->caseTypes,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * An anonymous caller gets 401 on every endpoint and the store is untouched.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefusedEverywhere(): void {
		$this->goals->expects($this->never())->method($this->anything());
		$controller = $this->controller(signedIn: false);

		foreach ([$controller->index('case-1'), $controller->create('case-1'), $controller->close('case-1', 'g1')] as $response) {
			self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
			self::assertSame(['message' => 'unauthenticated'], $response->getData());
		}
	}//end testAnAnonymousCallerIsRefusedEverywhere()

	/**
	 * A refusal while reading the goals keeps its rule and status.
	 *
	 * @return void
	 */
	public function testARefusedReadSaysWhy(): void {
		$this->caseTypes->method('caseTypeForCase')->willThrowException(
			new RefusedException(rule: 'case-type-unreadable', sentence: '', status: RefusedException::STATUS_INDETERMINATE)
		);

		$response = $this->controller()->index('case-1');

		self::assertSame(RefusedException::STATUS_INDETERMINATE, $response->getStatus());
		self::assertSame(
			['message' => '', 'error' => 'case-type-unreadable', 'code' => 'case_type_unreadable'],
			$response->getData()
		);
	}//end testARefusedReadSaysWhy()

	/**
	 * Something that breaks on any endpoint is a 500, logged with the operation.
	 *
	 * @return void
	 */
	public function testABreakageIsA500NamingTheOperation(): void {
		$this->goals->method('ofCase')->willThrowException(new RuntimeException('read boom'));
		$this->goals->method('save')->willThrowException(new RuntimeException('save boom'));
		$this->goals->method('closeOfCase')->willThrowException(new RuntimeException('close boom'));

		$logged = [];
		$this->logger->expects($this->exactly(3))->method('error')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$controller = $this->controller();
		$responses = [$controller->index('case-1'), $controller->create('case-1'), $controller->close('case-1', 'g1')];

		foreach ($responses as $response) {
			self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
			self::assertSame(['message' => 'That did not work.', 'error' => 'case-goals-failed'], $response->getData());
		}

		self::assertSame(
			[
				['CaseGoalController: case-goals failed', ['exception' => 'read boom']],
				['CaseGoalController: case-goal-save failed', ['exception' => 'save boom']],
				['CaseGoalController: case-goal-close failed', ['exception' => 'close boom']],
			],
			$logged
		);
	}//end testABreakageIsA500NamingTheOperation()
}//end class
