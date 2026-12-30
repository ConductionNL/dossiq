<?php

/**
 * The sync group may write, assign and note cases, and nothing more.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/sync-identity-rights/specs/case-management/spec.md#requirement-the-sync-group-may-write-assign-and-note-cases
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/sync-identity-rights/specs/case-management/spec.md#requirement-the-sync-group-may-write-assign-and-note-cases
 */
#[CoversNothing]
class CaseSyncIdentityRightsTest extends TestCase {

	/**
	 * The group the sync service account is a member of.
	 */
	private const SYNC_GROUP = 'integriq-sync';

	/**
	 * The verbs the sync needs on a case.
	 */
	private const SYNC_VERBS = ['create', 'read', 'update', 'assign', 'noteAs'];

	/**
	 * The merged schemas, and the schemas merged without the sync fragment.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
	 */
	private function schemasWithAndWithout(): array {
		$root     = dirname(__DIR__, 3);
		$base     = json_decode((string)file_get_contents($root.'/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root.'/lib/Settings/register.d');

		$without = sys_get_temp_dir().'/dossiq-fragments-'.bin2hex(random_bytes(4));
		mkdir($without);
		foreach (glob($root.'/lib/Settings/register.d/*.json') as $fragment) {
			if (basename($fragment) !== '99-case-sync-identity-rights.json') {
				copy($fragment, $without.'/'.basename($fragment));
			}
		}

		[$before] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $without);
		array_map('unlink', glob($without.'/*.json'));
		rmdir($without);

		return [$merged['components']['schemas'], $before['components']['schemas']];
	}//end schemasWithAndWithout()

	/**
	 * The case grants the sync group create, read, update, assign and noteAs.
	 *
	 * @return void
	 */
	public function testTheCaseGrantsTheSyncGroupWhatTheSyncNeeds(): void {
		[$schemas] = $this->schemasWithAndWithout();

		foreach (self::SYNC_VERBS as $verb) {
			$this->assertContains(self::SYNC_GROUP, $schemas['case']['authorization'][$verb] ?? [], 'case.'.$verb);
		}
	}//end testTheCaseGrantsTheSyncGroupWhatTheSyncNeeds()

	/**
	 * The sync group holds no other verb on case, and nothing on any other schema.
	 *
	 * @return void
	 */
	public function testTheSyncGroupHoldsNothingMore(): void {
		[$schemas] = $this->schemasWithAndWithout();

		$extra = [];
		foreach ($schemas as $slug => $schema) {
			foreach ((array)($schema['authorization'] ?? []) as $verb => $rules) {
				if (is_array($rules) === false || in_array(self::SYNC_GROUP, $rules, true) === false) {
					continue;
				}

				if ($slug === 'case' && in_array($verb, self::SYNC_VERBS, true) === true) {
					continue;
				}

				$extra[] = $slug.'.'.$verb;
			}
		}

		$this->assertSame([], $extra);
	}//end testTheSyncGroupHoldsNothingMore()

	/**
	 * Every grant the case had before is still there, and assign and noteAs name nobody but the sync group.
	 *
	 * @return void
	 */
	public function testEveryoneElseKeepsWhatTheyHad(): void {
		[$schemas, $before] = $this->schemasWithAndWithout();
		$now  = $schemas['case']['authorization'];
		$then = $before['case']['authorization'];

		foreach ($then as $verb => $rules) {
			if (is_array($rules) === false || array_is_list($rules) === false) {
				$this->assertSame($rules, $now[$verb], 'case.'.$verb);
				continue;
			}

			$kept = array_values(array_filter($now[$verb], static fn (mixed $rule): bool => $rule !== self::SYNC_GROUP));
			$this->assertSame($rules, $kept, 'case.'.$verb);
		}

		$this->assertArrayNotHasKey('assign', $then);
		$this->assertArrayNotHasKey('noteAs', $then);
		$this->assertSame([self::SYNC_GROUP], $now['assign']);
		$this->assertSame([self::SYNC_GROUP], $now['noteAs']);
	}//end testEveryoneElseKeepsWhatTheyHad()
}//end class
