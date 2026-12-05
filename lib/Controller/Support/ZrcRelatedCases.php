<?php

/**
 * A zaak's relevanteAndereZaken, read from and written to its case relations.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Maps a zaak's relevanteAndereZaken onto the case relations, both ways.
 *
 * Outbound, every response carries the zaak's relations as absolute zaak URLs
 * with their aardRelatie, always as an array. Inbound, each URL is routed
 * through the guarded, symmetric relation service; a URL that names no local
 * zaak refuses the write with the ZGW validation shape.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcRelatedCases {
	/**
	 * ZGW aardRelatie value => the case layer's relation type, where the two differ.
	 *
	 * The vocabulary translation (#832) renamed the case layer's `onderwerp` to
	 * `subject`; a ZGW client still sends and reads `onderwerp`.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private const ZGW_AARD_RELATIE = ['onderwerp' => 'subject'];

	/**
	 * Outcomes of one inbound relevanteAndereZaken entry.
	 */
	private const RELATION_ADDED = 'added';
	private const RELATION_UNKNOWN_CASE = 'unknown-case';
	private const RELATION_INVALID_NATURE = 'invalid-nature';

	/**
	 * Constructor.
	 *
	 * @param CaseRelationServiceInterface $caseRelationService The guarded case relation service.
	 * @param ZgwServiceInterface          $zgwService          The shared ZGW service, for the zaak URL.
	 * @param IRequest                     $request             The request, for the zaak URL.
	 */
	public function __construct(
		private readonly CaseRelationServiceInterface $caseRelationService,
		private readonly ZgwServiceInterface $zgwService,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Build the ZRC relevanteAndereZaken array for a single zaak from its
	 * relatedCases field (outbound). Emits absolute zaak URLs and the
	 * aardRelatie; never emits the dossiq-local toelichting. Always an array
	 * (empty when there are no relations), per VNG schema compliance.
	 *
	 * @param array<string, mixed> $caseData The mapped zaak response data.
	 *
	 * @return array<int, array{url: string, aardRelatie: string}>
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function buildRelevanteAndereCases(array $caseData): array {
		$uuid = $this->relatedCasesOwnerId(caseData: $caseData);
		if ($uuid === '') {
			return [];
		}

		$relations = $this->caseRelationService->listRelations(caseId: $uuid);
		if ($relations === []) {
			return [];
		}

		return $this->relationLinks(relations: $relations);
	}//end buildRelevanteAndereZaken()

	/**
	 * The id a zaak's relations are listed under.
	 *
	 * Prefer a UUID embedded in the id field, else fall back to the self URL.
	 * When neither yields one the original id is kept verbatim.
	 *
	 * @param array<string, mixed> $caseData The mapped zaak response data.
	 *
	 * @return string The id, or '' when the zaak carries none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function relatedCasesOwnerId(array $caseData): string {
		$uuid = (string)($caseData['uuid'] ?? ($caseData['identificatie'] ?? ''));
		$pattern = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';

		foreach ([$uuid, (string)($caseData['url'] ?? '')] as $candidate) {
			if ($candidate !== '' && preg_match($pattern, $candidate, $matches) === 1) {
				return $matches[1];
			}
		}

		return $uuid;
	}//end relatedCasesOwnerId()

	/**
	 * The relations as ZRC entries: absolute zaak URL and aardRelatie, incomplete ones left out.
	 *
	 * @param array<int, array<string, mixed>> $relations The case's relations.
	 *
	 * @return array<int, array{url: string, aardRelatie: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function relationLinks(array $relations): array {
		$baseUrl = $this->zgwService->requestParts()->baseUrl($this->request, 'zaken', 'zaken');
		$out = [];
		foreach ($relations as $relation) {
			$targetId = (string)($relation['caseId'] ?? '');
			$nature = (string)($relation['aardRelatie'] ?? '');
			if ($targetId !== '' && $nature !== '') {
				$out[] = [
					'url' => $baseUrl . '/' . $targetId,
					'aardRelatie' => (array_flip(self::ZGW_AARD_RELATIE)[$nature] ?? $nature),
				];
			}
		}

		return $out;
	}//end relationLinks()

	/**
	 * Set relevanteAndereZaken on a single-zaak (show/update/patch) response.
	 *
	 * @param JSONResponse $response The zaak response.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function enrichCaseRelevanteAndereCases(JSONResponse $response): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === true) {
			$data['relevanteAndereZaken'] = $this->buildRelevanteAndereCases(caseData: $data);
			$response->setData($data);
		}

		return $response;
	}//end enrichZaakRelevanteAndereZaken()

	/**
	 * Set relevanteAndereZaken on every result of a zaken list response.
	 *
	 * @param JSONResponse $response The zaken list response.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function enrichCasesListRelevanteAndereCases(JSONResponse $response): JSONResponse {
		$data = $response->getData();
		if ($this->hasResultList(data: $data) === false) {
			return $response;
		}

		foreach ($data['results'] as $idx => $case) {
			if (is_array($case) === true) {
				$case['relevanteAndereZaken'] = $this->buildRelevanteAndereCases(caseData: $case);
				$data['results'][$idx] = $case;
			}
		}

		$response->setData($data);

		return $response;
	}//end enrichZakenListRelevanteAndereZaken()

	/**
	 * Whether response data is a list response: an object whose `results` is a list.
	 *
	 * @param mixed $data The response data.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array{results: array<int|string, mixed>} $data
	 * @phpstan-assert-if-true array{results: array<int|string, mixed>} $data
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function hasResultList(mixed $data): bool {
		return is_array($data) === true && isset($data['results']) === true && is_array($data['results']) === true;
	}//end hasResultList()

	/**
	 * Resolve an inbound relevanteAndereZaken array on a zaak write into local
	 * case UUIDs and route each through the guarded, symmetric
	 * CaseRelationService. A relation URL that does not resolve to a local case
	 * is rejected with the capability's standard ZGW validation error shape.
	 *
	 * @param string $caseUuid The local UUID of the written zaak.
	 * @param array<string, mixed> $body The original (Dutch) request body.
	 *
	 * @return JSONResponse|null A 400 validation error, or null on success.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function applyInboundRelevanteAndereCases(string $caseUuid, array $body): ?JSONResponse {
		$relevanteCases = ($body['relevanteAndereZaken'] ?? null);
		if (is_array($relevanteCases) === false || $relevanteCases === [] || $caseUuid === '') {
			return null;
		}

		return $this->addInboundRelations(caseUuid: $caseUuid, relevanteCases: $relevanteCases);
	}//end applyInboundRelevanteAndereCases()

	/**
	 * Add the inbound relations in order, stopping at the first that names no usable local zaak.
	 *
	 * @param string                  $caseUuid       The zaak being written.
	 * @param array<int|string, mixed> $relevanteCases The relevanteAndereZaken entries.
	 *
	 * @return JSONResponse|null The 400 validation error for that entry, or null when all were usable.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function addInboundRelations(string $caseUuid, array $relevanteCases): ?JSONResponse {
		foreach ($relevanteCases as $idx => $relCase) {
			$outcome = $this->addInboundRelation(caseUuid: $caseUuid, relCase: $relCase);
			if ($outcome === self::RELATION_UNKNOWN_CASE) {
				return $this->unknownRelatedCaseRefusal(idx: $idx);
			}

			if ($outcome === self::RELATION_INVALID_NATURE) {
				return $this->invalidRelationNatureRefusal(idx: $idx);
			}
		}

		return null;
	}//end addInboundRelations()

	/**
	 * Add one inbound relation, and say whether it named a usable local zaak and relation.
	 *
	 * An entry that is not an object, or has no URL, is skipped (added). A URL
	 * without a UUID, or one the relation service refuses with access_denied,
	 * is not a usable local zaak. ZGW's `onderwerp` is the relation the case
	 * layer calls `subject` (ZGW_AARD_RELATIE); a nature that is neither is
	 * refused rather than dropped without a word.
	 *
	 * @param string $caseUuid The zaak being written.
	 * @param mixed  $relCase  One relevanteAndereZaken entry.
	 *
	 * @return string self::RELATION_ADDED, self::RELATION_UNKNOWN_CASE or self::RELATION_INVALID_NATURE.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function addInboundRelation(string $caseUuid, mixed $relCase): string {
		if (is_array($relCase) === false || (string)($relCase['url'] ?? '') === '') {
			return self::RELATION_ADDED;
		}

		if (preg_match('/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i', (string)$relCase['url'], $matches) !== 1) {
			return self::RELATION_UNKNOWN_CASE;
		}

		$nature = (string)($relCase['aardRelatie'] ?? '');
		$result = $this->caseRelationService->addRelation(
			caseId: $caseUuid,
			targetId: $matches[1],
			natureRelationship: (self::ZGW_AARD_RELATIE[$nature] ?? $nature),
		);

		$reason = '';
		if ($result['ok'] === false) {
			$reason = (string)($result['reason'] ?? '');
		}

		return match ($reason) {
			'access_denied' => self::RELATION_UNKNOWN_CASE,
			'invalid_aard_relatie' => self::RELATION_INVALID_NATURE,
			default => self::RELATION_ADDED,
		};
	}//end addInboundRelation()

	/**
	 * The validation error for a relevanteAndereZaken entry whose aardRelatie is no relation the case layer knows.
	 *
	 * @param int|string $idx The entry's index.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function invalidRelationNatureRefusal(int|string $idx): JSONResponse {
		return $this->validationRefusal(
			detail: 'relevanteAndereZaken heeft een onbekende aardRelatie.',
			param: "relevanteAndereZaken.{$idx}.aardRelatie",
			code: 'invalid_choice',
			reason: 'De aardRelatie is geen vervolg, onderwerp of bijdrage.'
		);
	}//end invalidRelationNatureRefusal()

	/**
	 * The validation error for a relevanteAndereZaken URL that names no local zaak.
	 *
	 * @param int|string $idx The entry's index.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function unknownRelatedCaseRefusal(int|string $idx): JSONResponse {
		return $this->validationRefusal(
			detail: 'relevanteAndereZaken verwijst naar een onbekende zaak.',
			param: "relevanteAndereZaken.{$idx}.url",
			code: 'unknown-zaak',
			reason: 'De zaak-URL verwijst niet naar een bekende lokale zaak.'
		);
	}//end unknownRelatedCaseRefusal()
	/**
	 * A ZGW validation error (400) naming one invalid parameter.
	 *
	 * @param string $detail The error's detail.
	 * @param string $param  The invalid parameter's name.
	 * @param string $code   The parameter's error code.
	 * @param string $reason Why the parameter is invalid.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md
	 */
	private function validationRefusal(string $detail, string $param, string $code, string $reason): JSONResponse {
		return new JSONResponse(
			data: [
				'type' => 'ValidationError',
				'code' => 'invalid',
				'title' => 'Ongeldige invoer.',
				'status' => 400,
				'detail' => $detail,
				'invalidParams' => [['name' => $param, 'code' => $code, 'reason' => $reason]],
			],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end validationRefusal()
}//end class
