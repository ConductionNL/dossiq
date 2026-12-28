<?php

/**
 * MapsAndStoresDocumentContent: mapping a document in and out, storing its inhoud and stamping its file facts.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Service\Zgw\ZgwFieldMapping;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests the trait through a small host that holds the collaborators it expects.
 */
#[CoversClass(\OCA\Dossiq\Controller\Support\MapsAndStoresDocumentContent::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
final class MapsAndStoresDocumentContentTest extends TestCase {

	/**
	 * The EIO mapping every call gets.
	 *
	 * @var array<string, string>
	 */
	private const MAPPING = ['sourceRegister' => '5', 'sourceSchema' => '7'];

	/**
	 * The field mapping the ZGW service hands out.
	 *
	 * @var ZgwFieldMapping&MockObject
	 */
	private ZgwFieldMapping $fieldMapping;

	/**
	 * The document file store.
	 *
	 * @var ZgwDocumentServiceInterface&MockObject
	 */
	private ZgwDocumentServiceInterface $documents;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The object store; records every saveObject call.
	 *
	 * @var object
	 */
	private object $store;

	/**
	 * The host using the trait.
	 *
	 * @var object
	 */
	private object $host;

	/**
	 * Build the host over mocked collaborators and a recording object store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->fieldMapping = $this->createMock(originalClassName: ZgwFieldMapping::class);
		$zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$zgwService->method('fieldMapping')->willReturn($this->fieldMapping);
		$this->documents = $this->createMock(originalClassName: ZgwDocumentServiceInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->store = new class {
			/**
			 * Every saved object, with its options.
			 *
			 * @var array<int, array{object: array, options: object}>
			 */
			public array $saved = [];

			/**
			 * Record a save.
			 *
			 * @param array  $object  The data.
			 * @param object $options The save options.
			 *
			 * @return array
			 */
			public function saveObject(array $object, object $options): array {
				$this->saved[] = ['object' => $object, 'options' => $options];
				return $object;
			}//end saveObject()
		};
		$openRegister = $this->createMock(originalClassName: OpenRegisterBridge::class);
		$openRegister->method('objectService')->willReturn($this->store);

		$this->host = new class($zgwService, $this->documents, $openRegister, new MappedObjectCalls(), $this->logger) {
			use MapsAndStoresDocumentContent;

			/**
			 * Constructor.
			 *
			 * @param ZgwServiceInterface         $zgwService   The ZGW service.
			 * @param ZgwDocumentServiceInterface $documents    The file store.
			 * @param OpenRegisterBridge          $openRegister The object store bridge.
			 * @param MappedObjectCalls           $objects      The object calls.
			 * @param LoggerInterface             $logger       The logger.
			 */
			public function __construct(
				private ZgwServiceInterface $zgwService,
				private ZgwDocumentServiceInterface $documents,
				private OpenRegisterBridge $openRegister,
				private MappedObjectCalls $objects,
				private LoggerInterface $logger,
			) {
			}//end __construct()

			/**
			 * Call one of the trait's private methods.
			 *
			 * @param string $method The method.
			 * @param array  $args   Its named arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, array $args): mixed {
				return $this->$method(...$args);
			}//end call()
		};
	}//end setUp()

	/**
	 * A body sent with inhoud loses the mapped content: the content becomes a file, never an object field.
	 *
	 * @return void
	 */
	public function testABodyWithInhoudDropsTheMappedContent(): void {
		$body = ['titel' => 't', 'inhoud' => 'aGVsbG8='];
		$this->fieldMapping->expects($this->once())->method('inboundFor')->with($body, self::MAPPING)
			->willReturn(['title' => 't', 'content' => 'aGVsbG8=']);

		$mapped = $this->host->call('mapEioBody', ['body' => $body, 'mappingConfig' => self::MAPPING]);

		self::assertSame(expected: ['title' => 't'], actual: $mapped);
	}//end testABodyWithInhoudDropsTheMappedContent()

	/**
	 * A body without inhoud (absent or empty) keeps whatever the mapping produced.
	 *
	 * @return void
	 */
	public function testABodyWithoutInhoudKeepsTheMappedContent(): void {
		$this->fieldMapping->method('inboundFor')->willReturn(['title' => 't', 'content' => 'c']);

		self::assertSame(
			expected: ['title' => 't', 'content' => 'c'],
			actual: $this->host->call('mapEioBody', ['body' => ['titel' => 't'], 'mappingConfig' => self::MAPPING])
		);
		self::assertSame(
			expected: ['title' => 't', 'content' => 'c'],
			actual: $this->host->call('mapEioBody', ['body' => ['inhoud' => ''], 'mappingConfig' => self::MAPPING])
		);
	}//end testABodyWithoutInhoudKeepsTheMappedContent()

	/**
	 * Mapping out hands the object, the mapping and the collection URL to the field mapping and returns its answer.
	 *
	 * @return void
	 */
	public function testMappingOutPassesThroughTheFieldMapping(): void {
		$this->fieldMapping->expects($this->once())->method('outboundFor')
			->with(['id' => 'd-1'], self::MAPPING, 'https://x/eio')
			->willReturn(['url' => 'https://x/eio/d-1']);

		self::assertSame(
			expected: ['url' => 'https://x/eio/d-1'],
			actual: $this->host->call('mapEioOut', ['objectData' => ['id' => 'd-1'], 'mappingConfig' => self::MAPPING, 'baseUrl' => 'https://x/eio'])
		);
	}//end testMappingOutPassesThroughTheFieldMapping()

	/**
	 * A document without size or file id gets both stamped and is saved whole under its uuid.
	 *
	 * @return void
	 */
	public function testANewDocumentGetsSizeAndFileIdAndIsSavedWhole(): void {
		$this->documents->expects($this->once())->method('storeBase64')->with('d-1', 'report.pdf', 'aGVsbG8=')->willReturn(5);
		$this->documents->expects($this->once())->method('getFileId')->with('d-1', 'report.pdf')->willReturn(42);

		$result = $this->storeInhoud(['fileName' => 'report.pdf', 'title' => 't']);

		$expected = ['fileName' => 'report.pdf', 'title' => 't', 'fileSize' => 5, 'fileId' => 42, 'uuid' => 'd-1'];
		self::assertSame(expected: $expected, actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->store->saved);
		self::assertSame(expected: $expected, actual: $this->store->saved[0]['object']);
		self::assertSame(expected: '5', actual: $this->store->saved[0]['options']->target->register);
		self::assertSame(expected: '7', actual: $this->store->saved[0]['options']->target->schema);
	}//end testANewDocumentGetsSizeAndFileIdAndIsSavedWhole()

	/**
	 * A document with no file name, or an empty one, is stored as 'document'.
	 *
	 * @return void
	 */
	public function testAMissingOrEmptyFileNameIsStoredAsDocument(): void {
		$this->documents->expects($this->exactly(2))->method('storeBase64')->with('d-1', 'document', 'aGVsbG8=')->willReturn(5);
		$this->documents->expects($this->exactly(2))->method('getFileId')->with('d-1', 'document')->willReturn(42);

		$this->storeInhoud([]);
		$this->storeInhoud(['fileName' => '']);

		self::assertCount(expectedCount: 2, haystack: $this->store->saved);
	}//end testAMissingOrEmptyFileNameIsStoredAsDocument()

	/**
	 * A document that has its size and the right file id is not written again.
	 *
	 * @return void
	 */
	public function testAStampedDocumentIsNotSavedAgain(): void {
		$this->documents->method('storeBase64')->willReturn(5);
		$this->documents->method('getFileId')->willReturn(42);

		$data = ['fileName' => 'a.txt', 'fileSize' => 99, 'fileId' => '42'];

		self::assertSame(expected: $data, actual: $this->storeInhoud($data));
		self::assertSame(expected: [], actual: $this->store->saved);
	}//end testAStampedDocumentIsNotSavedAgain()

	/**
	 * A caller-supplied size is kept, but a missing or stale file id still gets stamped and saved.
	 *
	 * @return void
	 */
	public function testASuppliedSizeIsKeptButTheFileIdIsStillStamped(): void {
		$this->documents->method('storeBase64')->willReturn(5);
		$this->documents->method('getFileId')->willReturn(42);

		$result = $this->storeInhoud(['fileName' => 'a.txt', 'fileSize' => 99, 'fileId' => 7]);

		self::assertSame(expected: ['fileName' => 'a.txt', 'fileSize' => 99, 'fileId' => 42, 'uuid' => 'd-1'], actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->store->saved);
	}//end testASuppliedSizeIsKeptButTheFileIdIsStillStamped()

	/**
	 * A file id that cannot be resolved is logged and left off; the size is still stamped and saved.
	 *
	 * @return void
	 */
	public function testAnUnresolvableFileIdIsLoggedAndLeftOff(): void {
		$failure = new \RuntimeException('no node');
		$this->documents->method('storeBase64')->willReturn(5);
		$this->documents->method('getFileId')->willThrowException($failure);
		$this->logger->expects($this->once())->method('warning')
			->with('DRC could not resolve the file id for d-1: no node', ['exception' => $failure]);

		$result = $this->storeInhoud(['fileName' => 'a.txt']);

		self::assertSame(expected: ['fileName' => 'a.txt', 'fileSize' => 5, 'uuid' => 'd-1'], actual: $result);
		self::assertCount(expectedCount: 1, haystack: $this->store->saved);
	}//end testAnUnresolvableFileIdIsLoggedAndLeftOff()

	/**
	 * Without a resolved file id, a document that has its size is not written again.
	 *
	 * @return void
	 */
	public function testNoFileIdAndASizeMeansNoWrite(): void {
		$this->documents->method('storeBase64')->willReturn(5);
		$this->documents->method('getFileId')->willReturn(0);

		self::assertSame(expected: ['fileSize' => 3], actual: $this->storeInhoud(['fileSize' => 3]));
		self::assertSame(expected: [], actual: $this->store->saved);
	}//end testNoFileIdAndASizeMeansNoWrite()

	/**
	 * Store 'aGVsbG8=' for document d-1.
	 *
	 * @param array<string, mixed> $objectData The saved document.
	 *
	 * @return array<string, mixed>
	 */
	private function storeInhoud(array $objectData): array {
		return $this->host->call(
			'storeInhoud',
			['objectData' => $objectData, 'objectUuid' => 'd-1', 'inhoud' => 'aGVsbG8=', 'mappingConfig' => self::MAPPING]
		);
	}//end storeInhoud()
}//end class
