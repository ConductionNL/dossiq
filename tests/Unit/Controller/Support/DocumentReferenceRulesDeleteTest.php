<?php

/**
 * DocumentReferenceRules refuses deleting a document that related objects point at (drc-008a).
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
use OCP\AppFramework\Http;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

/**
 * Tests for DocumentReferenceRules: the delete refusal (drc-008a).
 */
#[UsesClass(\OCA\Dossiq\Service\Zgw\MappedObjectCalls::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\DocumentReferences::class)]
#[UsesClass(\OCA\Dossiq\Support\NormalisesObjectRows::class)]
#[UsesClass(\OCA\Dossiq\Controller\EioRelationLookup::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\RelationSearch::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZtcHelperFactory::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRuleResults::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\DocumentReferenceRules::class)]
class DocumentReferenceRulesDeleteTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * The fake store.
	 *
	 * @var DrcFakeObjectService
	 */
	private DrcFakeObjectService $store;

	/**
	 * The shared ZGW service.
	 *
	 * @var ZgwServiceInterface&MockObject
	 */
	private ZgwServiceInterface $zgwService;

	/**
	 * The guard under test.
	 *
	 * @var DocumentReferenceRules
	 */
	private DocumentReferenceRules $guard;

	/**
	 * Build the guard over a store with the three relation mappings.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);

		$this->store = new DrcFakeObjectService();
		$this->zgwService = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->bridgeOf($this->zgwService)->method('objectService')->willReturn(value: $this->store);
		$this->zgwService->method('loadMappingConfig')->willReturnCallback(
			callback: static fn (string $api, string $resource): array => ['sourceRegister' => $api, 'sourceSchema' => $resource]
		);

		$this->guard = new DocumentReferenceRules(zgwService: $this->zgwService, l10n: $l10n, objects: new MappedObjectCalls(), logger: $this->createMock(originalClassName: LoggerInterface::class), openRegister: $this->bridgeOf($this->zgwService));
	}//end setUp()

	/**
	 * Without relations the document may go; each mapped schema was searched by uuid and by text.
	 *
	 * @return void
	 */
	public function testNoRelationsLetsTheDeleteThrough(): void {
		$this->assertNull(actual: $this->guard->deleteRefusal(uuid: 'doc-1'));

		$this->assertCount(expectedCount: 6, haystack: $this->store->queries);
		$this->assertSame(expected: 'doc-1', actual: $this->store->queries[0]['document']);
		$this->assertSame(expected: 'doc-1', actual: $this->store->queries[1]['_search']);
		$this->assertSame(
			expected: ['objectinformatieobjecten', 'zaakinformatieobjecten', 'besluitinformatieobjecten'],
			actual: [$this->store->queries[0]['@schema'], $this->store->queries[2]['@schema'], $this->store->queries[4]['@schema']]
		);
	}//end testNoRelationsLetsTheDeleteThrough()

	/**
	 * A relation found by the full-text search refuses the delete.
	 *
	 * @return void
	 */
	public function testARelationRefusesTheDelete(): void {
		$this->store->pages = [['results' => []], ['results' => [['id' => 'oio-1']]]];

		$refusal = $this->guard->deleteRefusal(uuid: 'doc-1');

		$this->assertNotNull(actual: $refusal);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus());
		$this->assertSame(expected: 'pending-relations', actual: $refusal->getData()['invalidParams'][0]['code']);
		$this->assertCount(expectedCount: 2, haystack: $this->store->queries, message: 'The first relation found ends the search.');
	}//end testARelationRefusesTheDelete()

	/**
	 * A search that cannot run refuses the delete with the rules' not-verified answer.
	 *
	 * @return void
	 */
	public function testAFailedSearchRefusesTheDelete(): void {
		$this->store->pages = [new RuntimeException(message: 'Register unreachable')];
		$this->answersOf($this->zgwService)->expects($this->once())->method('validationError')
			->willReturnCallback(callback: static fn (array $ruleResult): array => ['detail' => 'not verified', 'rule' => $ruleResult['status']]);

		$refusal = $this->guard->deleteRefusal(uuid: 'doc-1');

		$this->assertNotNull(actual: $refusal);
		$this->assertSame(expected: $refusal->getStatus(), actual: $refusal->getData()['rule']);
		$this->assertGreaterThanOrEqual(expected: 400, actual: $refusal->getStatus());
	}//end testAFailedSearchRefusesTheDelete()
}//end class
