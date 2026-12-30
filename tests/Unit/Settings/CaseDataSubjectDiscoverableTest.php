<?php

/**
 * A data subject request case is found by the data subject it names.
 *
 * OpenRegister's data subject discovery searches a schema only through the
 * fields it declares under `x-openregister-processing.subjectIdFields`. The
 * case schema declared none, so an erasure preview for a subject matched
 * nothing, not even the request case that names the subject
 * (dossiq-api-flows part 43). The case declares `dataSubject` under every id
 * type `dataSubjectType` can carry, in
 * `register.d/99-case-data-subject-discoverable.json`.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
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

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The case schema's subject id declaration.
 */
#[CoversNothing]
class CaseDataSubjectDiscoverableTest extends TestCase {

	/**
	 * The fragment's case overlay.
	 *
	 * @return array<string, mixed> The schema overlay.
	 */
	private static function caseSchema(): array {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/99-case-data-subject-discoverable.json'), true, 512, JSON_THROW_ON_ERROR);

		return $fragment['components']['schemas']['case'];
	}//end caseSchema()

	/**
	 * Every id type the case declares points at a declared string property.
	 *
	 * @return void
	 */
	public function testTheCaseDeclaresItsDataSubjectForEveryIdType(): void {
		$schema = self::caseSchema();
		$fields = $schema['configuration']['x-openregister-processing']['subjectIdFields'];

		self::assertSame(
			['person' => 'dataSubject', 'email' => 'dataSubject', 'phone' => 'dataSubject', 'organization' => 'dataSubject'],
			$fields
		);
		self::assertSame('string', $schema['properties']['dataSubject']['type']);
		self::assertSame('string', $schema['properties']['dataSubjectType']['type']);

		$base = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/dossiq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertTrue(
			version_compare((string)$schema['version'], (string)$base['components']['schemas']['case']['version'], '>'),
			'the case schema version moves so an instance re-imports'
		);
	}//end testTheCaseDeclaresItsDataSubjectForEveryIdType()
}//end class
