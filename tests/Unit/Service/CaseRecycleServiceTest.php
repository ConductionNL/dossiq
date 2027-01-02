<?php

/**
 * The recovery window is read, and a restore is recorded.
 *
 * The window OpenRegister states is the one dossiq publishes. The fallback
 * path here matters more than it looks: a row deleted before openregister#3724
 * carries a `purgeDate` and no `destroyableFrom`, and a lens that showed those
 * rows with an empty date would be indistinguishable from a lens that showed
 * them wrong.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\Recycle\CaseRecycleService;
use OCA\Dossiq\Service\Recycle\RecycleViewer;
use OCA\Dossiq\Service\Recycle\TrashPage;
use OCA\Dossiq\Service\Recycle\DeletionWindowReader;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The deleted lens, the window fallback and the recorded restore.
 *
 * @covers \OCA\Dossiq\Service\Recycle\CaseRecycleService
 * @uses \OCA\Dossiq\Service\Recycle\DeletedCaseVisibility
 * @uses \OCA\Dossiq\Service\Recycle\DeletionWindowReader
 * @uses \OCA\Dossiq\Service\Recycle\LiveCaseReader
 * @uses \OCA\Dossiq\Service\Term\DayCount
 * @uses \OCA\Dossiq\Service\Support\ObjectAuditEvents
 * @uses \OCA\Dossiq\Service\Recycle\CaseStoreLocation
 */
class CaseRecycleServiceTest extends TestCase {

	/**
	 * The bridge to OpenRegister.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession $userSession;

	/**
	 * OpenRegister's mapper, recording what it was asked.
	 *
	 * @var object
	 */
	private object $mapper;

	/**
	 * OpenRegister's audit trail mapper, recording what was written.
	 *
	 * @var object
	 */
	private object $auditMapper;

	/**
	 * Wire a configured instance with one deleted case in the trash.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->userSession = $this->createMock(IUserSession::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar');
		$user->method('getDisplayName')->willReturn('Behandelaar');
		$this->userSession->method('getUser')->willReturn($user);

		$this->mapper = $this->magicMapper();
		$this->auditMapper = $this->auditTrailMapper();

		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => $default,
			}
		);
		$this->settingsService->method('getOpenRegisterClass')->willReturnCallback(
			fn (string $class): ?object => match ($class) {
				CaseRecycleService::MAGIC_MAPPER => $this->mapper,
				CaseRecycleService::AUDIT_MAPPER => $this->auditMapper,
				default => null,
			}
		);
	}//end setUp()

	/**
	 * Build the service under test.
	 *
	 * @param bool $lens Whether OpenRegister offers the `_deleted` lens.
	 *
	 * @return CaseRecycleService
	 */
	private function service(bool $lens = false): CaseRecycleService {
		$logger = $this->createMock(LoggerInterface::class);

		if ($lens === true) {
			return new class(
				settingsService: $this->settingsService,
				windowReader: new DeletionWindowReader(
					settingsService: $this->settingsService,
					logger: $logger
				),
				userSession: $this->userSession,
				logger: $logger
			) extends CaseRecycleService {

				/**
				 * An OpenRegister that offers the deleted lens.
				 *
				 * @return bool Always true.
				 */
				protected function deletedLensAvailable(): bool {
					return true;
				}
			};
		}

		return new CaseRecycleService(
			settingsService: $this->settingsService,
			windowReader: new DeletionWindowReader(
				settingsService: $this->settingsService,
				logger: $logger
			),
			userSession: $this->userSession,
			logger: $logger
		);
	}//end service()

	/**
	 * Hand the service register and schema mappers that resolve anything.
	 *
	 * @return void
	 */
	private function withTableMappers(): void {
		$finder = new class {

			/**
			 * Resolve an id or slug to a stand-in entity.
			 *
			 * @param mixed $id The id or slug.
			 *
			 * @return object The entity.
			 */
			public function find(mixed $id): object {
				return (object)['id' => $id];
			}
		};

		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => $default,
			}
		);
		$this->settingsService->method('getOpenRegisterClass')->willReturnCallback(
			fn (string $class): ?object => match ($class) {
				CaseRecycleService::MAGIC_MAPPER => $this->mapper,
				CaseRecycleService::AUDIT_MAPPER => $this->auditMapper,
				CaseRecycleService::REGISTER_MAPPER, CaseRecycleService::SCHEMA_MAPPER => $finder,
				default => null,
			}
		);
	}//end withTableMappers()

	/**
	 * A trash with many deleted rows of other schemas ahead of one case, read
	 * a page at a time the way OpenRegister's scan over every table pages it.
	 *
	 * @return object The mapper.
	 */
	private function crowdedTrash(): object {
		return new class {

			/**
			 * Every soft-deleted row on the instance, newest first.
			 *
			 * @param int|null $limit Row cap.
			 * @param int|null $offset Rows to skip.
			 *
			 * @return array<int, object> The rows.
			 */
			public function findDeletedAcrossAllMagicTables(?int $limit = null, ?int $offset = null): array {
				$rows = array_fill(0, 60, CaseRecycleServiceTestEntity::aDocument());
				$rows[] = CaseRecycleServiceTestEntity::aCase();

				return array_slice($rows, ($offset ?? 0), $limit);
			}
		};
	}//end crowdedTrash()

	/**
	 * A soft-deleted case, and a soft-deleted row of another schema beside it.
	 *
	 * @return object The mapper.
	 */
	private function magicMapper(): object {
		return new class {

			/**
			 * The uuid the last restore was asked for.
			 *
			 * @var string
			 */
			public string $restored = '';

			/**
			 * Every soft-deleted row on the instance, cases and others.
			 *
			 * @param int|null $limit Row cap.
			 * @param int|null $offset Rows to skip.
			 *
			 * @return array<int, object> The rows.
			 */
			public function findDeletedAcrossAllMagicTables(?int $limit = null, ?int $offset = null): array {
				return [
					CaseRecycleServiceTestEntity::aCase(),
					CaseRecycleServiceTestEntity::aDocument(),
				];
			}

			/**
			 * One row by identifier, deleted rows included.
			 *
			 * @param string $identifier The UUID.
			 * @param mixed $register The register, unused here.
			 * @param mixed $schema The schema, unused here.
			 * @param bool $includeDeleted Whether the trash is searched too.
			 *
			 * @return object The entity.
			 */
			public function find(
				string $identifier,
				mixed $register = null,
				mixed $schema = null,
				bool $includeDeleted = false,
			): object {
				return CaseRecycleServiceTestEntity::aCase();
			}

			/**
			 * Take one row back out of the trash.
			 *
			 * @param string $uuid The UUID.
			 *
			 * @return bool Always true.
			 */
			public function restoreObject(string $uuid): bool {
				$this->restored = $uuid;
				return true;
			}
		};
	}//end magicMapper()

	/**
	 * An audit trail mapper that keeps what it was handed.
	 *
	 * @return object The mapper.
	 */
	private function auditTrailMapper(): AuditTrailMapper {
		return new class extends AuditTrailMapper {

			/**
			 * The entries written, newest last.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $entries = [];

			/**
			 * Keep the entry rather than writing one.
			 *
			 * @param ObjectAuditEvent $event The object, action, record and actor.
			 *
			 * @return AuditTrail The entry.
			 */
			public function recordObjectEvent(ObjectAuditEvent $event): AuditTrail {
				$this->entries[] = [
					'action' => $event->action,
					'context' => $event->context,
					'actorId' => $event->options->actor->id,
					'actorName' => $event->options->actor->name,
				];

				return new AuditTrail();
			}
		};
	}//end auditTrailMapper()

	/**
	 * REQ-CRW-01: the lens lists the deleted cases with the date each window
	 * ends, and nothing that is not a case.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheLensListsDeletedCasesWithTheirWindow(): void {
		$rows = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true));

		$this->assertSame(1, $rows['total']);
		$this->assertSame('case-9', $rows['results'][0]['id']);
		$this->assertSame('ZAAK-2026-0009', $rows['results'][0]['identifier']);
		$this->assertSame('2034-01-31', $rows['results'][0]['windowEndsOn']);
		$this->assertSame('behandelaar', $rows['results'][0]['deletedBy']);
	}//end testTheLensListsDeletedCasesWithTheirWindow()

	/**
	 * A deleted case is listed however many other objects were deleted
	 * before it: the lens keeps the cases first and pages after.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheLensPagesAfterKeepingTheCases(): void {
		$this->mapper = $this->crowdedTrash();

		$rows = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true));

		$this->assertSame(expected: 1, actual: $rows['total']);
		$this->assertSame(expected: 'case-9', actual: $rows['results'][0]['id']);
	}//end testTheLensPagesAfterKeepingTheCases()

	/**
	 * With OpenRegister's `_deleted` lens and the case table at hand, the lens
	 * asks for that table's deleted rows alone, and never scans every table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheLensReadsTheCaseTableOnly(): void {
		$this->mapper = new class {

			/**
			 * The query the case table was asked with.
			 *
			 * @var array<string, mixed>
			 */
			public array $query = [];

			/**
			 * Whether the scan over every table ran.
			 *
			 * @var bool
			 */
			public bool $scanned = false;

			/**
			 * The deleted rows of one table.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param mixed $register The register.
			 * @param mixed $schema The schema.
			 *
			 * @return array<int, object> The rows.
			 */
			public function searchObjectsInRegisterSchemaTable(array $query, mixed $register, mixed $schema): array {
				$this->query = $query;

				return [CaseRecycleServiceTestEntity::aCase(), CaseRecycleServiceTestEntity::anOlderCase()];
			}

			/**
			 * The scan over every table.
			 *
			 * @return array<int, object> Nothing.
			 */
			public function findDeletedAcrossAllMagicTables(): array {
				$this->scanned = true;

				return [];
			}
		};
		$this->withTableMappers();

		$rows = $this->service(lens: true)->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true), page: new TrashPage(limit: 1));

		$this->assertFalse(condition: $this->mapper->scanned);
		$this->assertSame(expected: 'true', actual: $this->mapper->query['_deleted']);
		$this->assertSame(expected: 2, actual: $rows['total']);
		$this->assertCount(expectedCount: 1, haystack: $rows['results']);
	}//end testTheLensReadsTheCaseTableOnly()

	/**
	 * The page's search box narrows the lens on the number and the title.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testTheLensNarrowsBySearch(): void {
		$hit = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true), page: new TrashPage(search: '0009'));
		$title = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true), page: new TrashPage(search: 'AANSLAG'));
		$miss = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true), page: new TrashPage(search: '0010'));

		$this->assertSame(expected: 1, actual: $hit['total']);
		$this->assertSame(expected: 1, actual: $title['total']);
		$this->assertSame(expected: 0, actual: $miss['total']);
	}//end testTheLensNarrowsBySearch()

	/**
	 * The lens is scoped to the caller. The trash holds every deleted case on
	 * the instance, so an unscoped lens would hand any signed-in user the
	 * number and title of every bezwaar anybody ever deleted, and it would
	 * look exactly like a working lens.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAStrangerSeesNothingInTheLens(): void {
		$stranger = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'iemand-anders', isAdmin: false));
		$deleter = $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'behandelaar', isAdmin: false));

		$this->assertSame(0, $stranger['total']);
		$this->assertSame(1, $deleter['total']);
	}//end testAStrangerSeesNothingInTheLens()

	/**
	 * A row deleted before OpenRegister stated its window carries only a
	 * `purgeDate`, and the lens still says the date rather than an empty cell.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testAnOlderRowStillGetsAWindow(): void {
		$window = $this->service()->window(entity: CaseRecycleServiceTestEntity::anOlderCase());

		$this->assertSame('2034-01-31', substr((string)$window['destroyableFrom'], 0, 10));
		$this->assertSame(30, $window['retentionDays']);
		$this->assertFalse($window['lapsed']);
	}//end testAnOlderRowStillGetsAWindow()

	/**
	 * REQ-CRW-02: restoring records who restored the case and when.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testARestoreIsRecordedWithItsActor(): void {
		$result = $this->service()->restore(caseId: 'case-9');

		$this->assertTrue($result['success']);
		$this->assertSame('case-9', $this->mapper->restored);
		$this->assertCount(1, $this->auditMapper->entries);

		$entry = $this->auditMapper->entries[0];
		$this->assertSame(CaseRecycleService::RESTORE_ACTION, $entry['action']);
		$this->assertSame('behandelaar', $entry['actorId']);
		$this->assertSame('behandelaar', $entry['context']['restoredBy']);
		$this->assertNotSame('', (string)$entry['context']['restoredAt']);
	}//end testARestoreIsRecordedWithItsActor()

	/**
	 * A case that is not in the recycle state cannot be restored out of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function testALiveCaseCannotBeRestored(): void {
		$this->mapper = new class {

			/**
			 * A row that was never deleted.
			 *
			 * @param string $identifier The UUID.
			 * @param mixed $register The register, unused here.
			 * @param mixed $schema The schema, unused here.
			 * @param bool $includeDeleted Whether the trash is searched too.
			 *
			 * @return object The entity.
			 */
			public function find(
				string $identifier,
				mixed $register = null,
				mixed $schema = null,
				bool $includeDeleted = false,
			): object {
				return CaseRecycleServiceTestEntity::aLiveCase();
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('case_not_deleted');

		$this->service()->restore(caseId: 'case-live');
	}//end testALiveCaseCannotBeRestored()

	/**
	 * The live case behind the retention clocks is read when everything to read it with is there.
	 *
	 * @return void
	 */
	public function testTheLiveCaseIsReadWhenItCanBe(): void {
		$register = new InMemoryRegister();
		$register->seed('case', 'case-1', ['title' => 'Dakkapel']);
		$failing = new class {

			/**
			 * A store that cannot be read.
			 *
			 * @param string $id      The uuid.
			 * @param mixed  $options The find options.
			 *
			 * @return array<string, mixed> Never.
			 */
			public function find(string $id, mixed $options = null): array {
				throw new RuntimeException('store down');
			}
		};

		$warnings = [];
		$service = function (?object $objects, array $config) use (&$warnings): CaseRecycleService {
			$settings = $this->createMock(SettingsService::class);
			$settings->method('getObjectService')->willReturn($objects);
			$settings->method('getConfigValue')->willReturnCallback(
				static fn (string $key, string $default = ''): string => ($config[$key] ?? $default)
			);
			$logger = $this->createMock(LoggerInterface::class);
			$logger->method('warning')->willReturnCallback(
				static function (string $message, array $context) use (&$warnings): void {
					$warnings[] = [$message, $context];
				}
			);

			return new CaseRecycleService(
				settingsService: $settings,
				windowReader: new DeletionWindowReader(settingsService: $settings, logger: $logger),
				userSession: $this->userSession,
				logger: $logger
			);
		};
		$config = ['register' => 'dossiq', 'case_schema' => 'case'];

		$this->assertSame(expected: 'Dakkapel', actual: $service($register, $config)->liveCase(caseId: 'case-1')['title']);
		$this->assertNull(actual: $service($register, $config)->liveCase(caseId: 'case-2'));
		$answering = new class {

			/**
			 * The finds asked.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * A store that answers every find.
			 *
			 * @param string $id      The uuid.
			 * @param mixed  $options The find options.
			 *
			 * @return array<string, mixed> The row.
			 */
			public function find(string $id, mixed $options = null): array {
				$this->asked[] = $id;
				return ['title' => 'anything'];
			}
		};
		$this->assertNull(actual: $service($answering, $config)->liveCase(caseId: ''));
		$this->assertNull(actual: $service(null, $config)->liveCase(caseId: 'case-1'));
		$this->assertNull(actual: $service($answering, ['register' => 'dossiq'])->liveCase(caseId: 'case-1'));
		$this->assertNull(actual: $service($answering, ['case_schema' => 'case'])->liveCase(caseId: 'case-1'));
		$this->assertSame(expected: [], actual: $answering->asked);
		$this->assertSame(expected: [], actual: $warnings);

		$this->assertNull(actual: $service($failing, $config)->liveCase(caseId: 'case-1'));
		$this->assertSame(
			expected: [['Dossiq: the case behind the retention clocks could not be read', ['caseId' => 'case-1', 'error' => 'store down']]],
			actual: $warnings
		);
	}//end testTheLiveCaseIsReadWhenItCanBe()

	/**
	 * Only a soft-deleted case is found as deleted: a miss, another schema and an empty id are not.
	 *
	 * @return void
	 */
	public function testOnlyADeletedCaseIsFoundAsDeleted(): void {
		$this->assertSame(expected: 'case-9', actual: $this->service()->findDeleted(caseId: 'case-9')->getUuid());
		$this->assertNull(actual: $this->service()->findDeleted(caseId: ''));

		$this->mapper = new class {

			/**
			 * A mapper that raises its miss.
			 *
			 * @return object Never.
			 */
			public function find(): object {
				throw new RuntimeException('no such object');
			}
		};
		$this->assertNull(actual: $this->service()->findDeleted(caseId: 'case-1'));

		$this->mapper = new class {

			/**
			 * A deleted row of another schema.
			 *
			 * @return object The entity.
			 */
			public function find(): object {
				return CaseRecycleServiceTestEntity::aDocument();
			}
		};
		$this->assertNull(actual: $this->service()->findDeleted(caseId: 'doc-1'));
	}//end testOnlyADeletedCaseIsFoundAsDeleted()

	/**
	 * Without the lens, without the table mappers, or with an unresolvable table, the lens scans every table.
	 *
	 * @return void
	 */
	public function testTheLensFallsBackOnTheScan(): void {
		$viewer = new RecycleViewer(forUser: 'archivaris', isAdmin: true);
		$this->assertSame(expected: 1, actual: $this->service(lens: true)->deletedCases(viewer: $viewer)['total']);

		$this->withTableMappers();
		$this->assertSame(expected: 1, actual: $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true))['total']);

		$finder = new class {

			/**
			 * An unconfigured id.
			 *
			 * @return object Never.
			 */
			public function find(): object {
				throw new RuntimeException('not configured');
			}
		};
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static fn (string $key, string $default = ''): string => match ($key) {
				'register' => 'dossiq',
				'case_schema' => 'case',
				default => $default,
			}
		);
		$this->settingsService->method('getOpenRegisterClass')->willReturnCallback(
			fn (string $class): ?object => match ($class) {
				CaseRecycleService::MAGIC_MAPPER => $this->mapper,
				CaseRecycleService::REGISTER_MAPPER, CaseRecycleService::SCHEMA_MAPPER => $finder,
				default => null,
			}
		);
		$viewer = new RecycleViewer(forUser: 'archivaris', isAdmin: true);
		$this->assertSame(expected: 1, actual: $this->service(lens: true)->deletedCases(viewer: $viewer)['total']);
	}//end testTheLensFallsBackOnTheScan()

	/**
	 * A trash that cannot be read lists nothing rather than failing the page.
	 *
	 * @return void
	 */
	public function testAnUnreadableTrashListsNothing(): void {
		$this->mapper = new class {

			/**
			 * A scan that fails.
			 *
			 * @return array<int, object> Never.
			 */
			public function findDeletedAcrossAllMagicTables(): array {
				throw new RuntimeException('database gone');
			}
		};

		$this->assertSame(expected: 0, actual: $this->service()->deletedCases(viewer: new RecycleViewer(forUser: 'archivaris', isAdmin: true))['total']);
	}//end testAnUnreadableTrashListsNothing()
}//end class

/**
 * The object entities this test hands the service.
 *
 * A named class rather than an anonymous one, because three tests need the
 * same shapes and an anonymous class cannot be referred to twice.
 */
class CaseRecycleServiceTestEntity {

	/**
	 * Build one entity.
	 *
	 * @param string $uuid The UUID.
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $payload The object payload.
	 * @param array<string, mixed> $deleted The deletion marker.
	 *
	 * @return ObjectEntity The entity, as OpenRegister's object service hands it back.
	 */
	public static function make(string $uuid, string $schema, array $payload, array $deleted): ObjectEntity {
		$entity = new class extends ObjectEntity {

			/**
			 * Whether the row is in the recycle state.
			 *
			 * @return bool True when soft-deleted.
			 */
			public function isSoftDeleted(): bool {
				return (($this->getDeleted() ?? []) !== []);
			}
		};
		$entity->setUuid($uuid);
		$entity->setSchema($schema);
		$entity->setObject($payload);
		$entity->setDeleted($deleted);

		return $entity;
	}//end make()

	/**
	 * A deleted case carrying the window OpenRegister states.
	 *
	 * @return object The entity.
	 */
	public static function aCase(): object {
		return self::make(
			uuid: 'case-9',
			schema: 'case',
			payload: ['identifier' => 'ZAAK-2026-0009', 'title' => 'Bezwaar tegen de aanslag'],
			deleted: [
				'deletedAt' => '2026-01-02T10:00:00+00:00',
				'deletedBy' => 'behandelaar',
				'retentionPeriod' => 30,
				'destroyableFrom' => '2034-01-31T10:00:00+00:00',
			]
		);
	}//end aCase()

	/**
	 * A deleted case from before the window was stated: a purge date, no more.
	 *
	 * @return object The entity.
	 */
	public static function anOlderCase(): object {
		return self::make(
			uuid: 'case-8',
			schema: 'case',
			payload: ['identifier' => 'ZAAK-2026-0008'],
			deleted: [
				'deleted' => '2026-01-02T10:00:00+00:00',
				'deletedBy' => 'behandelaar',
				'purgeDate' => '2034-01-31T10:00:00+00:00',
			]
		);
	}//end anOlderCase()

	/**
	 * A deleted row of another schema, which the lens leaves alone.
	 *
	 * @return object The entity.
	 */
	public static function aDocument(): object {
		return self::make(
			uuid: 'doc-1',
			schema: 'caseDocument',
			payload: ['title' => 'Bijlage'],
			deleted: ['deletedAt' => '2026-01-02T10:00:00+00:00']
		);
	}//end aDocument()

	/**
	 * A case that was never deleted.
	 *
	 * @return object The entity.
	 */
	public static function aLiveCase(): object {
		return self::make(
			uuid: 'case-live',
			schema: 'case',
			payload: ['identifier' => 'ZAAK-2026-0100'],
			deleted: []
		);
	}//end aLiveCase()
}//end class
