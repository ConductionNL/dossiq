<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Support;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\CasePortalThemeListener;
use OCA\Dossiq\Listener\CaseTypeExtensionStampListener;
use OCA\Dossiq\Listener\CaseTypeStatusActionKeysListener;
use OCA\Dossiq\Listener\Support\CaseTypeReadingListener;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The shared constructor hands its three dependencies to the listener that extends it.
 */
final class CaseTypeReadingListenerTest extends TestCase {

	public function testAListenerReceivesTheThreeDependencies(): void {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$resolver = $this->createMock(CaseTypeResolverInterface::class);
		$logger   = $this->createMock(LoggerInterface::class);

		$listener = new class ($settings, $resolver, $logger) extends CaseTypeReadingListener {
			/**
			 * @return array{0: SettingsServiceInterface, 1: CaseTypeResolverInterface, 2: LoggerInterface}
			 */
			public function dependencies(): array {
				return [$this->settingsService, $this->resolver, $this->logger];
			}

			public function handle(Event $event): void {
			}
		};

		$this->assertInstanceOf(IEventListener::class, $listener);
		$this->assertSame([$settings, $resolver, $logger], $listener->dependencies());
	}

	public function testTheMergedListenersExtendIt(): void {
		foreach ([CaseTypeStatusActionKeysListener::class, CaseTypeExtensionStampListener::class, CasePortalThemeListener::class] as $class) {
			$this->assertTrue(is_subclass_of($class, CaseTypeReadingListener::class), $class);
		}
	}
}//end class
