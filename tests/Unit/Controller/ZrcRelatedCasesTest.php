<?php

/**
 * What ZrcController does with relevanteAndereZaken on the way out and on the way in.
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
use OCA\Dossiq\Service\CaseRelationService;
use OCA\Dossiq\Service\CaseDocuments\DocumentJoinHoming;
use OCA\Dossiq\Service\Zgw\ZrcStatusEffects;
use OCA\Dossiq\Service\ZgwService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsObjectStoreBridge;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;
use Psr\Log\LoggerInterface;
use OCA\Dossiq\Tests\Support\ZrcControllerOver;

#[CoversClass(\OCA\Dossiq\Controller\ZrcController::class)]
#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcRelatedCases::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcCaseParts::class)]
#[UsesClass(\OCA\Dossiq\Controller\Support\ZrcWriteParts::class)]
class ZrcRelatedCasesTest extends TestCase {

	use StubsObjectStoreBridge;

	use StubsZgwServiceParts;

	private const UUID_A = 'aaaaaaaa-1111-2222-3333-444444444444';
	private const UUID_B = 'bbbbbbbb-1111-2222-3333-444444444444';

	/**
	 * A zaak the relation service refuses for its relation type.
	 */
	private const UUID_C = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

	/**
	 * The case ids the relation service was asked to list.
	 *
	 * @var array<int, string>
	 */
	private array $listed = [];

	/**
	 * The relations added, as [caseId, targetId, nature].
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $added = [];

	/**
	 * How many times the base URL was built.
	 *
	 * @var integer
	 */
	private int $baseUrls = 0;

	/**
	 * The controller over a relation service answering from a map.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $relations Relations by case id.
	 *
	 * @return ZrcController
	 */
	private function controller(array $relations): ZrcController {
		$zgw = $this->createMock(ZgwService::class);
		$this->partsOf($zgw)->method('baseUrl')->willReturnCallback(
			function (): string {
				$this->baseUrls++;
				return 'https://nc/zaken/api/v1/zaken';
			}
		);

		$service = $this->createMock(CaseRelationService::class);
		$service->method('listRelations')->willReturnCallback(
			function (string $caseId) use ($relations): array {
				$this->listed[] = $caseId;
				return ($relations[$caseId] ?? []);
			}
		);
		$service->method('addRelation')->willReturnCallback(
			function (string $caseId, string $targetId, string $natureRelationship): array {
				$this->added[] = [$caseId, $targetId, $natureRelationship];
				if ($targetId === self::UUID_B) {
					return ['ok' => false, 'reason' => 'access_denied'];
				}

				if ($targetId === self::UUID_C) {
					return ['ok' => false, 'reason' => 'invalid_aard_relatie'];
				}

				return ['ok' => false, 'reason' => 'duplicate'];
			}
		);

		return ZrcControllerOver::build(
			request: $this->createMock(IRequest::class),
			zgwService: $zgw,
			l10n: $this->createMock(IL10N::class),
			caseRelationService: $service,
			statusEffects: $this->createMock(ZrcStatusEffects::class),
			joinHoming: $this->createMock(DocumentJoinHoming::class),
			mappings: $this->createMock(ZgwMappingServiceInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			openRegister: $this->bridgeOf($zgw)
		);
	}//end controller()

	/**
	 * Call a private method of the controller, or of the related-cases helper it builds.
	 *
	 * @param ZrcController        $controller The controller.
	 * @param string               $method     The method.
	 * @param array<string, mixed> $args       Named arguments.
	 *
	 * @return mixed
	 */
	private function call(ZrcController $controller, string $method, array $args): mixed {
		if (in_array($method, ['enrichCaseRelevanteAndereCases', 'enrichCasesListRelevanteAndereCases', 'applyInboundRelevanteAndereCases'], true) === true) {
			// The controller now calls these on its related-cases helper straight away (method-decomposition 8gt).
			return $this->call(controller: $controller, method: 'caseParts', args: [])->relatedCases()->$method(...$args);
		}

		if ($method === 'buildRelevanteAndereCases') {
			// The outbound mapping lives on the related-cases helper the controller builds (method-decomposition 8gf).
			return $this->call(controller: $controller, method: 'caseParts', args: [])->relatedCases()->buildRelevanteAndereCases(...$args);
		}

		$reflection = new \ReflectionMethod($controller, $method);
		return $reflection->invokeArgs($controller, $args);
	}//end call()

	/**
	 * Outbound: the case uuid comes from the id, else the self URL, else stays verbatim; only complete relations are emitted.
	 *
	 * @return void
	 */
	public function testOutboundRelationsNameTheirTargetsByUrl(): void {
		$controller = $this->controller(
			relations: [
				strtoupper(self::UUID_A) => [
					['caseId' => 'target-1', 'aardRelatie' => 'vervolg'],
					['caseId' => '', 'aardRelatie' => 'vervolg'],
					['caseId' => 'target-2'],
					['caseId' => 'target-3', 'aardRelatie' => 'bijdrage'],
				],
				'plain-id' => [['caseId' => 'target-4', 'aardRelatie' => 'onderwerp']],
			]
		);

		$this->assertSame(
			[
				['url' => 'https://nc/zaken/api/v1/zaken/target-1', 'aardRelatie' => 'vervolg'],
				['url' => 'https://nc/zaken/api/v1/zaken/target-3', 'aardRelatie' => 'bijdrage'],
			],
			$this->call($controller, 'buildRelevanteAndereCases', ['caseData' => ['uuid' => 'x-' . strtoupper(self::UUID_A) . '-y']])
		);
		$this->assertSame(
			[['url' => 'https://nc/zaken/api/v1/zaken/target-4', 'aardRelatie' => 'onderwerp']],
			$this->call($controller, 'buildRelevanteAndereCases', ['caseData' => ['identificatie' => 'plain-id', 'url' => 'https://nc/zaken/no-uuid']])
		);
		$this->assertSame([], $this->call($controller, 'buildRelevanteAndereCases', ['caseData' => ['url' => 'https://nc/zaken/' . self::UUID_B]]));
		$this->assertSame([], $this->call($controller, 'buildRelevanteAndereCases', ['caseData' => []]));

		$this->assertSame([strtoupper(self::UUID_A), 'plain-id', self::UUID_B], $this->listed);
		$this->assertSame(2, $this->baseUrls);
	}//end testOutboundRelationsNameTheirTargetsByUrl()

	/**
	 * A case without peer relations answers `relevanteAndereZaken` as an empty list, neither omitted nor null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md#scenario-empty-relations-map-to-an-empty-array
	 */
	public function testACaseWithoutRelationsAnswersAnEmptyList(): void {
		$controller = $this->controller(relations: [self::UUID_A => [['caseId' => 't', 'aardRelatie' => 'vervolg']]]);

		$response = new JSONResponse(['uuid' => self::UUID_B, 'identificatie' => 'ZAAK-1']);
		$this->call($controller, 'enrichCaseRelevanteAndereCases', ['response' => $response]);

		$data = $response->getData();
		$this->assertArrayHasKey('relevanteAndereZaken', $data);
		$this->assertSame([], $data['relevanteAndereZaken']);
		$this->assertSame('ZAAK-1', $data['identificatie']);
	}//end testACaseWithoutRelationsAnswersAnEmptyList()

	/**
	 * A list response gets the relations on every result that is an object, and anything else is left alone.
	 *
	 * @return void
	 */
	public function testAListResponseIsEnrichedPerResult(): void {
		$controller = $this->controller(relations: [self::UUID_A => [['caseId' => 't', 'aardRelatie' => 'vervolg']]]);

		$list = new JSONResponse(['count' => 2, 'results' => [['uuid' => self::UUID_A], 'not a case', ['uuid' => '']]]);
		$this->call($controller, 'enrichCasesListRelevanteAndereCases', ['response' => $list]);
		$this->assertSame(
			[
				'count' => 2,
				'results' => [
					['uuid' => self::UUID_A, 'relevanteAndereZaken' => [['url' => 'https://nc/zaken/api/v1/zaken/t', 'aardRelatie' => 'vervolg']]],
					'not a case',
					['uuid' => '', 'relevanteAndereZaken' => []],
				],
			],
			$list->getData()
		);

		foreach ([['results' => 'x'], ['count' => 0], 'text'] as $data) {
			$response = new JSONResponse($data);
			$this->assertSame($response, $this->call($controller, 'enrichCasesListRelevanteAndereCases', ['response' => $response]));
			$this->assertSame($data, $response->getData());
		}
	}//end testAListResponseIsEnrichedPerResult()

	/**
	 * Inbound: nothing to do without relations or a case; entries are added in order until one names no usable zaak.
	 *
	 * @return void
	 */
	public function testInboundRelationsStopAtTheFirstUnknownZaak(): void {
		$controller = $this->controller(relations: []);

		$this->assertNull($this->call($controller, 'applyInboundRelevanteAndereCases', ['caseUuid' => 'c', 'body' => []]));
		$this->assertNull($this->call($controller, 'applyInboundRelevanteAndereCases', ['caseUuid' => 'c', 'body' => ['relevanteAndereZaken' => 'x']]));
		$this->assertNull($this->call($controller, 'applyInboundRelevanteAndereCases', ['caseUuid' => '', 'body' => ['relevanteAndereZaken' => [['url' => 'https://z/' . self::UUID_A]]]]));
		$this->assertSame([], $this->added);

		$this->assertNull(
			$this->call($controller, 'applyInboundRelevanteAndereCases', ['caseUuid' => 'c', 'body' => ['relevanteAndereZaken' => ['skip', ['url' => 'https://z/' . self::UUID_A, 'aardRelatie' => 'vervolg']]]])
		);

		$refusal = $this->call(
			$controller,
			'applyInboundRelevanteAndereCases',
			['caseUuid' => 'c', 'body' => ['relevanteAndereZaken' => ['k' => ['url' => 'https://z/' . self::UUID_B], 'l' => ['url' => 'https://z/' . self::UUID_A]]]]
		);
		$this->assertSame(400, $refusal->getStatus());
		$this->assertSame('relevanteAndereZaken.k.url', $refusal->getData()['invalidParams'][0]['name']);
		$this->assertSame(
			[['c', self::UUID_A, 'vervolg'], ['c', self::UUID_B, '']],
			$this->added
		);
	}//end testInboundRelationsStopAtTheFirstUnknownZaak()

	/**
	 * ZGW's onderwerp is the case layer's subject, inbound and outbound.
	 *
	 * The vocabulary translation renamed the relation type, so a ZGW client's
	 * `onderwerp` relation was refused by the relation service and dropped
	 * while the PATCH answered 200.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function testZgwOnderwerpIsTheCaseLayersSubjectBothWays(): void {
		$controller = $this->controller(relations: ['c' => [['caseId' => self::UUID_A, 'aardRelatie' => 'subject']]]);

		$body = ['relevanteAndereZaken' => [['url' => 'https://z/' . self::UUID_A, 'aardRelatie' => 'onderwerp']]];
		$this->call(controller: $controller, method: 'applyInboundRelevanteAndereCases', args: ['caseUuid' => 'c', 'body' => $body]);
		$this->assertSame(expected: [['c', self::UUID_A, 'subject']], actual: $this->added);

		$this->assertSame(
			expected: [['url' => 'https://nc/zaken/api/v1/zaken/' . self::UUID_A, 'aardRelatie' => 'onderwerp']],
			actual: $this->call(controller: $controller, method: 'buildRelevanteAndereCases', args: ['caseData' => ['uuid' => 'c']])
		);
	}//end testZgwOnderwerpIsTheCaseLayersSubjectBothWays()

	/**
	 * A relation type the case layer does not know is refused on its aardRelatie, not dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	public function testAnUnknownRelationNatureIsRefusedNotDropped(): void {
		$controller = $this->controller(relations: []);

		$refusal = $this->call(
			controller: $controller,
			method: 'applyInboundRelevanteAndereCases',
			args: ['caseUuid' => 'c', 'body' => ['relevanteAndereZaken' => [['url' => 'https://z/' . self::UUID_C, 'aardRelatie' => 'kennis']]]]
		);

		$this->assertSame(expected: 400, actual: $refusal->getStatus());
		$this->assertSame(expected: 'relevanteAndereZaken.0.aardRelatie', actual: $refusal->getData()['invalidParams'][0]['name']);
		$this->assertSame(expected: 'invalid_choice', actual: $refusal->getData()['invalidParams'][0]['code']);
	}//end testAnUnknownRelationNatureIsRefusedNotDropped()
}//end class
