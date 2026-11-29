<?php

/**
 * The case schema lets portaliq create a case for a resident, and nothing more.
 *
 * A portal submit onto a destination closed to the public is written inside
 * OpenRegister's organisation scope for the app (runForOrganisationAsApp),
 * where an anonymous create is admitted only when the schema's create rule
 * names `app:portaliq`. The grant must reach the merged schema, sit beside the
 * staff entries, and stay out of every other verb.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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
 * @spec openspec/changes/a-portal-filed-case-opens-like-a-staff-created-one/specs/woo-request-intake/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 * @spec openspec/changes/a-portal-filed-case-opens-like-a-staff-created-one/specs/woo-request-intake/spec.md
 */
class CaseCreateByPortaliqRuleTest extends TestCase {

	/**
	 * The case schema's authorization block as the import ships it.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function shippedCaseBlock(): array {
		$root = dirname(__DIR__, 3);
		$base = json_decode((string)file_get_contents($root . '/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root . '/lib/Settings/register.d');

		return $merged['components']['schemas']['case']['authorization'];
	}//end shippedCaseBlock()

	/**
	 * Every `app:` principal a rule names.
	 *
	 * @param array<int, mixed> $rule The rule's entries.
	 *
	 * @return array<int, string> The app principals.
	 */
	private function appPrincipals(array $rule): array {
		$apps = array_filter($rule, static fn ($entry): bool => is_string($entry) === true && str_starts_with($entry, 'app:') === true);

		return array_values($apps);
	}//end appPrincipals()

	/**
	 * Portaliq may create, beside the staff and the background service.
	 *
	 * @return void
	 */
	public function testPortaliqCreatesBesideTheStaffEntries(): void {
		$create = $this->shippedCaseBlock()['create'];

		$this->assertContains(needle: 'app:portaliq', haystack: $create);
		$this->assertContains(needle: 'dossiq-medewerkers', haystack: $create);
		$this->assertContains(needle: 'dossiq-background-service', haystack: $create);
	}//end testPortaliqCreatesBesideTheStaffEntries()

	/**
	 * Portaliq is the only app named, and only once.
	 *
	 * @return void
	 */
	public function testNoOtherAppMayCreate(): void {
		$this->assertSame(expected: ['app:portaliq'], actual: $this->appPrincipals(rule: $this->shippedCaseBlock()['create']));
	}//end testNoOtherAppMayCreate()

	/**
	 * Reading, changing and deleting a case grant no app principal.
	 *
	 * @return void
	 */
	public function testNoOtherVerbNamesAnApp(): void {
		$block = $this->shippedCaseBlock();

		foreach (['read', 'update', 'delete'] as $verb) {
			$this->assertSame(expected: [], actual: $this->appPrincipals(rule: ($block[$verb] ?? [])), message: $verb . ' names an app principal');
		}
	}//end testNoOtherVerbNamesAnApp()
}//end class
