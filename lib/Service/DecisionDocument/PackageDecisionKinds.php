<?php

/**
 * The decision kinds a shipped package declares on its case type.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use RuntimeException;

/**
 * Reads `decisionDocuments.<kind>` from the case type a package ships and hands back the kind's status moves.
 *
 * A kind that a package declares needs no class of its own: the package names
 * it, the statuses it stores under other names and the statuses an older
 * `status` field still holds, and this reader builds the moves from that.
 *
 * @spec openspec/changes/subsidie-onto-configuration/design.md
 */
final class PackageDecisionKinds {

	/**
	 * Where the shipped packages live.
	 *
	 * @var string
	 */
	public const PACKAGES_DIRECTORY = __DIR__ . '/../../Settings/packages';

	/**
	 * Constructor.
	 *
	 * @param DecisionDocumentLifecycle $lifecycle The decision-document core.
	 */
	public function __construct(
		private readonly DecisionDocumentLifecycle $lifecycle,
	) {
	}//end __construct()

	/**
	 * The status moves of one kind a package declares.
	 *
	 * @param string             $package       The package id (its directory).
	 * @param string             $kind          The kind's name under `decisionDocuments`.
	 * @param array<int, string> $olderStatuses The statuses the older `status` field holds.
	 *
	 * @return DeclaredDecisionStatusMoves The moves.
	 *
	 * @throws RuntimeException When the package is missing or declares no such kind.
	 *
	 * @spec openspec/changes/subsidie-onto-configuration/design.md
	 */
	public function movesFor(string $package, string $kind, array $olderStatuses=[]): DeclaredDecisionStatusMoves {
		return new DeclaredDecisionStatusMoves(
			lifecycle: $this->lifecycle,
			kind: $kind,
			block: $this->blockOf(package: $package, kind: $kind),
			olderStatuses: $olderStatuses,
		);
	}//end movesFor()

	/**
	 * The kind's declaration on the package's case type.
	 *
	 * @param string $package The package id.
	 * @param string $kind    The kind's name.
	 *
	 * @return array<string, mixed> The block.
	 *
	 * @throws RuntimeException When the package is missing or declares no such kind.
	 */
	private function blockOf(string $package, string $kind): array {
		$file = self::PACKAGES_DIRECTORY . '/' . basename($package) . '/case-type.json';
		if (is_file($file) === false) {
			throw new RuntimeException('There is no ' . $package . ' package.');
		}

		$caseType = (array)(json_decode((string)file_get_contents($file), true)['caseType'] ?? []);
		$block = ($caseType[DecisionDocumentDefinition::CASE_TYPE_KEY][$kind] ?? null);
		if (is_array($block) === false) {
			throw new RuntimeException('The ' . $package . ' package declares no ' . $kind . ' decision kind.');
		}

		return $block;
	}//end blockOf()
}//end class
