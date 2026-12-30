<?php

/**
 * The pre-persist immutability guards are registered, the delivered Woo set's among them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-delivered-set/spec.md#requirement-a-frozen-set-and-its-assessments-refuse-change-req-wds-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar;
use OCA\Dossiq\Listener\DisclosureDeliveredSetGuard;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\PreSaveBlockRows;

#[CoversClass(\OCA\Dossiq\Listener\Registrar\ImmutabilityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseActivityListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseLinkListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseRequesterListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ContactListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DocumentListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ForfeitInvoiceListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeFormListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\OnboardingListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PersonListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DisclosureListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CacheInvalidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\CaseTypeIntakeListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\DeleteGuardListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\IntakeValidationListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TenderListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\TemplateAndLayerListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class ImmutabilityListenerRegistrarTest extends TestCase {

	/**
	 * The delivered set guard listens to both pre-persist events, the only ones that can refuse.
	 *
	 * @return void
	 */
	public function testTheDeliveredSetGuardIsRegistered(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[$event][] = $listener;
			}
		);

		(new ImmutabilityListenerRegistrar())->register(context: $context);

		$this->assertContains(needle: DisclosureDeliveredSetGuard::class, haystack: PreSaveBlockRows::withBlock(registered: $registered, event: 'OCA\OpenRegister\Event\ObjectUpdatingEvent'));
		$this->assertContains(needle: DisclosureDeliveredSetGuard::class, haystack: ($registered['OCA\OpenRegister\Event\ObjectDeletingEvent'] ?? []));
		$this->assertNotContains(needle: DisclosureDeliveredSetGuard::class, haystack: ($registered['OCA\OpenRegister\Event\ObjectUpdatedEvent'] ?? []));
	}//end testTheDeliveredSetGuardIsRegistered()

	/**
	 * Every guard that hears a delete also hears a move out of the register, in all three registrars.
	 *
	 * @return void
	 */
	public function testEveryDeleteGuardAlsoHearsAMove(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[$event][] = $listener;
			}
		);

		(new ImmutabilityListenerRegistrar())->register(context: $context);
		(new \OCA\Dossiq\Listener\Registrar\ObjectListenerRegistrar())->register(context: $context);
		(new \OCA\Dossiq\Listener\Registrar\ReviewListenerRegistrar())->register(context: $context);

		$deleting = array_unique($registered['OCA\OpenRegister\Event\ObjectDeletingEvent'] ?? []);
		$this->assertNotSame([], $deleting);
		$this->assertSame([], array_values(array_diff($deleting, ($registered['OCA\OpenRegister\Event\ObjectLeavingEvent'] ?? []))));
	}//end testEveryDeleteGuardAlsoHearsAMove()
}//end class
