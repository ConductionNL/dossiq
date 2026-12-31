<?php

/**
 * ObjectionDecisionListener Unit Tests.
 *
 * These tests exist because the guard was dead and nothing said so. The
 * listener called OpenRegister's `ObjectService::findAll()` with three
 * positional arguments while that method takes ONE config array, so every
 * invocation raised a TypeError that the listener's own `catch (Throwable)`
 * converted into "a published decision exists". The guard therefore never
 * blocked a single transition, and the suite was green throughout.
 *
 * So the assertions below deliberately look at the ARGUMENT the listener
 * hands to OpenRegister — not merely at whether some call happened. A test
 * that only asserted "findAll was called" would have passed against the
 * broken code too.
 *
 * It died a second time, for a second reason, with the suite green again.
 * `findAll()` returns `ObjectEntity` objects, and the scan kept only the rows
 * that were arrays, so it kept none: no decision ever counted as decided, and
 * every bezwaar entering "Decision on objection" was reverted, including the
 * ones decidesk had just decided. The fixtures here were arrays, the one shape
 * production never hands over. So every row that decides an outcome below is
 * an `ObjectEntity`, built the way `findAll()` returns it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\ObjectionDecisionListener;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;

/**
 * Unit tests for ObjectionDecisionListener.
 */
#[CoversClass(\OCA\Dossiq\Listener\ObjectionDecisionListener::class)]
#[CoversClass(\OCA\Dossiq\Listener\ObjectionObject::class)]
#[CoversTrait(\OCA\Dossiq\Listener\Support\ObjectUpdatePayload::class)]
#[CoversTrait(\OCA\Dossiq\Listener\Support\ReadsEventObjects::class)]
#[UsesClass(\OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SerialisedObject::class)]
class ObjectionDecisionListenerTest extends TestCase {

	/**
	 * The protected status the guard defends.
	 *
	 * @var string
	 */
	private const PROTECTED_STATUS = 'Decision on objection';

	/**
	 * Mocked settings/OpenRegister bridge.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * Mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Captured findAll() argument, or null when findAll was never reached.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $capturedFindAllConfig = null;

	/**
	 * Captured saveObject() keyword arguments, or null when no revert happened.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $capturedSave = null;

	/**
	 * Wire fresh mocks before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->settings = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->settings->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				return match ($key) {
					'register' => 'dossiq-register',
					'bezwaar_schema' => 'objectionProceeding',
					'objection_decision_schema' => 'bezwaardecision',
					default => $default,
				};
			}
		);
	}//end setUp()

	/**
	 * Build a doubled OpenRegister ObjectService.
	 *
	 * `findAll()` is declared with ONE array parameter, exactly as
	 * OpenRegister declares it, so a positional three-argument call from the
	 * listener is a TypeError here just as it is in production.
	 *
	 * @param array<int, mixed> $decisions Rows findAll should return: ObjectEntity objects, as OpenRegister returns them.
	 *
	 * @return object The doubled service.
	 */
	private function objectService(array $decisions): object {
		$test = $this;

		return new class($test, $decisions) {
			/**
			 * Constructor.
			 *
			 * @param ObjectionDecisionListenerTest $test The owning test case.
			 * @param array<int, mixed> $decisions Rows to return.
			 */
			public function __construct(
				private ObjectionDecisionListenerTest $test,
				private array $decisions,
			) {
			}//end __construct()

			/**
			 * Mirror of OpenRegister's single-config-array signature.
			 *
			 * @param array<string, mixed> $config The find configuration.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = []): array {
				$this->test->recordFindAll(config: $config);
				return $this->decisions;
			}//end findAll()

			/**
			 * Capture a revert write.
			 *
			 * The revert owns one field, so it PATCHES it. It used to hand
			 * `saveObject()` the status alone with the uuid, which replaces
			 * the bezwaar and is refused for the case and receipt date it
			 * drops; this double's saveObject() was the only witness, and it
			 * accepted the partial payload as if it merged.
			 *
			 * @param string $objectId The object uuid.
			 * @param array<string, mixed> $data The fields to change.
			 * @param string $register The register slug.
			 * @param string $schema The schema slug.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				$this->test->recordSave(
					save: [
						'object' => $data,
						'register' => $register,
						'schema' => $schema,
						'uuid' => $objectId,
					]
				);
				return $data;
			}//end patchObject()
		};
	}//end objectService()

	/**
	 * Record the config findAll() was called with.
	 *
	 * @param array<string, mixed> $config The captured configuration.
	 *
	 * @return void
	 */
	public function recordFindAll(array $config): void {
		$this->capturedFindAllConfig = $config;
	}//end recordFindAll()

	/**
	 * Record a captured revert write.
	 *
	 * @param array<string, mixed> $save The captured write.
	 *
	 * @return void
	 */
	public function recordSave(array $save): void {
		$this->capturedSave = $save;
	}//end recordSave()

	/**
	 * A objectionDecision row in the shape `findAll()` returns it.
	 *
	 * @param array<string, mixed> $object The decision's properties.
	 * @param string $uuid The decision's uuid.
	 *
	 * @return ObjectEntity The row.
	 */
	private function decisionRow(array $object, string $uuid = 'decision-1'): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setObject(array_merge(['objectionProceeding' => 'bezwaar-1'], $object));

		return $row;
	}//end decisionRow()

	/**
	 * Build an ObjectUpdatedEvent carrying the given payloads.
	 *
	 * @param array<string, mixed> $new The post-update payload.
	 * @param array<string, mixed> $old The pre-update payload.
	 *
	 * @return ObjectUpdatedEvent
	 */
	private function event(array $new, array $old): ObjectUpdatedEvent {
		$newEntity = $this->createMock(ObjectEntity::class);
		$newEntity->method('jsonSerialize')->willReturn($new);
		$oldEntity = $this->createMock(ObjectEntity::class);
		$oldEntity->method('jsonSerialize')->willReturn($old);

		return new ObjectUpdatedEvent($newEntity, $oldEntity);
	}//end event()

	/**
	 * A bezwaar payload sitting on the protected status.
	 *
	 * @return array<string, mixed>
	 */
	private function objectionOnProtectedStatus(): array {
		return [
			'id' => 'bezwaar-1',
			'@self' => ['schema' => 'objectionProceeding'],
			'status' => self::PROTECTED_STATUS,
		];
	}//end bezwaarOnProtectedStatus()

	/**
	 * Build the listener under test.
	 *
	 * @param object $objectService The doubled OpenRegister service.
	 *
	 * @return ObjectionDecisionListener
	 */
	private function listener(object $objectService): ObjectionDecisionListener {
		$this->settings->method('getObjectService')->willReturn($objectService);
		return new ObjectionDecisionListener(settingsService: $this->settings, logger: $this->logger);
	}//end listener()

	/**
	 * The decision probe must reach OpenRegister in the shape OpenRegister
	 * declares: one config array, with register/schema/bezwaar as filters.
	 *
	 * This is the assertion the old code could not have passed. It asserts on
	 * the argument itself, not on the fact that a call occurred.
	 *
	 * @return void
	 */
	public function testProbeCallsFindAllWithASingleConfigArray(): void {
		$listener = $this->listener($this->objectService([$this->decisionRow(['status' => 'published'])]));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertNotNull(
			$this->capturedFindAllConfig,
			'the guard never reached findAll()'
		);
		$this->assertSame(
			[
				'register' => 'dossiq-register',
				'schema' => 'bezwaardecision',
				'objectionProceeding' => 'bezwaar-1',
			],
			$this->capturedFindAllConfig['filters'],
			'the probe must filter by register, schema and bezwaar id'
		);
	}//end testProbeCallsFindAllWithASingleConfigArray()

	/**
	 * The probe must be bounded — it runs on the write path of every bezwaar
	 * update, so it must not list the whole decision set.
	 *
	 * @return void
	 */
	public function testProbeIsBounded(): void {
		$listener = $this->listener($this->objectService([$this->decisionRow(['status' => 'published'])]));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertArrayHasKey(
			'limit',
			(array)$this->capturedFindAllConfig,
			'an unbounded probe on the write path lists every decision on every save'
		);
		$this->assertGreaterThan(0, $this->capturedFindAllConfig['limit']);
	}//end testProbeIsBounded()

	/**
	 * With no decided decision, the guard must revert the status to the
	 * previous value carried by the event.
	 *
	 * @return void
	 */
	public function testRevertsWhenNoDecidedDecisionExists(): void {
		$listener = $this->listener($this->objectService([$this->decisionRow(['status' => 'draft'])]));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertNotNull($this->capturedSave, 'the guard did not revert');
		$this->assertSame(['status' => 'In handling'], $this->capturedSave['object']);
		$this->assertSame('bezwaar-1', $this->capturedSave['uuid']);
		$this->assertSame('objectionProceeding', $this->capturedSave['schema']);
	}//end testRevertsWhenNoDecidedDecisionExists()

	/**
	 * A decision delegated to decidesk carries a decisionRef rather than the
	 * legacy local `status: published`, and must also satisfy the guard.
	 *
	 * This is the live path. `Bezwaar\DecisionService::publish()` writes the
	 * decisionRef with status `awaiting-decidesk`, and the bezwaar moves into
	 * "Decision on objection" once decidesk concludes. The row arrives as an
	 * `ObjectEntity`, and before the scan read it as one this test failed:
	 * the guard saw no decision and reverted the bezwaar.
	 *
	 * @return void
	 */
	public function testDecisionRefSatisfiesTheGuard(): void {
		$row = $this->decisionRow(['status' => 'awaiting-decidesk', 'decisionRef' => 'besluit-9']);
		$listener = $this->listener($this->objectService([$row]));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertNull($this->capturedSave, 'a decidesk-delegated besluit must not be reverted');
	}//end testDecisionRefSatisfiesTheGuard()

	/**
	 * A legacy decision published locally, before decisions went to decidesk,
	 * carries `status: published` and must satisfy the guard.
	 *
	 * @return void
	 */
	public function testPublishedDecisionSatisfiesTheGuard(): void {
		$listener = $this->listener($this->objectService([$this->decisionRow(['status' => 'published'])]));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertNull($this->capturedSave, 'a published objectionDecision must not be reverted');
	}//end testPublishedDecisionSatisfiesTheGuard()

	/**
	 * One decided row among undecided ones is enough.
	 *
	 * The scan must look at every row it was given, not only the first, and a
	 * draft sitting in front of the decided row must not end it.
	 *
	 * @return void
	 */
	public function testADecidedRowBehindADraftSatisfiesTheGuard(): void {
		$rows = [
			$this->decisionRow(['status' => 'draft'], 'decision-1'),
			$this->decisionRow(['status' => 'awaiting-decidesk', 'decisionRef' => 'besluit-9'], 'decision-2'),
		];
		$listener = $this->listener($this->objectService($rows));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertNull($this->capturedSave, 'a decided row behind a draft must not be missed');
	}//end testADecidedRowBehindADraftSatisfiesTheGuard()

	/**
	 * A FULL page means the bound, not the data, ended the scan. Reverting on
	 * an incomplete scan would block a legitimate transition, so the guard
	 * fails open.
	 *
	 * @return void
	 */
	public function testFailsOpenWhenTheProbeHitsItsBound(): void {
		$undecided = array_fill(0, 100, $this->decisionRow(['status' => 'draft']));
		$listener = $this->listener($this->objectService($undecided));

		$listener->handle(
			$this->event(
				$this->objectionOnProtectedStatus(),
				['status' => 'In handling']
			)
		);

		$this->assertNull(
			$this->capturedSave,
			'a scan that stopped at its bound must not be treated as proof of absence'
		);
	}//end testFailsOpenWhenTheProbeHitsItsBound()

	/**
	 * A transition into any other status is none of this guard's business.
	 *
	 * @return void
	 */
	public function testIgnoresTransitionsIntoOtherStatuses(): void {
		$listener = $this->listener($this->objectService([]));

		$listener->handle(
			$this->event(
				[
					'id' => 'bezwaar-1',
					'@self' => ['schema' => 'objectionProceeding'],
					'status' => 'In handling',
				],
				['status' => 'Received']
			)
		);

		$this->assertNull($this->capturedFindAllConfig, 'the guard probed on an unrelated status');
		$this->assertNull($this->capturedSave);
	}//end testIgnoresTransitionsIntoOtherStatuses()

	/**
	 * Without an object service the guard fails open and nothing is written.
	 *
	 * @return void
	 */
	public function testFailsOpenWithoutAnObjectService(): void {
		$this->settings->method('getObjectService')->willReturn(null);
		$listener = new ObjectionDecisionListener(settingsService: $this->settings, logger: $this->logger);

		$listener->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));

		$this->assertNull($this->capturedFindAllConfig);
		$this->assertNull($this->capturedSave);
	}//end testFailsOpenWithoutAnObjectService()

	/**
	 * An objection without an id fails open: nothing is probed or reverted.
	 *
	 * @return void
	 */
	public function testFailsOpenForAnObjectionWithoutAnId(): void {
		$listener = $this->listener($this->objectService([]));
		$objection = $this->objectionOnProtectedStatus();
		unset($objection['id']);

		$listener->handle($this->event($objection, ['status' => 'In handling']));

		$this->assertNull($this->capturedFindAllConfig);
		$this->assertNull($this->capturedSave);
	}//end testFailsOpenForAnObjectionWithoutAnId()

	/**
	 * A failing probe is logged at debug level and allows the transition.
	 *
	 * @return void
	 */
	public function testAFailingProbeAllowsTheTransition(): void {
		$objects = new class {
			/**
			 * @param array<string, mixed> $config The config.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = []): array {
				throw new \RuntimeException('store down');
			}
		};
		$this->logger->expects($this->once())->method('debug')
			->with('Dossiq bezwaar-decision: lookup failed — allowing transition by default: store down');

		$this->listener($objects)->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));

		$this->assertNull($this->capturedSave);
	}//end testAFailingProbeAllowsTheTransition()

	/**
	 * A revert names what it blocked; without a previous status nothing is reverted.
	 *
	 * @return void
	 */
	public function testTheRevertIsLoggedAndNeedsAPreviousStatus(): void {
		$this->logger->expects($this->once())->method('warning')->with(
			'Dossiq bezwaar-decision: blocked transition into "' . self::PROTECTED_STATUS . '" — no published objectionDecision; reverted to "In handling"',
			['bezwaarId' => 'bezwaar-1']
		);
		$this->listener($this->objectService([]))->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));
		$this->assertSame(['status' => 'In handling'], $this->capturedSave['object']);

		$this->capturedSave = null;
		$this->listener($this->objectService([]))->handle($this->event($this->objectionOnProtectedStatus(), ['status' => '']));
		$this->assertNull($this->capturedSave);
	}//end testTheRevertIsLoggedAndNeedsAPreviousStatus()

	/**
	 * A failing revert is logged as an error.
	 *
	 * @return void
	 */
	public function testAFailingRevertIsLogged(): void {
		$objects = new class {
			/**
			 * @param array<string, mixed> $config The config.
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = []): array {
				return [];
			}

			/**
			 * @param string               $objectId The id.
			 * @param array<string, mixed> $data     The changes.
			 * @param string               $register The register.
			 * @param string               $schema   The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$objectId = $patch->objectId;
				$data = $patch->data;
				$register = $patch->target->register;
				$schema = $patch->target->schema;
				throw new \RuntimeException('locked');
			}
		};
		$this->logger->expects($this->once())->method('error')->with('Dossiq bezwaar-decision: revert failed: locked');

		$this->listener($objects)->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));
	}//end testAFailingRevertIsLogged()
	/**
	 * A probe answering something other than a list holds no decided decision, so the status is reverted.
	 *
	 * @return void
	 */
	public function testAProbeAnsweringNoListReverts(): void {
		$test = $this;
		$objects = new class($test) {
			/**
			 * @param ObjectionDecisionListenerTest $test The owning test case.
			 */
			public function __construct(private ObjectionDecisionListenerTest $test) {
			}

			/**
			 * @param array<string, mixed> $config The config.
			 *
			 * @return mixed
			 */
			public function findAll(array $config = []): mixed {
				return null;
			}

			/**
			 * @param ObjectPatch $patch         The patch.
			 * @param bool        $_rbac         RBAC.
			 * @param bool        $_multitenancy Multitenancy.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->test->recordSave(save: ['object' => $patch->data, 'uuid' => $patch->objectId]);
				return $patch->data;
			}
		};

		$this->listener($objects)->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));

		$this->assertSame(['object' => ['status' => 'In handling'], 'uuid' => 'bezwaar-1'], $this->capturedSave);
	}//end testAProbeAnsweringNoListReverts()

	/**
	 * An exception outside the probe is swallowed and logged at debug level.
	 *
	 * @return void
	 */
	public function testAnExceptionDerivingTheGuardIsSwallowed(): void {
		$this->settings->method('getObjectService')->willThrowException(new \RuntimeException('container down'));
		$this->logger->expects($this->once())->method('debug')
			->with('Dossiq bezwaar-decision: guard derivation swallowed exception: container down');

		$listener = new ObjectionDecisionListener(settingsService: $this->settings, logger: $this->logger);
		$listener->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));

		$this->assertNull($this->capturedSave);
	}//end testAnExceptionDerivingTheGuardIsSwallowed()

	/**
	 * When the object service is gone by the time of the revert, nothing is written.
	 *
	 * @return void
	 */
	public function testNoRevertWhenTheObjectServiceVanishesBeforeTheWrite(): void {
		$this->settings->method('getObjectService')->willReturnOnConsecutiveCalls($this->objectService([]), null);
		$listener = new ObjectionDecisionListener(settingsService: $this->settings, logger: $this->logger);

		$listener->handle($this->event($this->objectionOnProtectedStatus(), ['status' => 'In handling']));

		$this->assertNotNull($this->capturedFindAllConfig, 'the probe ran');
		$this->assertNull($this->capturedSave);
	}//end testNoRevertWhenTheObjectServiceVanishesBeforeTheWrite()
}//end class
