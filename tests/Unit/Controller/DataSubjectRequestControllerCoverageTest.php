<?php

/**
 * DataSubjectRequestController Coverage Tests
 *
 * The contract test pins refusal and breakage on `run()` only. This pins the
 * same three outcomes on every other endpoint: a caller who may not handle
 * the case gets 403 and the case side is never asked, a refusal keeps its
 * rule and status, and a breakage is a 500 saying nothing was erased, logged
 * as an error with the endpoint named.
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

use OCA\Dossiq\Controller\DataSubjectRequestController;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\DataSubjectRequestCaseInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Refusal and breakage on every data-subject-request endpoint.
 */
#[UsesClass(\OCA\Dossiq\Controller\Support\CaseCaller::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
#[CoversClass(\OCA\Dossiq\Controller\DataSubjectRequestController::class)]
class DataSubjectRequestControllerCoverageTest extends TestCase {

	/**
	 * The case side of the request.
	 *
	 * @var DataSubjectRequestCaseInterface&MockObject
	 */
	private DataSubjectRequestCaseInterface&MockObject $requests;

	/**
	 * The per-case guard.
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
	 * The controller under test.
	 *
	 * @var DataSubjectRequestController
	 */
	private DataSubjectRequestController $controller;

	/**
	 * Wire the controller with a signed-in caller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->requests = $this->createMock(originalClassName: DataSubjectRequestCaseInterface::class);
		$this->guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('handler1');
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$this->controller = new DataSubjectRequestController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			requests: $this->requests,
			accessGuard: $this->guard,
			userSession: $userSession,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * The endpoints other than run(), each named as on the case side.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function endpoints(): array {
		return [
			'preview' => ['preview'],
			'requestExport' => ['requestExport'],
			'exportState' => ['exportState'],
		];
	}//end endpoints()

	/**
	 * A caller who may not handle the case is refused and the case side is not asked.
	 *
	 * @param string $endpoint The endpoint.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testACallerWithoutAccessIsRefused(string $endpoint): void {
		$this->guard->method('allowsHandle')->willReturn(false);
		$this->requests->expects($this->never())->method($endpoint);

		$response = $this->controller->$endpoint(caseId: 'c1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(
			['message' => 'You cannot act on this case.', 'error' => 'case-access-denied'],
			$response->getData()
		);
	}//end testACallerWithoutAccessIsRefused()

	/**
	 * A refusal keeps its rule, code and status.
	 *
	 * @param string $endpoint The endpoint.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testARefusalKeepsItsRuleAndStatus(string $endpoint): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->requests->method($endpoint)->willThrowException(
			new RefusedException(rule: 'subject-not-identified', sentence: '', status: RefusedException::STATUS_UNPROCESSABLE)
		);

		$response = $this->controller->$endpoint(caseId: 'c1');

		self::assertSame(RefusedException::STATUS_UNPROCESSABLE, $response->getStatus());
		self::assertSame(
			['message' => '', 'error' => 'subject-not-identified', 'code' => 'subject_not_identified'],
			$response->getData()
		);
	}//end testARefusalKeepsItsRuleAndStatus()

	/**
	 * A breakage is a 500 saying nothing was erased, logged with the endpoint.
	 *
	 * @param string $endpoint The endpoint.
	 *
	 * @return void
	 */
	#[DataProvider('endpoints')]
	public function testABreakageSaysNothingWasErased(string $endpoint): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->requests->method($endpoint)->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error')->with(
			'DataSubjectRequestController: ' . $endpoint . ' failed',
			['exception' => 'boom']
		);

		$response = $this->controller->$endpoint(caseId: 'c1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(
			['message' => 'This could not be completed. Nothing was erased.', 'error' => 'data-subject-request-failed'],
			$response->getData()
		);
	}//end testABreakageSaysNothingWasErased()

	/**
	 * Asking for the export answers with what the case side returns for that case.
	 *
	 * @return void
	 */
	public function testRequestExportAnswersWithTheExport(): void {
		$this->guard->method('allowsHandle')->willReturn(true);
		$this->requests->expects($this->once())->method('requestExport')->with('c1')
			->willReturn(['exportId' => 'e1', 'downloadable' => false]);

		$response = $this->controller->requestExport(caseId: 'c1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['exportId' => 'e1', 'downloadable' => false], $response->getData());
	}//end testRequestExportAnswersWithTheExport()
}//end class
