<?php

/**
 * LhsController inspection, missing-id and override-failure tests.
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
 * @spec openspec/changes/archive/2026-05-11-enforcement-lhs/tasks.md#T03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use LogicException;
use OCA\Dossiq\Controller\LhsController;
use OCA\Dossiq\Kernel\Contracts\CaseAccessQuestionInterface;
use OCA\Dossiq\Kernel\Contracts\LhsLookupServiceInterface;
use OCA\Dossiq\Kernel\Contracts\LhsRecommendationServiceInterface;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Controller\LhsController::class)]
class LhsControllerCoverageTest extends TestCase {

	/**
	 * The recommendation service.
	 *
	 * @var LhsRecommendationServiceInterface&MockObject
	 */
	private LhsRecommendationServiceInterface&MockObject $lhs;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller over the given request parameters, with a handler signed in.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return LhsController The controller.
	 */
	private function controller(array $params): LhsController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$guard = $this->createMock(originalClassName: CaseAccessQuestionInterface::class);
		$guard->method('allowsHandle')->willReturn(true);
		$resolver = $this->createMock(originalClassName: OwningCaseResolver::class);
		$resolver->method('resolve')->willReturn('case-1');
		$this->lhs    = $this->createMock(originalClassName: LhsRecommendationServiceInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new LhsController(
			appName: 'dossiq',
			request: $request,
			lhsService: $this->lhs,
			lhsLookupService: $this->createMock(originalClassName: LhsLookupServiceInterface::class),
			userSession: $session,
			groupManager: $this->createMock(originalClassName: IGroupManager::class),
			logger: $this->logger,
			caseAccessGuard: $guard,
			owningCaseResolver: $resolver,
		);
	}//end controller()

	/**
	 * The requested inspection is passed to the recommendation.
	 *
	 * @return void
	 */
	public function testRecommendPassesTheInspection(): void {
		$controller = $this->controller(
			params: ['caseId' => 'case-1', 'severity' => '2', 'behaviour' => 'A', 'actorType' => 'burger', 'inspection' => 'insp-7']
		);
		$seen = [];
		$this->lhs->expects($this->once())->method('recommend')->willReturnCallback(
			static function (...$args) use (&$seen): array {
				$seen = $args;
				return ['id' => 'rec-1'];
			}
		);

		$response = $controller->recommend();

		$this->assertSame(expected: ['id' => 'rec-1'], actual: $response->getData());
		$this->assertSame(expected: 'insp-7', actual: end($seen));
	}//end testRecommendPassesTheInspection()

	/**
	 * A recommendation that is neither an id nor an object leaves the override without an id.
	 *
	 * @return void
	 */
	public function testOverrideWithoutRecommendationIsRefused(): void {
		$controller = $this->controller(params: ['recommendation' => 'rec-1', 'intervention' => 'Waarschuwen', 'justification' => 'mild']);
		$this->lhs->expects($this->never())->method('override');

		$response = $controller->override();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
	}//end testOverrideWithoutRecommendationIsRefused()

	/**
	 * An unexpected override failure is logged and answered with 500.
	 *
	 * @return void
	 */
	public function testOverrideFailureIs500(): void {
		$controller = $this->controller(params: ['recommendationId' => 'rec-1', 'intervention' => 'Waarschuwen', 'justification' => 'mild']);
		$this->lhs->method('override')->willThrowException(new LogicException('db gone'));
		$this->logger->expects($this->once())->method('error')->with('Dossiq LHS override failed: db gone');

		$response = $controller->override();

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'LHS-override mislukt'], actual: $response->getData());
	}//end testOverrideFailureIs500()
}//end class
