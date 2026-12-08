<?php

/**
 * The other instance's token calls on the activity stream, with no session.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseCollaborationService;
use OCA\Dossiq\Service\Sharing\TokenHolderScope;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TenantAuditTrailService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * An object service that answers an anonymous caller the way OpenRegister did between two
 * live instances (dossiq#1296): outside the system scope a find throws, a list is empty
 * and nothing is saved. Inside it everything is reachable.
 */
final class CthAnonymousObjectService {
	/** @var array<string, array<string, mixed>> */
	public array $store = [];

	public int $systemRuns = 0;

	private bool $inSystemScope = false;

	private int $autoId = 1;

	public function runAsSystem(callable $operation): mixed {
		$this->systemRuns++;
		$this->inSystemScope = true;
		try {
			return $operation();
		} finally {
			$this->inSystemScope = false;
		}
	}

	public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): mixed {
		if ($this->inSystemScope === false || isset($this->store[$id]) === false) {
			throw new DoesNotExistException('Object with identifier ' . $id . ' not found in the object index');
		}

		return $this->store[$id];
	}

	public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
		if ($this->inSystemScope === false) {
			return [];
		}

		$federatedShareId = ($config['filters']['federatedShareId'] ?? null);
		return array_values(
			array_filter(
				$this->store,
				static fn (array $row): bool => ($row['federatedShareId'] ?? null) === $federatedShareId
			)
		);
	}

	public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
		if ($this->inSystemScope === false) {
			throw new \RuntimeException('anonymous write refused');
		}

		$object['id'] = ($object['id'] ?? ('activity-' . $this->autoId++));
		$this->store[$object['id']] = $object;
		return $object;
	}
}

/**
 * A federated share row as OpenRegister's mapper answers it for a token.
 */
final class CthShareRow {
	public function __construct(private string $objectUri) {
	}

	public function getDirection(): string {
		return 'outgoing';
	}

	public function getStatus(): string {
		return 'accepted';
	}

	public function getObjectUri(): string {
		return $this->objectUri;
	}

	public function getSharedWith(): string {
		return 'admin@partner.example';
	}
}

/**
 * The remote activity calls run for the holder of a token bound to its share.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
 */
class CaseCollaborationTokenHolderTest extends TestCase {
	private CthAnonymousObjectService $objects;

	private CaseCollaborationService $service;

	protected function setUp(): void {
		$this->objects = new CthAnonymousObjectService();
		$this->objects->store['share-1'] = ['id' => 'share-1', 'caseId' => 'case-1', 'status' => 'active'];

		$mapper = new class {
			public function findByToken(string $token): CthShareRow {
				if ($token !== 'tok-1') {
					throw new \RuntimeException('not found');
				}

				return new CthShareRow(objectUri: 'share-1');
			}
		};

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => '1',
				'case_federated_share_schema' => '3',
				'case_federated_activity_schema' => '4',
				default => '',
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\ObjectService' => $this->objects,
				'OCA\OpenRegister\Db\FederatedShareMapper' => $mapper,
				default => throw new \RuntimeException('unexpected container lookup: ' . $id),
			}
		);

		$this->service = new CaseCollaborationService(
			settingsService: $settings,
			appManager: $appManager,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			tenantAuditTrail: $this->createMock(TenantAuditTrailService::class),
		);
	}

	/**
	 * A post through the token reaches the share and is stored, though the caller has no session.
	 */
	public function testARemotePostIsStoredForTheTokenHolder(): void {
		$result = $this->service->postRemoteActivity('tok-1', 'share-1', 'Advice from the partner');

		self::assertArrayNotHasKey('error', $result);
		self::assertSame('remote', $result['entries'][0]['actorType']);
		self::assertSame('admin@partner.example', $result['entries'][0]['cloudId']);
		self::assertSame(1, $this->objects->systemRuns);
	}

	/**
	 * The token holder reads the stream it posted to; as the anonymous caller it read empty.
	 */
	public function testARemoteListReadsTheStream(): void {
		$this->service->postRemoteActivity('tok-1', 'share-1', 'first');
		$this->service->postRemoteActivity('tok-1', 'share-1', 'second');

		$result = $this->service->listRemoteActivity('tok-1', 'share-1');

		self::assertSame(['first', 'second'], array_column($result['entries'], 'message'));
	}

	/**
	 * A token is checked before any scope: a token for another share gets nothing.
	 */
	public function testAMismatchedTokenNeverReachesTheSystemScope(): void {
		$result = $this->service->postRemoteActivity('tok-1', 'share-2', 'not mine');

		self::assertSame(['error' => 'Invalid, unauthorized or revoked federated share token'], $result);
		self::assertSame(0, $this->objects->systemRuns);
	}

	/**
	 * A share OpenRegister does not hold is "not found", not an exception out of the controller.
	 */
	public function testAShareThatIsGoneIsNotFound(): void {
		unset($this->objects->store['share-1']);

		self::assertSame(
			['error' => 'Federated share not found'],
			$this->service->postRemoteActivity('tok-1', 'share-1', 'too late')
		);
	}

	/**
	 * Without runAsSystem() on the object service the operation runs as it is.
	 */
	public function testTheScopeRunsDirectlyOnAnOlderOpenRegister(): void {
		self::assertSame('ran', TokenHolderScope::run(objectService: new \stdClass(), operation: static fn (): string => 'ran'));
	}
}
