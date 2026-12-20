<?php

/**
 * What the Besluiten API keeps in step in the other registers
 *
 * A besluit that names a zaak gets a zaakbesluit in the Zaken register
 * (brc-006). A besluitinformatieobject gets an objectinformatieobject in the
 * Documenten register, which goes again with the link or with the besluit
 * (brc-005, brc-009). Each is best effort: a failure is logged, never thrown.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 * @link https://vng-realisatie.github.io/gemma-zaken/standaard/besluiten/
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\BrcCrossRegisterSyncInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Support\NormalisesObjectRows;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Override;
/**
 * The cross-register side effects of the Besluiten API.
 *
 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
 */
class BrcCrossRegisterSync implements BrcCrossRegisterSyncInterface {
	use NormalisesObjectRows;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param LoggerInterface $logger Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		private readonly ZgwServiceInterface $zgwService,
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * Sync a zaak-besluit relation to ZRC (brc-006).
	 *
	 * Creates a "zaakbesluit" record linking the zaak to the besluit
	 * in the ZRC register.
	 *
	 * @param string $caseUrl The zaak URL
	 * @param string $decisionUrl The besluit URL
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	#[Override]
	public function syncCaseDecisionToZrc(string $caseUrl, string $decisionUrl): void {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return;
		}

		// Look for a zaakbesluit mapping/schema.
		$zbSchema = $this->settingsService->getConfigValue(key: 'case_decision_schema');
		if ($zbSchema === '') {
			$this->logger->debug(
				'brc-006: case_decision_schema not configured, skipping zaakbesluit sync'
			);
			return;
		}

		$this->syncWithSchema(objectService: $objectService, zbSchema: $zbSchema, caseUrl: $caseUrl, decisionUrl: $decisionUrl);
	}//end syncZaakBesluitToZrc()

	/**
	 * Save the zaakbesluit in the cases register once the case and register are known.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $zbSchema      The case decision schema.
	 * @param string $caseUrl       The zaak URL.
	 * @param string $decisionUrl   The besluit URL.
	 *
	 * @return void
	 */
	private function syncWithSchema(object $objectService, string $zbSchema, string $caseUrl, string $decisionUrl): void {
		$zaakUuid = $this->caseUuidOf(caseUrl: $caseUrl);

		if ($zaakUuid === '') {
			return;
		}

		// Use the zaken mapping config for register.
		$casesConfig = $this->zgwService->loadMappingConfig('zaken', 'zaken');
		$register = $casesConfig['sourceRegister'] ?? '';
		if ($register === '') {
			return;
		}

		$this->saveCaseDecision(
			write: new ZaakBesluitWrite(
				objectService: $objectService,
				register: $register,
				zbSchema: $zbSchema,
				zaakUuid: $zaakUuid,
				decisionUrl: $decisionUrl
			)
		);
	}//end syncWithSchema()

	/**
	 * The zaak UUID inside a zaak URL, or '' when it carries none.
	 *
	 * @param string $caseUrl The zaak URL
	 *
	 * @return string The UUID
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function caseUuidOf(string $caseUrl): string {
		$uuidPattern = '/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i';
		$zaakUuid = '';
		if (preg_match($uuidPattern, $caseUrl, $match) === 1) {
			$zaakUuid = $match[1];
		}

		return $zaakUuid;
	}//end caseUuidOf()

	/**
	 * Write the zaakbesluit record; a failure is logged, not thrown (brc-006).
	 *
	 * @param ZaakBesluitWrite $write The object service, register, schema, zaak and besluit
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function saveCaseDecision(ZaakBesluitWrite $write): void {
		try {
			$write->objectService->saveObject(
				object: ['case' => $write->zaakUuid, 'decision' => $write->decisionUrl],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $write->register, schema: $write->zbSchema))
			);

			$this->logger->info('brc-006: Created zaakbesluit for zaak=' . $write->zaakUuid . ' besluit=' . $write->decisionUrl);
		} catch (\Throwable $e) {
			$this->logZaakbesluitFailure(error: $e, write: $write);
		}
	}//end saveCaseDecision()

	/**
	 * Log that the besluit was stored but its zaakbesluit was not.
	 *
	 * @param \Throwable      $error The failure.
	 * @param ZaakBesluitWrite $write The zaakbesluit that was to be saved.
	 *
	 * @return void
	 */
	private function logZaakbesluitFailure(\Throwable $error, ZaakBesluitWrite $write): void {
		$this->logger->error(
			'brc-006: the besluit was stored, but its zaakbesluit was not: ' . $error->getMessage(),
			[
				'rule' => 'brc-006',
				'resource' => 'zaakbesluiten',
				'case' => $write->zaakUuid,
				'decision' => $write->decisionUrl,
				'exception' => $error,
			]
		);
	}//end logZaakbesluitFailure()

	/**
	 * Create an ObjectInformatieObject in the DRC register (brc-005a).
	 *
	 * @param string $decisionUrl The besluit URL (full ZGW URL)
	 * @param string $ioUrl The informatieobject URL (full ZGW URL)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	#[Override]
	public function createOioInDrc(string $decisionUrl, string $ioUrl): void {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return;
		}

		$oioMappingConfig = $this->zgwService->loadMappingConfig('documenten', 'objectinformatieobjecten');
		if ($oioMappingConfig === null) {
			return;
		}

		$oioData = ['document' => $ioUrl, 'object' => $decisionUrl, 'objectType' => 'decision'];
		try {
			$objectService->saveObject(object: $oioData, options: $this->oioOptions(mapping: $oioMappingConfig));
		} catch (\Throwable $e) {
			$this->logOioFailure(error: $e, oio: $oioData);
		}
	}//end createOioInDrc()

	/**
	 * Where an objectinformatieobject is saved: the DRC mapping's register and schema.
	 *
	 * @param array<string, mixed> $mapping The loaded mapping config.
	 *
	 * @return ObjectSaveOptions The save options.
	 */
	private function oioOptions(array $mapping): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $mapping['sourceRegister'], schema: $mapping['sourceSchema'])
		);
	}//end oioOptions()

	/**
	 * Log that the besluitinformatieobject was stored but its objectinformatieobject was not.
	 *
	 * @param \Throwable          $error The failure.
	 * @param array<string, string> $oio   The objectinformatieobject that was to be saved.
	 *
	 * @return void
	 */
	private function logOioFailure(\Throwable $error, array $oio): void {
		$this->logger->error(
			'brc-005a: the besluitinformatieobject was stored, but its objectinformatieobject in the DRC was not: ' . $error->getMessage(),
			[
				'rule' => 'brc-005a',
				'resource' => 'objectinformatieobjecten',
				'decision' => $oio['object'],
				'document' => $oio['document'],
				'exception' => $error,
			]
		);
	}//end logOioFailure()

	/**
	 * Delete ObjectInformatieObjecten from DRC for a given besluit (brc-005b/009).
	 *
	 * @param string $decisionUrl The besluit URL to match OIOs against
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function deleteOiosForDecision(string $decisionUrl): void {
		$target = $this->oioTarget(orphans: 'the OIOs of ' . $decisionUrl . ' are being left behind as orphans');
		if ($target === null) {
			return;
		}

		try {
			$this->deleteOiosMatching(target: $target, requestParams: ['object' => $decisionUrl]);
		} catch (\Throwable $e) {
			$this->logger->error(
				'brc-009: the objectinformatieobjecten of a besluit were not all deleted from the DRC: ' . $e->getMessage(),
				['rule' => 'brc-009', 'resource' => 'objectinformatieobjecten', 'decision' => $decisionUrl, 'exception' => $e]
			);
		}//end try
	}//end deleteOiosForBesluit()

	/**
	 * Delete an OIO from DRC matching a specific besluit and informatieobject (brc-005b).
	 *
	 * @param string $decisionUrl The besluit URL
	 * @param string $ioUrl The informatieobject URL
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function deleteOioByDecisionAndIo(string $decisionUrl, string $ioUrl): void {
		$target = $this->oioTarget(orphans: 'the OIO for ' . $ioUrl . ' is being left behind as an orphan');
		if ($target === null) {
			return;
		}

		try {
			$this->deleteOiosMatching(target: $target, requestParams: ['object' => $decisionUrl, 'document' => $ioUrl]);
		} catch (\Throwable $e) {
			$this->logger->error(
				'brc-005b: the besluitinformatieobject was deleted, but its objectinformatieobject in the DRC was not: ' . $e->getMessage(),
				['rule' => 'brc-005b', 'resource' => 'objectinformatieobjecten', 'decision' => $decisionUrl, 'document' => $ioUrl, 'exception' => $e]
			);
		}//end try
	}//end deleteOioByBesluitAndIo()

	/**
	 * The object service and OIO scope a DRC delete runs against, or null when there is none.
	 *
	 * @param string $orphans What is left behind when the OIO scope is unsearchable, for the log.
	 *
	 * @return array{0: object, 1: ZgwSearchScope}|null The object service and OIO scope.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function oioTarget(string $orphans): ?array {
		$objectService = $this->openRegister->objectService();
		if ($objectService === null) {
			return null;
		}

		$oioScope = $this->oioScope(orphans: $orphans);
		if ($oioScope === null) {
			return null;
		}

		return [$objectService, $oioScope];
	}//end oioTarget()

	/**
	 * The searchable OIO scope, or null (logged when the mapping has no searchable scope).
	 *
	 * @param string $orphans What is left behind when the OIO scope is unsearchable, for the log.
	 *
	 * @return ZgwSearchScope|null The OIO register and schema.
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function oioScope(string $orphans): ?ZgwSearchScope {
		$oioMappingConfig = $this->zgwService->loadMappingConfig('documenten', 'objectinformatieobjecten');
		if ($oioMappingConfig === null) {
			return null;
		}

		// An unsearchable scope answers with an empty page and no error
		// ({@see ZgwSearchScope}), so the besluit goes and every OIO that
		// pointed at it survives as an orphan. Name it instead.
		$oioScope = (new ZgwSearchScopes())->ofMapping(mappingConfig: $oioMappingConfig);
		if ($oioScope === null) {
			$this->logger->error(
				'brc-005b: objectinformatieobject mapping has no searchable register/schema, '
				. 'so ' . $orphans
			);
		}

		return $oioScope;
	}//end oioScope()

	/**
	 * Delete every OIO in the DRC that matches the search parameters.
	 *
	 * @param array{0: object, 1: ZgwSearchScope} $target        OpenRegister's object service, and the OIO register and schema
	 * @param array<string, string>               $requestParams The search parameters
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-business-rules-compliance/spec.md
	 */
	private function deleteOiosMatching(array $target, array $requestParams): void {
		[$objectService, $oioScope] = $target;
		$query = $objectService->buildSearchQuery(
			requestParams: $requestParams,
			register: $oioScope->register,
			schema: $oioScope->schema
		);
		$result = $objectService->searchObjectsPaginated(query: $query);

		foreach (($result['results'] ?? []) as $oio) {
			$this->deleteOio(objectService: $objectService, oio: $oio);
		}
	}//end deleteOiosMatching()

	/**
	 * Delete one OIO outside the caller's own access, when it has an id.
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param mixed  $oio           One search result.
	 *
	 * @return void
	 */
	private function deleteOio($objectService, $oio): void {
		$oioData = $this->objectToArray(row: $oio);
		$oioUuid = $oioData['id'] ?? ($oioData['@self']['id'] ?? '');
		if ($oioUuid !== '') {
			$objectService->deleteObject(
				new ObjectDeletion(uuid: $oioUuid),
				_rbac: false,
				_multitenancy: false
			);
		}
	}//end deleteOio()
}//end class
