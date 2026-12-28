<?php

/**
 * SamenwerkverzoekService Unit Tests
 *
 * Tests for the samenwerkverzoek lifecycle service, covering samenwerking
 * initiation, accept/reject responses, and per-object authorization.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\SamenwerkverzoekService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Minimal ObjectService stub with named-parameter signatures.
 *
 * The OpenRegister ObjectService is resolved at runtime and called with named
 * arguments; a \stdClass-based mock generates positional-only signatures and
 * fails at call time with "Unknown named parameter". This typed interface lets
 * PHPUnit generate a mock whose method signatures accept the named arguments.
 */
interface SamenwerkObjectServiceStub {
	/**
	 * Find a single object by ID (real ObjectService::find()).
	 *
	 * @param int|string $id Object UUID
	 * @param mixed ...$args Remaining find() args (extend/files/register/schema).
	 *
	 * @return mixed
	 */
	public function find(int|string $id, ...$args): mixed;

	/**
	 * Save or update an object.
	 *
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param array<string,mixed> $object Object data
	 * @param string|null $id Optional object UUID for updates
	 *
	 * @return array<string,mixed>
	 */
	public function saveObject(string $register, string $schema, array $object, ?string $id = null): array;
}//end interface

/**
 * Unit tests for SamenwerkverzoekService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\SamenwerkverzoekService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SavedObjectArray::class)]
class SamenwerkverzoekServiceTest extends TestCase {

	/**
	 * The IAppConfig mock.
	 *
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The ContainerInterface mock.
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface $container;

	/**
	 * The IEventDispatcher mock.
	 *
	 * @var IEventDispatcher|MockObject
	 */
	private IEventDispatcher $eventDispatcher;

	/**
	 * The LoggerInterface mock.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var SamenwerkverzoekService
	 */
	private SamenwerkverzoekService $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new SamenwerkverzoekService(
			appConfig: $this->appConfig,
			container: $this->container,
			eventDispatcher: $this->eventDispatcher,
			logger: $this->logger,
			// ADR-084: mock the published CONTRACT. The concrete ObjectService
			// does not load in this app's test environment — that is the whole
			// reason the interface exists.
			objectService: $this->createMock(ObjectServiceInterface::class),
		);
	}//end setUp()

	/**
	 * Test that initiateSamenwerking creates a samenwerkverzoek object.
	 *
	 * The service must call ObjectService::saveObject with status 'requested'
	 * and dispatch a SamenwerkverzoekInitiated event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
	 */
	public function testInitiateSamenwerkingCreatesObject(): void {
		$objectServiceMock = $this->createMock(ObjectServiceInterface::class);

		$case = [
			'id' => 'zaak-uuid-1',
			'permitApplicationRef' => 'aanvraag-uuid-1',
		];

		$objectServiceMock
			->expects($this->once())
			->method('find')
			->willReturn($this->entity($case));

		$expectedSamenwerkverzoek = [
			'id' => 'samenwerk-uuid-1',
			'status' => 'requested',
			'requestedCompetentAuthority' => 'gemeente-haarlem',
		];

		$objectServiceMock
			->expects($this->once())
			->method('saveObject')
			// ObjectServiceInterface::saveObject() takes $object FIRST, and the
			// caller uses named arguments — so the double receives them in the
			// CONTRACT's order ($object, $extend, $register, $schema), not the
			// old ($register, $schema, $object) one.
			->with(
				$this->callback(
					function (array $obj) {
						return ($obj['status'] ?? '') === 'requested'
							&& ($obj['initiatorCompetentAuthority'] ?? '') === 'gemeente-zuiddrecht';
					}
				),
				$this->anything(),
				$this->equalTo('dossiq-register'),
				$this->equalTo('samenwerk-schema-id')
			)
			->willReturn($this->entity($expectedSamenwerkverzoek));

		// Injected now, so the container path is dead: rebuild with this double.
		$this->service = new SamenwerkverzoekService(
			appConfig: $this->appConfig,
			container: $this->container,
			eventDispatcher: $this->eventDispatcher,
			logger: $this->logger,
			objectService: $objectServiceMock,
		);

		$this->appConfig
			->method('getValueString')
			->willReturnCallback(
				function (string $app, string $key, string $default = '') {
					$map = [
						'register' => 'dossiq-register',
						'case_schema' => 'case-schema-id',
						'dso_samenwerkverzoek_schema' => 'samenwerk-schema-id',
					];
					return $map[$key] ?? $default;
				}
			);

		$this->eventDispatcher->expects($this->once())->method('dispatch');
		$this->logger->expects($this->once())->method('info');

		$result = $this->service->initiateSamenwerking(
			caseId: 'zaak-uuid-1',
			aangezochtGezag: 'gemeente-haarlem',
			rationale: 'Bevoegdheidsgrens.',
			initiator: 'gemeente-zuiddrecht',
		);

		$this->assertSame('requested', $result['status']);
	}//end testInitiateSamenwerkingCreatesObject()

	/**
	 * Test that respondToSamenwerking sets status to 'accepted' on accept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
	 */
	public function testRespondToSamenwerkingAcceptUpdatesStatus(): void {
		$objectServiceMock = $this->createMock(ObjectServiceInterface::class);

		$request = [
			'id' => 'samenwerk-uuid-1',
			'status' => 'requested',
		];

		$objectServiceMock
			->expects($this->once())
			->method('find')
			->willReturn($this->entity($request));

		$objectServiceMock
			->expects($this->once())
			->method('saveObject')
			->with(
				$this->callback(
					function (array $obj) {
						return ($obj['status'] ?? '') === 'accepted';
					}
				)
			)
			->willReturnCallback(
				// ObjectServiceInterface::saveObject() takes $object FIRST, and the
				// caller uses named arguments — so the double receives them in the
				// CONTRACT's order, not the old ($register, $schema, $object) one.
				function (array $object, ...$rest) {
					$rest = array_slice(LegacyObjectArgs::positional(method: 'saveObject', args: [$object, ...$rest]), 1);
					return $this->entity($object);
				}
			);

		// Injected now, so the container path is dead: rebuild with this double.
		$this->service = new SamenwerkverzoekService(
			appConfig: $this->appConfig,
			container: $this->container,
			eventDispatcher: $this->eventDispatcher,
			logger: $this->logger,
			objectService: $objectServiceMock,
		);

		$this->appConfig
			->method('getValueString')
			->willReturn('some-value');

		$this->logger->expects($this->once())->method('info');

		$result = $this->service->respondToSamenwerking(
			samenwerkId: 'samenwerk-uuid-1',
			accept: true,
			advies: 'Wij stemmen in.'
		);

		$this->assertSame('accepted', $result['status']);
		$this->assertSame('Wij stemmen in.', $result['advice']);
	}//end testRespondToSamenwerkingAcceptUpdatesStatus()

	/**
	 * Test that respondToSamenwerking sets status to 'refused' on rejection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
	 */
	public function testRespondToSamenwerkingRejectUpdatesStatus(): void {
		$objectServiceMock = $this->createMock(ObjectServiceInterface::class);

		$request = [
			'id' => 'samenwerk-uuid-2',
			'status' => 'requested',
		];

		$objectServiceMock
			->method('find')
			->willReturn($this->entity($request));

		$objectServiceMock
			->method('saveObject')
			->willReturnCallback(
				// ObjectServiceInterface::saveObject() takes $object FIRST, and the
				// caller uses named arguments — so the double receives them in the
				// CONTRACT's order, not the old ($register, $schema, $object) one.
				function (array $object, ...$rest) {
					$rest = array_slice(LegacyObjectArgs::positional(method: 'saveObject', args: [$object, ...$rest]), 1);
					return $this->entity($object);
				}
			);

		// Injected now, so the container path is dead: rebuild with this double.
		$this->service = new SamenwerkverzoekService(
			appConfig: $this->appConfig,
			container: $this->container,
			eventDispatcher: $this->eventDispatcher,
			logger: $this->logger,
			objectService: $objectServiceMock,
		);

		$this->appConfig
			->method('getValueString')
			->willReturn('some-value');

		$this->logger->method('info');

		$result = $this->service->respondToSamenwerking(
			samenwerkId: 'samenwerk-uuid-2',
			accept: false,
			advies: 'Wij wijzen af.'
		);

		$this->assertSame('refused', $result['status']);
		$this->assertSame('Wij wijzen af.', $result['advice']);
	}//end testRespondToSamenwerkingRejectUpdatesStatus()

	/**
	 * Only an administrator may change a samenwerkverzoek: an admin passes, anyone else is refused.
	 *
	 * Red before the fix: the guard asked `isAdmin(uid: ...)`, a parameter name
	 * IGroupManager does not have, so every call threw, was logged and refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testOnlyAnAdministratorMayChangeACooperationRequest(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');
		$this->container->method('get')->with('OCP\IGroupManager')->willReturn($groups);

		$this->service->authorizeSamenwerkMutation(user: $this->user(uid: 'admin'));

		$this->expectException(exception: \Exception::class);
		$this->expectExceptionMessage(message: 'Not authorized');
		$this->service->authorizeSamenwerkMutation(user: $this->user(uid: 'mallory'));
	}//end testOnlyAnAdministratorMayChangeACooperationRequest()

	/**
	 * A group manager that cannot be resolved is logged and refuses, it never lets the change through.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function testAnUnresolvableGroupManagerRefuses(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('no container'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'could not resolve IGroupManager: no container'));

		$this->expectException(exception: \Exception::class);
		$this->expectExceptionMessage(message: 'Not authorized');
		$this->service->authorizeSamenwerkMutation(user: $this->user(uid: 'admin'));
	}//end testAnUnresolvableGroupManagerRefuses()

	/**
	 * A user with an id.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * An ObjectEntityInterface double whose jsonSerialize() is the given array.
	 *
	 * ADR-084: find() and saveObject() return entities, and the service
	 * normalises them with jsonSerialize(). Returning a bare array — which the
	 * old local stub did, and which the untyped container lookup allowed —
	 * makes the service see nothing and throw "not found".
	 *
	 * @param array<string,mixed> $data The payload the entity should carry.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $data): ObjectEntityInterface {
		$e = $this->createMock(ObjectEntityInterface::class);
		$e->method('jsonSerialize')->willReturn($data);
		return $e;
	}//end entity()

}//end class
