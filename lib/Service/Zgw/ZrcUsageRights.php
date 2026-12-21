<?php

/**
 * ZRC usage rights on a closing zaak
 *
 * The indicatieGebruiksrecht of the documents linked to a zaak: settled when
 * the zaak closes (zrc-007b) and checked before an eindstatus is accepted
 * (zrc-007q). Moved out of ZrcController with ZrcStatusEffects
 * (method-decomposition slice 6c).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\ZgwMappingService;
use OCA\Dossiq\Support\NormalisesObjectRows;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
/**
 * Settles and checks indicatieGebruiksrecht on a zaak's documents.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
class ZrcUsageRights {
	use FindsMappedObjects;
	use NormalisesObjectRows;

	/**
	 * A UUID anywhere in a URL or bare value.
	 *
	 * @var string
	 */
	private const UUID_PATTERN = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 * @param ZgwMappingService $mappings The ZGW mapping configurations, by resource key.
	 * @param LoggerInterface $logger Where the effects' failures are written.
	 */
	public function __construct(
		private readonly OpenRegisterBridge $openRegister,
		private readonly ZgwMappingService $mappings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The zrc-007q refusal for the first linked document without indicatieGebruiksrecht.
	 *
	 * @param string $caseUuid The zaak.
	 *
	 * @return array|null The 400 body, or null when every document has one.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function firstUnsetRefusal(string $caseUuid): ?array {
		$docConfig = $this->mappings->getMapping('enkelvoudiginformatieobject');
		if ($docConfig === null) {
			return null;
		}

		$zios = $this->ziosOf(caseUuid: $caseUuid);
		if ($zios === null) {
			return null;
		}

		if ($this->anyLacksUsageRights(zios: $zios, docConfig: $docConfig) === true) {
			return $this->unsetRefusal();
		}

		return null;
	}//end firstUnsetRefusal()

	/**
	 * Whether any linked document has no indicatieGebruiksrecht.
	 *
	 * @param iterable<mixed>      $zios      The zaak's ZIO rows.
	 * @param array<string, mixed> $docConfig The document mapping configuration.
	 *
	 * @return bool True at the first document without one.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function anyLacksUsageRights(iterable $zios, array $docConfig): bool {
		foreach ($zios as $zioObj) {
			if ($this->lacksUsageRights(zio: $zioObj, docConfig: $docConfig) === true) {
				return true;
			}
		}

		return false;
	}//end anyLacksUsageRights()

	/**
	 * Whether the document a ZIO links has no indicatieGebruiksrecht.
	 *
	 * @param mixed                $zio       The ZIO row.
	 * @param array<string, mixed> $docConfig The document mapping configuration.
	 *
	 * @return bool True when the linked document has none; false when the ZIO links no document.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function lacksUsageRights(mixed $zio, array $docConfig): bool {
		$docUuid = $this->documentUuidOf(zio: $zio);
		if ($docUuid === null) {
			return false;
		}

		$docData = $this->objectToArray(row: $this->find(uuid: $docUuid, config: $docConfig));
		return $this->usageRightsOf(docData: $docData) === null;
	}//end lacksUsageRights()

	/**
	 * The zrc-007q 400 body.
	 *
	 * @return array<string, mixed> The refusal.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function unsetRefusal(): array {
		$detail = 'Zaak kan niet afgesloten worden: niet alle informatieobjecten hebben indicatieGebruiksrecht gezet.';
		return [
			'detail' => $detail,
			'code' => 'indicatiegebruiksrecht-unset',
			'invalidParams' => [
				[
					'name' => 'nonFieldErrors',
					'code' => 'indicatiegebruiksrecht-unset',
					'reason' => $detail,
				],
			],
		];
	}//end unsetRefusal()

	/**
	 * Set indicatieGebruiksrecht on every document linked to the zaak that has none (zrc-007b).
	 *
	 * @param string $zaakUuid The zaak.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	public function settleOnClose(string $zaakUuid): void {
		try {
			$docConfig = $this->mappings->getMapping('enkelvoudiginformatieobject');
			if ($docConfig === null) {
				return;
			}

			$zios = $this->ziosOf(caseUuid: $zaakUuid);
			if ($zios === null) {
				return;
			}

			$this->settleAll(zios: $zios, docConfig: $docConfig);
		} catch (\Throwable $e) {
			$this->logger->warning('zrc-007b: Failed to set indicatieGebruiksrecht: ' . $e->getMessage());
		}
	}//end settleOnClose()

	/**
	 * Settle the indicatieGebruiksrecht of every document a zaak's ZIOs point at.
	 *
	 * @param iterable $zios      The zaak's ZaakInformatieObjecten
	 * @param array    $docConfig The enkelvoudiginformatieobject mapping
	 *
	 * @return void
	 */
	private function settleAll(iterable $zios, array $docConfig): void {
		foreach ($zios as $zioObj) {
			$docUuid = $this->documentUuidOf(zio: $zioObj);
			if ($docUuid !== null) {
				$this->settleUsageRights(docUuid: $docUuid, docConfig: $docConfig);
			}
		}
	}//end settleAll()

	/**
	 * Give one document an indicatieGebruiksrecht when it has none.
	 *
	 * 🔴 "NO GEBRUIKSRECHTEN FOUND" AND "COULD NOT LOOK" ARE NOT THE SAME
	 * ANSWER, and the write below states a usage-rights position either way.
	 * A gebruiksrechten mapping whose scope OpenRegister cannot resolve answers
	 * `total: 0` with no error ({@see ZgwSearchScope}), so a `false` default
	 * would record "no usage restrictions" on a document that may carry
	 * several, and zrc-007q would then read that `false` as set and let the
	 * zaak close. When the lookup cannot run the indication stays UNSET, which
	 * is what zrc-007q refuses on.
	 *
	 * @param string $docUuid The document.
	 * @param array $docConfig The document mapping.
	 *
	 * @return void
	 *
	 */
	private function settleUsageRights(string $docUuid, array $docConfig): void {
		try {
			$this->settleUsageRightsOf(docUuid: $docUuid, docConfig: $docConfig);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'zrc-007b: Could not update indicatieGebruiksrecht for doc ' . $docUuid . ': ' . $e->getMessage()
			);
		}//end try
	}//end settleUsageRights()

	/**
	 * Write the indication on a document that has none, when the lookup answered.
	 *
	 * @param string $docUuid The document.
	 * @param array $docConfig The document mapping.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the document cannot be read or saved.
	 */
	private function settleUsageRightsOf(string $docUuid, array $docConfig): void {
		$docData = $this->objectToArray(row: $this->find(uuid: $docUuid, config: $docConfig));
		if ($this->usageRightsOf(docData: $docData) !== null) {
			return;
		}

		$hasGr = $this->usageRightsFound(docUuid: $docUuid);
		if ($hasGr === null) {
			return;
		}

		$this->writeUsageRights(docUuid: $docUuid, docConfig: $docConfig, docData: $docData, hasGr: $hasGr);
	}//end settleUsageRightsOf()

	/**
	 * Whether gebruiksrechten exist for a document; null when they cannot be looked up.
	 *
	 * @param string $docUuid The document.
	 *
	 * @return bool|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function usageRightsFound(string $docUuid): ?bool {
		$grScope = (new ZgwSearchScopes())->ofMapping(mappingConfig: $this->mappings->getMapping('gebruiksrechten'));
		if ($grScope === null) {
			$this->logger->warning(
				'zrc-007b: gebruiksrechten mapping has no searchable register/schema, '
				. 'leaving indicatieGebruiksrecht unset for doc ' . $docUuid
			);
			return null;
		}

		return $this->hasUsageRights(docUuid: $docUuid, grScope: $grScope);
	}//end usageRightsFound()

	/**
	 * Save the document with its indicatieGebruiksrecht.
	 *
	 * @param string $docUuid The document.
	 * @param array $docConfig The document mapping.
	 * @param array $docData The stored document.
	 * @param bool $hasGr Whether gebruiksrechten exist.
	 *
	 * @return void
	 */
	private function writeUsageRights(string $docUuid, array $docConfig, array $docData, bool $hasGr): void {
		unset($docData['@self'], $docData['organisation']);
		$docData['usageRightsIndication'] = $hasGr;
		$docData['id'] = $docUuid;
		$this->openRegister->objectService()->saveObject(
			object: $docData,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
						register: $docConfig['sourceRegister'],
						schema: $docConfig['sourceSchema']
					),
				uuid: $docUuid
			)
		);
	}//end writeUsageRights()

	/**
	 * Whether gebruiksrechten exist for a document; null when the lookup failed.
	 *
	 * @param string $docUuid The document.
	 * @param ZgwSearchScope $grScope The gebruiksrechten scope.
	 *
	 * @return bool|null
	 */
	private function hasUsageRights(string $docUuid, ZgwSearchScope $grScope): ?bool {
		// Unknown (null) unless the lookup answers: "could not look" is not "none found".
		$hasGr = null;
		try {
			$hasGr = $this->usageRightsExist(docUuid: $docUuid, grScope: $grScope);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'zrc-007b: gebruiksrechten lookup failed, leaving indicatieGebruiksrecht '
				. 'unset for doc ' . $docUuid . ': ' . $e->getMessage()
			);
		}

		return $hasGr;
	}//end hasUsageRights()

	/**
	 * Whether the document has a gebruiksrecht in the gebruiksrechten scope.
	 *
	 * @param string          $docUuid The document
	 * @param ZgwSearchScope  $grScope The gebruiksrechten register and schema
	 *
	 * @return bool True when at least one gebruiksrecht exists
	 *
	 * @throws \Throwable When the search fails
	 */
	private function usageRightsExist(string $docUuid, ZgwSearchScope $grScope): bool {
		$objects = $this->openRegister->objectService();
		$params = ['document' => $docUuid, '_limit' => 1];
		$grQuery = $objects->buildSearchQuery(requestParams: $params, register: $grScope->register, schema: $grScope->schema);
		$grResult = $objects->searchObjectsPaginated(query: $grQuery);

		return empty($grResult['results'] ?? []) === false;
	}//end usageRightsExist()

	/**
	 * The zaak's ZaakInformatieObjecten (first 100), or null when ZIOs are not mapped.
	 *
	 * @param string $caseUuid The zaak.
	 *
	 * @return array|null
	 */
	private function ziosOf(string $caseUuid): ?array {
		$zioConfig = $this->mappings->getMapping('zaakinformatieobject');
		if ($zioConfig === null) {
			return null;
		}

		$objects = $this->openRegister->objectService();
		$query = $objects->buildSearchQuery(
			requestParams: ['case' => $caseUuid, '_limit' => 100],
			register: $zioConfig['sourceRegister'],
			schema: $zioConfig['sourceSchema']
		);

		return ($objects->searchObjectsPaginated(query: $query)['results'] ?? []);
	}//end ziosOf()

	/**
	 * The document uuid a ZIO points at.
	 *
	 * @param mixed $zio The ZIO row.
	 *
	 * @return string|null
	 */
	private function documentUuidOf(mixed $zio): ?string {
		$zioData = $this->objectToArray(row: $zio);
		return $this->uuidOf(value: (string)($zioData['document'] ?? ($zioData['informatieobject'] ?? '')));
	}//end documentUuidOf()

	/**
	 * A document's indicatieGebruiksrecht, null when unset or empty.
	 *
	 * @param array $docData The document.
	 *
	 * @return mixed
	 */
	private function usageRightsOf(array $docData): mixed {
		$indGr = $docData['usageRightsIndication'] ?? ($docData['usageRightsIndicator'] ?? ($docData['indicatieGebruiksrecht'] ?? null));
		if ($indGr === '') {
			return null;
		}

		return $indGr;
	}//end usageRightsOf()
}//end class
