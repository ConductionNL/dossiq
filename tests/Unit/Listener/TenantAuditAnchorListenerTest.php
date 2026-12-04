<?php

/**
 * Unit tests for TenantAuditAnchorListener.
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
 * @spec openspec/specs/tenant-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Listener\TenantAuditAnchorListener;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A created record that names a tenant makes sure the tenant's audit anchor exists.
 *
 * @spec openspec/specs/tenant-compliance/spec.md
 */
class TenantAuditAnchorListenerTest extends TestCase {

	/**
	 * The tenant service.
	 *
	 * @var TenantServiceInterface&MockObject
	 */
	private TenantServiceInterface&MockObject $tenants;

	/**
	 * The listener under test.
	 *
	 * @var TenantAuditAnchorListener
	 */
	private TenantAuditAnchorListener $listener;

	/**
	 * Wire the listener.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->tenants = $this->createMock(originalClassName: TenantServiceInterface::class);
		$this->listener = new TenantAuditAnchorListener(
			tenants: $this->tenants,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
	}//end setUp()

	/**
	 * A created event for a record with the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function created(array $data): ObjectCreatedEvent {
		$entity = new ObjectEntity();
		$entity->setObject($data);

		return new ObjectCreatedEvent($entity);
	}//end created()

	/**
	 * A billing event naming a tenant ensures that tenant's anchor, once per process.
	 *
	 * @return void
	 */
	public function testARecordNamingATenantEnsuresItsAnchorOnce(): void {
		$this->tenants->expects($this->once())->method('ensureAuditAnchor')->with('org-waterland')->willReturn(true);

		$this->listener->handle(event: $this->created(data: ['tenantRef' => 'org-waterland', 'eventType' => 'case_created']));
		$this->listener->handle(event: $this->created(data: ['tenantRef' => 'org-waterland', 'eventType' => 'subscription_fee']));
	}//end testARecordNamingATenantEnsuresItsAnchorOnce()

	/**
	 * A record that names no tenant ensures nothing.
	 *
	 * @return void
	 */
	public function testARecordWithoutATenantEnsuresNothing(): void {
		$this->tenants->expects($this->never())->method('ensureAuditAnchor');

		$this->listener->handle(event: $this->created(data: ['title' => 'Dakkapel']));
	}//end testARecordWithoutATenantEnsuresNothing()

	/**
	 * An update counts too: an example set's install reaches dossiq as updates.
	 *
	 * @return void
	 */
	public function testAnUpdateEnsuresTheAnchor(): void {
		$this->tenants->expects($this->once())->method('ensureAuditAnchor')->with('org-waterland');
		$entity = new ObjectEntity();
		$entity->setObject(['tenantRef' => 'org-waterland']);

		$this->listener->handle(event: new ObjectUpdatedEvent(newObject: $entity, oldObject: null));
	}//end testAnUpdateEnsuresTheAnchor()

	/**
	 * A failing anchor write never fails the record's save.
	 *
	 * @return void
	 */
	public function testAFailingAnchorDoesNotFailTheSave(): void {
		$this->tenants->method('ensureAuditAnchor')->willThrowException(new RuntimeException('down'));

		$this->listener->handle(event: $this->created(data: ['tenantRef' => 'org-waterland']));
		$this->addToAssertionCount(count: 1);
	}//end testAFailingAnchorDoesNotFailTheSave()
}//end class
