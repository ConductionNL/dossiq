<?php

/**
 * Dossiq Package Seed Hook
 *
 * Installs case definition packages for an OpenRegister example set. A
 * dossiq fragment names this class as its seed hook and lists the packages
 * in `options.packages`; OpenRegister calls apply() after the set's own
 * content, the same route as `occ dossiq:package:install <id>`. Installing
 * is idempotent: a package that is current stays as it is. Remove leaves the
 * packages: their case types may hold cases by then.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDefinition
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
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDefinition;

use OCA\Dossiq\Kernel\Contracts\PackageInstallerInterface;

/**
 * Installs the packages an example set's dossiq fragment names.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class PackageSeedHook {
	/**
	 * Constructor.
	 *
	 * @param PackageInstallerInterface $installer The package installer occ uses too.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PackageInstallerInterface $installer,
	) {
	}//end __construct()

	/**
	 * Install every package in `options.packages`.
	 *
	 * @param string               $seed    Unused: the packages are named in the options.
	 * @param array<string, mixed> $options `packages`: the package ids.
	 *
	 * @return array<string, mixed> `installed`: the ids this call installed, or [] when it installed none.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The seed id is part of the seed hook contract.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function apply(string $seed, array $options): array {
		$installed = [];
		foreach ((array) ($options['packages'] ?? []) as $id) {
			$outcome = $this->installer->install(id: (string) $id);
			if (($outcome['status'] ?? '') === PackageInstallerInterface::INSTALLED) {
				$installed[] = (string) $id;
			}
		}

		if ($installed === []) {
			return [];
		}

		return ['installed' => $installed];
	}//end apply()

	/**
	 * Leave the packages: their case types may hold cases by now.
	 *
	 * @param string               $seed   Unused.
	 * @param array<string, mixed> $record Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Both are part of the seed hook contract.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function revert(string $seed, array $record): void {
	}//end revert()
}//end class
