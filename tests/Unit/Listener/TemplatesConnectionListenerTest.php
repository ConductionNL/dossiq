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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Watched apps report, other apps and other events do not, a failure never escapes.
 */
#[CoversClass(\OCA\Dossiq\Listener\TemplatesConnectionListener::class)]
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
	 * A listener over this status service and a silent logger.
	 *
	 * @param IntegrationStatusService $status The status service.
	 *
	 * @return TemplatesConnectionListener
	 */
	private function listener(IntegrationStatusService $status): TemplatesConnectionListener {
		return new TemplatesConnectionListener(status: $status, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end listener()

	/**
	 * A watched app change reports the templates row.
	 *
	 * @param Event $event The app change.
	 *
	 * @return void
	 */
	#[DataProvider('watchedChanges')]
	public function testAWatchedAppChangeReportsTheTemplatesRow(Event $event): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->once())->method('recordReportedCards')->willReturn(true);

		$this->listener(status: $status)->handle(event: $event);
	}//end testAWatchedAppChangeReportsTheTemplatesRow()

	/**
	 * Another app's change reports nothing.
	 *
	 * @return void
	 */
	public function testAnotherAppChangeReportsNothing(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->never())->method('recordReportedCards');

		$this->listener(status: $status)->handle(event: new AppEnableEvent('calendar'));
	}//end testAnotherAppChangeReportsNothing()

	/**
	 * An event without an app id is ignored.
	 *
	 * @return void
	 */
	public function testAnEventWithoutAnAppIdIsIgnored(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->expects($this->never())->method('recordReportedCards');

		$this->listener(status: $status)->handle(event: new Event());
	}//end testAnEventWithoutAnAppIdIsIgnored()

	/**
	 * A failed report is logged and never escapes the app enable.
	 *
	 * @return void
	 */
	public function testAFailedReportIsLoggedAndNeverEscapes(): void {
		$status = $this->createMock(originalClassName: IntegrationStatusService::class);
		$status->method('recordReportedCards')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new TemplatesConnectionListener(status: $status, logger: $logger))->handle(event: new AppEnableEvent('dossiq'));
	}//end testAFailedReportIsLoggedAndNeverEscapes()

	/**
	 * It listens to the app events below integriq's own sync listener.
	 *
	 * @return void
	 */
	public function testItRunsAfterIntegriqsOwnSyncListener(): void {
		$this->assertLessThan(expected: 0, actual: TemplatesConnectionListener::PRIORITY);
		$this->assertSame(expected: [AppEnableEvent::class, AppDisableEvent::class], actual: TemplatesConnectionListener::EVENTS);
	}//end testItRunsAfterIntegriqsOwnSyncListener()
}//end class
