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
	 * @param object|null $mapper            The audit trail mapper, or null to fail resolving it.
	 * @param bool        $withObjectService Whether the container resolves OpenRegister's object service.
	 *
	 * @return TenantAuditTrailService
	 */
	private function service(?object $mapper, bool $withObjectService=true): TenantAuditTrailService {
		$this->logger = $this->createMock(LoggerInterface::class);
		$appManager = $this->createMock(IAppManager::class);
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

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($mapper, $objectService, $withObjectService): object {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService' && $withObjectService === true) {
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

	/**
	 * An anchor that cannot be read is logged with its schema, id and cause, and no row is written.
	 *
	 * @return void
	 */
	public function testAnUnreadableAnchorIsLoggedWithItsCause(): void {
		$mapper = new class {
			/**
			 * Never reached: there is no anchor to write on.
			 *
			 * @param ObjectAuditEvent $event The event.
			 *
			 * @return object
			 */
			public function recordObjectEvent(ObjectAuditEvent $event): object {
				throw new RuntimeException('must not be written for ' . $event->action);
			}
		};
		$service = $this->service(mapper: $mapper, withObjectService: false);
		$logged = [];
		$this->logger->method('error')->willReturnCallback(
			static function (string $message, array $context = []) use (&$logged): void {
				$logged[$message] = $context;
			}
		);

		$entry = $service->emit(payload: ['action' => 'case.create', 'tenantId' => 'tenant-1']);

		$this->assertFalse(condition: $entry['persisted']);
		$messages = array_keys($logged);
		$this->assertStringStartsWith('Dossiq AUDIT: could not resolve ', $messages[0]);
		$this->assertSame('tenant-1', $logged[$messages[0]]['id']);
		$this->assertSame('no service OCA\\OpenRegister\\Service\\ObjectService', $logged[$messages[0]]['exception']);
		$this->assertNotSame('', $logged[$messages[0]]['schema']);
	}//end testAnUnreadableAnchorIsLoggedWithItsCause()
}//end class
