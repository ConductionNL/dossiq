<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\BulkActionRegistrationListener;
use OCA\Dossiq\Listener\Registrar\BulkActionRegistrar;
use OCA\OpenRegister\Event\BulkActionRegistrationEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\FunctionShadow;

/**
 * Where OpenRegister publishes its bulk-action registration event, dossiq
 * listens to it to offer its case bulk actions.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\BulkActionRegistrar::class)]
class BulkActionRegistrarTest extends TestCase {
	use RecordsRegistrations;

	public function testTheBulkActionListenerJoinsOpenRegistersRegistrationEvent(): void {
		self::assertTrue(class_exists(BulkActionRegistrationEvent::class), 'OpenRegister publishes the event in this test run');

		(new BulkActionRegistrar())->register(context: $this->recordingContext());

		self::assertSame([[BulkActionRegistrationEvent::class, BulkActionRegistrationListener::class, 0]], $this->listeners);
		self::assertSame([], $this->services);
	}//end testTheBulkActionListenerJoinsOpenRegistersRegistrationEvent()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Without OpenRegister's bulk action event no listener is registered.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegistersEventNothingIsRegistered(): void {
		FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === BulkActionRegistrationEvent::class ? false : \class_exists($class, $autoload)));

		(new BulkActionRegistrar())->register(context: $this->recordingContext());

		self::assertSame([], $this->listeners);
		self::assertSame([], $this->services);
	}//end testWithoutOpenRegistersEventNothingIsRegistered()
}//end class
