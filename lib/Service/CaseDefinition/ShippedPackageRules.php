<?php

/**
 * Dossiq shipped package rules.
 *
 * The structural rules a package on disk has to meet before anything reads it
 * as configuration: what the manifest says, which parts exist, what each part
 * file looks like, and that every row carries a stable id. Split from
 * {@see PackageValidator}, which also validates the ZIP export format and
 * would otherwise carry two unrelated rule sets.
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

use OCA\Dossiq\Service\Support\DescribesValues;

/**
 * Checks a shipped package's manifest and part files.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class ShippedPackageRules {
	use DecodesPackageFiles;
	use DescribesValues;

	/**
	 * Each part the installer writes, and the capability it stands for.
	 *
	 * @var array<string, string>
	 */
	public const PART_CAPABILITY = [
		'case-type' => 'case-type',
		'flows' => 'flow',
		'seed' => 'seed',
		'examples' => 'seed',
		'settings' => 'settings',
	];

	/**
	 * How a package installs: on every instance, or when an administrator asks.
	 *
	 * @var array<int, string>
	 */
	public const INSTALL_MODES = ['auto', 'on-request'];

	/**
	 * Errors found so far.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * Check one package.
	 *
	 * @param array{id: string, files: array<string, string>} $package The package.
	 *
	 * @return array{valid: bool, errors: string[], warnings: string[], manifest: ?array<string, mixed>}
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function check(array $package): array {
		$this->errors = [];
		$files = $package['files'];

		$manifest = $this->decode(files: $files, path: PackageDirectory::MANIFEST);
		if ($manifest === null) {
			return $this->result(manifest: null, warnings: []);
		}

		$this->checkManifest(manifest: $manifest, dirId: $package['id']);

		$parts = array_values(array_filter((array)($manifest['parts'] ?? []), 'is_string'));
		$partRules = new PackagePartRules();
		$this->errors = array_merge($this->errors, $partRules->check(parts: $parts, files: $files));

		return $this->result(manifest: $manifest, warnings: $this->strayFiles(files: $files, parts: $parts));
	}//end check()

	/**
	 * Check the manifest's own fields.
	 *
	 * @param array<string, mixed> $manifest The decoded manifest.
	 * @param string               $dirId    The directory the package sits in.
	 *
	 * @return void
	 */
	private function checkManifest(array $manifest, string $dirId): void {
		if (($manifest['id'] ?? null) !== $dirId) {
			$this->errors[] = "package.json: id must be '{$dirId}', the directory it sits in.";
		}

		if (is_string($manifest['title'] ?? null) === false || trim($manifest['title']) === '') {
			$this->errors[] = 'package.json: title is missing.';
		}

		if (preg_match('/^\d+\.\d+\.\d+$/', (string)($manifest['version'] ?? '')) !== 1) {
			$this->errors[] = 'package.json: version must read major.minor.patch.';
		}

		$this->checkRequires(requires: ($manifest['requires'] ?? null));

		$this->checkParts(parts: ($manifest['parts'] ?? null));

		$install = ($manifest['install'] ?? 'auto');
		if (in_array($install, self::INSTALL_MODES, true) === false) {
			$this->errors[] = "package.json: install must be 'auto' or 'on-request'.";
		}

		$this->errors = array_merge(
			$this->errors,
			(new PackageAdminTab())->errors(adminTab: ($manifest[PackageAdminTab::KEY] ?? null))
		);
	}//end checkManifest()

	/**
	 * Check `requires` is a list of capability names.
	 *
	 * @param mixed $requires The manifest's `requires`.
	 *
	 * @return void
	 */
	private function checkRequires(mixed $requires): void {
		if (is_array($requires) === true && array_is_list($requires) === true && count(array_filter($requires, 'is_string')) === count($requires)) {
			return;
		}

		$this->errors[] = 'package.json: requires must be a list of capability names.';
	}//end checkRequires()

	/**
	 * Check the manifest's part list.
	 *
	 * @param mixed $parts The `parts` value.
	 *
	 * @return void
	 */
	private function checkParts(mixed $parts): void {
		if (is_array($parts) === false || $parts === [] || array_is_list($parts) === false) {
			$this->errors[] = 'package.json: parts must be a non-empty list.';
			return;
		}

		foreach ($parts as $part) {
			if ($this->isKnownPart(part: $part) === false) {
				$this->errors[] = "package.json: part '" . $this->describe(value: $part) . "' is not one this installer can write.";
			}
		}
	}//end checkParts()

	/**
	 * Whether a value names a part this installer can write.
	 *
	 * @param mixed $part The value.
	 *
	 * @return bool True for a string naming a known part.
	 */
	private function isKnownPart(mixed $part): bool {
		return is_string($part) === true && isset(self::PART_CAPABILITY[$part]) === true;
	}//end isKnownPart()

	/**
	 * Files that belong to no declared part, as warnings.
	 *
	 * @param array<string, string> $files The package files.
	 * @param array<int, string>    $parts The declared parts.
	 *
	 * @return array<int, string> One warning per stray file.
	 */
	private function strayFiles(array $files, array $parts): array {
		$owned = [PackageDirectory::MANIFEST => true, 'README.md' => true];
		$prefixes = [];
		foreach ($parts as $part) {
			match ($part) {
				'case-type' => $owned['case-type.json'] = true,
				'settings' => $owned['settings.json'] = true,
				'flows' => $prefixes[] = 'flows/',
				'seed' => $prefixes[] = 'seed/',
				'examples' => $prefixes[] = 'examples/',
				default => null,
			};
		}

		$warnings = [];
		foreach (array_keys($files) as $path) {
			if (isset($owned[$path]) === true || $this->startsWithAny(path: $path, prefixes: $prefixes) === true) {
				continue;
			}

			$warnings[] = "{$path} belongs to no declared part and is not installed.";
		}

		return $warnings;
	}//end strayFiles()

	/**
	 * Whether a path starts with one of the prefixes.
	 *
	 * @param string             $path     The path.
	 * @param array<int, string> $prefixes The prefixes.
	 *
	 * @return boolean True on a match.
	 */
	private function startsWithAny(string $path, array $prefixes): bool {
		foreach ($prefixes as $prefix) {
			if (str_starts_with($path, $prefix) === true) {
				return true;
			}
		}

		return false;
	}//end startsWithAny()

	/**
	 * The result in the validator's shape.
	 *
	 * @param array<string, mixed>|null $manifest The manifest, when it decoded.
	 * @param array<int, string>        $warnings The warnings.
	 *
	 * @return array{valid: bool, errors: string[], warnings: string[], manifest: ?array<string, mixed>}
	 */
	private function result(?array $manifest, array $warnings): array {
		return [
			'valid' => ($this->errors === []),
			'errors' => $this->errors,
			'warnings' => $warnings,
			'manifest' => $manifest,
		];
	}//end result()
}//end class
