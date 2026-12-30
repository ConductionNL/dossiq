<?php

/**
 * Unit tests for the notification contract registrar.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Notification;

use OCA\Dossiq\Kernel\Contracts\NotifierInterface;
use OCA\Dossiq\Notification\NotificationContractRegistrar;
use OCA\Dossiq\Notification\Notifier;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Notification\NotificationContractRegistrar::class)]
class NotificationContractRegistrarTest extends TestCase {

	/**
	 * The kernel notifier contract resolves to Notifier, and Notifier is registered with the bell menu.
	 *
	 * @return void
	 */
	public function testRegistersTheNotifierAliasAndService(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerServiceAlias')->with(NotifierInterface::class, Notifier::class);
		$context->expects($this->once())->method('registerNotifierService')->with(Notifier::class);

		(new NotificationContractRegistrar())->register(context: $context);
	}//end testRegistersTheNotifierAliasAndService()
}//end class
