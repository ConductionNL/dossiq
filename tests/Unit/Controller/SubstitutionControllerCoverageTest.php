<?php

/**
 * SubstitutionController anonymous revoke and failing action-list tests.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\SubstitutionController;
use OCA\Dossiq\Kernel\Contracts\CaseReassignmentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SubstitutionAuditServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SubstitutionServiceInterface;
use OCA\Dossiq\Service\Substitution\SubstitutionAccessGuard;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers what the other SubstitutionController tests leave out.
 */
#[CoversClass(\OCA\Dossiq\Controller\SubstitutionController::class)]
class SubstitutionControllerCoverageTest extends TestCase {

	/**
	 * The access guard.
	 *
	 * @var SubstitutionAccessGuard&MockObject
	 */
	private SubstitutionAccessGuard&MockObject $guard;

	/**
	 * The substitution service.
	 *
	 * @var SubstitutionServiceInterface&MockObject
	 */
	private SubstitutionServiceInterface&MockObject $substitutions;

	/**
	 * The audit service.
	 *
	 * @var SubstitutionAuditServiceInterface&MockObject
	 */
	private SubstitutionAuditServiceInterface&MockObject $audit;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->guard = $this->createMock(originalClassName: SubstitutionAccessGuard::class);
		$this->guard->method('forbidden')->willReturnCallback(
			static fn (string $message = 'Forbidden'): JSONResponse => new JSONResponse(['error' => $message], Http::STATUS_FORBIDDEN)
		);
		$this->substitutions = $this->createMock(originalClassName: SubstitutionServiceInterface::class);
		$this->audit = $this->createMock(originalClassName: SubstitutionAuditServiceInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The controller under test.
	 *
	 * @return SubstitutionController
	 */
	private function controller(): SubstitutionController {
		return new SubstitutionController(
			request: $this->createMock(originalClassName: IRequest::class),
			substitutionService: $this->substitutions,
			auditService: $this->audit,
			accessGuard: $this->guard,
			reassignmentService: $this->createMock(originalClassName: CaseReassignmentServiceInterface::class),
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * An anonymous revoke is refused before the substitution is looked up.
	 *
	 * @return void
	 */
	public function testAnonymousRevokeIsRefused(): void {
		$this->guard->method('currentUid')->willReturn('');
		$this->guard->expects($this->never())->method('find');
		$this->substitutions->expects($this->never())->method('revoke');

		$response = $this->controller()->revoke(id: 'sub-1');

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testAnonymousRevokeIsRefused()

	/**
	 * An action list that cannot be read answers 500 with the cause, and is logged.
	 *
	 * @return void
	 */
	public function testAFailingActionListAnswers500(): void {
		$this->guard->method('currentUid')->willReturn('marieke');
		$this->guard->method('find')->willReturn(['id' => 'sub-1']);
		$this->guard->method('mayView')->willReturn(true);
		$this->audit->method('getActionsForSubstitution')->with('sub-1')->willThrowException(new RuntimeException('audit down'));
		$this->logger->expects($this->once())->method('error')->with('Substitution action list failed', ['error' => 'audit down']);

		$response = $this->controller()->actions(id: 'sub-1');

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'audit down'], actual: $response->getData());
	}//end testAFailingActionListAnswers500()
}//end class
