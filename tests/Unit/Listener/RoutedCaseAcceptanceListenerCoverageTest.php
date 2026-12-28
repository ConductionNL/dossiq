<?php

/**
 * RoutedCaseAcceptanceListener unavailable-store and failure tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 * @spec openspec/specs/role-based-step-routing/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use DateTime;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TakeBackWindowInterface;
use OCA\Dossiq\Listener\RoutedCaseAcceptanceListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An acceptance with no store to stamp it in, and one whose stamp fails.
 */
#[CoversClass(\OCA\Dossiq\Listener\RoutedCaseAcceptanceListener::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class RoutedCaseAcceptanceListenerCoverageTest extends TestCase {

	/**
	 * The take-back window.
	 *
	 * @var TakeBackWindowInterface&MockObject
	 */
	private TakeBackWindowInterface $window;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The listener with 'aad' signed in and the given object service.
	 *
	 * @param object|null $objectService The object service, or null.
	 *
	 * @return RoutedCaseAcceptanceListener
	 */
	private function listener(?object $objectService): RoutedCaseAcceptanceListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => (['register' => 'dossiq', 'case_schema' => '3'][$key] ?? '')
		);
		$settings->method('getObjectService')->willReturn($objectService);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('aad');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-10-13T08:30:00+02:00'));
		$this->window = $this->createMock(originalClassName: TakeBackWindowInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new RoutedCaseAcceptanceListener(
			settingsService: $settings,
			window: $this->window,
			userSession: $session,
			time: $time,
			logger: $this->logger,
		);
	}//end listener()

	/**
	 * The assignee's first status move on a routed case.
	 *
	 * @return ObjectUpdatedEvent
	 */
	private function firstMove(): ObjectUpdatedEvent {
		$routing = ['routedTo' => 'aad', 'acceptedAt' => ''];
		$new = new ObjectEntity();
		$new->setUuid('case-1');
		$new->setSchema('3');
		$new->setObject(['assignee' => 'aad', 'status' => 'st-2', 'routing' => $routing]);
		$old = new ObjectEntity();
		$old->setUuid('case-1');
		$old->setSchema('3');
		$old->setObject(['assignee' => 'aad', 'status' => 'st-1', 'routing' => $routing]);

		return new ObjectUpdatedEvent($new, $old);
	}//end firstMove()

	/**
	 * Without OpenRegister nothing is stamped and the window stays.
	 *
	 * @return void
	 */
	public function testNoStoreStampsNothing(): void {
		$listener = $this->listener(objectService: null);
		$this->window->expects($this->never())->method('cancel');
		$this->logger->expects($this->never())->method('warning');

		$listener->handle(event: $this->firstMove());
	}//end testNoStoreStampsNothing()

	/**
	 * A stamp that fails is logged, not thrown, and the window stays.
	 *
	 * @return void
	 */
	public function testFailingStampIsLogged(): void {
		$store = new class {
			/**
			 * @param string            $name The method.
			 * @param array<int, mixed> $args Its arguments.
			 *
			 * @return never
			 */
			public function __call(string $name, array $args): never {
				throw new RuntimeException('store locked');
			}
		};
		$listener = $this->listener(objectService: $store);
		$this->window->expects($this->never())->method('cancel');
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringStartsWith(prefix: 'Dossiq routing: the acceptance of a routed case could not be stamped: '));

		$listener->handle(event: $this->firstMove());
	}//end testFailingStampIsLogged()
}//end class
