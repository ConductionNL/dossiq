<?php

/**
 * The case schema lets the person a role row binds read that case, and nothing more.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Access
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Access;

use OCA\Dossiq\Service\Access\CaseTeamAccessRules;
use OCA\Dossiq\Service\People\RoleHolderUid;
use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Pins the shipped declaration of case-role-binding-grants-read: one read rule
 * over role rows, matched on the stamped holderUid, on read only, and kept when
 * the handling teams are projected onto the block.
 *
 *
 * @spec openspec/changes/archive/2026-12-07-case-role-binding-grants-read/tasks.md
 */
#[CoversNothing]
class CaseRoleBindingReadDeclarationTest extends TestCase {

	/**
	 * The rule the case schema carries.
	 *
	 * @var array<string, mixed>
	 */
	private const RULE = [
		'group' => 'authenticated',
		'match' => [
			'_uuid' => [
				'$memberOf' => [
					'schema' => 'role',
					'register' => 'dossiq',
					'property' => 'case',
					'match' => RoleHolderUid::FIELD,
				],
			],
		],
	];

	/**
	 * The merged register: the monolith with every fragment on top.
	 *
	 * @return array<string, mixed> The register.
	 */
	private function merged(): array {
		$settings = __DIR__ . '/../../../lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');

		return $merged;
	}//end merged()

	/**
	 * Read admits the role holder; the assignee rule stays beside it.
	 *
	 * @return void
	 */
	public function testReadAdmitsTheRoleHolder(): void {
		$read = ($this->merged()['components']['schemas']['case']['authorization']['read'] ?? []);

		$this->assertContains(needle: self::RULE, haystack: $read);
		$this->assertContains(needle: ['group' => 'authenticated', 'match' => ['assignee' => '$userId']], haystack: $read);
	}//end testReadAdmitsTheRoleHolder()

	/**
	 * No other verb follows a role binding: not update, not handle, not the
	 * files, the grants or any declared action.
	 *
	 * @return void
	 */
	public function testNoOtherVerbFollowsARoleBinding(): void {
		foreach (($this->merged()['components']['schemas']['case']['authorization'] ?? []) as $verb => $rules) {
			if ($verb === 'read' || is_array($rules) === false) {
				continue;
			}

			$this->assertStringNotContainsString(
				needle: '$memberOf',
				haystack: (string)json_encode($rules),
				message: 'verb ' . $verb
			);
		}
	}//end testNoOtherVerbFollowsARoleBinding()

	/**
	 * The role schema declares the field the rule matches on.
	 *
	 * @return void
	 */
	public function testTheRoleSchemaDeclaresTheHolderField(): void {
		$role = $this->merged()['components']['schemas']['role'];

		$this->assertSame(expected: 'string', actual: ($role['properties'][RoleHolderUid::FIELD]['type'] ?? null));
		$this->assertTrue(condition: version_compare((string)$role['version'], '1.4.0', '>='));
		$this->assertTrue(condition: version_compare((string)$this->merged()['components']['schemas']['case']['version'], '1.92.0', '>='));
	}//end testTheRoleSchemaDeclaresTheHolderField()

	/**
	 * Projecting the handling teams onto the block keeps the rule.
	 *
	 * @return void
	 */
	public function testTheTeamProjectionKeepsTheRule(): void {
		$block = (new CaseTeamAccessRules())->block(
			shipped: $this->merged()['components']['schemas']['case']['authorization'],
			caseTypes: [['id' => 'ct-1', 'teams' => ['team-a']]]
		);

		$this->assertContains(needle: self::RULE, haystack: $block['read']);
	}//end testTheTeamProjectionKeepsTheRule()
}//end class
