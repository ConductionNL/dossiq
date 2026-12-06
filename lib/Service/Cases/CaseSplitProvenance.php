<?php

/**
 * The typed provenance row a split leaves in OpenRegister.
 *
 * A split already writes `splitFrom` on the new case and a note on the
 * original. Those are dossiq's own fields. OpenRegister's relation graph, its
 * reverse view and its export read relation rows, not dossiq fields, so
 * without this row the graph cannot answer "why does this case exist".
 * `ObjectRelationService::recordSplit()` writes that row (origin `split`).
 *
 * OpenRegister is an optional runtime dependency, so the service is resolved
 * by name. The row is an addition to a split that already succeeded: when the
 * service or either case cannot be reached the split stands, and the reason is
 * logged rather than turning a finished split into a failed one.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Cases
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
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Cases;

use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records a split in OpenRegister's relation graph.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
 */
class CaseSplitProvenance {

	/**
	 * OpenRegister's relation service, resolved by name.
	 *
	 * @var string
	 */
	public const RELATION_SERVICE = 'OCA\OpenRegister\Service\Relation\ObjectRelationService';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured case schema.
	 * @param LoggerInterface $logger          Says why a row was not written.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the provenance row from the new case to the case it was split from.
	 *
	 * @param string $sourceId The case that was split.
	 * @param string $newId    The case the split opened.
	 *
	 * @return bool Whether the row was written.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-split-divides-a-case-rather-than-duplicating-it-req-cm-50
	 */
	public function record(string $sourceId, string $newId): bool {
		$relations = $this->settingsService->getOpenRegisterClass(self::RELATION_SERVICE);
		if ($relations === null) {
			$this->logger->info('Dossiq split: OpenRegister relation service unavailable, no provenance row', ['case' => $sourceId, 'into' => $newId]);
			return false;
		}

		try {
			$source  = $this->findCase(caseId: $sourceId);
			$created = $this->findCase(caseId: $newId);
			if ($source === null || $created === null) {
				$this->logger->warning('Dossiq split: a case could not be read, no provenance row', ['case' => $sourceId, 'into' => $newId]);
				return false;
			}

			$relations->recordSplit(source: $source, created: $created);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq split: the provenance row was refused', ['case' => $sourceId, 'into' => $newId, 'error' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end record()

	/**
	 * One case as OpenRegister's own entity, which the relation service needs.
	 *
	 * @param string $caseId The case.
	 *
	 * @return object|null The entity, or null when dossiq is not configured for it.
	 *
	 * @throws Throwable When OpenRegister cannot read the case.
	 */
	private function findCase(string $caseId): ?object {
		$objectService = $this->settingsService->getObjectService();
		$register      = $this->settingsService->getConfigValue('register');
		$schema        = $this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $caseId === '' || $register === '' || $schema === '') {
			return null;
		}

		$case = $objectService->find($caseId, new ObjectFindOptions(register: $register, schema: $schema));
		if (is_object($case) === false) {
			return null;
		}

		return $case;
	}//end findCase()
}//end class
