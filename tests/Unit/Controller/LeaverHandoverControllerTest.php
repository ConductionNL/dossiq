<?php

/**
 * The preview of a leaver's handover: who may ask, and what it answers.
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
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-everything-a-leaver-holds-moves-in-one-act-req-hand-07
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Controller\LeaverHandoverController;
use OCA\Dossiq\Service\People\LeaverHandoverService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * LeaverHandoverController::preview, which mutates nothing.
 *
 *
 * @spec openspec/specs/people-on-the-case/spec.md#requirement-everything-a-leaver-holds-moves-in-one-act-req-hand-07
 */
#[CoversClass(\OCA\Dossiq\Controller\LeaverHandoverController::class)]
class LeaverHandoverControllerTest extends TestCase {

	/**
	 * The handover service.
	 *
	 * @var LeaverHandoverService&MockObject
	 */
	private LeaverHandoverService $handover;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->handover = $this->createMock(originalClassName: LeaverHandoverService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * A caller who is not an administrator is refused before the service is asked.
	 *
	 * @return void
	 */
	public function testANonAdministratorCannotPreview(): void {
		$this->handover->expects(self::never())->method('preview');

		$response = $this->controller(who: 'clerk', params: ['fromUser' => 'leaver'])->preview();

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame('not-an-administrator', $response->getData()['error']);
	}//end testANonAdministratorCannotPreview()

	/**
	 * An administrator gets the service's preview for the named leaver.
	 *
	 * @return void
	 */
	public function testAnAdministratorSeesThePreview(): void {
		$this->handover->expects(self::once())
			->method('preview')
			->with('leaver')
			->willReturn(['cases' => 3]);

		$response = $this->controller(who: 'admin', params: ['fromUser' => 'leaver'])->preview();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['cases' => 3], $response->getData());
	}//end testAnAdministratorSeesThePreview()

	/**
	 * A preview that names nobody is answered as a 400.
	 *
	 * @return void
	 */
	public function testAPreviewWithoutALeaverIsRefused(): void {
		$this->handover->expects(self::once())
			->method('preview')
			->with('')
			->willThrowException(new InvalidArgumentException('fromUser is required'));

		$response = $this->controller(who: 'admin', params: [])->preview();

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		self::assertSame(
			['message' => 'Name the person who is leaving.', 'error' => 'leaver-not-named'],
			$response->getData()
		);
	}//end testAPreviewWithoutALeaverIsRefused()

	/**
	 * A preview that breaks is logged and answered as failed.
	 *
	 * @return void
	 */
	public function testAPreviewThatBreaksIsLoggedAndAnsweredAsFailed(): void {
		$this->handover->method('preview')->willThrowException(new RuntimeException('register offline'));
		$this->logger->expects(self::once())
			->method('error')
			->with('LeaverHandoverController: preview failed', ['exception' => 'register offline']);

		$response = $this->controller(who: 'admin', params: ['fromUser' => 'leaver'])->preview();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('leaver-handover-failed', $response->getData()['error']);
	}//end testAPreviewThatBreaksIsLoggedAndAnsweredAsFailed()

	/**
	 * The controller for one caller and request body.
	 *
	 * @param string               $who    The signed-in uid.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return LeaverHandoverController
	 */
	private function controller(string $who, array $params): LeaverHandoverController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($who);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');

		return new LeaverHandoverController(
			appName: 'dossiq',
			request: $request,
			handover: $this->handover,
			groups: $groups,
			userSession: $session,
			logger: $this->logger,
		);
	}//end controller()
}//end class
