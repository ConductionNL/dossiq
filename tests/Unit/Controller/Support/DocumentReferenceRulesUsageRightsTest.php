<?php

/**
 * DocumentReferenceRules keeps a document's indicatieGebruiksrecht in step with its gebruiksrechten.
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
use OCP\IL10N;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for DocumentReferenceRules: the usage rights half (drc-006, drc-008).
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioDocument::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScope::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwSearchScopes::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
class DocumentReferenceRulesUsageRightsTest extends TestCase {

	use StubsObjectStoreBridge;

	/**
	 * A document uuid.
	 *
	 * @var string
	 */
	private const DOC = '11111111-2222-3333-4444-555555555555';

	/**
	 * The fake store.
	 *
	 * @var DrcFakeObjectService
	 */
	private DrcFakeObjectService $store;

	/**
	 * Build a usage-rights helper whose gebruiksrechten mapping is the one given.
	 *
	 * @param array<string, string> $grMapping The gebruiksrechten mapping.
	 *
	 * @return DocumentReferenceRules
	 */
	private function usageRights(array $grMapping=['sourceRegister' => '5', 'sourceSchema' => '9']): DocumentReferenceRules {
		$this->store = new DrcFakeObjectService();
		$this->store->objects[self::DOC] = ['id' => self::DOC, 'title' => 'Besluit', 'usageRightsIndication' => true];

		$zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($zgwService)->method('objectService')->willReturn(value: $this->store);
		$zgwService->method('loadMappingConfig')->willReturnCallback(
			callback: static fn (string $api, string $resource): array => match ($resource) {
				'gebruiksrechten' => $grMapping,
				default => ['sourceRegister' => '5', 'sourceSchema' => '7'],
			}
		);

		return new DocumentReferenceRules(
			zgwService: $zgwService,
			l10n: $this->createMock(originalClassName: IL10N::class),
			objects: new MappedObjectCalls(),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			openRegister: $this->bridgeOf($zgwService)
		);
	}//end usageRights()

	/**
	 * A created gebruiksrecht sets indicatieGebruiksrecht on the document its URL names.
	 *
	 * @return void
	 */
	public function testACreatedGebruiksrechtMarksItsDocument(): void {
		$rights = $this->usageRights();
		$this->store->objects[self::DOC]['usageRightsIndication'] = null;

		$rights->markFromCreated(response: new JSONResponse(data: ['informatieobject' => 'https://x/enkelvoudiginformatieobjecten/' . self::DOC]));

		$this->assertTrue(condition: $this->store->objects[self::DOC]['usageRightsIndication']);
		$this->assertSame(expected: 'Besluit', actual: $this->store->objects[self::DOC]['title']);
		$this->assertSame(expected: self::DOC, actual: $this->store->saves[0]['options']->uuid);
	}//end testACreatedGebruiksrechtMarksItsDocument()

	/**
	 * The document a gebruiksrecht belongs to is read from its document field; a missing one answers null.
	 *
	 * @return void
	 */
	public function testDocumentOfAGebruiksrecht(): void {
		$rights = $this->usageRights();
		$this->store->objects['gr-1'] = ['id' => 'gr-1', 'document' => 'https://x/' . self::DOC];

		$this->assertSame(expected: ['informatieobjectUuid' => self::DOC], actual: $rights->documentOf(uuid: 'gr-1'));
		$this->assertNull(actual: $rights->documentOf(uuid: 'gr-missing'));
	}//end testDocumentOfAGebruiksrecht()

	/**
	 * The indication is cleared only when the count is a trusted zero.
	 *
	 * @return void
	 */
	public function testIndicationIsClearedWhenNoneRemain(): void {
		$rights = $this->usageRights();
		$this->store->pages = [['results' => [['id' => 'gr-2']], 'total' => 1]];
		$rights->clearWhenNoneRemain(eioUuid: self::DOC);
		$this->assertTrue(condition: $this->store->objects[self::DOC]['usageRightsIndication'], message: 'One remains: kept.');

		$this->store->pages = [['results' => [], 'total' => 0]];
		$rights->clearWhenNoneRemain(eioUuid: self::DOC);
		$this->assertNull(actual: $this->store->objects[self::DOC]['usageRightsIndication'], message: 'None remain: cleared.');
	}//end testIndicationIsClearedWhenNoneRemain()

	/**
	 * A gebruiksrechten mapping by slug cannot be counted, so the indication stays.
	 *
	 * @return void
	 */
	public function testAnUnsearchableMappingLeavesTheIndication(): void {
		$rights = $this->usageRights(grMapping: ['sourceRegister' => 'documenten', 'sourceSchema' => 'gebruiksrecht']);

		$rights->clearWhenNoneRemain(eioUuid: self::DOC);

		$this->assertSame(expected: [], actual: $this->store->queries);
		$this->assertTrue(condition: $this->store->objects[self::DOC]['usageRightsIndication']);
	}//end testAnUnsearchableMappingLeavesTheIndication()

	/**
	 * A deleted document's gebruiksrechten are deleted, one by one.
	 *
	 * @return void
	 */
	public function testCascadeDeleteRemovesEveryGebruiksrecht(): void {
		$rights = $this->usageRights();
		$this->store->pages = [['results' => [['id' => 'gr-1'], ['@self' => ['id' => 'gr-2']]]]];

		$rights->cascadeDelete(eioUuid: self::DOC);

		$this->assertSame(expected: ['gr-1', 'gr-2'], actual: $this->store->deleted);
		$this->assertSame(expected: '%' . self::DOC . '%', actual: $this->store->queries[0]['document']);
	}//end testCascadeDeleteRemovesEveryGebruiksrecht()
}//end class
