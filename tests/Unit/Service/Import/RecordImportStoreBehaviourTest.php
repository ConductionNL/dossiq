<?php

/**
 * The record-import store's source listing, case type versions, result
 * writes and refused stamps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Dossiq\Tests\Unit\Service\Import
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/case-record-import/spec.md#requirement-every-declared-source-record-is-imported-exactly-once-req-cri-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Import;

use DateTime;
use OCA\Dossiq\Service\Import\RecordCaseMapping;
use OCA\Dossiq\Service\Intake\CaseCreationAnnouncer;
use OCA\Dossiq\Service\Import\RecordImportStore;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Tests\Support\InMemoryRegister;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * What the store answers for each read and write, and when OpenRegister refuses one.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Import\RecordImportStore::class)]
#[UsesClass(\OCA\Dossiq\Service\Import\RecordLookups::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class RecordImportStoreBehaviourTest extends TestCase {

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Set up the logger double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The store under test.
	 *
	 * @return RecordImportStore
	 */
	private function store(): RecordImportStore {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => [
				'register' => 'dossiq',
				'case_schema' => 'case',
				'case_type_schema' => 'caseType',
				'result_schema' => 'result',
			][$key] ?? $default
		);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-10-20T09:00:00+02:00'));

		return new RecordImportStore(
			settingsService: $settings,
			mapping: $this->createMock(RecordCaseMapping::class),
			time: $time,
			logger: $this->logger,
		);
	}//end store()

	/**
	 * The source records are listed from the import's own register and schema.
	 *
	 * @return void
	 */
	public function testTheSourcesAreReadFromTheDeclaredSchema(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'record', uuid: 'rec-1', row: ['title' => 'A']);
		$register->seed(schema: 'other', uuid: 'x-1', row: ['title' => 'B']);

		self::assertSame(
			[['title' => 'A', 'id' => 'rec-1']],
			$this->store()->sources(objectService: $register, import: ['sourceRegister' => 'src', 'sourceSchema' => 'record'])
		);
	}//end testTheSourcesAreReadFromTheDeclaredSchema()

	/**
	 * An unreadable source is null, not an empty list, and is logged with the import key.
	 *
	 * @return void
	 */
	public function testUnreadableSourcesAreNullAndLogged(): void {
		$register = new InMemoryRegister();
		$register->missingSchemas = ['record'];

		$this->logger->expects($this->once())->method('error')->with(
			'RecordImportStore: the source records could not be read',
			$this->callback(static fn (array $context): bool => $context['import'] === 'woo' && $context['error'] !== '')
		);

		self::assertNull($this->store()->sources(objectService: $register, import: ['key' => 'woo', 'sourceSchema' => 'record']));
	}//end testUnreadableSourcesAreNullAndLogged()

	/**
	 * A field declaring a lookup carries the referenced object's field in place of its reference.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
	 *
	 * @return void
	 */
	public function testADeclaredLookupReplacesTheReferenceByTheNamedField(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'complaintCategory', uuid: 'cat-1', row: ['name' => 'Bejegening']);
		$register->seed(schema: 'complaint', uuid: 'c-1', row: ['category' => 'cat-1', 'subject' => 'A']);
		$register->seed(schema: 'complaint', uuid: 'c-2', row: ['category' => 'cat-gone', 'subject' => 'B']);
		$register->seed(schema: 'complaint', uuid: 'c-3', row: ['subject' => 'C']);

		$import = [
			'sourceRegister' => 'dossiq',
			'sourceSchema' => 'complaint',
			'fields' => [
				[
					'to' => 'properties',
					'from' => 'category',
					'lookup' => ['schema' => 'complaintCategory', 'field' => 'name'],
					'property' => ['name' => 'klachtCategorie'],
				],
				['to' => 'title', 'from' => 'subject'],
			],
		];

		$records = $this->store()->sources(objectService: $register, import: $import);

		self::assertSame(expected: 'Bejegening', actual: $records[0]['category']);
		self::assertNull(actual: $records[1]['category'], message: 'a reference to nothing leaves no value, not a bare uuid');
		self::assertArrayNotHasKey(key: 'category', array: $records[2]);
		self::assertSame(expected: 'A', actual: $records[0]['subject']);
	}//end testADeclaredLookupReplacesTheReferenceByTheNamedField()

	/**
	 * An unreadable lookup schema makes the sources unreadable, so nothing is moved half-resolved.
	 *
	 * @spec openspec/changes/archive/2026-12-07-complaint-patterns-read-complaint-cases/tasks.md#task-2.1
	 *
	 * @return void
	 */
	public function testAnUnreadableLookupMakesTheSourcesUnreadable(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'complaint', uuid: 'c-1', row: ['category' => 'cat-1']);
		$register->missingSchemas = ['complaintCategory'];

		$import = [
			'key' => 'klachten',
			'sourceSchema' => 'complaint',
			'fields' => [['to' => 'properties', 'from' => 'category', 'lookup' => ['schema' => 'complaintCategory']]],
		];

		self::assertNull(actual: $this->store()->sources(objectService: $register, import: $import));
	}//end testAnUnreadableLookupMakesTheSourcesUnreadable()

	/**
	 * An announcer that is told about a written case and answers that the event went out.
	 *
	 * @return CaseCreationAnnouncer&MockObject
	 */
	private function quietAnnouncer(): CaseCreationAnnouncer {
		$announcer = $this->createMock(originalClassName: CaseCreationAnnouncer::class);
		$announcer->method('announce')->willReturn(value: true);

		return $announcer;
	}//end quietAnnouncer()

	/**
	 * A written case is announced once, with the object service and what the write answered.
	 *
	 * The import runs as the system, where OpenRegister withholds the created
	 * event, so without this no listener binds the new case's term.
	 *
	 * @return void
	 */
	public function testAWrittenCaseIsAnnounced(): void {
		$register = new InMemoryRegister();
		$announcer = $this->createMock(originalClassName: CaseCreationAnnouncer::class);
		$announcer->expects($this->once())->method('announce')->with(
			$this->identicalTo(value: $register),
			$this->callback(callback: static fn (mixed $saved): bool => is_array($saved) === true && ($saved['id'] ?? '') === 'generated-1')
		)->willReturn(value: true);

		$caseId = $this->store()->writeCase(objectService: $register, mapped: ['case' => ['title' => 'T'], 'result' => ''], announcer: $announcer);

		self::assertSame(expected: 'generated-1', actual: $caseId);
	}//end testAWrittenCaseIsAnnounced()

	/**
	 * A refused case write announces nothing.
	 *
	 * @return void
	 */
	public function testARefusedCaseIsNotAnnounced(): void {
		$register = new InMemoryRegister();
		$register->refusedSchemas = ['case'];
		$announcer = $this->createMock(originalClassName: CaseCreationAnnouncer::class);
		$announcer->expects($this->never())->method('announce');

		$caseId = $this->store()->writeCase(objectService: $register, mapped: ['case' => ['title' => 'T'], 'result' => ''], announcer: $announcer);

		self::assertSame(expected: '', actual: $caseId);
	}//end testARefusedCaseIsNotAnnounced()

	/**
	 * Without an announcer the case is still written, and the gap is logged.
	 *
	 * @return void
	 */
	public function testWithoutAnAnnouncerTheCaseIsWrittenAndTheGapLogged(): void {
		$register = new InMemoryRegister();
		$this->logger->expects($this->once())->method('warning')->with('RecordImportStore: no announcer, so the imported case was written unannounced');

		$caseId = $this->store()->writeCase(objectService: $register, mapped: ['case' => ['title' => 'T'], 'result' => '']);

		self::assertSame(expected: 'generated-1', actual: $caseId);
		self::assertSame(expected: 1, actual: $register->writes);
	}//end testWithoutAnAnnouncerTheCaseIsWrittenAndTheGapLogged()

	/**
	 * Without a result type, only the case is written.
	 *
	 * @return void
	 */
	public function testACaseWithoutAResultWritesNoResult(): void {
		$register = new InMemoryRegister();

		$caseId = $this->store()->writeCase(
			objectService: $register,
			mapped: ['case' => ['title' => 'T'], 'result' => ''],
			announcer: $this->quietAnnouncer()
		);
		self::assertSame(expected: 'generated-1', actual: $caseId);
		self::assertSame([], $register->all('result'));
		self::assertSame(1, $register->writes);
	}//end testACaseWithoutAResultWritesNoResult()

	/**
	 * A refused result write still answers the case id, and is logged as a warning.
	 *
	 * @return void
	 */
	public function testARefusedResultKeepsTheCase(): void {
		$register = new InMemoryRegister();
		$register->refusedSchemas = ['result'];

		$this->logger->expects($this->once())->method('warning')->with(
			'RecordImportStore: the result of a closed record could not be written',
			$this->callback(static fn (array $context): bool => $context['case'] === 'generated-1')
		);

		$caseId = $this->store()->writeCase(
			objectService: $register,
			mapped: ['case' => ['title' => 'T'], 'result' => 'r-1'],
			announcer: $this->quietAnnouncer()
		);
		self::assertSame(expected: 'generated-1', actual: $caseId);
		self::assertSame([['title' => 'T', 'id' => 'generated-1']], $register->all('case'));
	}//end testARefusedResultKeepsTheCase()

	/**
	 * A refused case write answers an empty id and writes no result.
	 *
	 * @return void
	 */
	public function testARefusedCaseAnswersNoId(): void {
		$register = new InMemoryRegister();
		$register->refusedSchemas = ['case'];

		$this->logger->expects($this->once())->method('error')->with('RecordImportStore: the case could not be written', $this->anything());

		$caseId = $this->store()->writeCase(
			objectService: $register,
			mapped: ['case' => ['title' => 'T'], 'result' => 'r-1'],
			announcer: $this->quietAnnouncer()
		);
		self::assertSame(expected: '', actual: $caseId);
		self::assertSame([], $register->all('result'));
	}//end testARefusedCaseAnswersNoId()

	/**
	 * A saved entity answers its own uuid, and the result is written against that uuid.
	 *
	 * @return void
	 */
	public function testASavedEntityAnswersItsUuidAndCarriesTheResult(): void {
		$service = new class {
			/**
			 * Every write, in order.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $writes = [];

			/**
			 * Record the write and answer an entity for the case.
			 *
			 * @param array<string, mixed> $object        The object.
			 * @param string               $register      The register.
			 * @param string               $schema        The schema.
			 * @param bool                 $_rbac         Ignored.
			 * @param bool                 $_multitenancy Ignored.
			 *
			 * @return object|array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object|array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->writes[] = ['object' => $object, 'register' => $register, 'schema' => $schema];
				if ($schema !== 'case') {
					return $object;
				}

				return new class {
					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return 'case-uuid-7';
					}
				};
			}
		};

		self::assertSame('case-uuid-7', $this->store()->writeCase(objectService: $service, mapped: ['case' => ['title' => 'T'], 'result' => 'r-9']));
		self::assertSame(
			[
				['object' => ['title' => 'T'], 'register' => 'dossiq', 'schema' => 'case'],
				['object' => ['case' => 'case-uuid-7', 'resultType' => 'r-9'], 'register' => 'dossiq', 'schema' => 'result'],
			],
			$service->writes
		);
	}//end testASavedEntityAnswersItsUuidAndCarriesTheResult()

	/**
	 * A stamp without an "at" field writes only the case id.
	 *
	 * @return void
	 */
	public function testAStampWithoutAnAtFieldWritesOnlyTheCaseId(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'record', uuid: 'rec-1', row: ['title' => 'T']);

		$stamped = $this->store()->stamp(
			objectService: $register,
			import: ['sourceRegister' => 'src', 'sourceSchema' => 'record', 'stamp' => ['caseId' => 'movedTo']],
			sourceId: 'rec-1',
			caseId: 'case-1'
		);

		self::assertTrue($stamped);
		self::assertSame('case-1', $register->row('record', 'rec-1')['movedTo']);
		self::assertArrayNotHasKey('movedAt', $register->row('record', 'rec-1'));
	}//end testAStampWithoutAnAtFieldWritesOnlyTheCaseId()

	/**
	 * A refused stamp answers false and is logged with the record id.
	 *
	 * @return void
	 */
	public function testARefusedStampAnswersFalse(): void {
		$register = new class extends InMemoryRegister {
			/**
			 * Refuse every read.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return array|null
			 */
			public function find(...$args): ?array {
				$args = LegacyObjectArgs::flatten(args: $args);
				throw new RuntimeException('down');
			}//end find()
		};

		$this->logger->expects($this->once())->method('error')->with(
			'RecordImportStore: the stamp was refused',
			$this->callback(static fn (array $context): bool => $context['record'] === 'rec-1' && $context['error'] === 'down')
		);

		self::assertFalse(
			$this->store()->stamp(
				objectService: $register,
				import: ['sourceSchema' => 'record', 'stamp' => ['caseId' => 'movedTo']],
				sourceId: 'rec-1',
				caseId: 'case-1'
			)
		);
	}//end testARefusedStampAnswersFalse()

	/**
	 * Looked up by identifier, the case type answers the highest in-use version, not a draft or superseded one.
	 *
	 * @return void
	 */
	public function testTheCaseTypeByIdentifierIsTheHighestVersionInUse(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'v1', row: ['identifier' => 'woo', 'version' => 1]);
		$register->seed(schema: 'caseType', uuid: 'v3', row: ['identifier' => 'woo', 'version' => 3]);
		$register->seed(schema: 'caseType', uuid: 'v4', row: ['identifier' => 'woo', 'version' => 4, 'isDraft' => true]);
		$register->seed(schema: 'caseType', uuid: 'v5', row: ['identifier' => 'woo', 'version' => 5, 'supersededBy' => 'v6']);
		$register->seed(schema: 'caseType', uuid: 'v2', row: ['identifier' => 'woo', 'version' => 2]);

		self::assertSame('v3', $this->store()->caseType(objectService: $register, caseType: 'woo')['id']);
	}//end testTheCaseTypeByIdentifierIsTheHighestVersionInUse()

	/**
	 * Version 1 keeps the identifier as its slug, and find() answers a slug: that superseded
	 * version gives way to the version in use. Asked for by its own uuid it is answered as it is.
	 *
	 * @return void
	 */
	public function testASupersededVersionFoundBySlugGivesWayToTheVersionInUse(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'v1', row: ['identifier' => 'woo-verzoek', 'version' => 1, 'supersededBy' => 'v2']);
		$register->seed(schema: 'caseType', uuid: 'v2', row: ['identifier' => 'woo-verzoek', 'version' => 2]);
		$register->slug(schema: 'caseType', slug: 'woo-verzoek', uuid: 'v1');

		self::assertSame('v2', $this->store()->caseType(objectService: $register, caseType: 'woo-verzoek')['id']);
		self::assertSame('v1', $this->store()->caseType(objectService: $register, caseType: 'v1')['id']);
	}//end testASupersededVersionFoundBySlugGivesWayToTheVersionInUse()

	/**
	 * When no version is in use, the first one found is answered rather than nothing.
	 *
	 * @return void
	 */
	public function testWithNoVersionInUseTheFirstFoundIsAnswered(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'd1', row: ['identifier' => 'woo', 'version' => 1, 'isDraft' => true]);
		$register->seed(schema: 'caseType', uuid: 'd2', row: ['identifier' => 'woo', 'version' => 2, 'supersededBy' => ' x ']);

		self::assertSame('d1', $this->store()->caseType(objectService: $register, caseType: 'woo')['id']);
	}//end testWithNoVersionInUseTheFirstFoundIsAnswered()

	/**
	 * The case types in use leave out drafts and superseded versions; a blank supersededBy counts as in use.
	 *
	 * @return void
	 */
	public function testTheCaseTypesInUseLeaveOutDraftsAndSupersededOnes(): void {
		$register = new InMemoryRegister();
		$register->seed(schema: 'caseType', uuid: 'a', row: ['version' => 1]);
		$register->seed(schema: 'caseType', uuid: 'b', row: ['isDraft' => true]);
		$register->seed(schema: 'caseType', uuid: 'c', row: ['supersededBy' => 'a']);
		$register->seed(schema: 'caseType', uuid: 'd', row: ['supersededBy' => '  ', 'isDraft' => false]);

		self::assertSame(
			['a', 'd'],
			array_column($this->store()->caseTypesInUse(objectService: $register), 'id')
		);
	}//end testTheCaseTypesInUseLeaveOutDraftsAndSupersededOnes()

	/**
	 * A listing reads every full page and stops after the first short one.
	 *
	 * @return void
	 */
	public function testAListingPagesUntilAShortPage(): void {
		$register = new InMemoryRegister();
		$register->pages = true;
		for ($i = 0; $i < 1001; $i++) {
			$register->seed(schema: 'record', uuid: 'rec-' . $i, row: []);
		}

		$rows = $this->store()->listAll(objectService: $register, register: 'src', schema: 'record', filters: []);

		self::assertCount(1001, $rows);
		self::assertSame('rec-1000', $rows[1000]['id']);
	}//end testAListingPagesUntilAShortPage()

	/**
	 * The id is read from id, then @self.id, then uuid.
	 *
	 * @return void
	 */
	public function testTheIdIsReadInOrderOfPreference(): void {
		$store = $this->store();

		self::assertSame('a', $store->idOf(row: ['id' => 'a', '@self' => ['id' => 'b'], 'uuid' => 'c']));
		self::assertSame('b', $store->idOf(row: ['@self' => ['id' => 'b'], 'uuid' => 'c']));
		self::assertSame('c', $store->idOf(row: ['uuid' => 'c']));
	}//end testTheIdIsReadInOrderOfPreference()
}//end class
