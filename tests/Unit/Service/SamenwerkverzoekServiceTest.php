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
 * @spec openspec/changes/dso-omgevingsloket/tasks.md#T03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\Contracts\ActiveOrganisationProfileInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Service\SamenwerkverzoekService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;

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
 * @covers \OCA\Dossiq\Service\SamenwerkverzoekService
 */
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
	 * @spec openspec/changes/dso-omgevingsloket/tasks.md#T03
	 */
	public function testInitiateSamenwerkingCreatesObject(): void {
		$objectServiceMock = $this->createMock(ObjectServiceInterface::class);

		$case = [
			'id' => 'zaak-uuid-1',
			'permitApplicationRef' => 'aanvraag-uuid-1',
			'competentAuthority' => 'gemeente-zuiddrecht',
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
			rationale: 'Bevoegdheidsgrens.'
		);

		$this->assertSame('requested', $result['status']);
	}//end testInitiateSamenwerkingCreatesObject()

	/**
	 * The service over a case and an active organisation, saving into $saved.
	 *
	 * @param array<string, mixed>      $case         The case it finds.
	 * @param string|null               $organisation The active organisation's name, or null for none.
	 * @param array<string, mixed>|null $saved        Receives the samenwerkverzoek it saves.
	 *
	 * @return SamenwerkverzoekService
	 */
	private function serviceOver(array $case, ?string $organisation, ?array &$saved, ?CaseTimelineInterface $timeline = null): SamenwerkverzoekService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->entity($case));
		$objects->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved) {
				$saved = $object;
				return $this->entity($object + ['id' => 'sw-1']);
			}
		);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ['register' => 'r', 'case_schema' => 'c', 'dso_samenwerkverzoek_schema' => 's'][$key] ?? $default
		);
		$profile = null;
		if ($organisation !== null) {
			$profile = $this->createMock(ActiveOrganisationProfileInterface::class);
			$profile->method('read')->willReturn(['available' => true, 'name' => $organisation, 'logo' => '']);
		}

		return new SamenwerkverzoekService(
			appConfig: $this->appConfig,
			container: $this->container,
			eventDispatcher: $this->eventDispatcher,
			logger: $this->logger,
			objectService: $objects,
			organisation: $profile,
			timeline: $timeline,
		);
	}//end serviceOver()

	/**
	 * A case that names no competent authority starts the collaboration as the handler's organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	public function testTheInitiatorIsTheActiveOrganisationWhenTheCaseNamesNone(): void {
		$saved = null;
		$this->serviceOver(case: ['id' => 'zaak-1'], organisation: 'Gemeente Zuiddrecht', saved: $saved)
			->initiateSamenwerking(caseId: 'zaak-1', aangezochtGezag: 'Waterschap Amstel', rationale: 'Waterdeel');

		$this->assertSame('Gemeente Zuiddrecht', $saved['initiatorCompetentAuthority']);
		$this->assertSame('Waterschap Amstel', $saved['requestedCompetentAuthority']);
	}//end testTheInitiatorIsTheActiveOrganisationWhenTheCaseNamesNone()

	/**
	 * A started collaboration is recorded on the case history as an outbound DSO message.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	public function testAStartedCollaborationIsRecordedOnTheCaseHistory(): void {
		$saved = null;
		$timeline = $this->createMock(CaseTimelineInterface::class);
		$timeline->expects($this->once())->method('record')->with(
			'zaak-1',
			'bericht',
			'Collaboration requested through the DSO from Waterschap Amstel',
			['direction' => 'outbound', 'channel' => 'dso', 'subject' => 'Collaboration requested', 'counterpart' => 'Waterschap Amstel'],
		);

		$this->serviceOver(case: ['id' => 'zaak-1', 'competentAuthority' => 'gm0518'], organisation: null, saved: $saved, timeline: $timeline)
			->initiateSamenwerking(caseId: 'zaak-1', aangezochtGezag: 'Waterschap Amstel', rationale: '');
	}//end testAStartedCollaborationIsRecordedOnTheCaseHistory()

	/**
	 * With neither the case nor an organisation naming one, nothing is saved and the refusal says why.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	public function testNoInitiatorRefusesBeforeAnythingIsSaved(): void {
		$saved = null;
		$service = $this->serviceOver(case: ['id' => 'zaak-1'], organisation: '', saved: $saved);

		try {
			$service->initiateSamenwerking(caseId: 'zaak-1', aangezochtGezag: 'Waterschap Amstel', rationale: '');
			$this->fail('A collaboration without an initiator was started.');
		} catch (RefusedException $e) {
			$this->assertSame('collaboration-initiator-unknown', $e->getRule());
			$this->assertSame(422, $e->getStatus());
		}

		$this->assertNull($saved);
	}//end testNoInitiatorRefusesBeforeAnythingIsSaved()

	/**
	 * Test that respondToSamenwerking sets status to 'accepted' on accept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dso-omgevingsloket/tasks.md#T03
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
	 * @spec openspec/changes/dso-omgevingsloket/tasks.md#T03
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
