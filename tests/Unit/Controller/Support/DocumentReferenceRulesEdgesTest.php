<?php

/**
 * DocumentReferenceRules at its edges: no object store, unmapped schemas, unusable input and failing writes.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller\Support;

use OCA\Dossiq\Controller\Support\DocumentReferenceRules;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for DocumentReferenceRules: what it does when its collaborators cannot help.
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioRelationLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RelationSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
class DocumentReferenceRulesEdgesTest extends TestCase {

	use StubsObjectStoreBridge;

	/**
	 * A document uuid.
	 *
	 * @var string
	 */
	private const DOC = '11111111-2222-3333-4444-555555555555';

	/**
	 * A searchable mapping (numeric register and schema).
	 *
	 * @var array<string, string>
	 */
	private const SEARCHABLE = ['sourceRegister' => '5', 'sourceSchema' => '9'];

	/**
	 * The fake store.
	 *
	 * @var DrcFakeObjectService
	 */
	private DrcFakeObjectService $store;

	/**
	 * The logger the rules write to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The ZGW API and resource of every mapping read, in order.
	 *
	 * @var array<int, string>
	 */
	private array $mappingsRead = [];

	/**
	 * Build the rules over a store (or none) and the mappings given per resource.
	 *
	 * @param bool                                  $withStore Whether OpenRegister's object store is there.
	 * @param array<string, array<string, string>|null> $mappings  The mapping per resource; an absent resource is searchable.
	 *
	 * @return DocumentReferenceRules
	 */
	private function rules(bool $withStore=true, array $mappings=[]): DocumentReferenceRules {
		$this->store = new DrcFakeObjectService();
		$this->store->objects[self::DOC] = ['id' => self::DOC, 'title' => 'Besluit', 'usageRightsIndication' => true];
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$objectService = null;
		if ($withStore === true) {
			$objectService = $this->store;
		}

		$this->bridgeOf($zgwService)->method('objectService')->willReturn(value: $objectService);
		$zgwService->method('loadMappingConfig')->willReturnCallback(
			callback: function (string $api, string $resource) use ($mappings): ?array {
				$this->mappingsRead[] = $api . '/' . $resource;
				if (array_key_exists($resource, $mappings) === true) {
					return $mappings[$resource];
				}

				return self::SEARCHABLE;
			}
		);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		return new DocumentReferenceRules(
			zgwService: $zgwService,
			l10n: $l10n,
			objects: new MappedObjectCalls(),
			logger: $this->logger,
			openRegister: $this->bridgeOf($zgwService)
		);
	}//end rules()

	/**
	 * Without OpenRegister no relation can point at a document: the delete goes through and nothing is read.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectStoreTheDeleteIsNotRefused(): void {
		$rules = $this->rules(withStore: false);

		$this->assertNull(actual: $rules->deleteRefusal(uuid: self::DOC));
		$this->assertSame(expected: [], actual: $this->mappingsRead);
		$this->assertSame(expected: [], actual: $this->store->queries);
	}//end testWithoutAnObjectStoreTheDeleteIsNotRefused()

	/**
	 * Only the relation schemas that are mapped are searched; an unmapped one is skipped, not refused.
	 *
	 * @return void
	 */
	public function testAnUnmappedRelationSchemaIsSkipped(): void {
		$rules = $this->rules(mappings: ['zaakinformatieobjecten' => null, 'besluitinformatieobjecten' => null]);

		$this->assertNull(actual: $rules->deleteRefusal(uuid: self::DOC));
		$this->assertSame(
			expected: ['documenten/objectinformatieobjecten', 'zaken/zaakinformatieobjecten', 'besluiten/besluitinformatieobjecten'],
			actual: $this->mappingsRead
		);
		$this->assertCount(expectedCount: 2, haystack: $this->store->queries, message: 'One schema, searched by uuid and by text.');
		$this->assertSame(expected: '9', actual: $this->store->queries[0]['@schema']);
		$this->assertSame(expected: '9', actual: $this->store->queries[1]['@schema']);
	}//end testAnUnmappedRelationSchemaIsSkipped()

	/**
	 * Without OpenRegister every usage-rights operation is a no-op: no mapping read, no query, no write, no log.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectStoreTheUsageRightsAreLeftAlone(): void {
		$rules = $this->rules(withStore: false);
		$this->logger->expects($this->never())->method($this->anything());

		$rules->cascadeDelete(eioUuid: self::DOC);
		$rules->clearWhenNoneRemain(eioUuid: self::DOC);
		$rules->markFromCreated(response: new JSONResponse(data: ['informatieobject' => 'https://x/' . self::DOC]));
		$this->assertNull(actual: $rules->documentOf(uuid: 'gr-1'));

		$this->assertSame(expected: [], actual: $this->mappingsRead);
		$this->assertSame(expected: [], actual: $this->store->queries);
		$this->assertSame(expected: [], actual: $this->store->saves);
		$this->assertSame(expected: [], actual: $this->store->deleted);
	}//end testWithoutAnObjectStoreTheUsageRightsAreLeftAlone()

	/**
	 * Without a gebruiksrechten mapping nothing is searched, deleted or cleared, and documentOf answers null.
	 *
	 * @return void
	 */
	public function testWithoutAGebruiksrechtenMappingNothingHappens(): void {
		$rules = $this->rules(mappings: ['gebruiksrechten' => null]);
		$this->store->objects['gr-1'] = ['id' => 'gr-1', 'document' => 'https://x/' . self::DOC];
		$this->logger->expects($this->never())->method($this->anything());

		$rules->cascadeDelete(eioUuid: self::DOC);
		$rules->clearWhenNoneRemain(eioUuid: self::DOC);
		$this->assertNull(actual: $rules->documentOf(uuid: 'gr-1'));

		$this->assertSame(
			expected: ['documenten/gebruiksrechten', 'documenten/gebruiksrechten', 'documenten/gebruiksrechten'],
			actual: $this->mappingsRead
		);
		$this->assertSame(expected: [], actual: $this->store->queries);
		$this->assertSame(expected: [], actual: $this->store->deleted);
		$this->assertTrue(condition: $this->store->objects[self::DOC]['usageRightsIndication']);
	}//end testWithoutAGebruiksrechtenMappingNothingHappens()

	/**
	 * A gebruiksrecht that names no document uuid belongs to no document; the informatieobject field is a fallback.
	 *
	 * @return void
	 */
	public function testDocumentOfReadsTheInformatieobjectFieldAndRefusesANonUuid(): void {
		$rules = $this->rules();
		$this->store->objects['gr-bad'] = ['id' => 'gr-bad', 'document' => 'https://x/enkelvoudiginformatieobjecten/not-a-uuid'];
		$this->store->objects['gr-io'] = ['id' => 'gr-io', 'informatieobject' => 'https://x/' . strtoupper(self::DOC)];

		$this->assertNull(actual: $rules->documentOf(uuid: 'gr-bad'));
		$this->assertSame(expected: ['informatieobjectUuid' => strtoupper(self::DOC)], actual: $rules->documentOf(uuid: 'gr-io'));
	}//end testDocumentOfReadsTheInformatieobjectFieldAndRefusesANonUuid()

	/**
	 * A create answer that is not an array, or names no informatieobject, marks nothing.
	 *
	 * @return void
	 */
	public function testACreateAnswerWithoutAnInformatieobjectMarksNothing(): void {
		$rules = $this->rules();
		$this->store->objects[self::DOC]['usageRightsIndication'] = null;

		$rules->markFromCreated(response: new JSONResponse(data: 'created'));
		$rules->markFromCreated(response: new JSONResponse(data: ['uuid' => 'gr-1']));
		$rules->markFromCreated(response: new JSONResponse(data: ['informatieobject' => '']));

		$this->assertSame(expected: [], actual: $this->mappingsRead);
		$this->assertSame(expected: [], actual: $this->store->saves);
		$this->assertNull(actual: $this->store->objects[self::DOC]['usageRightsIndication']);
	}//end testACreateAnswerWithoutAnInformatieobjectMarksNothing()

	/**
	 * An informatieobject URL without a uuid marks nothing and reads no mapping.
	 *
	 * @return void
	 */
	public function testAnInformatieobjectUrlWithoutAUuidMarksNothing(): void {
		$rules = $this->rules();

		$rules->markFromCreated(response: new JSONResponse(data: ['informatieobject' => 'https://x/enkelvoudiginformatieobjecten/42']));

		$this->assertSame(expected: [], actual: $this->mappingsRead);
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testAnInformatieobjectUrlWithoutAUuidMarksNothing()

	/**
	 * Without a document mapping the indication cannot be set, so nothing is written.
	 *
	 * @return void
	 */
	public function testWithoutADocumentMappingNothingIsMarked(): void {
		$rules = $this->rules(mappings: ['enkelvoudiginformatieobjecten' => null]);
		$this->logger->expects($this->never())->method($this->anything());

		$rules->markFromCreated(response: new JSONResponse(data: ['informatieobject' => 'https://x/' . self::DOC]));

		$this->assertSame(expected: ['documenten/enkelvoudiginformatieobjecten'], actual: $this->mappingsRead);
		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testWithoutADocumentMappingNothingIsMarked()

	/**
	 * Marking a document that cannot be found is logged as a warning, not raised.
	 *
	 * @return void
	 */
	public function testMarkingAMissingDocumentIsLogged(): void {
		$rules = $this->rules();
		$missing = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
		$this->logger->expects($this->once())->method('warning')
			->with('drc-006: Failed to set indicatieGebruiksrecht: Not found: ' . $missing);

		$rules->markFromCreated(response: new JSONResponse(data: ['informatieobject' => 'https://x/' . $missing]));

		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testMarkingAMissingDocumentIsLogged()

	/**
	 * The indication written strips the stored metadata, id and organisation, and keeps the rest.
	 *
	 * @return void
	 */
	public function testTheMarkedDocumentIsSavedWithoutItsMetadata(): void {
		$rules = $this->rules();
		$this->store->objects[self::DOC] = [
			'id' => self::DOC,
			'@self' => ['id' => self::DOC],
			'organisation' => 'org-1',
			'title' => 'Besluit',
		];

		$rules->markFromCreated(response: new JSONResponse(data: ['informatieobject' => 'https://x/' . self::DOC]));

		$this->assertCount(expectedCount: 1, haystack: $this->store->saves);
		$this->assertSame(expected: ['title' => 'Besluit', 'usageRightsIndication' => true], actual: $this->store->saves[0]['object']);
		$this->assertSame(expected: self::DOC, actual: $this->store->saves[0]['options']->uuid);
	}//end testTheMarkedDocumentIsSavedWithoutItsMetadata()

	/**
	 * A gebruiksrechten mapping that cannot be searched leaves the gebruiksrechten as orphans, and says so.
	 *
	 * @return void
	 */
	public function testAnUnsearchableCascadeIsLoggedAsAnError(): void {
		$rules = $this->rules(mappings: ['gebruiksrechten' => ['sourceRegister' => 'documenten', 'sourceSchema' => 'gebruiksrecht']]);
		$this->logger->expects($this->once())->method('error')->with(
			'drc-008: gebruiksrechten mapping has no searchable register/schema, so the gebruiksrechten of '
			. self::DOC . ' are being left behind as orphans'
		);
		$this->logger->expects($this->never())->method('warning');

		$rules->cascadeDelete(eioUuid: self::DOC);

		$this->assertSame(expected: [], actual: $this->store->queries);
		$this->assertSame(expected: [], actual: $this->store->deleted);
	}//end testAnUnsearchableCascadeIsLoggedAsAnError()

	/**
	 * A cascade whose search fails is logged as a warning and not raised.
	 *
	 * @return void
	 */
	public function testAFailedCascadeIsLoggedAsAWarning(): void {
		$rules = $this->rules();
		$this->store->pages = [new RuntimeException(message: 'Register unreachable')];
		$this->logger->expects($this->once())->method('warning')
			->with('drc-008: Failed to cascade delete gebruiksrechten for EIO ' . self::DOC . ': Register unreachable');
		$this->logger->expects($this->never())->method('error');

		$rules->cascadeDelete(eioUuid: self::DOC);

		$this->assertSame(expected: [], actual: $this->store->deleted);
	}//end testAFailedCascadeIsLoggedAsAWarning()

	/**
	 * A count that fails is logged and the indication is left as it is.
	 *
	 * @return void
	 */
	public function testAFailedCountLeavesTheIndication(): void {
		$rules = $this->rules();
		$this->store->pages = [new RuntimeException(message: 'Register unreachable')];
		$this->logger->expects($this->once())->method('warning')
			->with('drc-006: Failed to check remaining gebruiksrechten: Register unreachable');

		$rules->clearWhenNoneRemain(eioUuid: self::DOC);

		$this->assertSame(expected: [], actual: $this->store->saves);
		$this->assertTrue(condition: $this->store->objects[self::DOC]['usageRightsIndication']);
	}//end testAFailedCountLeavesTheIndication()

	/**
	 * An unsearchable gebruiksrechten mapping is not counted, and the warning names the document.
	 *
	 * @return void
	 */
	public function testAnUncountableMappingIsLoggedWithTheDocument(): void {
		$rules = $this->rules(mappings: ['gebruiksrechten' => ['sourceRegister' => 'documenten', 'sourceSchema' => 'gebruiksrecht']]);
		$this->logger->expects($this->once())->method('warning')->with(
			'drc-006: gebruiksrechten mapping has no searchable register/schema, '
			. 'leaving indicatieGebruiksrecht as it is for ' . self::DOC
		);

		$rules->clearWhenNoneRemain(eioUuid: self::DOC);

		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testAnUncountableMappingIsLoggedWithTheDocument()

	/**
	 * A trusted zero on a document that cannot be found is logged as a failed clear, not raised.
	 *
	 * @return void
	 */
	public function testClearingAMissingDocumentIsLogged(): void {
		$rules = $this->rules();
		$missing = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
		$this->store->pages = [['results' => [], 'total' => 0]];
		$this->logger->expects($this->once())->method('warning')
			->with('drc-006: Failed to clear indicatieGebruiksrecht: Not found: ' . $missing);

		$rules->clearWhenNoneRemain(eioUuid: $missing);

		$this->assertSame(expected: [], actual: $this->store->saves);
	}//end testClearingAMissingDocumentIsLogged()

	/**
	 * A trusted zero without a document mapping clears nothing and logs nothing.
	 *
	 * @return void
	 */
	public function testClearingWithoutADocumentMappingWritesNothing(): void {
		$rules = $this->rules(mappings: ['enkelvoudiginformatieobjecten' => null]);
		$this->store->pages = [['results' => [], 'total' => 0]];
		$this->logger->expects($this->never())->method($this->anything());

		$rules->clearWhenNoneRemain(eioUuid: self::DOC);

		$this->assertSame(expected: ['documenten/gebruiksrechten', 'documenten/enkelvoudiginformatieobjecten'], actual: $this->mappingsRead);
		$this->assertSame(expected: [], actual: $this->store->saves);
		$this->assertTrue(condition: $this->store->objects[self::DOC]['usageRightsIndication']);
	}//end testClearingWithoutADocumentMappingWritesNothing()
}//end class
