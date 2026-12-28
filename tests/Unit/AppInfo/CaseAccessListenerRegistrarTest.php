<?php

/**
 * The case reassign guard is bound to the update before and after the save.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-case-with-private-records-changes-hands-only-through-a-supervisor-req-cra-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PreSaveBlock;
use OCA\Dossiq\Listener\Registrar\SubsystemListenerRegistrars;
use OCA\Dossiq\Listener\CaseDecisionAccessListener;
use OCA\Dossiq\Listener\CaseReassignGuardListener;
use OCA\Dossiq\Listener\CaseHandleVerbListener;
use OCA\Dossiq\Listener\CaseTypeRightsRowsListener;
use OCA\Dossiq\Listener\CaseTypeFieldRolesWithdrawListener;
use OCA\Dossiq\Listener\CaseTypeRightsSourcesListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseAccessListenerRegistrar::class)]
class CaseAccessListenerRegistrarTest extends TestCase {

	/**
	 * The guard hears the update before and after the save.
	 *
	 * @return void
	 */
	public function testTheGuardHearsTheUpdateBeforeAndAfterTheSave(): void {
		$registered = [];
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new CaseAccessListenerRegistrar())->register(context: $context);

		// The pre-save guard is subscribed at boot in the pre-save block.
		self::assertTrue(PreSaveBlock::holds(event: 'OCA\OpenRegister\Event\ObjectUpdatingEvent', listener: CaseReassignGuardListener::class));
		self::assertSame(
			expected: [
				['OCA\OpenRegister\Event\ObjectUpdatedEvent', CaseReassignGuardListener::class],
				['OCA\OpenRegister\Event\DecisionChangeRequestedEvent', CaseDecisionAccessListener::class],
				['OCA\OpenRegister\Event\DecisionVisibilityRequestedEvent', CaseDecisionAccessListener::class],
				['OCA\OpenRegister\Event\MatrixRowsRequestedEvent', CaseTypeRightsRowsListener::class],
				['OCA\OpenRegister\Event\PermissionsDeclaringEvent', CaseHandleVerbListener::class],
				['OCA\OpenRegister\Event\ObjectCreatedEvent', CaseTypeRightsSourcesListener::class],
				['OCA\OpenRegister\Event\ObjectUpdatedEvent', CaseTypeRightsSourcesListener::class],
				['OCA\OpenRegister\Event\ObjectDeletedEvent', CaseTypeRightsSourcesListener::class],
				['OCA\OpenRegister\Event\ObjectDeletedEvent', CaseTypeFieldRolesWithdrawListener::class],
			],
			actual: $registered
		);
	}//end testTheGuardHearsTheUpdateBeforeAndAfterTheSave()

	/**
	 * The app registrar calls it.
	 *
	 * @return void
	 */
	public function testTheAppRegistrarCallsIt(): void {
		$source = (string)file_get_contents((new \ReflectionClass(SubsystemListenerRegistrars::class))->getFileName());

		self::assertStringContainsString(needle: '(new CaseAccessListenerRegistrar())->register(context: $context);', haystack: $source);
	}//end testTheAppRegistrarCallsIt()
}//end class
