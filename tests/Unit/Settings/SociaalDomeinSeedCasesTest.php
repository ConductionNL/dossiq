<?php

/**
 * The nine representative sociaal-domein cases carry the situation each spec describes.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossiq-sociaal-domein-wmo/spec.md
 * @spec openspec/specs/dossiq-sociaal-domein-jeugdwet/spec.md
 * @spec openspec/specs/dossiq-sociaal-domein-participatiewet/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Each seeded case is read from the shipped fragment and compared field by field.
 *
 * Status values are the stored (English-renamed) slugs: beschikking-verleend is
 * decision-granted, uitvoering is execution, ondersteuning-* is support-*.
 *
 * @spec openspec/specs/dossiq-sociaal-domein-wmo/spec.md
 */
class SociaalDomeinSeedCasesTest extends TestCase {

	/**
	 * The seed cases, keyed by slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $cases = [];

	/**
	 * Read the fragment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/50-sociaal-domein.json'), true);
		foreach ($fragment['components']['objects'] as $object) {
			$slug = (string)($object['@self']['slug'] ?? '');
			if (str_starts_with($slug, 'zaak-2026-') === true) {
				$this->cases[$slug] = $object;
			}
		}
	}//end setUp()

	/**
	 * The three WMO cases: post-surgical, dementia, young parent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-wmo/spec.md
	 */
	public function testThreeRepresentativeWmoCasesAreSeeded(): void {
		$this->assertCase('zaak-2026-wmo-04832', 'wmo-melding', 'decision-granted', ['medisch'], 15);
		self::assertSame('huishoudelijke-hulp', $this->cases['zaak-2026-wmo-04832']['requestKind']);

		$this->assertCase('zaak-2026-wmo-07415', 'wmo-melding', 'execution', ['medisch', 'gezinssituatie'], 15);
		self::assertSame('dagbesteding', $this->cases['zaak-2026-wmo-07415']['requestKind']);

		$this->assertCase('zaak-2026-wmo-05921', 'wmo-melding', 'decision-voorbereiding', ['medisch', 'gezinssituatie'], 15);
		self::assertSame('wijkteam-oost', $this->cases['zaak-2026-wmo-05921']['districtTeam']);
	}//end testThreeRepresentativeWmoCasesAreSeeded()

	/**
	 * The three Jeugdwet cases: aged 9, 16 and 2, each with their own team.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-jeugdwet/spec.md
	 */
	public function testThreeRepresentativeJeugdwetCasesAreSeeded(): void {
		$expected = [
			'zaak-2026-jeugd-00921' => [9, 'jeugdteam-noord', 'support-loopt'],
			'zaak-2026-jeugd-01847' => [16, 'jeugdteam-zuid', 'gezinsplan-gereed'],
			'zaak-2026-jeugd-02456' => [2, 'jeugdteam-west', 'support-gestart'],
		];
		foreach ($expected as $slug => [$age, $team, $status]) {
			$this->assertCase($slug, 'jeugdwet-melding', $status, ['medisch', 'gezinssituatie'], 20);
			self::assertSame($age, $this->cases[$slug]['juvenileAge'], $slug);
			self::assertSame($team, $this->cases[$slug]['districtTeam'], $slug);
		}

		self::assertSame('gezin-04472', $this->cases['zaak-2026-jeugd-00921']['familyId']);
	}//end testThreeRepresentativeJeugdwetCasesAreSeeded()

	/**
	 * The three Participatiewet cases: single parent, older worker, inburgering.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-sociaal-domein-participatiewet/spec.md
	 */
	public function testThreeRepresentativeParticipatiewetCasesAreSeeded(): void {
		$this->assertCase('zaak-2026-pw-01278', 'bijstandsaanvraag', 're-integration-loopt', ['financieel', 'gezinssituatie'], 10);
		self::assertSame('alleenstaand-met-kinderen', $this->cases['zaak-2026-pw-01278']['householdsSituation']);
		self::assertFalse($this->cases['zaak-2026-pw-01278']['equityAssessment']['aboveAssetExemption'], 'vermogen under the threshold');
		self::assertTrue($this->cases['zaak-2026-pw-01278']['incomeAssessment']['rightOnSocialAssistance']);
		self::assertSame('werk-en-inkomenteam-oost', $this->cases['zaak-2026-pw-01278']['districtTeam']);

		$this->assertCase('zaak-2026-pw-02641', 'bijstandsaanvraag', 're-integration-loopt', ['financieel', 'medisch'], 10);
		self::assertSame('55-67', $this->cases['zaak-2026-pw-02641']['ageGroup']);

		$this->assertCase('zaak-2026-pw-03502', 'bijstandsaanvraag', 'decision-voorbereiding', ['financieel', 'gezinssituatie'], 10);
		self::assertSame('inburgering-related-social-assistance', $this->cases['zaak-2026-pw-03502']['requestKind']);
	}//end testThreeRepresentativeParticipatiewetCasesAreSeeded()

	/**
	 * One seeded case: present, of its type, in its status, with its AVG categories and retention.
	 *
	 * @param string $slug The case slug.
	 * @param string $caseType The case type slug.
	 * @param string $status The stored status.
	 * @param array<int,string> $categories The AVG categories, in any order.
	 * @param int $years The retention term in years.
	 *
	 * @return void
	 */
	private function assertCase(string $slug, string $caseType, string $status, array $categories, int $years): void {
		self::assertArrayHasKey($slug, $this->cases);
		$case = $this->cases[$slug];
		self::assertSame($caseType, $case['caseType'], $slug);
		self::assertSame($slug, $case['caseNumber'], $slug);
		self::assertSame($status, $case['status'], $slug);
		self::assertEqualsCanonicalizing($categories, $case['gdprClassification']['categories'], $slug);
		self::assertTrue($case['gdprClassification']['specialPersonalData'], $slug);
		self::assertSame($years, $case['gdprClassification']['retentionTermYears'], $slug);
	}//end assertCase()
}//end class
