<?php

/**
 * Whether a register and schema reference another app hands back names a dossiq case.
 *
 * Another app's event says which object it was about the way OpenRegister
 * serialised it: `@self.register` and `@self.schema`, usually the numeric ids,
 * sometimes a slug, sometimes a path ending in one. dossiq's own configuration
 * holds the register and the case schema as whatever the import stored. So the
 * comparison accepts the configured value itself, a path that ends in it, and
 * the shipped slugs (`dossiq` / `case`); the slug only counts when the register
 * is dossiq's too, because `case` is not a name only dossiq uses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Support;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseObjectReferenceInterface;
use OCA\Dossiq\Service\SettingsService;
use Override;

/**
 * Recognises a reference to a dossiq case.
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
 */
class CaseObjectReference implements CaseObjectReferenceInterface {

	/**
	 * The case schema's shipped slug.
	 *
	 * @var string
	 */
	private const CASE_SLUG = 'case';

	/**
	 * The name that always matches, per settings key: the app id for the register, the slug for the schema.
	 *
	 * @var array<string, string>
	 */
	private const FIXED_NAMES = [
		'register'    => AppIdentity::APP_ID,
		'case_schema' => self::CASE_SLUG,
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The configured register and case schema.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * Whether the reference names a dossiq case.
	 *
	 * @param string|null $register The register, as the other app gave it.
	 * @param string|null $schema   The schema, as the other app gave it.
	 *
	 * @return bool True when it is a case in dossiq's register.
	 *
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md
	 */
	#[Override]
	public function isCase(?string $register, ?string $schema): bool {
		$register = strtolower(trim((string)$register));
		$schema = strtolower(trim((string)$schema));
		if ($this->names(candidate: $register, key: 'register') === false) {
			return false;
		}

		return $this->names(candidate: $schema, key: 'case_schema');
	}//end isCase()

	/**
	 * Whether a non-empty reference names dossiq's configured value under a key, or the fixed fallback name.
	 *
	 * @param string $candidate The reference, lower-cased.
	 * @param string $key       The settings key of the configured value ('register' or 'case_schema').
	 *
	 * @return bool True when the reference names it.
	 */
	private function names(string $candidate, string $key): bool {
		if ($candidate === '') {
			return false;
		}

		$configured = strtolower($this->settingsService->getConfigValue(key: $key));

		return $this->same(candidate: $candidate, configured: $configured) === true || $candidate === self::FIXED_NAMES[$key];
	}//end names()

	/**
	 * Whether a reference equals a configured value, or is a path ending in it.
	 *
	 * @param string $candidate  The reference, lower-cased.
	 * @param string $configured The configured value, lower-cased.
	 *
	 * @return bool True when they name the same thing.
	 */
	private function same(string $candidate, string $configured): bool {
		if ($configured === '') {
			return false;
		}

		return $candidate === $configured || str_ends_with($candidate, '/' . $configured);
	}//end same()
}//end class
