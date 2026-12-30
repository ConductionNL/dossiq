<?php

/**
 * Unit tests for the read-only lock on a case's publication fields: a case
 * synced from another tracker (it carries an originSystem) is never
 * published, so the four publication questions of the conduction-issues case
 * type declare a lock, and the register's form map passes it on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class PublicationFieldLockTest extends TestCase {

	private const LOCKED = ['publishTarget', 'publicatieStatus', 'publicatieVoorstel', 'publicatieGoedgekeurd'];

	/**
	 * The shipped property definitions, keyed by name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function definitions(): array {
		$file = dirname(__DIR__, 3) . '/lib/Settings/packages/conduction-issues/case-type.json';
		$data = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		$out  = [];
		foreach ($data['propertyDefinitions'] as $record) {
			if (is_array($record) === true && isset($record['name'], $record['propertyType']) === true) {
				$out[$record['name']] = $record;
			}
		}

		return $out;
	}//end definitions()

	/**
	 * Each publication question is locked while the case has an originSystem.
	 *
	 * @return void
	 */
	public function testPublicationQuestionsLockForACaseFromAnotherTracker(): void {
		$definitions = $this->definitions();
		foreach (self::LOCKED as $name) {
			$this->assertArrayHasKey(key: $name, array: $definitions, message: $name);
			$this->assertSame(
				expected: ['field' => 'originSystem', 'op' => 'notEmpty'],
				actual: $definitions[$name]['readOnlyWhen'] ?? null,
				message: $name
			);
			$this->assertNotSame(expected: '', actual: trim((string) ($definitions[$name]['readOnlyHint'] ?? '')), message: $name);
		}
	}//end testPublicationQuestionsLockForACaseFromAnotherTracker()

	/**
	 * Questions that are not publication fields stay editable.
	 *
	 * @return void
	 */
	public function testOtherQuestionsStayEditable(): void {
		foreach ($this->definitions() as $name => $record) {
			if (in_array($name, self::LOCKED, true) === true) {
				continue;
			}

			$this->assertArrayNotHasKey(key: 'readOnlyWhen', array: $record, message: $name);
		}
	}//end testOtherQuestionsStayEditable()

	/**
	 * The register's form map names both roles, so the form dialog reads them.
	 *
	 * @return void
	 */
	public function testRegisterMapNamesTheLockRoles(): void {
		$file     = dirname(__DIR__, 3) . '/lib/Settings/dossiq_register.json';
		$register = (string) file_get_contents($file);
		$this->assertStringContainsString(needle: '"readOnlyWhen": "readOnlyWhen"', haystack: $register);
		$this->assertStringContainsString(needle: '"readOnlyHint": "readOnlyHint"', haystack: $register);
	}//end testRegisterMapNamesTheLockRoles()
}//end class
