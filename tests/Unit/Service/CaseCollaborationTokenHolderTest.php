<?php

/**
 * The other instance's token calls on the activity stream, with no session.
 *
 * @category Test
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseCollaborationService;
use OCA\Dossiq\Service\FederatedActivityStore;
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
 * live instances (dossiq#1296): outside the system scope a find throws, a list is empty and
 * a save is refused. Inside it everything is reachable.
 */
final class CthAnonymousObjectService {
	/**
	 * The stored objects by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $store = [];

	/**
	 * How many operations ran in the system scope.
	 *
	 * @var integer
	 */
	public int $systemRuns = 0;

	/**
	 * Whether an operation runs in the system scope right now.
	 *
	 * @var boolean
	 */
	private bool $inSystemScope = false;

	/**
	 * The next id a new object gets.
	 *
	 * @var integer
	 */
	private int $autoId = 1;

	/**
	 * OpenRegister's system scope, recorded.
	 *
	 * @param callable $operation The operation.
	 *
	 * @return mixed What it returns.
	 */
	public function runAsSystem(callable $operation): mixed {
		$this->systemRuns++;
		$this->inSystemScope = true;
		try {
			return $operation();
		} finally {
			$this->inSystemScope = false;
		}
	}//end runAsSystem()

	/**
	 * One object, reachable only in the system scope.
	 *
	 * @param string                 $id            The object id.
	 * @param ObjectFindOptions|null $options       The register and schema.
	 * @param boolean                $_rbac         Unused.
	 * @param boolean                $_multitenancy Unused.
	 *
	 * @return mixed The object.
	 *
	 * @throws DoesNotExistException Outside the system scope, or for an id it does not hold.
	 */
	public function find(string $id, ?ObjectFindOptions $options=null, bool $_rbac=true, bool $_multitenancy=true): mixed {
		if ($this->inSystemScope === false || isset($this->store[$id]) === false) {
			throw new DoesNotExistException(msg: 'Object with identifier ' . $id . ' not found in the object index');
		}

		return $this->store[$id];
	}//end find()

	/**
	 * The activity objects of one share, none outside the system scope.
	 *
	 * @param array<string, mixed> $config        The filters.
	 * @param boolean              $_rbac         Unused.
	 * @param boolean              $_multitenancy Unused.
	 *
	 * @return array<int, array<string, mixed>> The matches.
	 */
	public function findAll(array $config, bool $_rbac=true, bool $_multitenancy=true): array {
		if ($this->inSystemScope === false) {
			return [];
		}

		$shareId = ($config['filters']['federatedShareId'] ?? null);
		return array_values(
			array_filter(
				$this->store,
				static fn (array $row): bool => ($row['federatedShareId'] ?? null) === $shareId
			)
		);
	}//end findAll()

	/**
	 * Store an object, refused outside the system scope.
	 *
	 * @param array<string, mixed> $object        The object.
	 * @param ObjectSaveOptions    $options       Unused.
	 * @param boolean              $_rbac         Unused.
	 * @param boolean              $_multitenancy Unused.
	 *
	 * @return array<string, mixed> The stored object.
	 *
	 * @throws \RuntimeException Outside the system scope.
	 */
	public function saveObject(array $object, ObjectSaveOptions $options=new ObjectSaveOptions(), bool $_rbac=true, bool $_multitenancy=true): array {
		if ($this->inSystemScope === false) {
			throw new \RuntimeException(message: 'anonymous write refused');
		}

		$object['id'] = ($object['id'] ?? ('activity-' . $this->autoId++));
		$this->store[$object['id']] = $object;
		return $object;
	}//end saveObject()
}//end class

/**
 * A federated share row as OpenRegister's mapper answers it for a token.
 */
final class CthShareRow {
	/**
	 * Constructor.
	 *
	 * @param string $objectUri The object the share names.
	 */
	public function __construct(private string $objectUri) {
	}//end __construct()

	/**
	 * The direction.
	 *
	 * @return string
	 */
	public function getDirection(): string {
		return 'outgoing';
	}//end getDirection()

	/**
	 * The status.
	 *
	 * @return string
	 */
	public function getStatus(): string {
		return 'accepted';
	}//end getStatus()

	/**
	 * The object the share names.
	 *
	 * @return string
	 */
	public function getObjectUri(): string {
		return $this->objectUri;
	}//end getObjectUri()

	/**
	 * Who it is shared with.
	 *
	 * @return string
	 */
	public function getSharedWith(): string {
		return 'admin@partner.example';
	}//end getSharedWith()
}//end class

/**
 * The remote activity calls run for the holder of a token bound to its share.
 *
 * @spec openspec/specs/federated-case-collaboration/spec.md#a-remote-org-posts-an-activity-entry-via-its-scoped-token
 */
class CaseCollaborationTokenHolderTest extends TestCase {
	/**
	 * The object service as an anonymous caller meets it.
	 *
	 * @var CthAnonymousObjectService
	 */
	private CthAnonymousObjectService $objects;

	/**
	 * The service under test.
	 *
	 * @var CaseCollaborationService
	 */
	private CaseCollaborationService $service;

	/**
	 * One share, one token for it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new CthAnonymousObjectService();
		$this->objects->store['share-1'] = ['id' => 'share-1', 'caseId' => 'case-1', 'status' => 'active'];

		$mapper = new class {
			/**
			 * The share a token was minted for.
			 *
			 * @param string $token The token.
			 *
			 * @return CthShareRow
			 *
			 * @throws \RuntimeException For an unknown token.
			 */
			public function findByToken(string $token): CthShareRow {
				if ($token !== 'tok-1') {
					throw new \RuntimeException(message: 'not found');
				}

				return new CthShareRow(objectUri: 'share-1');
			}//end findByToken()
		};

		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->willReturn(value: true);

		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			callback: static fn (string $key): string => match ($key) {
				'register' => '1',
				'case_federated_share_schema' => '3',
				'case_federated_activity_schema' => '4',
				default => '',
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			callback: fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\ObjectService' => $this->objects,
				'OCA\OpenRegister\Db\FederatedShareMapper' => $mapper,
				default => throw new \RuntimeException(message: 'unexpected container lookup: ' . $id),
			}
		);

		$this->service = new CaseCollaborationService(
			settingsService: $settings,
			appManager: $appManager,
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			tenantAuditTrail: $this->createMock(originalClassName: TenantAuditTrailService::class),
		);
	}//end setUp()

	/**
	 * A post through the token reaches the share and is stored, though the caller has no session.
	 *
	 * @return void
	 */
	public function testARemotePostIsStoredForTheTokenHolder(): void {
		$result = $this->service->postRemoteActivity(shareToken: 'tok-1', federatedShareId: 'share-1', message: 'Advice from the partner');

		self::assertArrayNotHasKey(key: 'error', array: $result);
		self::assertSame(expected: 'remote', actual: $result['entries'][0]['actorType']);
		self::assertSame(expected: 'admin@partner.example', actual: $result['entries'][0]['cloudId']);
		self::assertSame(expected: 1, actual: $this->objects->systemRuns);
	}//end testARemotePostIsStoredForTheTokenHolder()

	/**
	 * The token holder reads the stream it posted to; as the anonymous caller it read empty.
	 *
	 * @return void
	 */
	public function testARemoteListReadsTheStream(): void {
		$this->service->postRemoteActivity(shareToken: 'tok-1', federatedShareId: 'share-1', message: 'first');
		$this->service->postRemoteActivity(shareToken: 'tok-1', federatedShareId: 'share-1', message: 'second');

		$result = $this->service->listRemoteActivity(shareToken: 'tok-1', federatedShareId: 'share-1');

		self::assertSame(expected: ['first', 'second'], actual: array_column($result['entries'], 'message'));
	}//end testARemoteListReadsTheStream()

	/**
	 * A token is checked before any scope: a token for another share gets nothing.
	 *
	 * @return void
	 */
	public function testAMismatchedTokenNeverReachesTheSystemScope(): void {
		$result = $this->service->postRemoteActivity(shareToken: 'tok-1', federatedShareId: 'share-2', message: 'not mine');

		self::assertSame(expected: ['error' => 'Invalid, unauthorized or revoked federated share token'], actual: $result);
		self::assertSame(expected: 0, actual: $this->objects->systemRuns);
	}//end testAMismatchedTokenNeverReachesTheSystemScope()

	/**
	 * A share OpenRegister does not hold is "not found", not an exception out of the controller.
	 *
	 * @return void
	 */
	public function testAShareThatIsGoneIsNotFound(): void {
		unset($this->objects->store['share-1']);

		self::assertSame(
			expected: ['error' => 'Federated share not found'],
			actual: $this->service->postRemoteActivity(shareToken: 'tok-1', federatedShareId: 'share-1', message: 'too late')
		);
	}//end testAShareThatIsGoneIsNotFound()

	/**
	 * Without runAsSystem() on the object service the operation runs as it is.
	 *
	 * @return void
	 */
	public function testTheScopeRunsDirectlyOnAnOlderOpenRegister(): void {
		$store = new FederatedActivityStore(objectService: new \stdClass(), register: '1', shareSchema: '3', activitySchema: '4');

		self::assertSame(expected: 'ran', actual: $store->runAsTokenHolder(operation: static fn (): string => 'ran'));
	}//end testTheScopeRunsDirectlyOnAnOlderOpenRegister()
}//end class
