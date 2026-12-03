<?php

/**
 * Dossiq Substitution Schema Authorization Test
 *
 * The substitution schema carries its own authorization block
 * (register.d/62-handler-vervanging.json): a member of staff registers a
 * substitution, and a stored one is read and changed by the people it names
 * (absentee, substitute, creator) and the background service account. Without
 * the block OpenRegister refuses every non-admin create on the schema, so a
 * handler could not register their own substitution (decision 25 Nov 2026,
 * option (a): create for dossiq-medewerkers, read as SubstitutionAccessGuard
 * already scopes it).
 *
 * The block is read from the configuration OpenRegister imports: the base
 * register with every fragment merged on top.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/handler-vervanging-waarneming/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\TestCase;

/**
 * Schema-level authorization on substitution registrations.
 */
final class SubstitutionSchemaAuthorizationTest extends TestCase {

	/**
	 * The people a substitution names, each admitted to their own rows.
	 *
	 * @var array<int, array<string, mixed>|string>
	 */
	private const INVOLVED = [
		['group' => 'authenticated', 'match' => ['absentee' => '$userId']],
		['group' => 'authenticated', 'match' => ['substitute' => '$userId']],
		['group' => 'authenticated', 'match' => ['createdBy' => '$userId']],
		'dossiq-background-service',
	];

	/**
	 * The merged register configuration.
	 *
	 * @var array<string, mixed>
	 */
	private array $config = [];

	/**
	 * Merge the base register with its fragments.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$root = dirname(__DIR__, 3);
		$base = json_decode((string)file_get_contents($root . '/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root . '/lib/Settings/register.d');

		$this->config = $merged;
	}//end setUp()

	/**
	 * The substitution schema as OpenRegister imports it.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$schema = ($this->config['components']['schemas']['substitution'] ?? null);
		$this->assertIsArray(actual: $schema, message: 'the merged register defines the substitution schema');

		return $schema;
	}//end schema()

	/**
	 * Staff register a substitution, and the background service account keeps
	 * its write (RegisterAccessDeclaredTest); nobody else creates one.
	 *
	 * @return void
	 */
	public function testStaffRegisterASubstitution(): void {
		$block = ($this->schema()['authorization'] ?? null);

		$this->assertIsArray(actual: $block, message: 'without a block OpenRegister refuses a non-admin create on the schema');
		$this->assertSame(expected: ['dossiq-medewerkers', 'dossiq-background-service'], actual: $block['create']);
	}//end testStaffRegisterASubstitution()

	/**
	 * A stored substitution is read and changed by whom it names, and by the
	 * background service account; never by every member of staff.
	 *
	 * @return void
	 */
	public function testTheRowIsForThePeopleItNames(): void {
		$block = $this->schema()['authorization'];

		foreach (['read', 'update'] as $verb) {
			$this->assertSame(expected: self::INVOLVED, actual: $block[$verb], message: $verb);
			$this->assertNotContains(needle: 'dossiq-medewerkers', haystack: $block[$verb], message: $verb . ' is not for all staff');
			$this->assertNotContains(needle: 'public', haystack: $block[$verb], message: $verb);
			$this->assertNotContains(needle: 'authenticated', haystack: $block[$verb], message: $verb . ' is never open to every account');
		}
	}//end testTheRowIsForThePeopleItNames()

	/**
	 * A registration is revoked or ends, it is never deleted: the block grants
	 * no delete, so only the owner and an administrator keep it.
	 *
	 * @return void
	 */
	public function testNobodyIsGrantedADelete(): void {
		$this->assertArrayNotHasKey(key: 'delete', array: $this->schema()['authorization']);
	}//end testNobodyIsGrantedADelete()

	/**
	 * Every row rule matches a property the schema stores, so no rule matches
	 * nobody through a typo.
	 *
	 * @return void
	 */
	public function testEveryRuleMatchesAStoredProperty(): void {
		$schema = $this->schema();
		foreach (['read', 'update'] as $verb) {
			foreach ($schema['authorization'][$verb] as $entry) {
				if (is_array($entry) === false) {
					continue;
				}

				foreach (array_keys($entry['match']) as $property) {
					$this->assertArrayHasKey(key: $property, array: $schema['properties'], message: $verb . ' matches ' . $property);
				}
			}
		}
	}//end testEveryRuleMatchesAStoredProperty()

	/**
	 * The schema and register versions move past the ones that shipped without
	 * the block, because OpenRegister re-imports a schema only for a newer one.
	 *
	 * @return void
	 */
	public function testTheVersionsMove(): void {
		$this->assertTrue(condition: version_compare((string)$this->schema()['version'], '1.0.1', '>'));
		$this->assertTrue(condition: version_compare((string)$this->config['info']['version'], '0.20.110', '>'));
	}//end testTheVersionsMove()
}//end class
