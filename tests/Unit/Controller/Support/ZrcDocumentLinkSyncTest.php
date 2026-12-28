<?php

/**
 * ZRC document link sync test.
 *
 * The DRC ObjectInformatieObjecten kept in step with a zaak's
 * ZaakInformatieObjecten, built straight on the class rather than through
 * ZrcController (ZrcControllerCoverageTest covers that path): a create saves
 * the inbound-mapped link, a delete removes every matching link and names an
 * unsearchable mapping, and a deleted zaak pages through its ZIOs.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\ZgwSearchScope;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwFieldMapping::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwInboundMapping::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcDocumentLinkSync::class)]
class ZrcDocumentLinkSyncTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * What the store was asked, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public array $calls = [];

	/**
	 * The pages a search answers, in order.
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	public array $pages = [];

	/**
	 * The rows find() answers, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $rows = [];

	/**
	 * The messages logged, as `level: message`.
	 *
	 * @var array<int, string>
	 */
	private array $logged = [];

	/**
	 * The ZGW service the sync reads through.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface&MockObject $zgw;

	/**
	 * The sync over a ZGW service whose store records every call.
	 *
	 * @param array<string, array<string, mixed>|null> $mappings The stored ZGW mappings, by key.
	 *
	 * @return ZrcDocumentLinkSync
	 */
	private function sync(array $mappings): ZrcDocumentLinkSync {
		$store = new class ($this) {
			/**
			 * Constructor.
			 *
			 * @param ZrcDocumentLinkSyncTest $test The test, holding the answers and the calls.
			 */
			public function __construct(private ZrcDocumentLinkSyncTest $test) {
			}

			/**
			 * Record a search query.
			 *
			 * @param array<string, mixed> $requestParams The parameters.
			 * @param mixed                $register      The register.
			 * @param mixed                $schema        The schema.
			 *
			 * @return array<string, mixed>
			 */
			public function buildSearchQuery(array $requestParams, mixed $register, mixed $schema): array {
				return ['params' => $requestParams, 'register' => $register, 'schema' => $schema];
			}

			/**
			 * Answer the next page.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return array<string, mixed>
			 */
			public function searchObjectsPaginated(array $query): array {
				$this->test->calls[] = ['search', $query];
				return ['results' => (array_shift($this->test->pages) ?? [])];
			}

			/**
			 * Answer a row.
			 *
			 * @param string $uuid    The uuid.
			 * @param mixed  $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function find(string $uuid, mixed $options): array {
				$this->test->calls[] = ['find', $uuid];
				return $this->test->rows[$uuid];
			}

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object  The object.
			 * @param mixed                $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, mixed $options): array {
				$this->test->calls[] = ['save', $object, $options->target->register, $options->target->schema];
				return $object;
			}

			/**
			 * Record a delete.
			 *
			 * @param object $deletion The deletion.
			 *
			 * @return bool
			 */
			public function deleteObject(object $deletion): bool {
				$this->test->calls[] = ['delete', $deletion->uuid];
				return true;
			}
		};

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		foreach (['debug', 'info', 'warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(function (string $message) use ($level): void {
				$this->logged[] = $level . ': ' . $message;
			});
		}

		$mappingService = $this->createMock(originalClassName: ZgwMappingServiceInterface::class);
		$mappingService->method('getMapping')->willReturnCallback(static fn (string $key): ?array => $mappings[$key] ?? null);

		$this->zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($this->zgw)->method('objectService')->willReturn($store);
		$this->partsOf($this->zgw)->method('baseUrl')->willReturn('https://h/zaken/api/v1/zaken');
		$this->zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '12', 'sourceSchema' => '34']);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new ZrcDocumentLinkSync(zgwService: $this->zgw, request: $this->createMock(originalClassName: IRequest::class), l10n: $l10n, mappings: $mappingService, logger: $logger, openRegister: $this->bridgeOf($this->zgw));
	}//end sync()

	/**
	 * A new ZIO saves its inbound-mapped link into the link's register and schema; empty URLs save nothing.
	 *
	 * @return void
	 */
	public function testACreatedLinkIsSavedWhereItsMappingSays(): void {
		$sync = $this->sync(mappings: ['objectinformatieobject' => ['sourceRegister' => '21', 'sourceSchema' => '22']]);
		$this->mappingOf($this->zgw)->method('inboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($this->zgw)->method('inbound')->willReturnCallback(
			static fn (array $body): array => [
				'object' => $body['object'],
				'document' => $body['informatieobject'],
				'type' => $body['objectType'],
			]
		);

		$sync->syncCreateObjectInformatieObject(caseUrl: 'https://z/1', ioUrl: 'https://io/1');
		$sync->syncCreateObjectInformatieObject(caseUrl: '', ioUrl: 'https://io/1');

		$this->assertSame(
			expected: [['save', ['object' => 'https://z/1', 'document' => 'https://io/1', 'type' => 'case'], '21', '22']],
			actual: $this->calls
		);
		$this->assertSame(expected: ['info: zrc-005a: Created ObjectInformatieObject for zaak/io sync'], actual: $this->logged);
	}//end testACreatedLinkIsSavedWhereItsMappingSays()

	/**
	 * A deleted ZIO removes every link to its zaak and document, by id or by @self id.
	 *
	 * @return void
	 */
	public function testADeletedLinkRemovesEveryMatchingLink(): void {
		$sync = $this->sync(mappings: ['objectinformatieobject' => ['sourceRegister' => '21', 'sourceSchema' => '22']]);
		$this->pages = [[['id' => 'oio-1'], ['@self' => ['id' => 'oio-2']], ['title' => 'no id']]];

		$sync->syncDeleteObjectInformatieObject(caseUrl: 'https://z/1', ioUrl: 'https://io/1');

		$this->assertSame(
			expected: [
				['search', ['params' => ['object' => 'https://z/1', 'document' => 'https://io/1'], 'register' => 21, 'schema' => 22]],
				['delete', 'oio-1'],
				['delete', 'oio-2'],
			],
			actual: $this->calls
		);
	}//end testADeletedLinkRemovesEveryMatchingLink()

	/**
	 * An unsearchable link mapping deletes nothing and names the orphan it leaves.
	 *
	 * @return void
	 */
	public function testAnUnsearchableLinkMappingNamesTheOrphan(): void {
		$sync = $this->sync(mappings: ['objectinformatieobject' => ['sourceRegister' => 'slug', 'sourceSchema' => '22']]);

		$sync->syncDeleteObjectInformatieObject(caseUrl: 'https://z/1', ioUrl: 'https://io/1');

		$this->assertSame(expected: [], actual: $this->calls);
		$this->assertSame(
			expected: [
				'error: zrc-005b: objectinformatieobject mapping has no searchable register/schema, '
				. 'so the OIO for https://io/1 is being left behind as an orphan',
			],
			actual: $this->logged
		);
	}//end testAnUnsearchableLinkMappingNamesTheOrphan()

	/**
	 * A deleted zaak pages through its ZIOs, 100 at a time, and removes the link of each one it can read.
	 *
	 * @return void
	 */
	public function testADeletedZaakRemovesTheLinkOfEachZio(): void {
		$sync = $this->sync(mappings: ['objectinformatieobject' => ['sourceRegister' => '21', 'sourceSchema' => '22']]);
		$this->rows['zio-1'] = ['case' => 'case-1', 'document' => 'https://io/1'];
		$this->rows['zio-2'] = ['zaak' => 'case-1', 'informatieobject' => ''];
		$fullPage = array_fill(0, 99, ['title' => 'no id']);
		array_unshift($fullPage, ['id' => 'zio-1']);
		// One queue for every search: the first ZIO page, the link search of zio-1 (no link), the second ZIO page.
		$this->pages = [$fullPage, [], [['@self' => ['id' => 'zio-2']]]];

		$zioScope = new ZgwSearchScope(register: 12, schema: 34);
		$sync->syncDeleteOiosOfCase(uuid: 'case-1', zioScope: $zioScope);

		$searches = array_values(array_filter($this->calls, static fn (array $call): bool => $call[0] === 'search'));
		$this->assertSame(
			expected: [
				['case' => 'case-1', '_limit' => 100, '_page' => 1],
				['object' => 'https://h/zaken/api/v1/zaken/case-1', 'document' => 'https://io/1'],
				['case' => 'case-1', '_limit' => 100, '_page' => 2],
			],
			actual: array_map(static fn (array $call): array => $call[1]['params'], $searches)
		);
		$finds = array_values(array_filter($this->calls, static fn (array $call): bool => $call[0] === 'find'));
		$this->assertSame(expected: [['find', 'zio-1'], ['find', 'zio-2']], actual: $finds);
		$this->assertSame(expected: [], actual: $this->logged);
	}//end testADeletedZaakRemovesTheLinkOfEachZio()

	/**
	 * A zaak delete over a ZIO mapping that cannot be searched is refused with a 409 and searches nothing (zrc-023).
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testAZaakDeleteOverAnUnsearchableZioMappingIsRefused(): void {
		$sync = $this->sync(mappings: ['zaakinformatieobject' => ['sourceRegister' => 'slug', 'sourceSchema' => '34']]);

		$refusal = $sync->syncDeleteOiosBeforeCaseDelete(uuid: 'case-1');

		$this->assertNotNull(actual: $refusal);
		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $refusal->getStatus());
		$this->assertSame(expected: 'zaakinformatieobject-mapping-unsearchable', actual: $refusal->getData()['code']);
		$this->assertStringStartsWith(prefix: 'This case cannot be deleted yet.', string: $refusal->getData()['detail']);
		$this->assertSame(expected: [], actual: $this->calls);
		$this->assertSame(
			expected: [
				'error: zrc-023: refusing to delete zaak case-1: the zaakinformatieobject mapping has no searchable '
				. 'register/schema, so linked OIOs in DRC cannot be sync-deleted',
			],
			actual: $this->logged
		);
	}//end testAZaakDeleteOverAnUnsearchableZioMappingIsRefused()

	/**
	 * Without a ZIO mapping a zaak delete goes on with nothing to clean up; with a searchable one it pages its ZIOs first.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 *
	 * @return void
	 */
	public function testAZaakDeleteGoesOnAfterItsZioLinksAreCleanedUp(): void {
		$this->assertNull(actual: $this->sync(mappings: [])->syncDeleteOiosBeforeCaseDelete(uuid: 'case-1'));
		$this->assertSame(expected: [], actual: $this->calls);

		$sync = $this->sync(mappings: ['zaakinformatieobject' => ['sourceRegister' => '12', 'sourceSchema' => '34']]);
		$this->pages = [[]];

		$this->assertNull(actual: $sync->syncDeleteOiosBeforeCaseDelete(uuid: 'case-1'));
		$this->assertSame(expected: 'search', actual: $this->calls[0][0]);
		$this->assertSame(expected: ['case' => 'case-1', '_limit' => 100, '_page' => 1], actual: $this->calls[0][1]['params']);
		$this->assertSame(expected: 12, actual: $this->calls[0][1]['register']);
		$this->assertSame(expected: 34, actual: $this->calls[0][1]['schema']);
		$this->assertSame(expected: [], actual: $this->logged);
	}//end testAZaakDeleteGoesOnAfterItsZioLinksAreCleanedUp()
}//end class
