<?php

/**
 * Tests for ZgwNotifications: the channel, register key and url a ZGW write publishes,
 * and a delete whose notification fails being logged instead of answered.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\NotificatieService;
use OCA\Dossiq\Service\Zgw\ZgwNotifications;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwNotifications::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
class ZgwNotificationsTest extends TestCase {

	/**
	 * A create is published on the API's channel under the resource's register key.
	 *
	 * @return void
	 */
	public function testAWriteIsPublishedUnderTheRegisterKey(): void {
		$published = [];
		$service   = $this->createMock(NotificatieService::class);
		$service->method('publish')->willReturnCallback(
			static function (...$arguments) use (&$published): void {
				$published[] = [$arguments[0], $arguments[1]['hoofdObject'], $arguments[1]['resource'], $arguments[1]['resourceUrl'], $arguments[2]];
			}
		);

		$notifications = new ZgwNotifications(
			notificationService: $service,
			logger: $this->createMock(LoggerInterface::class),
			resourceKeys: ['zaken' => ['zaken' => 'case']]
		);
		$notifications->publish(zgwApi: 'zaken', resource: 'zaken', resourceUrl: 'https://nc/zaken/z-1', action: 'create');
		$notifications->publish(zgwApi: 'zaken', resource: 'rollen', resourceUrl: 'https://nc/rollen/r-1', action: 'update');

		self::assertSame(
			expected: [
				['zaken', 'https://nc/zaken/z-1', 'case', 'https://nc/zaken/z-1', 'create'],
				['zaken', 'https://nc/rollen/r-1', 'rollen', 'https://nc/rollen/r-1', 'update'],
			],
			actual: $published
		);
	}//end testAWriteIsPublishedUnderTheRegisterKey()

	/**
	 * A delete is published as destroy on the object's ZGW url.
	 *
	 * @return void
	 */
	public function testADeleteIsPublishedOnTheObjectUrl(): void {
		$service = $this->createMock(NotificatieService::class);
		$service->expects($this->once())->method('publish')->with(
			'besluiten',
			[
				'hoofdObject' => 'https://nc.example/index.php/apps/dossiq/api/zgw/besluiten/v1/besluiten/b-1',
				'resource' => 'decision',
				'resourceUrl' => 'https://nc.example/index.php/apps/dossiq/api/zgw/besluiten/v1/besluiten/b-1',
			],
			'destroy'
		);

		$notifications = new ZgwNotifications(
			notificationService: $service,
			logger: $this->createMock(LoggerInterface::class),
			resourceKeys: ['besluiten' => ['besluiten' => 'decision']]
		);
		$notifications->deleted(request: $this->request(), zgwApi: 'besluiten', resource: 'besluiten', uuid: 'b-1');
	}//end testADeleteIsPublishedOnTheObjectUrl()

	/**
	 * A delete whose notification fails is logged as an error, not thrown.
	 *
	 * @return void
	 */
	public function testAFailedDeleteNotificationIsLogged(): void {
		$service = $this->createMock(NotificatieService::class);
		$service->method('publish')->willThrowException(new RuntimeException('bus down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('bus down'),
			$this->callback(static fn (array $context): bool => $context['resource'] === 'zaken' && $context['uuid'] === 'z-9')
		);

		$notifications = new ZgwNotifications(notificationService: $service, logger: $logger, resourceKeys: []);
		$notifications->deleted(request: $this->request(), zgwApi: 'zaken', resource: 'zaken', uuid: 'z-9');
	}//end testAFailedDeleteNotificationIsLogged()

	/**
	 * A request on https://nc.example.
	 *
	 * @return IRequest
	 */
	private function request(): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getServerProtocol')->willReturn('https');
		$request->method('getServerHost')->willReturn('nc.example');

		return $request;
	}//end request()
}//end class
