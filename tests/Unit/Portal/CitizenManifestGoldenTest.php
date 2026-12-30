<?php

/**
 * CitizenManifest golden.
 *
 * Pins the resident's actions, collections and case collection key for key
 * and in order, with and without the case types the filing actions open,
 * so the declarations can be regrouped without portaliq reading anything
 * different.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Portal;

use OCA\Dossiq\Portal\CitizenManifest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The resident's manifest declarations, exactly.
 */
#[CoversClass(\OCA\Dossiq\Portal\CitizenManifest::class)]
#[UsesClass(\OCA\Dossiq\Portal\CitizenCaseCollection::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalConversation::class)]
#[UsesClass(\OCA\Dossiq\Portal\JointFilingAction::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalStarts::class)]
#[UsesClass(\OCA\Dossiq\Portal\PortalThemes::class)]
#[UsesClass(\OCA\Dossiq\Portal\SharedCaseCollection::class)]
class CitizenManifestGoldenTest extends TestCase {
	private const GOLDEN = __DIR__ . '/../golden/citizen-manifest.json';

	/**
	 * The declarations with and without filing case types.
	 *
	 * @return array<string, mixed>
	 */
	public static function declarations(): array {
		$declared = [];
		$variants = [
			'none' => new CitizenManifest(),
			'filing' => new CitizenManifest(['createBezwaar' => ' ct-bezwaar ', 'createKlacht' => 'ct-klacht'], 'Uw zaken'),
			'joint' => new CitizenManifest(
				jointFilings: [
					[
						'caseType' => 'ct-regulier',
						'identifier' => 'omgevingsvergunning-regulier',
						'label' => 'Samen een vergunning aanvragen',
						'summary' => 'Vraag de vergunning aan samen met uw partner of mede-eigenaar.',
						'nameLabel' => 'Naam van de mede-aanvrager',
					],
				]
			),
		];
		foreach ($variants as $name => $manifest) {
			$declared[$name] = [
				'actions' => $manifest->actions(),
				'collections' => $manifest->collections(),
				'caseCollection' => $manifest->caseCollection(),
			];
		}

		return $declared;
	}//end declarations()

	/**
	 * Every declaration is exactly as before, keys in order.
	 *
	 * @return void
	 */
	public function testTheDeclarationsAreUnchanged(): void {
		$this->assertSame(
			(string)file_get_contents(self::GOLDEN),
			json_encode(self::declarations(), (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "\n"
		);
	}//end testTheDeclarationsAreUnchanged()
}//end class
