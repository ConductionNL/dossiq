<?php

/**
 * Tests for MyComplaintsController.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Dossiq\Controller\MyComplaintsController;
use OCA\Dossiq\Kernel\Contracts\MyComplaintsInterface;
use OCP\AppFramework\Http;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The reader's open complaints over HTTP.
 *
 * @spec openspec/specs/complaint-management/spec.md#requirement-complaint-views-must-integrate-with-the-dossiq-dashboard
 */
class MyComplaintsControllerTest extends TestCase {

	/**
	 * The controller for a reader.
	 *
	 * @param MyComplaintsInterface $service The service.
	 * @param string|null           $uid     The reader; null for no session.
	 *
	 * @return MyComplaintsController The controller.
	 */
	private function controller(MyComplaintsInterface $service, ?string $uid): MyComplaintsController {
		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Amsterdam'));

		return new MyComplaintsController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			myComplaints: $service,
			timeZone: $zone,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end controller()

	/**
	 * Answers the reader's complaints, today read in their time zone.
	 *
	 * @return void
	 */
	public function testAnswersTheReadersComplaints(): void {
		$service = $this->createMock(MyComplaintsInterface::class);
		$service->expects($this->once())->method('forReader')
			->with(
				$this->identicalTo('pieter'),
				$this->callback(static fn (DateTimeImmutable $today): bool => $today->getTimezone()->getName() === 'Europe/Amsterdam' && $today->format('H:i') === '00:00')
			)
			->willReturn(['available' => true, 'open' => 1, 'late' => 0, 'dueSoon' => 1, 'items' => [['id' => 'c-1']]]);

		$response = $this->controller(service: $service, uid: 'pieter')->index();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(1, $response->getData()['dueSoon']);
	}//end testAnswersTheReadersComplaints()

	/**
	 * Refuses a caller without a session.
	 *
	 * @return void
	 */
	public function testRefusesAnUnauthenticatedCaller(): void {
		$service = $this->createMock(MyComplaintsInterface::class);
		$service->expects($this->never())->method('forReader');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(service: $service, uid: null)->index()->getStatus());
	}//end testRefusesAnUnauthenticatedCaller()

	/**
	 * A failed read is an error, not an empty tile.
	 *
	 * @return void
	 */
	public function testAFailedReadIsAnError(): void {
		$service = $this->createMock(MyComplaintsInterface::class);
		$service->method('forReader')->willThrowException(new RuntimeException('down'));

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $this->controller(service: $service, uid: 'pieter')->index()->getStatus());
	}//end testAFailedReadIsAnError()
}//end class
