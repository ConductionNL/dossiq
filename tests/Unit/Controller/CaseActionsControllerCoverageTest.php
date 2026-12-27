<?php

/**
 * CaseActionsController failure-path tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use LogicException;
use OCA\Dossiq\Controller\CaseActionsController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\CaseCopyServiceInterface;
use OCA\Dossiq\Kernel\Contracts\CaseFlowActionsInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A gesture that fails with anything but a refusal answers 500 and logs it; a lost session plans as nobody.
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseActionsController::class)]
class CaseActionsControllerCoverageTest extends TestCase {

	/**
	 * A failure that is not a RuntimeException refusal answers 500 and is logged as an error.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureAnswers500(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->expects($this->once())->method('allowsRead')->with('case-1', $user)->willReturn(true);

		$flows = $this->createMock(originalClassName: CaseFlowActionsInterface::class);
		$flows->method('startableFlows')->willThrowException(new LogicException('flows exploded'));

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'CaseActionsController: gesture failed',
			['exception' => 'flows exploded', 'caseId' => 'case-1']
		);

		$controller = new CaseActionsController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			copyService: $this->createMock(originalClassName: CaseCopyServiceInterface::class),
			flowActions: $flows,
			caseAccessGuard: $guard,
			userSession: $session,
			logger: $logger,
		);

		$response = $controller->startableFlows(caseId: 'case-1');

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Could not act on the case'], actual: $response->getData());
	}//end testAnUnexpectedFailureAnswers500()

	/**
	 * A session that is gone by the time the gesture runs plans under an empty uid.
	 *
	 * @return void
	 */
	public function testALostSessionStopsTheSeriesAsNobody(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsHandle')->willReturn(true);

		$flows = $this->createMock(originalClassName: CaseFlowActionsInterface::class);
		$flows->expects($this->once())->method('stopSeries')->with('case-1', 'flow-2', '')->willReturn(['stopped' => true]);

		$controller = new CaseActionsController(
			appName: 'dossiq',
			request: $this->createMock(originalClassName: IRequest::class),
			copyService: $this->createMock(originalClassName: CaseCopyServiceInterface::class),
			flowActions: $flows,
			caseAccessGuard: $guard,
			userSession: $session,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);

		self::assertSame(expected: ['stopped' => true], actual: $controller->stopSeries(caseId: 'case-1', flowId: 'flow-2')->getData());
	}//end testALostSessionStopsTheSeriesAsNobody()
}//end class
