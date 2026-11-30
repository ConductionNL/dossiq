<?php

/**
 * When an app change reports the Document templates connection.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\TemplatesConnectionListener;
use OCA\Dossiq\Service\IntegrationStatusService;
use OCP\App\Events\AppDisableEvent;
use OCP\App\Events\AppEnableEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Watched apps report, other apps and other events do not, a failure never escapes.
 *
 * @covers \OCA\Dossiq\Listener\TemplatesConnectionListener
 */
final class TemplatesConnectionListenerTest extends TestCase {

	/**
	 * Enabling or disabling dossiq, integriq or filinq reports the row.
	 *
	 * @return array<string, array{0: Event}>
	 */
	public static function watchedChanges(): array {
		return [
			'dossiq enabled'   => [new AppEnableEvent('dossiq')],
			'integriq enabled' => [new AppEnableEvent('integriq')],
			'filinq enabled'   => [new AppEnableEvent('filinq')],
			'filinq disabled'  => [new AppDisableEvent('filinq')],
		];
	}//end watchedChanges()

	/**
	 * @dataProvider watchedChanges
	 *
	 * @param Event $event The app change.
	 */
	public function testAWatchedAppChangeReportsTheTemplatesRow(Event $event): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->once())->method('recordTemplates')->willReturn(true);

		(new TemplatesConnectionListener(status: $status, logger: $this->createMock(originalClassName: LoggerInterface::class)))->handle($event);
	}//end testAWatchedAppChangeReportsTheTemplatesRow()

	public function testAnotherAppChangeReportsNothing(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->never())->method('recordTemplates');

		(new TemplatesConnectionListener(status: $status, logger: $this->createMock(originalClassName: LoggerInterface::class)))->handle(new AppEnableEvent('calendar'));
	}//end testAnotherAppChangeReportsNothing()

	public function testAnEventWithoutAnAppIdIsIgnored(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->never())->method('recordTemplates');

		(new TemplatesConnectionListener(status: $status, logger: $this->createMock(originalClassName: LoggerInterface::class)))->handle(new Event());
	}//end testAnEventWithoutAnAppIdIsIgnored()

	public function testAFailedReportIsLoggedAndNeverEscapes(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->method('recordTemplates')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new TemplatesConnectionListener(status: $status, logger: $logger))->handle(new AppEnableEvent('dossiq'));
	}//end testAFailedReportIsLoggedAndNeverEscapes()

	public function testItRunsAfterIntegriqsOwnSyncListener(): void {
		$this->assertLessThan(0, TemplatesConnectionListener::PRIORITY);
		$this->assertSame(['OCP\App\Events\AppEnableEvent', 'OCP\App\Events\AppDisableEvent'], TemplatesConnectionListener::EVENTS);
		$this->assertSame(AppEnableEvent::class, TemplatesConnectionListener::EVENTS[0]);
		$this->assertSame(AppDisableEvent::class, TemplatesConnectionListener::EVENTS[1]);
	}//end testItRunsAfterIntegriqsOwnSyncListener()
}//end class
