<?php

/**
 * Unit tests for ExampleSetInstalledListener.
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
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-records-grants-are-made-after-an-example-set-req-cra-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event {

	if (class_exists(ExampleSetInstalledEvent::class) === false) {
		/**
		 * The shape of OpenRegister's event, for an OpenRegister checkout that predates it.
		 */
		class ExampleSetInstalledEvent extends \OCP\EventDispatcher\Event {
			/**
			 * Constructor.
			 *
			 * @param string             $set  The set.
			 * @param array<int, string> $apps The apps.
			 * @param bool               $ok   Whether it arrived whole.
			 */
			public function __construct(private readonly string $set, private readonly array $apps, private readonly bool $ok) {
				parent::__construct();
			}

			/**
			 * The set.
			 *
			 * @return string
			 */
			public function getSet(): string {
				return $this->set;
			}

			/**
			 * Whether the app brought a fragment.
			 *
			 * @param string $app The app.
			 *
			 * @return bool
			 */
			public function brought(string $app): bool {
				return in_array($app, $this->apps, true);
			}
		}
	}
}

namespace OCA\Dossiq\Tests\Unit\Listener {

	use OCA\Dossiq\Kernel\Contracts\CaseRecordGrantsBackfillInterface;
	use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
	use OCA\Dossiq\Listener\ExampleSetInstalledListener;
	use OCA\Dossiq\Service\Access\CaseRecordLookup;
	use OCA\OpenRegister\Event\ExampleSetInstalledEvent;
	use OCP\EventDispatcher\Event;
	use PHPUnit\Framework\MockObject\MockObject;
	use PHPUnit\Framework\TestCase;
	use Psr\Log\LoggerInterface;
	use RuntimeException;

	/**
	 * After a set with a dossiq fragment: grants reconciled, tenants anchored.
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-records-grants-are-made-after-an-example-set-req-cra-013
	 */
	class ExampleSetInstalledListenerTest extends TestCase {

		/**
		 * The reconcile walk.
		 *
		 * @var CaseRecordGrantsBackfillInterface&MockObject
		 */
		private CaseRecordGrantsBackfillInterface&MockObject $grants;

		/**
		 * The tenant service.
		 *
		 * @var TenantServiceInterface&MockObject
		 */
		private TenantServiceInterface&MockObject $tenants;

		/**
		 * The rows each tenant schema answers.
		 *
		 * @var array<string, list<array<string, mixed>>>
		 */
		private array $rows = [];

		/**
		 * The listener under test.
		 *
		 * @var ExampleSetInstalledListener
		 */
		private ExampleSetInstalledListener $listener;

		/**
		 * Wire the listener.
		 *
		 * @return void
		 */
		protected function setUp(): void {
			$this->grants = $this->createMock(originalClassName: CaseRecordGrantsBackfillInterface::class);
			$this->tenants = $this->createMock(originalClassName: TenantServiceInterface::class);
			$lookup = $this->createMock(originalClassName: CaseRecordLookup::class);
			$lookup->method('everyRowOf')->willReturnCallback(
				function (string $schema): array {
					if ($schema === 'tenantQuota') {
						throw new RuntimeException('unreadable');
					}

					return ($this->rows[$schema] ?? []);
				}
			);
			$this->listener = new ExampleSetInstalledListener(
				grants: $this->grants,
				tenants: $this->tenants,
				lookup: $lookup,
				logger: $this->createMock(originalClassName: LoggerInterface::class),
			);
		}//end setUp()

		/**
		 * A set with a dossiq fragment reconciles once and anchors each named tenant once.
		 *
		 * @return void
		 */
		public function testASetWithADossiqFragmentReconcilesAndAnchorsEachTenantOnce(): void {
			$this->rows = [
				'tenantMandate' => [['tenantRef' => 'org-waterland'], ['tenantRef' => 'org-waterland']],
				'tenantBillingEvent' => [['tenantRef' => 'org-waterland'], ['tenantRef' => 'org-zuidwaard'], ['eventType' => 'no tenant']],
			];
			$this->grants->expects($this->once())->method('run')->willReturn(['status' => 'reconciled', 'cases' => 3, 'granted' => 21]);
			$anchored = [];
			$this->tenants->method('ensureAuditAnchor')->willReturnCallback(
				function (string $organisationUuid) use (&$anchored): bool {
					$anchored[] = $organisationUuid;
					return true;
				}
			);

			$this->listener->handle(event: new ExampleSetInstalledEvent(set: 'zuiddrecht', apps: ['openregister', 'dossiq'], ok: true));

			$this->assertSame(
				expected: ['org-waterland', 'org-zuidwaard'],
				actual: $anchored,
				message: 'each tenant once; an unreadable schema is skipped, not fatal'
			);
		}//end testASetWithADossiqFragmentReconcilesAndAnchorsEachTenantOnce()

		/**
		 * A set without a dossiq fragment is left alone.
		 *
		 * @return void
		 */
		public function testASetWithoutADossiqFragmentDoesNothing(): void {
			$this->grants->expects($this->never())->method('run');
			$this->tenants->expects($this->never())->method('ensureAuditAnchor');

			$this->listener->handle(event: new ExampleSetInstalledEvent(set: 'zuidwaard', apps: ['openregister'], ok: true));
		}//end testASetWithoutADossiqFragmentDoesNothing()

		/**
		 * Another event is ignored.
		 *
		 * @return void
		 */
		public function testAnotherEventIsIgnored(): void {
			$this->grants->expects($this->never())->method('run');

			$this->listener->handle(event: new Event());
		}//end testAnotherEventIsIgnored()

		/**
		 * A failing reconcile still anchors the tenants.
		 *
		 * @return void
		 */
		public function testAFailingReconcileStillAnchorsTheTenants(): void {
			$this->rows = ['tenantMandate' => [['tenantRef' => 'org-waterland']]];
			$this->grants->method('run')->willThrowException(new RuntimeException('no service account'));
			$this->tenants->expects($this->once())->method('ensureAuditAnchor')->with('org-waterland');

			$this->listener->handle(event: new ExampleSetInstalledEvent(set: 'zuiddrecht', apps: ['dossiq'], ok: false));
		}//end testAFailingReconcileStillAnchorsTheTenants()
	}//end class
}
