<?php

/**
 * PortalContributionProvider manifest golden.
 *
 * Pins the manifest every audience receives, key for key and in order, as
 * portaliq reads it: the collections with their scope fields and trust
 * levels, the actions with their writable fields and server-set values, the
 * notifications and the pages. The manifests are built from declarations,
 * so any change in how they are assembled must leave this file unchanged.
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

use OCA\Dossiq\Portal\PortalContributionProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The manifest of every audience, exactly.
 *
 * @uses \OCA\Dossiq\Portal\PortalPages
 * @uses \OCA\Dossiq\Portal\DeclaredRows
 * @uses \OCA\Dossiq\Portal\CitizenManifest
 * @uses \OCA\Dossiq\Portal\PortalConversation
 * @uses \OCA\Dossiq\Portal\CitizenCaseCollection
 * @uses \OCA\Dossiq\Portal\CollectionPages
 * @uses \OCA\Dossiq\Portal\InspectorPortalContribution
 * @uses \OCA\Dossiq\Portal\OverviewWords
 * @uses \OCA\Dossiq\Portal\PortalStarts
 * @uses \OCA\Dossiq\Portal\PortalThemes
 * @uses \OCA\Dossiq\Portal\ResidentDocumentsPage
 * @uses \OCA\Dossiq\Portal\ResidentPortal
 * @uses \OCA\Dossiq\Portal\SharedCaseCollection
 * @uses \OCA\Dossiq\Portal\SupplierPortalContribution
 * @uses \OCA\Dossiq\Portal\PageStartAction
 */
#[CoversClass(\OCA\Dossiq\Portal\PortalContributionProvider::class)]
class PortalContributionManifestGoldenTest extends TestCase {
	private const GOLDEN = __DIR__ . '/../golden/portal-contribution-manifests.json';

	private const NO_AUDIENCE = '(no audience)';

	/**
	 * The manifests by audience, as the provider builds them.
	 *
	 * @return array<string, mixed>
	 */
	private function manifests(): array {
		$provider = new PortalContributionProvider();
		$manifests = [];
		foreach (array_merge($provider->getAudiences(), ['employee']) as $audience) {
			$manifests[$audience] = $provider->getContribution(['audience' => $audience]);
		}

		// No audience at all: pinned under a named key, a JSON file holds no empty key.
		$manifests[self::NO_AUDIENCE] = $provider->getContribution(['audience' => '']);

		return $manifests;
	}//end manifests()

	/**
	 * Every audience gets exactly the manifest it got before, keys in order.
	 *
	 * @return void
	 */
	public function testEveryAudienceGetsTheSameManifest(): void {
		$golden = json_decode((string)file_get_contents(self::GOLDEN), true);

		$this->assertSame(expected: $golden, actual: json_decode((string)json_encode($this->manifests()), true));
		$this->assertSame(
			expected: (string)file_get_contents(self::GOLDEN),
			actual: json_encode($this->manifests(), (JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) . "\n"
		);
	}//end testEveryAudienceGetsTheSameManifest()
}//end class
