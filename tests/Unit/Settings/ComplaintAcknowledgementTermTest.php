<?php

/**
 * Complaint Acknowledgement Term Test
 *
 * The shipped complaint case type (`klacht-behandeling`) declares its own
 * acknowledgement term, and the case schema materialises that term from the
 * case type onto the case. Read from the merged register the importer reads,
 * so a fragment that drops the calculation or a type that loses the term fails
 * here before an instance re-imports it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md#requirement-a-case-type-declares-a-first-response-term-and-the-overrun-is-stored-req-tcf-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\Settings\RegisterFragmentMerger;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class ComplaintAcknowledgementTermTest extends TestCase {

	/**
	 * The merged register.
	 *
	 * @var array<string, mixed>
	 */
	private array $merged = [];

	protected function setUp(): void {
		parent::setUp();
		$settings = dirname(__DIR__, 3) . '/lib/Settings';
		$base = json_decode((string)file_get_contents($settings . '/dossiq_register.json'), true);
		[$this->merged] = (new RegisterFragmentMerger())->merge(base: $base, fragmentDir: $settings . '/register.d');
	}//end setUp()

	/**
	 * The seeded case type object with the given slug.
	 *
	 * @param string $slug The case type slug.
	 *
	 * @return array<string, mixed>
	 */
	private function caseType(string $slug): array {
		foreach (($this->merged['components']['objects'] ?? []) as $object) {
			if (($object['@self']['schema'] ?? '') === 'caseType' && ($object['@self']['slug'] ?? '') === $slug) {
				return $object;
			}
		}

		self::fail('No seeded case type ' . $slug);
	}//end caseType()

	/**
	 * Scenario "The complaint acknowledgement keeps its dates": the complaint
	 * type declares P3D and the case reads it as the type's, materialised.
	 *
	 * @return void
	 */
	public function testTheComplaintAcknowledgementTermIsTheTypesAndMaterialisedOnTheCase(): void {
		self::assertSame('P3D', $this->caseType(slug: 'klacht-behandeling')['acknowledgementTerm'] ?? null);

		$schemas = $this->merged['components']['schemas'];
		self::assertSame('string', $schemas['caseType']['properties']['acknowledgementTerm']['type'] ?? null);
		self::assertTrue($schemas['case']['properties']['acknowledgementTerm']['readOnly'] ?? false);

		$calculation = $schemas['case']['configuration']['x-openregister-calculations']['acknowledgementTerm'] ?? [];
		self::assertTrue($calculation['materialise'] ?? false);
		self::assertSame(['prop' => '@ref.caseType.acknowledgementTerm'], $calculation['expression'] ?? null);
	}//end testTheComplaintAcknowledgementTermIsTheTypesAndMaterialisedOnTheCase()
}//end class
