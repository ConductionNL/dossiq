<?php

/**
 * The case type schema lets the assignee of a case of that type read it.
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

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Pins case-type-readable-by-assignee: caseType declares its own block, the
 * register's staff rules unchanged for every verb, plus one read rule over the
 * case rows the caller is the assignee of. Without it the register block closed
 * every case type to an assignee outside the dossiq groups, and an extended
 * caseType rendered as nothing.
 *
 *
 * @spec openspec/specs/signalering-widgets/spec.md
 */
#[CoversNothing]
class CaseTypeReadableByAssigneeTest extends TestCase {

	/**
	 * The rule the case type schema carries.
	 *
	 * @var array<string, mixed>
	 */
	private const RULE = [
		'group' => 'authenticated',
		'match' => [
			'_uuid' => [
				'$memberOf' => [
					'schema' => 'case',
					'register' => 'dossiq',
					'property' => 'caseType',
					'match' => 'assignee',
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
	 * Read admits the assignee of a case of the type, beside the register's rules.
	 *
	 * @return void
	 */
	public function testReadAdmitsTheCaseAssignee(): void {
		$merged = $this->merged();
		$read = ($merged['components']['schemas']['caseType']['authorization']['read'] ?? []);

		$this->assertContains(needle: self::RULE, haystack: $read);
		foreach ($merged['components']['registers']['dossiq']['authorization']['read'] as $rule) {
			$this->assertContains(needle: $rule, haystack: $read);
		}
	}//end testReadAdmitsTheCaseAssignee()

	/**
	 * Every other verb is the register's own, and no case assignment reaches it.
	 *
	 * @return void
	 */
	public function testOtherVerbsStayTheRegisters(): void {
		$merged = $this->merged();
		$block = $merged['components']['schemas']['caseType']['authorization'];

		foreach ($merged['components']['registers']['dossiq']['authorization'] as $verb => $rules) {
			if ($verb === 'read') {
				continue;
			}

			$this->assertSame(expected: $rules, actual: ($block[$verb] ?? null), message: 'verb ' . $verb);
		}

		$this->assertTrue(condition: version_compare((string)$merged['components']['schemas']['caseType']['version'], '1.75.0', '>='));
	}//end testOtherVerbsStayTheRegisters()
}//end class
