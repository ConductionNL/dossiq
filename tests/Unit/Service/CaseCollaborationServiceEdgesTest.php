<?php

/**
 * CaseCollaborationService edge-case unit tests
 *
 * Federated case collaboration fails closed: without OpenRegister, its
 * ObjectService or FederatedShareMapper, without configuration, for an
 * unknown or revoked share, and for a remote token that cannot be read or
 * names another share. Stored rows may come back as entities.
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
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseCollaborationService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TenantAuditTrailService;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of CaseCollaborationService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseCollaborationService::class)]
#[UsesClass(\OCA\Dossiq\Service\FederatedActivityStore::class)]
class CaseCollaborationServiceEdgesTest extends TestCase {

	/**
	 * OpenRegister's object service key.
	 */
	private const OBJECTS = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * OpenRegister's federated share mapper key.
	 */
	private const SHARES = 'OCA\OpenRegister\Db\FederatedShareMapper';

	/**
	 * The share's UUID.
	 */
	private const SHARE_ID = '7c1d2e3f-0000-4000-8000-000000000001';

	/**
	 * The configuration answered by default.
	 *
	 * @var array<string, string>
	 */
	private const CONFIG = ['register' => '5', 'case_federated_share_schema' => '11', 'case_federated_activity_schema' => '12'];

	/**
	 * Log records as "level: message context".
	 *
	 * @var array<int, string>
	 */
	private array $logged = [];

	/**
	 * Audit events emitted.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $audited = [];

	/**
	 * The direction the remote share in testATokenForAnotherShareIsRefused answers.
	 *
	 * @var string
	 */
	public static string $direction = 'outgoing';

	/**
	 * The object URI the remote share in testATokenForAnotherShareIsRefused answers.
	 *
	 * @var string
	 */
	public static string $uri = 'https://zuiddrecht.nl/objects/other-share/';

	/**
	 * The service over the given container services (a Throwable is thrown by get()).
	 *
	 * @param array<string, mixed>  $services  Services by key.
	 * @param array<string, string> $config    The configuration.
	 * @param bool                  $installed Whether OpenRegister is installed.
	 *
	 * @return CaseCollaborationService
	 */
	private function service(array $services, array $config = self::CONFIG, bool $installed = true): CaseCollaborationService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('openregister')->willReturn($installed);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services): mixed {
				$service = ($services[$id] ?? new RuntimeException('not registered: ' . $id));
				if ($service instanceof \Throwable) {
					throw $service;
				}

				return $service;
			}
		);

		$logged = &$this->logged;
		$logger = new class($logged) extends AbstractLogger {
			/**
			 * @param array<int, string> $logged The shared record.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|\Stringable   $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->logged[] = $level . ': ' . $message . ' ' . json_encode($context);
			}
		};

		$audit = $this->createMock(TenantAuditTrailService::class);
		$audited = &$this->audited;
		$audit->method('emit')->willReturnCallback(
			static function (array $event) use (&$audited): array {
				$audited[] = $event;
				return [];
			}
		);

		return new CaseCollaborationService(
			settingsService: $settings,
			appManager: $appManager,
			container: $container,
			logger: $logger,
			tenantAuditTrail: $audit,
		);
	}//end service()

	/**
	 * A serialisable entity holding the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return object
	 */
	private static function entity(array $data): object {
		return new class($data) implements \JsonSerializable {
			/**
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end entity()

	/**
	 * An object service answering the share, the activity search (or throwing) and recording saves.
	 *
	 * @param mixed $share    The share row (null for unknown).
	 * @param mixed $activity The findAll answer, or a Throwable.
	 *
	 * @return object
	 */
	private static function objects(mixed $share, mixed $activity = []): object {
		return new class($share, $activity) {
			/**
			 * The saved objects.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $saved = [];

			/**
			 * @param mixed $share    The share.
			 * @param mixed $activity The activity answer.
			 */
			public function __construct(private mixed $share, private mixed $activity) {
			}

			/**
			 * @param mixed $id   The id.
			 * @param mixed $opts The options.
			 *
			 * @return mixed
			 */
			public function find(mixed $id, mixed $opts = null): mixed {
				return $this->share;
			}

			/**
			 * @param array<string, mixed> $config The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $config): mixed {
				if ($this->activity instanceof \Throwable) {
					throw $this->activity;
				}

				return $this->activity;
			}

			/**
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return object
			 */
			public function saveObject(array $object, mixed $options = null): object {
				$this->saved[] = $object;
				return NextcloudEntityStub::of($object + ['id' => 'activity-1']);
			}
		};
	}//end objects()

	/**
	 * Without OpenRegister, or when its ObjectService cannot be resolved, nothing is posted or listed.
	 *
	 * @return void
	 */
	public function testWithoutTheObjectServiceNothingIsPosted(): void {
		$error = ['error' => 'Federated case collaboration requires the OpenRegister federation leaf'];

		self::assertSame($error, $this->service([], installed: false)->postLocalActivity(self::SHARE_ID, 'lars', 'Hallo'));
		self::assertSame([], $this->service([], installed: false)->listActivity(self::SHARE_ID));
		self::assertSame([], $this->logged);

		self::assertSame($error, $this->service([self::OBJECTS => new RuntimeException('no or')])->postLocalActivity(self::SHARE_ID, 'lars', 'Hallo'));
		self::assertSame(['warning: CaseCollaborationService: ObjectService unavailable {"exception":"no or"}'], $this->logged);
	}//end testWithoutTheObjectServiceNothingIsPosted()

	/**
	 * Every one of the three settings is required.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRegisterRefuses(): void {
		foreach (array_keys(self::CONFIG) as $missing) {
			$config = self::CONFIG;
			$config[$missing] = '';
			self::assertSame(
				['error' => 'Federated case collaboration is not configured'],
				$this->service([self::OBJECTS => self::objects(['status' => 'active'])], config: $config)->postLocalActivity(self::SHARE_ID, 'lars', 'Hallo'),
				$missing
			);
		}
	}//end testAnUnconfiguredRegisterRefuses()

	/**
	 * An unknown share is not found; a revoked share read as an entity refuses.
	 *
	 * @return void
	 */
	public function testUnknownAndRevokedShares(): void {
		self::assertSame(
			['error' => 'Federated share not found'],
			$this->service([self::OBJECTS => self::objects(null)])->postLocalActivity(self::SHARE_ID, 'lars', 'Hallo')
		);

		$objects = self::objects(self::entity(['status' => 'revoked', 'caseId' => 'case-1']));
		self::assertSame(
			['error' => 'This federated share has been revoked'],
			$this->service([self::OBJECTS => $objects])->postLocalActivity(self::SHARE_ID, 'lars', 'Hallo')
		);
		self::assertSame([], $objects->saved);
	}//end testUnknownAndRevokedShares()

	/**
	 * A search that fails counts as no activity yet: a new activity is started for the share's case.
	 *
	 * @return void
	 */
	public function testAFailingActivitySearchStartsANewActivity(): void {
		$objects = self::objects(self::entity(['status' => 'active', 'caseId' => 'case-1']), new RuntimeException('index offline'));

		$result = $this->service([self::OBJECTS => $objects])->postLocalActivity(self::SHARE_ID, 'lars', 'Hallo');

		self::assertSame('activity-1', $result['id']);
		self::assertCount(1, $objects->saved);
		self::assertSame(self::SHARE_ID, $objects->saved[0]['federatedShareId']);
		self::assertSame('case-1', $objects->saved[0]['caseId']);
		self::assertSame('Hallo', $objects->saved[0]['entries'][0]['message']);
		self::assertSame('local', $objects->saved[0]['entries'][0]['actorType']);
		self::assertSame($objects->saved[0]['entries'][0]['createdAt'], $objects->saved[0]['lastActivityAt']);
		$posted = [
			'action' => 'federated_case_activity_posted',
			'anchor' => 'case',
			'actor' => 'lars',
			'role' => 'local',
			'resource' => 'case-1',
			'tenantId' => '',
		];
		self::assertSame(expected: [$posted], actual: $this->audited);
	}//end testAFailingActivitySearchStartsANewActivity()

	/**
	 * An existing activity found as an entity is listed, and an empty search lists nothing.
	 *
	 * @return void
	 */
	public function testActivityFoundAsAnEntityIsListed(): void {
		$entries = [['actor' => 'lars', 'message' => 'Eerste']];
		$objects = self::objects(null, [self::entity(['federatedShareId' => self::SHARE_ID, 'entries' => $entries])]);
		self::assertSame($entries, $this->service([self::OBJECTS => $objects])->listActivity(self::SHARE_ID));

		self::assertSame([], $this->service([self::OBJECTS => self::objects(null, [])])->listActivity(self::SHARE_ID));
	}//end testActivityFoundAsAnEntityIsListed()

	/**
	 * A remote token is refused when the mapper is absent, unresolvable, lacks findByToken, or cannot read the token.
	 *
	 * @return void
	 */
	public function testARemoteTokenFailsClosed(): void {
		$refused = ['error' => 'Invalid, unauthorized or revoked federated share token'];

		self::assertSame($refused, $this->service([], installed: false)->listRemoteActivity('tok', self::SHARE_ID));
		self::assertSame($refused, $this->service([self::SHARES => new \stdClass()])->listRemoteActivity('tok', self::SHARE_ID));

		$throwing = new class {
			/**
			 * @param string $token The token.
			 *
			 * @return object
			 */
			public function findByToken(string $token): object {
				throw new RuntimeException('unknown token');
			}
		};
		self::assertSame($refused, $this->service([self::SHARES => $throwing])->postRemoteActivity('tok', self::SHARE_ID, 'Hallo'));
		self::assertSame([], $this->logged);

		self::assertSame($refused, $this->service([self::SHARES => new RuntimeException('no federation')])->listRemoteActivity('tok', self::SHARE_ID));
		self::assertSame(['warning: CaseCollaborationService: OR FederatedShareMapper unavailable {"exception":"no federation"}'], $this->logged);
	}//end testARemoteTokenFailsClosed()

	/**
	 * A token for an outgoing, live share of another object does not open this share.
	 *
	 * @return void
	 */
	public function testATokenForAnotherShareIsRefused(): void {
		$mapper = new class {
			/**
			 * @param string $token The token.
			 *
			 * @return object
			 */
			public function findByToken(string $token): object {
				return new class {
					/**
					 * @return string
					 */
					public function getDirection(): string {
						return CaseCollaborationServiceEdgesTest::$direction;
					}

					/**
					 * @return string
					 */
					public function getStatus(): string {
						return 'accepted';
					}

					/**
					 * @return string
					 */
					public function getObjectUri(): string {
						return CaseCollaborationServiceEdgesTest::$uri;
					}

					/**
					 * @return string
					 */
					public function getSharedWith(): string {
						return 'gemeente@remote.nl';
					}
				};
			}
		};

		self::$direction = 'outgoing';
		self::assertSame(
			['error' => 'Invalid, unauthorized or revoked federated share token'],
			$this->service([self::SHARES => $mapper])->listRemoteActivity('tok', self::SHARE_ID)
		);

		// This share, but received from elsewhere: refused too.
		self::$uri = 'https://zuiddrecht.nl/objects/' . self::SHARE_ID;
		self::$direction = 'incoming';
		self::assertSame(
			['error' => 'Invalid, unauthorized or revoked federated share token'],
			$this->service([self::SHARES => $mapper])->listRemoteActivity('tok', self::SHARE_ID)
		);
		self::$direction = 'outgoing';
		self::assertSame(['entries' => []], $this->service([self::SHARES => $mapper])->listRemoteActivity('tok', self::SHARE_ID));
		self::$uri = 'https://zuiddrecht.nl/objects/other-share/';
	}//end testATokenForAnotherShareIsRefused()
}//end class

/**
 * The saved row as OpenRegister answers it: a serialisable entity.
 */
final class NextcloudEntityStub implements \JsonSerializable {
	/**
	 * @param array<string, mixed> $data The data.
	 */
	private function __construct(private array $data) {
	}

	/**
	 * @param array<string, mixed> $data The data.
	 *
	 * @return self
	 */
	public static function of(array $data): self {
		return new self($data);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array {
		return $this->data;
	}
}
