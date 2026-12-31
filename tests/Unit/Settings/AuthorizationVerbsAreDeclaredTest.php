<?php

/**
 * Every verb a schema's authorization block names is one OpenRegister knows:
 * a canonical verb, a control key, or an action the schema declares in
 * `x-openregister-action` with a name and a description. OpenRegister refuses
 * any other key at import, and refuses the WHOLE schema with it: the case
 * schema's `handle` verb, declared only in the block, left a fresh install
 * with no case schema at all.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude register data integrity against OpenRegister's import validator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * The authorization vocabulary of the merged register.
 */
class AuthorizationVerbsAreDeclaredTest extends TestCase {

	/**
	 * OpenRegister's canonical verbs (PermissionCatalogueInterface::CANONICAL).
	 *
	 * @var array<int, string>
	 */
	private const CANONICAL = [
		'read', 'create', 'update', 'delete', 'destroy', 'list', 'export', 'manage', 'assign',
		'readFiles', 'addFiles', 'deleteFiles', 'readGrants', 'noteAs',
	];

	/**
	 * Keys that are settings, not verbs (PermissionCatalogueInterface::CONTROL_KEYS).
	 *
	 * @var array<int, string>
	 */
	private const CONTROL_KEYS = [
		'roles', 'public', 'inheritFromPublic', 'scope', 'deny', 'matrix',
		'x-openregister-token-grant', 'audit', 'reveal', 'onUndecidable',
	];

	/**
	 * The register as dossiq imports it: the base with every fragment merged on.
	 *
	 * @return array<string, mixed>
	 */
	private function mergedSchemas(): array {
		$settings = __DIR__.'/../../../lib/Settings';
		$base     = json_decode((string)file_get_contents($settings.'/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings.'/register.d');

		return $merged['components']['schemas'];
	}//end mergedSchemas()

	/**
	 * The action names a schema declares with a name and a description.
	 *
	 * @param array<string, mixed> $schema The schema.
	 *
	 * @return array<int, string>
	 */
	private function declaredActions(array $schema): array {
		$declared = ($schema['configuration']['x-openregister-action'] ?? []);
		if (is_array($declared) === false) {
			return [];
		}

		$names = [];
		foreach ($declared as $key => $definition) {
			if (is_string($key) === true && isset($definition['name'], $definition['description']) === true) {
				$names[] = $key;
			}
		}

		return $names;
	}//end declaredActions()

	/**
	 * The keys of a block that OpenRegister would refuse.
	 *
	 * @param mixed              $block    The authorization block.
	 * @param array<int, string> $declared The schema's declared actions.
	 *
	 * @return array<int, string>
	 */
	private function unknownKeys(mixed $block, array $declared): array {
		if (is_array($block) === false) {
			return [];
		}

		$known = array_merge(self::CANONICAL, self::CONTROL_KEYS, $declared);

		return array_values(array_filter(array_map('strval', array_keys($block)), static fn (string $key): bool => in_array($key, $known, true) === false));
	}//end unknownKeys()

	/**
	 * No schema names a verb it does not declare, on the schema or on a property.
	 *
	 * @return void
	 */
	public function testEveryAuthorizationVerbIsKnownOrDeclared(): void {
		$refused = [];
		foreach ($this->mergedSchemas() as $slug => $schema) {
			$declared = $this->declaredActions(schema: $schema);
			foreach ($this->unknownKeys(block: ($schema['authorization'] ?? null), declared: $declared) as $key) {
				$refused[] = "$slug: $key";
			}

			foreach (($schema['properties'] ?? []) as $property => $definition) {
				foreach ($this->unknownKeys(block: ($definition['authorization'] ?? null), declared: $declared) as $key) {
					$refused[] = "$slug.$property: $key";
				}
			}
		}

		$this->assertSame(expected: [], actual: $refused);
	}//end testEveryAuthorizationVerbIsKnownOrDeclared()

	/**
	 * The case schema's handle verb is declared, runs nothing and is offered nowhere.
	 *
	 * @return void
	 */
	public function testTheCaseHandleVerbIsDeclaredAndOfferedNowhere(): void {
		$case   = $this->mergedSchemas()['case'];
		$handle = $case['configuration']['x-openregister-action']['handle'];

		$this->assertArrayHasKey(key: 'handle', array: $case['authorization']);
		$this->assertSame(expected: [], actual: $handle['surfaces']);
		foreach (['transition', 'flow', 'steps', 'macro'] as $body) {
			$this->assertArrayNotHasKey(key: $body, array: $handle);
		}

		$this->assertTrue(condition: version_compare($case['version'], '1.84.0', '>='));
	}//end testTheCaseHandleVerbIsDeclaredAndOfferedNowhere()
}//end class
