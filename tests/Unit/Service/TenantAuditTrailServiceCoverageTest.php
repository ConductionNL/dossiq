<?php

/**
 * TenantAuditTrailService failure-path tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/tenant-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\TenantAuditTrailService;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A durable audit row that cannot be written is reported, never thrown.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\TenantAuditTrailService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectAuditEvents::class)]
class TenantAuditTrailServiceCoverageTest extends TestCase {

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service over a container answering `$mapper` (or throwing when it is null).
	 *
	 * @param object|null $mapper The audit trail mapper, or null to fail resolving it.
	 *
	 * @return TenantAuditTrailService
	 */
	private function service(?object $mapper): TenantAuditTrailService {
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);

		$objectService = new class {
			/**
			 * Find a tenant entity.
			 *
			 * @param string                 $id             The id.
			 * @param ObjectFindOptions|null $options        The register and schema.
			 * @param bool                   $_rbac          Whether RBAC applies.
			 * @param bool                   $_multitenancy  Whether multitenancy applies.
			 *
			 * @return ObjectEntity
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$entity = new ObjectEntity();
				$entity->setUuid($id);
				return $entity;
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($mapper, $objectService): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}

				if ($id === 'OCA\\OpenRegister\\Db\\AuditTrailMapper' && $mapper !== null) {
					return $mapper;
				}

				throw new RuntimeException('no service ' . $id);
			}
		);

		return new TenantAuditTrailService(logger: $this->logger, appManager: $appManager, container: $container);
	}//end service()

	/**
	 * A mapper that throws leaves the entry unpersisted and logs the failure.
	 *
	 * @return void
	 */
	public function testAThrowingWriteIsLoggedAndNotPersisted(): void {
		$mapper = new class {
			/**
			 * Refuse the row.
			 *
			 * @param ObjectAuditEvent $event The event.
			 *
			 * @return object
			 */
			public function recordObjectEvent(ObjectAuditEvent $event): object {
				throw new RuntimeException('trail locked for ' . $event->action);
			}
		};
		$service = $this->service(mapper: $mapper);
		$this->logger->expects($this->once())
			->method('error')
			->with(
				'Dossiq AUDIT: durable audit row failed',
				$this->callback(
					callback: static fn (array $context): bool => $context['exception'] === 'trail locked for procest.tenant.case.create'
						&& $context['tenantId'] === 'tenant-1'
				)
			);

		$entry = $service->emit(payload: ['action' => 'case.create', 'tenantId' => 'tenant-1']);

		$this->assertFalse(condition: $entry['persisted']);
	}//end testAThrowingWriteIsLoggedAndNotPersisted()

	/**
	 * A mapper that does not resolve makes the sink unavailable, and says why.
	 *
	 * @return void
	 */
	public function testAnUnresolvableMapperMakesTheSinkUnavailable(): void {
		$service = $this->service(mapper: null);
		$this->logger->expects($this->once())
			->method('error')
			->with(
				'Dossiq: could not resolve AuditTrailMapper',
				['exception' => 'no service OCA\\OpenRegister\\Db\\AuditTrailMapper']
			);

		$this->assertFalse(condition: $service->auditSinkAvailable());
	}//end testAnUnresolvableMapperMakesTheSinkUnavailable()
}//end class
