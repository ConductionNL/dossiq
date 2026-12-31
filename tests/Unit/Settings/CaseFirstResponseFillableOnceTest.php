<?php

/**
 * A resync can fill a case's first response once, and never change it after.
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
 * @spec openspec/changes/first-response-fillable-once/specs/case-management/spec.md#requirement-a-cases-first-response-is-filled-once
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use OCA\OpenRegister\Service\Object\WriteConstraintCheck;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/first-response-fillable-once/specs/case-management/spec.md#requirement-a-cases-first-response-is-filled-once
 */
#[CoversNothing]
class CaseFirstResponseFillableOnceTest extends TestCase {

	/**
	 * The shipped case schema, merged as the import does.
	 *
	 * @return array<string, mixed>
	 */
	private function shippedCase(): array {
		$root     = dirname(__DIR__, 3);
		$base     = json_decode((string)file_get_contents($root.'/lib/Settings/dossiq_register.json'), true);
		[$merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $root.'/lib/Settings/register.d');

		return $merged['components']['schemas']['case'];
	}//end shippedCase()

	/**
	 * The properties the shipped case flags with a keyword, read the way OpenRegister reads them.
	 *
	 * @param string $keyword `readOnly` or `immutable`.
	 *
	 * @return array<int, string>
	 */
	private function flagged(string $keyword): array {
		$names = [];
		foreach ($this->shippedCase()['properties'] as $name => $definition) {
			if (is_array($definition) === true && ($definition[$keyword] ?? false) === true) {
				$names[] = (string)$name;
			}
		}

		return $names;
	}//end flagged()

	/**
	 * OpenRegister's write constraint, from the source beside this app, as the shared PHPUnit job lays it out.
	 *
	 * @param array<string, mixed> $incoming The update.
	 * @param array<string, mixed> $stored   The stored case.
	 *
	 * @return array<int, string> The properties the update would be refused on.
	 */
	private function refusedOn(array $incoming, array $stored): array {
		$source = dirname(__DIR__, 4).'/openregister/lib/Service/Object/WriteConstraintCheck.php';
		if (class_exists(WriteConstraintCheck::class) === false && is_file($source) === true) {
			require_once $source;
		}

		if (class_exists(WriteConstraintCheck::class) === false) {
			$this->markTestSkipped('OpenRegister source is not beside this app');
		}

		$check = new WriteConstraintCheck(incoming: $incoming, stored: $stored);
		$violations = array_merge(
			$check->readOnlyViolations(names: $this->flagged(keyword: 'readOnly')),
			$check->immutableViolations(names: $this->flagged(keyword: 'immutable'))
		);

		return array_column($violations, 'property');
	}//end refusedOn()

	/**
	 * The shipped register declares the first response immutable and no longer read-only.
	 *
	 * @return void
	 */
	public function testTheFirstResponseIsImmutableAndNotReadOnly(): void {
		$this->assertContains('firstResponseAt', $this->flagged(keyword: 'immutable'));
		$this->assertNotContains('firstResponseAt', $this->flagged(keyword: 'readOnly'));
		$this->assertTrue(version_compare($this->shippedCase()['version'], '1.98.0', '>'), 'the case version moves so an instance re-imports it');
	}//end testTheFirstResponseIsImmutableAndNotReadOnly()

	/**
	 * A case stored without a first response takes one on an update.
	 *
	 * @return void
	 */
	public function testAnEmptyFirstResponseIsFilledByAnUpdate(): void {
		$stored = ['title' => 'Melding', 'firstResponseAt' => null];

		$this->assertNotContains('firstResponseAt', $this->refusedOn(incoming: ['firstResponseAt' => '2026-12-01T09:00:00+00:00'], stored: $stored));
		$this->assertNotContains('firstResponseAt', $this->refusedOn(incoming: ['firstResponseAt' => '2026-12-01T09:00:00+00:00'], stored: ['title' => 'Melding']));
	}//end testAnEmptyFirstResponseIsFilledByAnUpdate()

	/**
	 * A stored first response is never changed.
	 *
	 * @return void
	 */
	public function testAStoredFirstResponseIsNotChanged(): void {
		$stored = ['firstResponseAt' => '2026-12-01T09:00:00+00:00'];

		$this->assertContains('firstResponseAt', $this->refusedOn(incoming: ['firstResponseAt' => '2026-12-02T09:00:00+00:00'], stored: $stored));
	}//end testAStoredFirstResponseIsNotChanged()

	/**
	 * A resync writing the stored first response again passes.
	 *
	 * @return void
	 */
	public function testTheSameFirstResponseAgainPasses(): void {
		$stored = ['firstResponseAt' => '2026-12-01T09:00:00+00:00'];

		$this->assertNotContains('firstResponseAt', $this->refusedOn(incoming: ['firstResponseAt' => '2026-12-01T09:00:00+00:00'], stored: $stored));
	}//end testTheSameFirstResponseAgainPasses()
}//end class
