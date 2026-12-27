<?php

/**
 * ZRC related cases unit test.
 *
 * The relevanteAndereZaken mapping built straight on the class rather than
 * through ZrcController (ZrcRelatedCasesTest covers that path): a single
 * zaak and a list are enriched with absolute zaak URLs, and an inbound URL
 * that names no local zaak refuses the write with the ZGW validation shape.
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

use OCA\Dossiq\Controller\Support\ZrcRelatedCases;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\StubsZgwServiceParts;

#[CoversClass(\OCA\Dossiq\Controller\Support\ZrcRelatedCases::class)]
class ZrcRelatedCasesUnitTest extends TestCase {

	use StubsZgwServiceParts;

	private const UUID_A = '11111111-2222-3333-4444-555555555555';

	private const UUID_B = '66666666-7777-8888-9999-000000000000';

	/**
	 * Every relation added, as [case, target, nature].
	 *
	 * @var array<int, array<int, string>>
	 */
	private array $added = [];

	/**
	 * The mapping over a relation service that knows one relation of zaak A and refuses target B.
	 *
	 * @return ZrcRelatedCases
	 */
	private function related(): ZrcRelatedCases {
		$relations = $this->createMock(originalClassName: CaseRelationServiceInterface::class);
		$relations->method('listRelations')->willReturnCallback(
			static function (string $caseId): array {
				if ($caseId !== self::UUID_A) {
					return [];
				}

				return [['caseId' => 'target-1', 'aardRelatie' => 'vervolg']];
			}
		);
		$relations->method('addRelation')->willReturnCallback(
			function (string $caseId, string $targetId, string $natureRelationship): array {
				$this->added[] = [$caseId, $targetId, $natureRelationship];
				if ($targetId === self::UUID_B) {
					return ['ok' => false, 'reason' => 'access_denied'];
				}

				return ['ok' => true];
			}
		);

		$zgw = $this->createMock(originalClassName: ZgwServiceInterface::class);
		$this->partsOf($zgw)->method('baseUrl')->willReturn('https://nc/zaken/api/v1/zaken');

		return new ZrcRelatedCases(
			caseRelationService: $relations,
			zgwService: $zgw,
			request: $this->createMock(originalClassName: IRequest::class)
		);
	}//end related()

	/**
	 * A zaak response and every object in a list response get their relations; a zaak without any gets an empty array.
	 *
	 * @return void
	 */
	public function testResponsesAreEnrichedWithTheRelations(): void {
		$related = $this->related();
		$link = [['url' => 'https://nc/zaken/api/v1/zaken/target-1', 'aardRelatie' => 'vervolg']];

		$case = $related->enrichCaseRelevanteAndereCases(response: new JSONResponse(data: ['uuid' => self::UUID_A]));
		$this->assertSame(expected: $link, actual: $case->getData()['relevanteAndereZaken']);

		$results = [['url' => 'https://nc/z/' . self::UUID_A], 'not an object', ['uuid' => self::UUID_B]];
		$list = $related->enrichCasesListRelevanteAndereCases(response: new JSONResponse(data: ['count' => 3, 'results' => $results]));
		$results[0]['relevanteAndereZaken'] = $link;
		$results[2]['relevanteAndereZaken'] = [];
		$this->assertSame(expected: ['count' => 3, 'results' => $results], actual: $list->getData());
	}//end testResponsesAreEnrichedWithTheRelations()

	/**
	 * Inbound, each URL is added in order; the first that names no usable zaak refuses with its index.
	 *
	 * @return void
	 */
	public function testAnInboundUrlThatNamesNoZaakRefusesTheWrite(): void {
		$refusal = $this->related()->applyInboundRelevanteAndereCases(
			caseUuid: 'c-1',
			body: ['relevanteAndereZaken' => [
				['url' => 'https://z/' . self::UUID_A, 'aardRelatie' => 'vervolg'],
				['url' => 'https://z/' . self::UUID_B],
				['url' => 'https://z/never-reached'],
			],
			]
		);

		$this->assertSame(expected: [['c-1', self::UUID_A, 'vervolg'], ['c-1', self::UUID_B, '']], actual: $this->added);
		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $refusal->getStatus());
		$this->assertSame(
			expected: [
				['name' => 'relevanteAndereZaken.1.url', 'code' => 'unknown-zaak', 'reason' => 'De zaak-URL verwijst niet naar een bekende lokale zaak.'],
			],
			actual: $refusal->getData()['invalidParams']
		);
	}//end testAnInboundUrlThatNamesNoZaakRefusesTheWrite()
}//end class
