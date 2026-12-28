<?php

/**
 * What ZrcController answers for the besluiten of a zaak, and how it empties a list a consumer may not read.
 *
 * Characterisation written against the unsplit methods and run green on them
 * before they were split.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Controller\ZrcNestedController;
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\CaseDocuments\DocumentJoinHoming;
use OCA\Dossiq\Service\Zgw\ZgwOutboundMapping;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;

/**
 * A store that records the decision search and answers its hits.
 */
class ZrcCaseListsStore {
	/**
	 * Every query built and searched, in order.
	 *
	 * @var array<int, mixed>
	 */
	public array $calls = [];

	/**
	 * The hits, or a Throwable to throw.
	 *
	 * @var mixed
	 */
	public mixed $hits = [];

	/**
	 * Build a query.
	 *
	 * @param array<string, mixed> $requestParams The parameters.
	 * @param string               $register      The register.
	 * @param string               $schema        The schema.
	 *
	 * @return array<string, mixed>
	 */
	public function buildSearchQuery(array $requestParams, string $register, string $schema): array {
		$this->calls[] = ['build', $requestParams, $register, $schema];
		return ['q' => $requestParams];
	}//end buildSearchQuery()

	/**
	 * Search.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return array<string, mixed>
	 */
	public function searchObjectsPaginated(array $query): array {
		$this->calls[] = ['search', $query];
		if ($this->hits instanceof \Throwable) {
			throw $this->hits;
		}

		return ['results' => $this->hits];
	}//end searchObjectsPaginated()
}//end class

#[UsesClass(\OCA\Dossiq\Service\BeschikkingGenerationService::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseReadAccess::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcWriteParts::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\CaseConfidentiality::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseDecisions::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwOutboundMapping::class)]
#[CoversClass(\OCA\Dossiq\Controller\ZrcController::class)]
#[CoversClass(\OCA\Dossiq\Controller\ZrcNestedController::class)]
class ZrcCaseListsTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	/**
	 * Error lines logged.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * The consumer's authorisaties.
	 *
	 * @var array<int, mixed>|null
	 */
	private ?array $autorisaties = null;

	/**
	 * The controller over a store.
	 *
	 * @param ZrcCaseListsStore $store The store.
	 *
	 * @return ZrcController
	 */
	private function controller(ZrcCaseListsStore $store): ZrcController {
		return $this->controllerOver(zgw: $this->zgw(store: $store));
	}//end controller()

	/**
	 * The nested routes controller over a store (slice 8zr4).
	 *
	 * @param ZrcCaseListsStore $store The store.
	 *
	 * @return ZrcNestedController
	 */
	private function nested(ZrcCaseListsStore $store): ZrcNestedController {
		$zgw = $this->zgw(store: $store);

		return new ZrcNestedController(
			request: $this->createMock(originalClassName: IRequest::class),
			zgwService: $zgw,
			zaken: $this->controllerOver(zgw: $zgw),
			logger: $this->logger(),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end nested()

	/**
	 * The ZGW service over a store.
	 *
	 * @param ZrcCaseListsStore $store The store.
	 *
	 * @return ZgwService
	 */
	private function zgw(ZrcCaseListsStore $store): ZgwService {
		$zgw = $this->createMock(ZgwService::class);
		$this->authOf($zgw)->method('refusal')->willReturn(null);
		$this->bridgeOf($zgw)->method('objectService')->willReturn($store);
		$this->authOf($zgw)->method('authorisaties')->willReturnCallback(fn (): ?array => $this->autorisaties);
		$zgw->method('loadMappingConfig')->willReturn(['sourceRegister' => '4', 'sourceSchema' => '8']);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://nc/besluiten');
		$this->mappingOf($zgw)->method('outboundEntity')->willReturn(new \stdClass());
		$this->mappingOf($zgw)->method('outbound')->willReturnCallback(
			fn (array $objectData, ZgwOutboundMapping $outbound): array => ['url' => $outbound->baseUrl . '/' . ($objectData['id'] ?? '?')]
		);

		return $zgw;
	}//end zgw()

	/**
	 * A logger that records each error message.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message): void {
				$this->errors[] = $message;
			}
		);

		return $logger;
	}//end logger()

	/**
	 * The controller over a ZGW service.
	 *
	 * @param ZgwService $zgw The ZGW service.
	 *
	 * @return ZrcController
	 */
	private function controllerOver(ZgwService $zgw): ZrcController {
		return ZrcControllerOver::build(
			request: $this->createMock(IRequest::class),
			zgwService: $zgw,
			l10n: $this->createMock(IL10N::class),
			caseRelationService: $this->createMock(CaseRelationService::class),
			statusEffects: $this->createMock(ZrcStatusEffects::class),
			joinHoming: $this->createMock(DocumentJoinHoming::class),
			mappings: $this->createMock(originalClassName: ZgwMappingServiceInterface::class),
			logger: $this->logger(),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end controllerOver()

	/**
	 * The besluiten of a zaak are searched by case and mapped one by one; a failed search answers 500.
	 *
	 * @return void
	 */
	public function testTheBesluitenOfAZaakAreSearchedAndMapped(): void {
		$store = new ZrcCaseListsStore();
		$store->hits = [['id' => 'b1'], new \ArrayObject(['id' => 'b2'])];

		$response = $this->nested(store: $store)->zaakbesluitenIndex(zaakUuid: 'zaak-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['url' => 'https://nc/besluiten/b1'], ['url' => 'https://nc/besluiten/b2']], $response->getData());
		$this->assertSame(
			[['build', ['case' => 'zaak-1'], '4', '8'], ['search', ['q' => ['case' => 'zaak-1']]]],
			$store->calls
		);

		$store->hits = new \RuntimeException('down');
		$failed = $this->nested(store: $store)->zaakbesluitenIndex(zaakUuid: 'zaak-1');
		$this->assertSame(500, $failed->getStatus());
		$this->assertSame(['detail' => 'Internal server error'], $failed->getData());
		$this->assertSame(['ZRC zaakbesluiten error: down'], $this->errors);
	}//end testTheBesluitenOfAZaakAreSearchedAndMapped()

	/**
	 * Without zaken.lezen a list object is emptied, and anything else is answered as it came.
	 *
	 * @return void
	 */
	public function testAListTheConsumerMayNotReadIsEmptiedWhenItIsAList(): void {
		$this->autorisaties = [];
		$controller = $this->controller(store: new ZrcCaseListsStore());
		$readAccess = (new \ReflectionMethod($controller, 'caseParts'))->invoke($controller)->caseReadAccess();

		$text = new JSONResponse('not a list');
		$this->assertSame(expected: $text, actual: $readAccess->filtered(response: $text));
		$this->assertSame(expected: 'not a list', actual: $text->getData());

		$shapeless = new JSONResponse(['next' => 'x']);
		$readAccess->filtered(response: $shapeless);
		$this->assertSame(expected: ['next' => 'x', 'count' => 0, 'results' => []], actual: $shapeless->getData());
	}//end testAListTheConsumerMayNotReadIsEmptiedWhenItIsAList()
}//end class
