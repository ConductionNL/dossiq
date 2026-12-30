<?php

/**
 * CaseTypeCopyService Unit Tests
 *
 * Covers the deep-copy contract (case type + every owned sub-schema
 * re-parented to the new id, publication/version/sibling-link fields
 * reset, source left untouched, 404-equivalent on a missing source) and
 * the guarded draft-only delete (not_found / published / happy path).
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 *
 * @spec openspec/changes/archive/2026-07-13-zaaktype-copy/tasks.md#T13
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseType\DerivedCaseTypePayload;
use OCA\Dossiq\Service\CaseType\DerivedCaseTypeReferences;
use OCA\Dossiq\Service\CaseTypeCopyService;
use OCA\Dossiq\Service\CaseTypeStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for CaseTypeCopyService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseTypeCopyService::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeChildCopy::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeCopyTarget::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CaseTypeDerivation::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\DerivedCaseTypePayload::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseTypeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\DerivedCaseTypeReferences::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\LanguageMapText::class)]
#[UsesClass(\OCA\Dossiq\Service\Cases\CaseMergeStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseType\CopiedTransitions::class)]
class CaseTypeCopyServiceTest extends TestCase {

	/**
	 * The mocked settings service.
	 *
	 * @var SettingsService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The mocked logger.
	 *
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static function (string $key, string $default = ''): string {
				return match ($key) {
					'register' => 'dossiq',
					'case_type_schema' => 'caseType',
					'status_type_schema' => 'statusType',
					'result_type_schema' => 'resultType',
					'role_type_schema' => 'roleType',
					'property_definition_schema' => 'propertyDefinition',
					'document_type_schema' => 'documentType',
					'decision_type_schema' => 'decisionType',
					'workflow_template_schema' => 'workflowTemplate',
					default => $default,
				};
			}
		);
	}//end setUp()

	/**
	 * Build a shared in-memory object service fake backed by a reference to
	 * a store array, supporting find(), findAll() (schema + field
	 * filters), saveObject() (CREATE when no id present) and
	 * deleteObject().
	 *
	 * @param array<string, array{__schema: string, data: array<string, mixed>}> &$store Seed store (by reference).
	 *
	 * @return object
	 */
	private function makeObjectService(array &$store): object {
		return new class($store) {
			/**
			 * @param array<string, array{__schema: string, data: array<string, mixed>}> $store Store reference.
			 */
			public function __construct(
				private array &$store,
			) {
			}//end __construct()

			/**
			 * @param string $id Object id.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema — when given, a mismatch returns null.
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$entry = ($this->store[$id] ?? null);
				if ($entry === null) {
					return null;
				}

				if ($schema !== null && $entry['__schema'] !== $schema) {
					return null;
				}

				return $entry['data'];
			}//end find()

			/**
			 * @param array<string, mixed> $config Config with `filters` (register/schema/field=>value) and `limit`.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = []): array {
				$filters = ($config['filters'] ?? []);
				$schema = ($filters['schema'] ?? null);

				$results = [];
				foreach ($this->store as $entry) {
					if ($schema !== null && $entry['__schema'] !== $schema) {
						continue;
					}

					$match = true;
					foreach ($filters as $key => $value) {
						if (in_array($key, ['register', 'schema'], true) === true) {
							continue;
						}

						if (($entry['data'][$key] ?? null) !== $value) {
							$match = false;
							break;
						}
					}

					if ($match === true) {
						$results[] = $entry['data'];
					}
				}//end foreach

				return $results;
			}//end findAll()

			/**
			 * @param array<string, mixed> $object Object payload.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema slug — stored alongside the record.
			 *
			 * @return object
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$id = ($object['id'] ?? null);
				if ($id === null) {
					$id = 'generated-' . (count($this->store) + 1);
					$object['id'] = $id;
				}

				$this->store[$id] = ['__schema' => (string)$schema, 'data' => $object];

				return new class($object) implements \JsonSerializable {
					/**
					 * @param array<string, mixed> $data Object data.
					 */
					public function __construct(
						private array $data,
					) {
					}//end __construct()

					/**
					 * @return array<string, mixed>
					 */
					public function jsonSerialize(): array {
						return $this->data;
					}//end jsonSerialize()
				};
			}//end saveObject()

			/**
			 * @param string $uuid Object id.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema (ignored).
			 *
			 * @return bool
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				if (isset($this->store[$uuid]) === false) {
					return false;
				}

				unset($this->store[$uuid]);
				return true;
			}//end deleteObject()
		};
	}//end makeObjectService()

	/**
	 * Seed a store with a source case type and every kind of owned child,
	 * plus one decoy child belonging to a DIFFERENT case type.
	 *
	 * @return array<string, array{__schema: string, data: array<string, mixed>}>
	 */
	private function seedStore(): array {
		return [
			'ct-1' => [
				'__schema' => 'caseType',
				'data' => [
					'id' => 'ct-1',
					'title' => 'Omgevingsvergunning regulier',
					'identifier' => 'CT-1000',
					'isDraft' => false,
					'publicationRequired' => true,
					'publicationText' => 'Published on the portal',
					'workflowDefinition' => 'workflow-v3',
					'relatedCaseTypes' => ['ct-9'],
					'subCaseTypes' => ['ct-8'],
					'initialStatus' => 'st-1',
					'version' => 2,
				],
			],
			'st-1' => [
				'__schema' => 'statusType',
				'data' => ['id' => 'st-1', 'caseType' => 'ct-1', 'name' => 'Received', 'order' => 1],
			],
			'st-2' => [
				'__schema' => 'statusType',
				'data' => ['id' => 'st-2', 'caseType' => 'ct-1', 'name' => 'Besluit', 'order' => 2],
			],
			'pd-1' => [
				'__schema' => 'propertyDefinition',
				'data' => ['id' => 'pd-1', 'caseType' => 'ct-1', 'name' => 'oppervlakte'],
			],
			'rt-1' => [
				'__schema' => 'resultType',
				'data' => ['id' => 'rt-1', 'caseType' => 'ct-1', 'name' => 'Verleend'],
			],
			'role-1' => [
				'__schema' => 'roleType',
				'data' => ['id' => 'role-1', 'caseType' => 'ct-1', 'name' => 'Behandelaar'],
			],
			'doc-1' => [
				'__schema' => 'documentType',
				'data' => ['id' => 'doc-1', 'caseType' => 'ct-1', 'name' => 'Bouwtekening'],
			],
			'dec-1' => [
				'__schema' => 'decisionType',
				'data' => ['id' => 'dec-1', 'caseType' => 'ct-1', 'name' => 'Verlenen'],
			],
			'workflow-v3' => [
				'__schema' => 'workflowTemplate',
				'data' => ['id' => 'workflow-v3', 'caseType' => 'ct-1', 'title' => 'Reguliere route', 'isActive' => true, 'version' => 3],
			],
			// Decoy: same schema, different (unrelated) case type.
			'st-99' => [
				'__schema' => 'statusType',
				'data' => ['id' => 'st-99', 'caseType' => 'other-ct', 'name' => 'Received'],
			],
		];
	}//end seedStore()

	/**
	 * copy() creates a new case type and re-parents every owned child,
	 * leaving the source and unrelated objects untouched.
	 *
	 * @return void
	 */
	public function testCopyDeepCopiesCaseTypeAndChildren(): void {
		$store = $this->seedStore();
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);
		$copy = $service->copy('ct-1');

		$this->assertNotNull($copy);
		$newId = $copy['id'];
		$this->assertNotSame('ct-1', $newId);
		$this->assertSame('Copy of Omgevingsvergunning regulier', $copy['title']);
		$this->assertTrue($copy['isDraft']);
		$this->assertFalse($copy['publicationRequired']);
		$this->assertSame('', $copy['publicationText']);
		$this->assertNull($copy['workflowDefinition']);
		$this->assertSame([], $copy['relatedCaseTypes']);
		$this->assertSame([], $copy['subCaseTypes']);
		$this->assertNotSame('CT-1000', $copy['identifier']);

		// Every owned child schema was copied and re-parented.
		$childSchemas = ['statusType', 'propertyDefinition', 'resultType', 'roleType', 'documentType', 'decisionType'];
		foreach ($childSchemas as $schema) {
			$copiedForNew = array_filter(
				$store,
				static fn (array $entry): bool => $entry['__schema'] === $schema && ($entry['data']['caseType'] ?? null) === $newId
			);
			$this->assertGreaterThan(0, count($copiedForNew), "expected at least one copied {$schema}");
		}

		// Exactly 2 statusType copies were made (matching the 2 seeded for ct-1).
		$copiedStatusTypes = array_filter(
			$store,
			static fn (array $entry): bool => $entry['__schema'] === 'statusType' && ($entry['data']['caseType'] ?? null) === $newId
		);
		$this->assertCount(2, $copiedStatusTypes);

		// The decoy (different case type) was never touched or duplicated.
		$this->assertSame('other-ct', $store['st-99']['data']['caseType']);
		$stillOnlyOneDecoy = array_filter(
			$store,
			static fn (array $entry): bool => $entry['__schema'] === 'statusType' && ($entry['data']['caseType'] ?? null) === 'other-ct'
		);
		$this->assertCount(1, $stillOnlyOneDecoy);

		// The source case type is unchanged.
		$this->assertSame('ct-1', $store['ct-1']['data']['id']);
		$this->assertSame('Omgevingsvergunning regulier', $store['ct-1']['data']['title']);
		$this->assertFalse($store['ct-1']['data']['isDraft']);
		$this->assertSame(['ct-9'], $store['ct-1']['data']['relatedCaseTypes']);

		// The source's own status types are unchanged (still point at ct-1).
		$this->assertSame('ct-1', $store['st-1']['data']['caseType']);
		$this->assertSame('ct-1', $store['st-2']['data']['caseType']);

		// A duplicate starts its own chain rather than reading as version 2 of
		// the type it was copied from.
		$this->assertSame(1, $store[$newId]['data']['version']);
		$this->assertNull($store[$newId]['data']['previousVersion']);
		$this->assertNull($store[$newId]['data']['supersededBy']);

		// 🔴 The copy's initial status is its OWN copy of that status, not the
		// source's row. Left unrepointed, the copy files new cases into a
		// status belonging to another case type, and publish validation refuses
		// it with "pick the status a new case starts in" on a page that already
		// shows one.
		$initial = $store[$newId]['data']['initialStatus'];
		$this->assertNotSame('st-1', $initial);
		$this->assertSame($newId, $store[$initial]['data']['caseType']);
		$this->assertSame('Received', $store[$initial]['data']['name']);
	}//end testCopyDeepCopiesCaseTypeAndChildren()

	/**
	 * newVersion() keeps the identity and starts a draft one version on.
	 *
	 * @return void
	 */
	public function testNewVersionKeepsIdentityAndChainsBack(): void {
		$store = $this->seedStore();
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);
		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$newId = $next['id'];
		$this->assertNotSame('ct-1', $newId);

		// The same case type, later on: title and identifier are what make two
		// rows versions of ONE zaaktype rather than two unrelated ones.
		$this->assertSame('Omgevingsvergunning regulier', $next['title']);
		$this->assertSame('CT-1000', $next['identifier']);
		$this->assertSame(3, $next['version']);
		$this->assertSame('ct-1', $next['previousVersion']);
		$this->assertNull($next['supersededBy']);
		$this->assertTrue($next['isDraft']);

		// A version is the same type, so it keeps its links to related and sub
		// case types. A duplicate drops them; this is the difference.
		$this->assertSame(['ct-9'], $next['relatedCaseTypes']);
		$this->assertSame(['ct-8'], $next['subCaseTypes']);
	}//end testNewVersionKeepsIdentityAndChainsBack()

	/**
	 * 🔴 newVersion() leaves the running cases' version completely alone.
	 *
	 * This is the whole reason a version is a new object. A case carries
	 * `caseType` as the id of one specific row and `status` as a row owned by
	 * it, so the reference the case already holds IS the pin, and nothing has
	 * to be written to the case at all. If the source were edited in place
	 * instead, every running case would see the change immediately.
	 *
	 * @return void
	 */
	public function testNewVersionLeavesTheRunningVersionUntouched(): void {
		$store = $this->seedStore();
		$before = $store['ct-1']['data'];
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);
		$service->newVersion('ct-1');

		$this->assertSame($before, $store['ct-1']['data']);
		$this->assertFalse($store['ct-1']['data']['isDraft']);
		$this->assertArrayNotHasKey('supersededBy', $store['ct-1']['data']);
		$this->assertSame('ct-1', $store['st-1']['data']['caseType']);
		$this->assertSame('st-1', $store['ct-1']['data']['initialStatus']);
	}//end testNewVersionLeavesTheRunningVersionUntouched()

	/**
	 * A case type saved before the version property existed is version one,
	 * so its next version is two rather than one.
	 *
	 * @return void
	 */
	public function testNewVersionOfAnUnversionedCaseTypeIsTwo(): void {
		$store = $this->seedStore();
		unset($store['ct-1']['data']['version']);
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);
		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$this->assertSame(2, $next['version']);
	}//end testNewVersionOfAnUnversionedCaseTypeIsTwo()

	/**
	 * newVersion() returns null when the source case type does not resolve.
	 *
	 * @return void
	 */
	public function testNewVersionReturnsNullWhenSourceMissing(): void {
		$store = [];
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$this->assertNull($service->newVersion('does-not-exist'));
	}//end testNewVersionReturnsNullWhenSourceMissing()

	/**
	 * copy() returns null when the source case type does not resolve.
	 *
	 * @return void
	 */
	public function testCopyReturnsNullWhenSourceMissing(): void {
		$store = [];
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$this->assertNull($service->copy('does-not-exist'));
		$this->assertSame(expected: [], actual: $store, message: 'A copy of nothing creates no object.');
	}//end testCopyReturnsNullWhenSourceMissing()

	/**
	 * Nothing is attempted when OpenRegister is not there.
	 *
	 * Both gestures share one path, so both have to refuse: writing half a case
	 * type and answering an id nothing stands behind is worse than answering
	 * nothing, because the page navigates to whatever comes back.
	 *
	 * @return void
	 */
	public function testBothGesturesRefuseWithoutAnObjectService(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$this->assertNull($service->copy('ct-1'));
		$this->assertNull($service->newVersion('ct-1'));
	}//end testBothGesturesRefuseWithoutAnObjectService()

	/**
	 * A store that refuses the write answers null, not a half-made type.
	 *
	 * @return void
	 */
	public function testAFailedWriteAnswersNull(): void {
		$store = $this->seedStore();
		$objectService = new class($store) {
			/**
			 * @param array<string, array{__schema: string, data: array<string, mixed>}> $store Store reference.
			 */
			public function __construct(
				private array &$store,
			) {
			}//end __construct()

			/**
			 * @param string $id Object id.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema (ignored).
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$entry = ($this->store[$id] ?? null);
				if ($entry === null) {
					return null;
				}

				return $entry['data'];
			}//end find()

			/**
			 * @param array<string, mixed> $object Object payload.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema (ignored).
			 *
			 * @return object
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object {
				$register = $options->target->register;
				$schema = $options->target->schema;
				throw new \RuntimeException('unwritable');
			}//end saveObject()
		};
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$this->assertNull($service->copy('ct-1'));
		$this->assertNull($service->newVersion('ct-1'));
	}//end testAFailedWriteAnswersNull()

	/**
	 * A child schema that fails to copy does not abort the rest.
	 *
	 * The case type is already written by then, and losing every remaining
	 * child over one bad row would leave a type that looks complete and is not.
	 *
	 * @return void
	 */
	public function testAChildThatFailsToCopyDoesNotAbortTheRest(): void {
		$store = $this->seedStore();
		$objectService = new class($store) {
			/**
			 * @param array<string, array{__schema: string, data: array<string, mixed>}> $store Store reference.
			 */
			public function __construct(
				private array &$store,
			) {
			}//end __construct()

			/**
			 * @param string $id Object id.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema (ignored).
			 *
			 * @return array<string, mixed>|null
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?array {
				$register = $options?->register;
				$schema = $options?->schema;
				$entry = ($this->store[$id] ?? null);
				if ($entry === null) {
					return null;
				}

				return $entry['data'];
			}//end find()

			/**
			 * @param array<string, mixed> $config Config with filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $config = []): array {
				$filters = ($config['filters'] ?? []);
				$schema = ($filters['schema'] ?? null);
				if ($schema === 'roleType') {
					throw new \RuntimeException('unreadable');
				}

				$results = [];
				foreach ($this->store as $entry) {
					if ($entry['__schema'] !== $schema) {
						continue;
					}

					if (($entry['data']['caseType'] ?? null) === ($filters['caseType'] ?? null)) {
						$results[] = $entry['data'];
					}
				}

				return $results;
			}//end findAll()

			/**
			 * @param array<string, mixed> $object Object payload.
			 * @param mixed $register Register (ignored).
			 * @param mixed $schema Schema slug.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				if (($schema === 'documentType') === true) {
					throw new \RuntimeException('unwritable child');
				}

				$id = ($object['id'] ?? null);
				if ($id === null) {
					$id = 'generated-' . (count($this->store) + 1);
					$object['id'] = $id;
				}

				$this->store[$id] = ['__schema' => (string)$schema, 'data' => $object];

				return $object;
			}//end saveObject()
		};
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$newId = $next['id'];

		// The statuses still copied, and the initial status still repointed:
		// an unreadable role schema and an unwritable document type are not
		// reasons to lose the lifecycle.
		$copiedStatuses = array_filter(
			$store,
			static fn (array $entry): bool => $entry['__schema'] === 'statusType' && ($entry['data']['caseType'] ?? null) === $newId
		);
		$this->assertCount(2, $copiedStatuses);
		$this->assertNotSame('st-1', $store[$newId]['data']['initialStatus']);
	}//end testAChildThatFailsToCopyDoesNotAbortTheRest()

	/**
	 * A case type whose initial status is somebody else's is left alone.
	 *
	 * There is nothing to repoint it to, and inventing one would file cases
	 * into a status the author never chose.
	 *
	 * @return void
	 */
	public function testAnInitialStatusOutsideTheTypeIsNotRepointed(): void {
		$store = $this->seedStore();
		$store['ct-1']['data']['initialStatus'] = 'st-99';
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$this->assertSame('st-99', $store[$next['id']]['data']['initialStatus']);
	}//end testAnInitialStatusOutsideTheTypeIsNotRepointed()

	/**
	 * A reference stored as an expanded object still repoints.
	 *
	 * OpenRegister answers a `$ref` as a bare id on one read and as the
	 * expanded object on another; reading only the string shape would leave the
	 * copy pointing at the source's status with no error anywhere.
	 *
	 * @return void
	 */
	public function testAnExpandedInitialStatusReferenceStillRepoints(): void {
		$store = $this->seedStore();
		$store['ct-1']['data']['initialStatus'] = ['id' => 'st-1', 'name' => 'Received'];
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$initial = $store[$next['id']]['data']['initialStatus'];
		$this->assertIsString($initial);
		$this->assertNotSame('st-1', $initial);
		$this->assertSame($next['id'], $store[$initial]['data']['caseType']);
	}//end testAnExpandedInitialStatusReferenceStillRepoints()

	/**
	 * 🔴 A NEW VERSION CARRIES THE WORKFLOW, AND THE PIN POINTS AT ITS OWN COPY.
	 *
	 * This is the caveat the version chain closed. A new version copied the
	 * statuses, results, roles, attributes, document types and decision types
	 * and NOT the workflow templates, so the only honest thing the payload could
	 * do with `workflowDefinition` was clear it, and every new version of a case
	 * type lost its process. Both halves move together: the templates are copied
	 * and the pin is repointed at the copy. Asserting the pin CHANGED is not
	 * enough, so this asserts the row it now names belongs to the new version.
	 *
	 * @return void
	 */
	public function testANewVersionCarriesTheWorkflowAndRepointsThePin(): void {
		$store = $this->seedStore();
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$newId = $next['id'];

		$copiedTemplates = array_filter(
			$store,
			static fn (array $entry): bool => $entry['__schema'] === 'workflowTemplate'
				&& ($entry['data']['caseType'] ?? null) === $newId
		);
		$this->assertCount(1, $copiedTemplates);

		$pin = $store[$newId]['data']['workflowDefinition'];
		$this->assertIsString($pin);
		$this->assertNotSame('workflow-v3', $pin);
		$this->assertSame($newId, $store[$pin]['data']['caseType']);
	}//end testANewVersionCarriesTheWorkflowAndRepointsThePin()

	/**
	 * A copied template's moves name the new version's statuses, as the JSON string the schema stores.
	 *
	 * The read answers `transitions` decoded; written back as an array the
	 * template was refused, and its moves named the old version's statuses.
	 * A status the map does not know (here the wildcard) is kept.
	 *
	 * @return void
	 */
	public function testACopiedTemplateMovesBetweenTheNewVersionsStatuses(): void {
		$store = $this->seedStore();
		$store['workflow-v3']['data']['transitions'] = [
			['id' => 't1', 'fromStatus' => 'st-1', 'toStatus' => 'st-2'],
			['id' => 't2', 'fromStatus' => '*', 'toStatus' => 'st-1'],
		];
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore(settingsService: $this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore(settingsService: $this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$next = $service->newVersion('ct-1');
		$this->assertNotNull(actual: $next);
		$newId = $next['id'];

		$newStatus = [];
		$copied = null;
		foreach ($store as $entry) {
			if (($entry['data']['caseType'] ?? null) !== $newId) {
				continue;
			}

			if ($entry['__schema'] === 'statusType') {
				$newStatus[$entry['data']['name']] = $entry['data']['id'];
			}

			if ($entry['__schema'] === 'workflowTemplate') {
				$copied = $entry['data'];
			}
		}

		$this->assertIsString(actual: $copied['transitions']);
		$this->assertSame(
			expected: [
				['id' => 't1', 'fromStatus' => $newStatus['Received'], 'toStatus' => $newStatus['Besluit']],
				['id' => 't2', 'fromStatus' => '*', 'toStatus' => $newStatus['Received']],
			],
			actual: json_decode($copied['transitions'], true)
		);
	}//end testACopiedTemplateMovesBetweenTheNewVersionsStatuses()

	/**
	 * A DUPLICATE carries no workflow, and that is a different gesture.
	 *
	 * A duplicate is a second case type and starts with no process. Copying the
	 * templates for it too would have changed that gesture as a side effect of
	 * fixing the version one.
	 *
	 * @return void
	 */
	public function testADuplicateStillCarriesNoWorkflow(): void {
		$store = $this->seedStore();
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$copy = $service->copy('ct-1');

		$this->assertNotNull($copy);
		$copyId = $copy['id'];

		$copiedTemplates = array_filter(
			$store,
			static fn (array $entry): bool => $entry['__schema'] === 'workflowTemplate'
				&& ($entry['data']['caseType'] ?? null) === $copyId
		);
		$this->assertSame([], $copiedTemplates);
		$this->assertNull($store[$copyId]['data']['workflowDefinition']);
	}//end testADuplicateStillCarriesNoWorkflow()

	/**
	 * A pin with nothing to map to is CLEARED, not left pointing backwards.
	 *
	 * `caseType.workflowDefinition` is filtered on the case type's own id, so a
	 * pin at another version's template is a route the type's own Workflow tab
	 * cannot show: the field reads filled in, the picker reads empty, and
	 * nothing says which is right.
	 *
	 * @return void
	 */
	public function testAnUnmappableWorkflowPinIsCleared(): void {
		$store = $this->seedStore();
		$store['ct-1']['data']['workflowDefinition'] = 'workflow-elsewhere';
		$objectService = $this->makeObjectService(store: $store);
		$this->settingsService->method('getObjectService')->willReturn($objectService);

		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$next = $service->newVersion('ct-1');

		$this->assertNotNull($next);
		$this->assertNull($store[$next['id']]['data']['workflowDefinition']);
	}//end testAnUnmappableWorkflowPinIsCleared()

	/**
	 * Only a case type marked as a template with a real true is offered as a starting point.
	 *
	 * @return void
	 */
	public function testOnlyAMarkedCaseTypeIsATemplate(): void {
		$service = new CaseTypeCopyService(
			settingsService: $this->settingsService,
			store: new CaseTypeStore($this->settingsService),
			payloads: new DerivedCaseTypePayload(),
			references: new DerivedCaseTypeReferences(
				store: new CaseTypeStore($this->settingsService),
				logger: $this->logger,
			),
			logger: $this->logger
		);

		$this->assertTrue($service->isTemplate(['isTemplate' => true]));
		$this->assertFalse($service->isTemplate(['isTemplate' => 'true']));
		$this->assertFalse($service->isTemplate([]));
	}//end testOnlyAMarkedCaseTypeIsATemplate()
}//end class
