<?php

/**
 * StoredZgwWireNames: gives stored ZGW mappings back their ZGW field names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCP\Migration\IOutput;

/**
 * Renames the ZGW side of each stored mapping back to the ZGW standard's names.
 *
 * A mapping stored before the fix answers `caseType`, `notes`, `endDate` and
 * friends where a ZGW client reads `zaaktype`, `toelichting` and `einddatum`
 * (see ZgwWireNames). Only the names change: each template, and every key an
 * administrator added, stays as it is.
 *
 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
 */
final class StoredZgwWireNames {
	/**
	 * The renames applied to one mapping.
	 *
	 * @var ZgwWireNames
	 */
	private readonly ZgwWireNames $wireNames;

	/**
	 * Constructor.
	 *
	 * @param ZgwMappingServiceInterface $zgwMappingService The ZGW mapping service.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ZgwMappingServiceInterface $zgwMappingService,
	) {
		$this->wireNames = new ZgwWireNames();
	}//end __construct()

	/**
	 * Restore the ZGW field names of every stored mapping of the given resources.
	 *
	 * @param array<int, string> $resourceKeys The mapping resource keys.
	 * @param IOutput            $output       The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
	 */
	public function restoreAll(array $resourceKeys, IOutput $output): void {
		$restored = 0;
		foreach ($resourceKeys as $resourceKey) {
			try {
				$restored += $this->restoreOne(resourceKey: $resourceKey);
			} catch (\Throwable $e) {
				// A repair step that throws aborts the install; one mapping that
				// cannot be read is reported and the others are still restored.
				$output->warning("Could not restore the ZGW field names of the {$resourceKey} mapping: ".$e->getMessage());
			}
		}

		if ($restored > 0) {
			$output->info("Restored the ZGW field names of {$restored} stored ZGW mapping(s).");
		}
	}//end restoreAll()

	/**
	 * Restore the ZGW field names of one stored mapping.
	 *
	 * @param string $resourceKey The mapping's resource key.
	 *
	 * @return int 1 when the stored mapping changed, else 0.
	 *
	 * @spec openspec/specs/zgw-api-mapping/spec.md#requirement-bidirectional-mapping-must-support-both-inbound-and-outbound-transformations
	 */
	private function restoreOne(string $resourceKey): int {
		if ($this->zgwMappingService->hasMapping($resourceKey) === false) {
			return 0;
		}

		$existing = $this->zgwMappingService->getMapping($resourceKey);
		if ($existing === null) {
			return 0;
		}

		$renamed = $this->wireNames->restore(mapping: $existing);
		if ($renamed === $existing) {
			return 0;
		}

		$this->zgwMappingService->saveMapping(resourceKey: $resourceKey, config: $renamed);

		return 1;
	}//end restoreOne()
}//end class
