<?php

/**
 * The starter email templates are active and belong to one case type, so the draft-prefill selector lists them.
 *
 * The selector reads the active templates of the open case's case type; a seed that is inactive, or bound to
 * another case type than its siblings, would be missing from it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-email-integration/spec.md#scenario-seed-templates-appear-in-the-draft-prefill-selector
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * @coversNothing Structural assertions over the shipped register files, not behaviour.
 */
class EmailTemplateSeedsFillThePrefillSelectorTest extends TestCase {

	/**
	 * The email template seeds of every register file, keyed by template name.
	 *
	 * @return array<string, array<string, mixed>> The seed objects.
	 */
	private function seedsByName(): array {
		$root = dirname(path: __DIR__, levels: 3) . '/lib/Settings';
		$files = array_merge(
			[$root . '/dossiq_register.json'],
			glob(pattern: $root . '/register.d/*.json') ?: []
		);

		$seeds = [];
		foreach ($files as $file) {
			$this->collect(node: json_decode(json: (string)file_get_contents(filename: $file), associative: true), seeds: $seeds);
		}

		return $seeds;
	}//end seedsByName()

	/**
	 * Gather the `emailTemplate` objects under a node.
	 *
	 * @param mixed                                $node  A decoded JSON node.
	 * @param array<string, array<string, mixed>> &$seeds The seeds found so far, keyed by name.
	 *
	 * @return void
	 */
	private function collect(mixed $node, array &$seeds): void {
		if (is_array($node) === false) {
			return;
		}

		if (($node['@self']['schema'] ?? null) === 'emailTemplate') {
			$seeds[(string)($node['name'] ?? '')] = $node;
		}

		foreach ($node as $child) {
			$this->collect(node: $child, seeds: $seeds);
		}
	}//end collect()

	/**
	 * Ontvangstbevestiging, Informatieverzoek and Besluit are active seeds of one case type.
	 *
	 * @return void
	 */
	public function testTheThreeStarterTemplatesAreActiveAndShareACaseType(): void {
		$seeds = $this->seedsByName();

		$caseTypes = [];
		foreach (['Ontvangstbevestiging', 'Informatieverzoek', 'Besluit'] as $name) {
			self::assertArrayHasKey(key: $name, array: $seeds, message: $name . ' is not shipped as an email template seed.');
			self::assertTrue(condition: $seeds[$name]['isActive'] ?? false, message: $name . ' is not active, so the selector would not list it.');
			$caseTypes[] = $seeds[$name]['caseType'] ?? null;
		}

		self::assertNotNull(actual: $caseTypes[0], message: 'The starter templates name no case type.');
		self::assertCount(expectedCount: 1, haystack: array_unique($caseTypes), message: 'The starter templates are spread over several case types.');
	}//end testTheThreeStarterTemplatesAreActiveAndShareACaseType()
}//end class
