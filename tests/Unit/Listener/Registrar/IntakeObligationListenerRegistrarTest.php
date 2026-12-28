<?php

/**
 * The intake obligation listener is registered on creation and on the draft being sent.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-obligations-placed-at-intake/specs/obligations-placed-at-intake/spec.md#requirement-a-case-opened-with-intake-obligations-waits-on-them
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Registrar;

use OCA\Dossiq\Listener\IntakeObligationListener;
use OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Listener\Registrar\IntakeObligationListenerRegistrar::class)]
class IntakeObligationListenerRegistrarTest extends TestCase {

	/**
	 * A case created directly and a draft sent both reach the listener.
	 *
	 * @return void
	 */
	public function testBothIntakeMomentsReachTheListener(): void {
		$registered = [];
		$context    = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new IntakeObligationListenerRegistrar())->register(context: $context);

		$this->assertSame(
			expected: [
				['OCA\\OpenRegister\\Event\\ObjectCreatedEvent', IntakeObligationListener::class],
				['OCA\\OpenRegister\\Event\\ObjectActivatedEvent', IntakeObligationListener::class],
			],
			actual: $registered
		);
	}//end testBothIntakeMomentsReachTheListener()
}//end class
