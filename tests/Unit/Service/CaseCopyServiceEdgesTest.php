<?php

/**
 * Edge tests for CaseCopyService: every way the store can fail or answer oddly.
 *
 * The happy paths are in CaseCopyServiceTest. Here each failure is asserted
 * by its outcome: which refusal the caller gets, or that the copy is still
 * written without the part that failed, and what was logged.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/case-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\CaseCopyService;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Failures of the store, and the shapes it may answer in.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseCopyService::class)]
#[UsesClass(\OCA\Dossiq\Service\DocumentLinkStore::class)]
class CaseCopyServiceEdgesTest extends TestCase {

	/**
	 * Config values by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = [
			'register' => 'dossiq',
			'case_schema' => 'case',
			'case_document_schema' => 'caseDocument',
			'case_type_schema' => 'caseType',
		];
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over a fake store whose behaviour each test sets.
	 *
	 * @param object|null $objectService The fake store, or null when OpenRegister is absent.
	 *
	 * @return CaseCopyService
	 */
	private function service(?object $objectService): CaseCopyService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			fn (string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$settings->method('getObjectService')->willReturn($objectService);

		return new CaseCopyService($settings, $this->logger);
	}//end service()

	/**
	 * A fake store driven by closures.
	 *
	 * @param callable(string): mixed $find    Answers find() by id.
	 * @param callable(array): mixed  $save    Answers saveObject().
	 * @param callable(array): mixed  $findAll Answers findAll().
	 *
	 * @return object
	 */
	private function store(callable $find, callable $save, ?callable $findAll = null): object {
		$findAll = ($findAll ?? static fn (array $query): array => []);

		return new class($find, $save, $findAll) {
			/**
			 * The objects saved, in order, with their schema.
			 *
			 * @var array<int, array{schema: string, object: array<string, mixed>}>
			 */
			public array $saved = [];

			/**
			 * The findAll queries asked.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param mixed $find    find() behaviour.
			 * @param mixed $save    saveObject() behaviour.
			 * @param mixed $findAll findAll() behaviour.
			 */
			public function __construct(private $find, private $save, private $findAll) {
			}//end __construct()

			/**
			 * Find one object.
			 *
			 * @param string                 $id      The id.
			 * @param ObjectFindOptions|null $options The register and schema.
			 *
			 * @return mixed
			 */
			public function find(string $id, ?ObjectFindOptions $options = null): mixed {
				return ($this->find)($id);
			}//end find()

			/**
			 * Save one object.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param ObjectSaveOptions    $options The target.
			 *
			 * @return mixed
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): mixed {
				$this->saved[] = ['schema' => (string)$options->target->schema, 'object' => $object];
				return ($this->save)($object);
			}//end saveObject()

			/**
			 * Find many.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return mixed
			 */
			public function findAll(array $query): mixed {
				$this->queries[] = $query;
				return ($this->findAll)($query);
			}//end findAll()
		};
	}//end store()

	/**
	 * A find() that knows one source case (and no case type).
	 *
	 * @param mixed $case What find('case-1') answers.
	 *
	 * @return callable(string): mixed
	 */
	private function finds(mixed $case = ['id' => 'case-1', 'title' => 'Bron', 'caseType' => 'type-1']): callable {
		return static fn (string $id): mixed => ($id === 'case-1' ? $case : null);
	}//end finds()

	/**
	 * A save that mints an id.
	 *
	 * @return callable(array): array
	 */
	private function mints(): callable {
		$n = 0;
		return static function (array $object) use (&$n): array {
			$n++;
			return $object + ['id' => 'new-' . $n];
		};
	}//end mints()

	/**
	 * Without OpenRegister the copy is refused as storage_unavailable.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceTheStorageIsUnavailable(): void {
		$this->expectExceptionObject(new RuntimeException('storage_unavailable'));

		$this->service(objectService: null)->copy('case-1');
	}//end testWithoutAnObjectServiceTheStorageIsUnavailable()

	/**
	 * Without a configured case schema the copy is refused the same way, before any read.
	 *
	 * @return void
	 */
	public function testWithoutACaseSchemaTheStorageIsUnavailable(): void {
		$this->config['case_schema'] = '';
		$store = $this->store(find: static fn (string $id): mixed => throw new \LogicException('must not read'), save: $this->mints());

		$this->expectExceptionObject(new RuntimeException('storage_unavailable'));

		$this->service(objectService: $store)->copy('case-1');
	}//end testWithoutACaseSchemaTheStorageIsUnavailable()

	/**
	 * An empty source id is not looked up: case_not_found.
	 *
	 * @return void
	 */
	public function testAnEmptySourceIdIsNotFound(): void {
		$store = $this->store(find: static fn (string $id): mixed => throw new \LogicException('must not read'), save: $this->mints());

		$this->expectExceptionObject(new RuntimeException('case_not_found'));

		$this->service(objectService: $store)->copy('');
	}//end testAnEmptySourceIdIsNotFound()

	/**
	 * A lookup that throws is a miss (logged at debug), so case_not_found.
	 *
	 * @return void
	 */
	public function testALookupThatThrowsIsNotFound(): void {
		$store = $this->store(find: static fn (string $id): mixed => throw new RuntimeException('denied'), save: $this->mints());
		$this->logger->expects($this->once())->method('debug')
			->with('CaseCopyService: object lookup failed', ['id' => 'case-1', 'exception' => 'denied']);

		$this->expectExceptionObject(new RuntimeException('case_not_found'));

		$this->service(objectService: $store)->copy('case-1');
	}//end testALookupThatThrowsIsNotFound()

	/**
	 * A refused write is copy_failed, with the cause logged as an error.
	 *
	 * @return void
	 */
	public function testARefusedWriteIsCopyFailed(): void {
		$store = $this->store(find: $this->finds(), save: static fn (array $o): mixed => throw new RuntimeException('validation'));
		$this->logger->expects($this->once())->method('error')
			->with('CaseCopyService: could not write the copy', ['caseId' => 'case-1', 'exception' => 'validation']);

		$this->expectExceptionObject(new RuntimeException('copy_failed'));

		$this->service(objectService: $store)->copy('case-1');
	}//end testARefusedWriteIsCopyFailed()

	/**
	 * A write that answers no id is copy_failed too: the copy cannot be addressed.
	 *
	 * @return void
	 */
	public function testAWriteWithoutAnIdIsCopyFailed(): void {
		$store = $this->store(find: $this->finds(), save: static fn (array $o): array => $o);

		$this->expectExceptionObject(new RuntimeException('copy_failed'));

		$this->service(objectService: $store)->copy('case-1');
	}//end testAWriteWithoutAnIdIsCopyFailed()

	/**
	 * Entities are read through jsonSerialize(), both the source and the written copy.
	 *
	 * @return void
	 */
	public function testEntitiesAreReadThroughJsonSerialize(): void {
		$entity = static fn (array $data): \JsonSerializable => new class($data) implements \JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private array $data) {
			}//end __construct()

			/**
			 * The data.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}//end jsonSerialize()
		};
		$store = $this->store(
			find: static fn (string $id): mixed => ($id === 'case-1' ? $entity(['id' => 'case-1', 'title' => 'Bron']) : null),
			save: static fn (array $o): object => $entity($o + ['id' => 'new-1'])
		);

		$copy = $this->service(objectService: $store)->copy('case-1');

		self::assertSame('new-1', $copy['id']);
		self::assertSame('Copy of Bron', $copy['title']);
		self::assertSame(0, $copy['documentsLinked']);
	}//end testEntitiesAreReadThroughJsonSerialize()

	/**
	 * A plain object is read by its public properties; a scalar answer is nothing.
	 *
	 * @return void
	 */
	public function testAPlainObjectIsReadByItsPropertiesAndAScalarIsNothing(): void {
		$store = $this->store(
			find: static fn (string $id): mixed => match ($id) {
				'case-1' => (object)['id' => 'case-1', 'title' => 'Bron', 'caseType' => 'type-1'],
				'type-1' => 'not-an-object',
				default => null,
			},
			save: static fn (array $o): object => (object)($o + ['id' => 'new-7'])
		);

		$copy = $this->service(objectService: $store)->copy('case-1');

		self::assertSame('new-7', $copy['id']);
		self::assertSame('Copy of Bron', $copy['title']);
		// The case type answered a scalar: no initial status, the copy is still written.
		self::assertArrayNotHasKey('status', $store->saved[0]['object']);
	}//end testAPlainObjectIsReadByItsPropertiesAndAScalarIsNothing()

	/**
	 * A JsonSerializable whose serialisation is not an array falls back to its properties.
	 *
	 * @return void
	 */
	public function testAScalarSerialisationFallsBackToProperties(): void {
		$odd = new class implements \JsonSerializable {
			/**
			 * The id.
			 *
			 * @var string
			 */
			public string $id = 'new-9';

			/**
			 * Not an array.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'odd';
			}//end jsonSerialize()
		};
		$store = $this->store(find: $this->finds(), save: static fn (array $o): object => $odd);

		self::assertSame('new-9', $this->service(objectService: $store)->copy('case-1')['id']);
	}//end testAScalarSerialisationFallsBackToProperties()

	/**
	 * Without a case type schema, or without a type on the source, no type is read.
	 *
	 * @return void
	 */
	public function testNoTypeIsReadWithoutASchemaOrAType(): void {
		$this->config['case_type_schema'] = '';
		$asked = [];
		$find = static function (string $id) use (&$asked): mixed {
			$asked[] = $id;
			return match ($id) {
				'case-1' => ['id' => 'case-1', 'title' => 'Bron', 'caseType' => 'type-1'],
				'case-2' => ['id' => 'case-2', 'title' => 'Zonder type'],
				default => ['id' => $id, 'initialStatus' => 'st-x'],
			};
		};
		$store = $this->store(find: $find, save: $this->mints());
		$service = $this->service(objectService: $store);

		$service->copy('case-1');
		$this->config['case_type_schema'] = 'caseType';
		$service->copy('case-2');

		self::assertSame(['case-1', 'case-2'], $asked);
		self::assertArrayNotHasKey('status', $store->saved[0]['object']);
		self::assertArrayNotHasKey('status', $store->saved[1]['object']);
	}//end testNoTypeIsReadWithoutASchemaOrAType()

	/**
	 * A blank given title falls back to the proposed one.
	 *
	 * @return void
	 */
	public function testABlankTitleFallsBackToTheProposal(): void {
		$store = $this->store(find: $this->finds(), save: $this->mints());

		$this->service(objectService: $store)->copy('case-1', ['title' => '   ']);

		self::assertSame('Copy of Bron', $store->saved[0]['object']['title']);
	}//end testABlankTitleFallsBackToTheProposal()

	/**
	 * Without a caseDocument schema no document is read or linked.
	 *
	 * @return void
	 */
	public function testWithoutADocumentSchemaNothingIsLinked(): void {
		$this->config['case_document_schema'] = '';
		$store = $this->store(find: $this->finds(), save: $this->mints());

		$copy = $this->service(objectService: $store)->copy('case-1', ['documents' => true]);

		self::assertSame(0, $copy['documentsLinked']);
		self::assertSame([], $store->queries);
		self::assertCount(1, $store->saved);
	}//end testWithoutADocumentSchemaNothingIsLinked()

	/**
	 * The documents are read in a wrapped answer; rows without a document are skipped,
	 * and the query names the source case.
	 *
	 * @return void
	 */
	public function testAWrappedAnswerIsUnwrappedAndRowsWithoutADocumentSkipped(): void {
		$store = $this->store(
			find: $this->finds(),
			save: $this->mints(),
			findAll: static fn (array $q): array => [
				'results' => [
					['document' => 'nc://file/1', 'title' => 'Tekening', 'description' => 'v2'],
					['document' => '', 'title' => 'Leeg'],
					['title' => 'Geen document'],
				],
			]
		);

		$copy = $this->service(objectService: $store)->copy('case-1', ['documents' => true]);

		self::assertSame(1, $copy['documentsLinked']);
		self::assertSame(
			['filters' => ['register' => 'dossiq', 'schema' => 'caseDocument', 'case' => 'case-1'], 'limit' => 200],
			$store->queries[0]
		);
		$link = $store->saved[1]['object'];
		self::assertSame('caseDocument', $store->saved[1]['schema']);
		self::assertSame(['case' => 'new-1', 'document' => 'nc://file/1', 'title' => 'Tekening', 'description' => 'v2'], array_diff_key($link, ['registrationDate' => true]));
		self::assertSame(date('Y-m-d'), $link['registrationDate']);
	}//end testAWrappedAnswerIsUnwrappedAndRowsWithoutADocumentSkipped()

	/**
	 * A findAll answer that is not a list links nothing.
	 *
	 * @return void
	 */
	public function testANonListAnswerLinksNothing(): void {
		$store = $this->store(find: $this->finds(), save: $this->mints(), findAll: static fn (array $q): string => 'nope');

		self::assertSame(0, $this->service(objectService: $store)->copy('case-1', ['documents' => true])['documentsLinked']);
		self::assertCount(1, $store->saved);
	}//end testANonListAnswerLinksNothing()

	/**
	 * A failing documents read is a warning; the copy is still returned.
	 *
	 * @return void
	 */
	public function testAFailingDocumentsReadIsAWarning(): void {
		$store = $this->store(find: $this->finds(), save: $this->mints(), findAll: static fn (array $q): mixed => throw new RuntimeException('index down'));
		$this->logger->expects($this->once())->method('warning')
			->with('CaseCopyService: could not read the source case documents', ['caseId' => 'case-1', 'exception' => 'index down']);

		$copy = $this->service(objectService: $store)->copy('case-1', ['documents' => true]);

		self::assertSame('new-1', $copy['id']);
		self::assertSame(0, $copy['documentsLinked']);
	}//end testAFailingDocumentsReadIsAWarning()

	/**
	 * A link that cannot be saved is a warning and is not counted; the others still are.
	 *
	 * @return void
	 */
	public function testALinkThatCannotBeSavedIsNotCounted(): void {
		$n = 0;
		$save = static function (array $o) use (&$n): array {
			$n++;
			if (($o['document'] ?? '') === 'nc://file/bad') {
				throw new RuntimeException('quota');
			}
			return $o + ['id' => 'new-' . $n];
		};
		$store = $this->store(
			find: $this->finds(),
			save: $save,
			findAll: static fn (array $q): array => [['document' => 'nc://file/bad'], ['document' => 'nc://file/ok']]
		);
		$this->logger->expects($this->once())->method('warning')
			->with('CaseCopyService: could not link a document onto the copy', ['case' => 'new-1', 'exception' => 'quota']);

		$copy = $this->service(objectService: $store)->copy('case-1', ['documents' => true]);

		self::assertSame(1, $copy['documentsLinked']);
	}//end testALinkThatCannotBeSavedIsNotCounted()
}//end class
