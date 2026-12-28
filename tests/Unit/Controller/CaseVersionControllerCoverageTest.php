<?php

/**
 * CaseVersionController: the failures and refusals behind deprecate, options and the move.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\CaseVersionController;
use OCA\Dossiq\Controller\Support\CaseVersionMoves;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionChain;
use OCA\Dossiq\Service\CaseType\CaseTypeVersionWindow;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every failure is logged and answered as a 500; a refusal keeps its own rule.
 *
 *
 * @spec openspec/specs/zaaktype-versioning/spec.md
 */
#[CoversClass(\OCA\Dossiq\Controller\CaseVersionController::class)]
#[UsesClass(\OCA\Dossiq\Exception\RefusedException::class)]
class CaseVersionControllerCoverageTest extends TestCase {

	/**
	 * Who may move a case, its options, and the move.
	 *
	 * @var CaseVersionMoves&MockObject
	 */
	private CaseVersionMoves $moves;

	/**
	 * When a version starts and stops being offered.
	 *
	 * @var CaseTypeVersionWindow&MockObject
	 */
	private CaseTypeVersionWindow $window;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * A caller who may write the case.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->moves = $this->createMock(originalClassName: CaseVersionMoves::class);
		$this->window = $this->createMock(originalClassName: CaseTypeVersionWindow::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('jan');
		$this->moves->method('writer')->willReturn($user);
	}//end setUp()

	/**
	 * A deprecate that breaks is logged and answered as failed.
	 *
	 * @return void
	 */
	public function testADeprecateThatBreaksIsLoggedAndAnsweredAsFailed(): void {
		$this->window->method('deprecate')->willThrowException(new RuntimeException('offline'));
		$this->logger->expects(self::once())
			->method('error')
			->with('CaseVersionController: deprecate failed', ['exception' => 'offline']);

		$response = $this->controller()->deprecate(id: 'type-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['message' => 'The case was not moved.', 'error' => 'version-move-failed'], $response->getData());
	}//end testADeprecateThatBreaksIsLoggedAndAnsweredAsFailed()

	/**
	 * The options pass the trimmed target on.
	 *
	 * @return void
	 */
	public function testOptionsPassTheTrimmedTargetOn(): void {
		$this->moves->expects(self::once())
			->method('options')
			->with('case-1', 'v2')
			->willReturn(['options' => ['v2']]);

		$response = $this->controller(body: ['target' => '  v2 '])->options(caseId: 'case-1');

		self::assertSame(['options' => ['v2']], $response->getData());
	}//end testOptionsPassTheTrimmedTargetOn()

	/**
	 * A refused options read keeps its rule and status.
	 *
	 * @return void
	 */
	public function testARefusedOptionsReadKeepsItsRule(): void {
		$this->moves->method('options')->willThrowException(
			new RefusedException(rule: 'case-closed', sentence: '', status: RefusedException::STATUS_REFUSED)
		);

		$response = $this->controller()->options(caseId: 'case-1');

		self::assertSame(RefusedException::STATUS_REFUSED, $response->getStatus());
		self::assertSame('case-closed', $response->getData()['error']);
	}//end testARefusedOptionsReadKeepsItsRule()

	/**
	 * An options read that breaks is logged and answered as failed.
	 *
	 * @return void
	 */
	public function testAnOptionsReadThatBreaksIsAnsweredAsFailed(): void {
		$this->moves->method('options')->willThrowException(new RuntimeException('offline'));
		$this->logger->expects(self::once())
			->method('error')
			->with('CaseVersionController: version-options failed', ['exception' => 'offline']);

		$response = $this->controller()->options(caseId: 'case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('version-move-failed', $response->getData()['error']);
	}//end testAnOptionsReadThatBreaksIsAnsweredAsFailed()

	/**
	 * A move that breaks is logged and answered as failed.
	 *
	 * @return void
	 */
	public function testAMoveThatBreaksIsAnsweredAsFailed(): void {
		$this->moves->method('move')->willThrowException(new RuntimeException('offline'));
		$this->logger->expects(self::once())
			->method('error')
			->with('CaseVersionController: version-move failed', ['exception' => 'offline']);

		$response = $this->controller(body: ['target' => 'v2', 'reason' => 'nieuwe regels'])->moveToVersion(caseId: 'case-1');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('version-move-failed', $response->getData()['error']);
	}//end testAMoveThatBreaksIsAnsweredAsFailed()

	/**
	 * The controller under test.
	 *
	 * @param array<string, mixed> $body The posted body.
	 *
	 * @return CaseVersionController
	 */
	private function controller(array $body = []): CaseVersionController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default)
		);

		return new CaseVersionController(
			appName: 'dossiq',
			request: $request,
			chain: $this->createMock(originalClassName: CaseTypeVersionChain::class),
			moves: $this->moves,
			window: $this->window,
			logger: $this->logger,
		);
	}//end controller()
}//end class
