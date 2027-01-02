<?php

/**
 * ChecklistTemplateStore Unit Tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Checklist
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/vth-module/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Checklist;

use OCA\Dossiq\Service\Checklist\ChecklistTemplateStore;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Unit tests for ChecklistTemplateStore.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Checklist\ChecklistTemplateStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\InspectionTemplateMapper::class)]
#[UsesClass(\OCA\Dossiq\Service\Inspection\TemplateIdentity::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ChecklistTemplateStoreTest extends TestCase {

	/**
	 * @var SettingsService|\PHPUnit\Framework\MockObject\MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * @var LoggerInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * @var ChecklistTemplateStore
	 */
	private ChecklistTemplateStore $service;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new ChecklistTemplateStore(
			settingsService: $this->settingsService,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Test that all returns empty array when OpenRegister unavailable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-4
	 */
	public function testListChecklistsReturnsEmptyWhenNoOpenRegister(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$result = $this->service->all();

		$this->assertSame(expected: [], actual: $result);
	}//end testListChecklistsReturnsEmptyWhenNoOpenRegister()

	/**
	 * Test that create throws when OpenRegister unavailable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-4
	 */
	public function testCreateChecklistThrowsWhenNoOpenRegister(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');

		$this->service->create(data: ['name' => 'Test', 'caseTypeRef' => 'abc']);
	}//end testCreateChecklistThrowsWhenNoOpenRegister()

	/**
	 * Test that delete returns false when OpenRegister unavailable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-module/tasks.md#task-4
	 */
	public function testDeleteChecklistReturnsFalseWhenNoOpenRegister(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$result = $this->service->delete(id: 'some-uuid');

		$this->assertFalse(condition: $result);
	}//end testDeleteChecklistReturnsFalseWhenNoOpenRegister()
	/**
	 * Templates are read from the one template schema and answered flat.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function testListChecklistsReadsTheTemplateSchemaAndAnswersFlat(): void {
		$store = new class {
			/**
			 * The last search.
			 *
			 * @var array<int, mixed>
			 */
			public array $asked = [];

			/**
			 * Answer one template.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>> The template.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->asked = [$register, $schema, $filters];

				return [['@self' => ['id' => 't-1'], 'name' => 'Fundering', 'status' => 'active', 'sections' => [['items' => [['id' => 'q1', 'label' => 'Wapening', 'responseType' => 'yes_no_na']]]]]];
			}
		};
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('7');

		$result = $this->service->all(caseTypeRef: 'ct-1');

		$this->assertSame('inspectionChecklistTemplate', $store->asked[1]);
		$this->assertSame('ct-1', $store->asked[2]['caseType']);
		$this->assertSame('t-1', $result[0]['id']);
		$this->assertTrue($result[0]['active']);
		$this->assertSame('Wapening', $result[0]['items'][0]['question']);
	}//end testListChecklistsReadsTheTemplateSchemaAndAnswersFlat()

	/**
	 * A created checklist is saved as a template with its items in a section.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/inspection-checklists-onto-task/specs/inspection-checklists/spec.md#requirement-inspection-checklist-schema
	 */
	public function testCreateChecklistSavesATemplate(): void {
		$store = new class {
			/**
			 * What was saved, and where.
			 *
			 * @var array<int, mixed>
			 */
			public array $saved = [];

			/**
			 * Record and echo the save.
			 *
			 * @param array<string, mixed> $object   The object.
			 * @param int|string           $register The register.
			 * @param int|string           $schema   The schema slug.
			 * @param string|null          $uuid     The uuid.
			 *
			 * @return array<string, mixed> The object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saved = [$object, $schema, $uuid];

				return $object;
			}
		};
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('7');

		$result = $this->service->create(data: ['name' => 'Fundering', 'caseTypeRef' => 'ct-1', 'items' => [['question' => 'Wapening', 'type' => 'boolean']]]);

		$this->assertSame('inspectionChecklistTemplate', $store->saved[1]);
		$this->assertNull($store->saved[2]);
		$this->assertSame('Wapening', $store->saved[0]['sections'][0]['items'][0]['label']);
		$this->assertSame(1, $store->saved[0]['version']);
		$this->assertSame('Wapening', $result['items'][0]['question']);
	}//end testCreateChecklistSavesATemplate()

	/**
	 * A list OpenRegister cannot answer is logged and reads as empty.
	 *
	 * @return void
	 */
	public function testAFailingListIsLoggedAndAnswersEmpty(): void {
		$store = new class {
			/**
			 * The filters of the last search.
			 *
			 * @var array<string, mixed>
			 */
			public array $filters = [];

			/**
			 * Fail the search.
			 *
			 * @param string               $register The register.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array {
				$this->filters = $filters;
				throw new RuntimeException('register missing');
			}
		};
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');
		$this->logger->expects($this->once())
			->method('warning')
			->with('Failed to list checklist templates: register missing', ['app' => 'dossiq']);

		self::assertSame(expected: [], actual: $this->service->all(caseTypeRef: ''));
		self::assertSame(expected: ['_limit' => 100, '_order' => 'name'], actual: $store->filters);
	}//end testAFailingListIsLoggedAndAnswersEmpty()

	/**
	 * Editing the active version saves a new draft beside it, with the next version.
	 *
	 * @return void
	 */
	public function testEditingTheActiveVersionSavesANewDraftBesideIt(): void {
		$store = $this->versionedStore(objects: ['t-3' => ['id' => 't-3', 'version' => 3, 'status' => 'active', 'active' => true]]);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		$result = $this->service->update(
			id: 't-3',
			data: ['name' => 'Fundering', 'version' => 3, 'items' => [['question' => 'Wapening', 'type' => 'boolean']]]
		);

		self::assertNull(actual: $store->saved[3], message: 'a new object, not the active one overwritten');
		self::assertSame(expected: 4, actual: $store->saved[0]['version']);
		self::assertSame(expected: 'draft', actual: $store->saved[0]['status']);
		self::assertFalse(condition: $store->saved[0]['active']);
		self::assertSame(expected: 't-3', actual: $store->saved[0]['previousVersion']);
		self::assertSame(expected: 'inspectionChecklistTemplate', actual: $store->saved[2]);
		// The store answered nothing, so the template as sent is answered back.
		self::assertSame(expected: 'Fundering', actual: $result['name']);
		self::assertSame(expected: 'Wapening', actual: $result['items'][0]['question']);
		self::assertFalse(condition: $result['active']);
	}//end testEditingTheActiveVersionSavesANewDraftBesideIt()

	/**
	 * Editing a draft saves it in place and keeps its version.
	 *
	 * @return void
	 */
	public function testEditingADraftSavesItInPlaceAndKeepsItsVersion(): void {
		$store = $this->versionedStore(objects: ['t-4' => ['id' => 't-4', 'version' => 4, 'status' => 'draft', 'active' => false]]);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		$this->service->update(
			id: 't-4',
			data: ['name' => 'Fundering', 'version' => 4, 'active' => false, 'status' => 'draft', 'items' => []]
		);

		self::assertSame(expected: 't-4', actual: $store->saved[3]);
		self::assertSame(expected: 4, actual: $store->saved[0]['version']);
		self::assertSame(expected: 'draft', actual: $store->saved[0]['status']);
		self::assertArrayNotHasKey(key: 'previousVersion', array: $store->saved[0]);
	}//end testEditingADraftSavesItInPlaceAndKeepsItsVersion()

	/**
	 * A second edit of a draft keeps its link to the version it was made from.
	 *
	 * @return void
	 */
	public function testEditingADraftAgainKeepsItsPreviousVersion(): void {
		$store = $this->versionedStore(objects: ['t-4' => ['id' => 't-4', 'version' => 4, 'status' => 'draft', 'active' => false, 'previousVersion' => 't-3']]);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		$result = $this->service->update(
			id: 't-4',
			data: ['name' => 'Fundering', 'version' => 4, 'active' => false, 'status' => 'draft', 'previousVersion' => 't-3', 'items' => []]
		);

		self::assertSame(expected: 't-4', actual: $store->saved[3]);
		self::assertSame(expected: 't-3', actual: $store->saved[0]['previousVersion']);
		self::assertSame(expected: 't-3', actual: $result['previousVersion'], message: 'the editor gets the link back for its next save');
	}//end testEditingADraftAgainKeepsItsPreviousVersion()

	/**
	 * Publishing a draft makes it active and retires the version it was made from.
	 *
	 * @return void
	 */
	public function testPublishingADraftActivatesItAndRetiresThePreviousVersion(): void {
		$store = $this->versionedStore(
			objects: [
				't-3' => ['id' => 't-3', 'version' => 3, 'status' => 'active', 'active' => true],
				't-4' => ['id' => 't-4', 'name' => 'Fundering', 'version' => 4, 'status' => 'draft', 'previousVersion' => 't-3', 'sections' => []],
			]
		);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		$result = $this->service->publish(id: 't-4');

		self::assertSame(
			expected: [['t-4', ['status' => 'active', 'active' => true]], ['t-3', ['status' => 'retired', 'active' => false]]],
			actual: $store->patches
		);
		self::assertTrue(condition: $result['active']);
		self::assertSame(expected: 4, actual: $result['version']);
	}//end testPublishingADraftActivatesItAndRetiresThePreviousVersion()

	/**
	 * Only a draft can be published, and an unknown template is refused.
	 *
	 * @return void
	 */
	public function testPublishingAnActiveOrUnknownTemplateIsRefused(): void {
		$store = $this->patchingStore(found: ['id' => 't-3', 'version' => 3, 'status' => 'active']);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		try {
			$this->service->publish(id: 't-3');
			self::fail(message: 'An active version is not a draft');
		} catch (RuntimeException $e) {
			self::assertStringContainsString(needle: 'draft', haystack: $e->getMessage());
		}

		self::assertSame(expected: [], actual: $store->patches);

		$missing = $this->patchingStore(found: null);
		$service = new ChecklistTemplateStore(
			settingsService: $this->settingsServiceWith(store: $missing),
			logger: $this->logger,
		);
		$this->expectException(RuntimeException::class);
		$service->publish(id: 'nope');
	}//end testPublishingAnActiveOrUnknownTemplateIsRefused()

	/**
	 * The stored status decides whether an edit makes a draft, not what the client claims.
	 *
	 * @return void
	 */
	public function testAnActiveVersionIsNeverOverwrittenWhateverTheClientSends(): void {
		$store = $this->versionedStore(objects: ['t-3' => ['id' => 't-3', 'version' => 3, 'status' => 'active', 'active' => true]]);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		$this->service->update(id: 't-3', data: ['name' => 'Fundering', 'version' => 1, 'active' => false, 'status' => 'draft', 'items' => []]);

		self::assertNull(actual: $store->saved[3], message: 'the active version is not overwritten');
		self::assertSame(expected: 4, actual: $store->saved[0]['version'], message: 'the stored version counts, not the one sent');
		self::assertSame(expected: 't-3', actual: $store->saved[0]['previousVersion']);
	}//end testAnActiveVersionIsNeverOverwrittenWhateverTheClientSends()

	/**
	 * Editing an unknown version is refused.
	 *
	 * @return void
	 */
	public function testEditingAnUnknownVersionIsRefused(): void {
		$store = $this->versionedStore(objects: []);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		$this->expectException(RuntimeException::class);
		$this->service->update(id: 'nope', data: ['name' => 'Fundering', 'items' => []]);
	}//end testEditingAnUnknownVersionIsRefused()

	/**
	 * A second draft of the same active version cannot be published once the first one was.
	 *
	 * @return void
	 */
	public function testASecondDraftOfAnAlreadyRetiredVersionIsNotPublished(): void {
		$store = $this->versionedStore(
			objects: [
				't-3' => ['id' => 't-3', 'version' => 3, 'status' => 'retired', 'active' => false],
				't-5' => ['id' => 't-5', 'version' => 4, 'status' => 'draft', 'previousVersion' => 't-3', 'sections' => []],
			]
		);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		try {
			$this->service->publish(id: 't-5');
			self::fail(message: 'The source version is already retired');
		} catch (RuntimeException $e) {
			self::assertStringContainsString(needle: 'no longer active', haystack: $e->getMessage());
		}

		self::assertSame(expected: [], actual: $store->patches, message: 'nothing is activated');
	}//end testASecondDraftOfAnAlreadyRetiredVersionIsNotPublished()

	/**
	 * A failing retire is logged and reported, so the two active versions are not silent.
	 *
	 * @return void
	 */
	public function testAFailingRetireIsLoggedAndReported(): void {
		$store = $this->versionedStore(
			objects: [
				't-3' => ['id' => 't-3', 'version' => 3, 'status' => 'active', 'active' => true],
				't-4' => ['id' => 't-4', 'version' => 4, 'status' => 'draft', 'previousVersion' => 't-3', 'sections' => []],
			],
			failPatchOf: 't-3'
		);
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');
		$this->logger->expects($this->once())->method('error');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('could not be retired');
		$this->service->publish(id: 't-4');
	}//end testAFailingRetireIsLoggedAndReported()

	/**
	 * Publishing without OpenRegister is refused.
	 *
	 * @return void
	 */
	public function testPublishThrowsWhenNoOpenRegister(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->service->publish(id: 't-4');
	}//end testPublishThrowsWhenNoOpenRegister()

	/**
	 * A store that holds templates by uuid, finds, saves and patches them, and records what was saved and patched.
	 *
	 * @param array<string, array<string, mixed>> $objects     The stored templates by uuid.
	 * @param string|null                         $failPatchOf The uuid whose patch fails, if any.
	 *
	 * @return object The store; `saved` holds the last save, `patches` each uuid with its changes.
	 */
	private function versionedStore(array $objects, ?string $failPatchOf = null): object {
		return new class ($objects, $failPatchOf) {
			/**
			 * The last save: object, register, schema and uuid.
			 *
			 * @var array<int, mixed>
			 */
			public array $saved = [];

			/**
			 * The patches, in order.
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<string, mixed>> $objects     The stored templates.
			 * @param string|null                         $failPatchOf The uuid whose patch fails.
			 */
			public function __construct(private array $objects, private readonly ?string $failPatchOf) {
			}

			/**
			 * Answer the template, or fail as OpenRegister does.
			 *
			 * @param string            $id      The uuid.
			 * @param ObjectFindOptions $options Where.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ObjectFindOptions $options): array {
				return ($this->objects[$id] ?? throw new DoesNotExistException('none'));
			}

			/**
			 * Record the save and answer nothing usable.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options Where, and under which uuid.
			 *
			 * @return null
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): mixed {
				$this->saved = [$object, $options->target->register, $options->target->schema, $options->uuid];

				return null;
			}

			/**
			 * Record the patch and apply it, or fail for the uuid told to.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				if ($patch->objectId === $this->failPatchOf) {
					throw new RuntimeException('patch failed');
				}

				$this->patches[] = [$patch->objectId, $patch->data];
				$this->objects[$patch->objectId] = array_merge($this->objects[$patch->objectId] ?? [], $patch->data);

				return $this->objects[$patch->objectId];
			}
		};
	}//end versionedStore()

	/**
	 * A store that finds one template and records every patch.
	 *
	 * @param array<string, mixed>|null $found The template `find` answers, or null for none.
	 *
	 * @return object The store; `patches` holds each uuid with its changes.
	 */
	private function patchingStore(?array $found): object {
		return new class ($found) {
			/**
			 * The patches, in order.
			 *
			 * @var array<int, array{0: string, 1: array<string, mixed>}>
			 */
			public array $patches = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed>|null $found What find answers.
			 */
			public function __construct(private readonly ?array $found) {
			}

			/**
			 * Answer the template, or none.
			 *
			 * @param string            $id      The uuid.
			 * @param ObjectFindOptions $options Where.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $id, ObjectFindOptions $options): array {
				if ($this->found === null) {
					throw new DoesNotExistException('none');
				}

				return $this->found;
			}

			/**
			 * Record the patch and answer the template with it applied.
			 *
			 * @param ObjectPatch $patch The patch.
			 *
			 * @return array<string, mixed>
			 */
			public function patchObject(ObjectPatch $patch): array {
				$this->patches[] = [$patch->objectId, $patch->data];

				return array_merge($this->found ?? [], $patch->data);
			}
		};
	}//end patchingStore()

	/**
	 * Settings that hand out this store and a register.
	 *
	 * @param object $store The object service.
	 *
	 * @return SettingsService The settings.
	 */
	private function settingsServiceWith(object $store): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);
		$settings->method('getConfigValue')->willReturn('dossiq');

		return $settings;
	}//end settingsServiceWith()

	/**
	 * A delete removes the template from the template schema.
	 *
	 * @return void
	 */
	public function testADeleteRemovesTheTemplate(): void {
		$store = new class {
			/**
			 * The deletes received.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $deleted = [];

			/**
			 * Record the delete.
			 *
			 * @param string     $uuid     The uuid.
			 * @param int|string $register The register.
			 * @param int|string $schema   The schema slug.
			 *
			 * @return bool
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				$this->deleted[] = [$uuid, $register, $schema];
				return true;
			}
		};
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');

		self::assertTrue(condition: $this->service->delete(id: 't-1'));
		self::assertSame(expected: [['t-1', 'dossiq', 'inspectionChecklistTemplate']], actual: $store->deleted);
	}//end testADeleteRemovesTheTemplate()

	/**
	 * A delete OpenRegister refuses is logged with the id and answers false.
	 *
	 * @return void
	 */
	public function testARefusedDeleteIsLoggedAndAnswersFalse(): void {
		$store = new class {
			/**
			 * Refuse the delete.
			 *
			 * @param string     $uuid     The uuid.
			 * @param int|string $register The register.
			 * @param int|string $schema   The schema slug.
			 *
			 * @return bool
			 */
			public function deleteObject(ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool {
				$uuid = $deletion->uuid;
				$register = $deletion->target->register;
				$schema = $deletion->target->schema;
				throw new RuntimeException('in use');
			}
		};
		$this->settingsService->method('getObjectService')->willReturn($store);
		$this->settingsService->method('getConfigValue')->willReturn('dossiq');
		$this->logger->expects($this->once())
			->method('warning')
			->with('Failed to delete checklist template t-1: in use', ['app' => 'dossiq']);

		self::assertFalse(condition: $this->service->delete(id: 't-1'));
	}//end testARefusedDeleteIsLoggedAndAnswersFalse()
}//end class
