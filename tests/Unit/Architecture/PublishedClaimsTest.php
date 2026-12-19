<?php

/**
 * Structural guard: what the repository publishes about itself is true.
 *
 * Four claims are checked against the files that make them: the architecture
 * reference lives under docs/Technical, the installation guide covers the
 * sections a reader needs, nothing in the prose or the README badge claims a
 * licence the app does not have, and a feature that runs on a mock adapter is
 * not advertised as stable.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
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
 * @spec openspec/specs/app-metadata-claims/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads the published files and checks the claims they make.
 *
 * @spec openspec/specs/app-metadata-claims/spec.md
 */
class PublishedClaimsTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string The absolute path of the repository root.
	 */
	private function root(): string {
		return dirname(path: __DIR__, levels: 3);
	}//end root()

	/**
	 * Read a file of the repository.
	 *
	 * @param string $relative The path under the repository root.
	 *
	 * @return string The file content.
	 */
	private function read(string $relative): string {
		$content = file_get_contents(filename: $this->root() . '/' . $relative);
		self::assertIsString(actual: $content, message: $relative . ' must be readable');

		return $content;
	}//end read()

	/**
	 * The architecture reference is under docs/Technical and not at the docs root.
	 *
	 * @spec openspec/specs/docs-product-pages/spec.md
	 *
	 * @return void
	 */
	public function testTheArchitectureReferenceLivesUnderTechnicalOnly(): void {
		self::assertFileExists(filename: $this->root() . '/docs/Technical/architecture.md');
		self::assertFileDoesNotExist(filename: $this->root() . '/docs/ARCHITECTURE.md');
		self::assertFileDoesNotExist(filename: $this->root() . '/docs/architecture.md');
	}//end testTheArchitectureReferenceLivesUnderTechnicalOnly()

	/**
	 * The installation guide has prerequisites, an App Store install, post-install steps and troubleshooting.
	 *
	 * @spec openspec/specs/docs-product-pages/spec.md
	 *
	 * @return void
	 */
	public function testTheInstallationGuideCoversTheRequiredSections(): void {
		$headings = [];
		preg_match_all(pattern: '/^#{2,3}\s+(.+)$/m', subject: $this->read(relative: 'docs/installation.md'), matches: $found);
		foreach ($found[1] as $heading) {
			$headings[] = strtolower(string: $heading);
		}

		$joined = implode(separator: "\n", array: $headings);
		self::assertStringContainsString(needle: 'prerequisites', haystack: $joined);
		self::assertStringContainsString(needle: 'app store', haystack: $joined);
		self::assertStringContainsString(needle: 'post-install', haystack: $joined);
		self::assertStringContainsString(needle: 'troubleshooting', haystack: $joined);
	}//end testTheInstallationGuideCoversTheRequiredSections()

	/**
	 * No free text says the app is AGPL, and the README badge reads EUPL-1.2.
	 *
	 * @spec openspec/specs/app-metadata-claims/spec.md
	 *
	 * @return void
	 */
	public function testNoProseClaimsTheAppIsAgplAndTheBadgeReadsEupl(): void {
		$info = $this->read(relative: 'appinfo/info.xml');
		$readme = $this->read(relative: 'README.md');

		self::assertDoesNotMatchRegularExpression(pattern: '/agpl/i', string: $info);
		self::assertMatchesRegularExpression(pattern: '#img\.shields\.io/badge/license-EUPL--1\.2#', string: $readme);

		// A README line may name AGPL as a dependency licence category; it
		// must not say the app itself carries it.
		foreach (explode(separator: "\n", string: $readme) as $line) {
			self::assertDoesNotMatchRegularExpression(
				pattern: '/(licensed|released|published)\s+under[^.\n]*agpl|agpl[- ]licensed|is\s+agpl/i',
				string: $line,
				message: 'README must not claim the app is AGPL: ' . $line
			);
		}
	}//end testNoProseClaimsTheAppIsAgplAndTheBadgeReadsEupl()

	/**
	 * The e-Depot handover and multi-tenancy are beta, each with the reason it is not stable.
	 *
	 * @spec openspec/specs/app-metadata-claims/spec.md
	 *
	 * @return void
	 */
	public function testAMockedPipelineIsNotAdvertisedStable(): void {
		$features = json_decode(json: $this->read(relative: 'openspec/features.overlay.json'), associative: true, flags: JSON_THROW_ON_ERROR);
		$bySlug = [];
		foreach ($features as $feature) {
			$bySlug[$feature['slug']] = $feature;
		}

		self::assertSame(expected: 'beta', actual: $bySlug['archief-edepot-handover']['status']);
		self::assertSame(expected: 'Archivering naar e-Depot', actual: $bySlug['archief-edepot-handover']['title_nl']);
		self::assertStringContainsStringIgnoringCase(needle: 'mock', haystack: $bySlug['archief-edepot-handover']['reason']);

		self::assertSame(expected: 'beta', actual: $bySlug['multi-tenancy']['status']);
		self::assertSame(expected: 'Multi-tenant SaaS', actual: $bySlug['multi-tenancy']['title_nl']);
		self::assertStringContainsStringIgnoringCase(needle: 'boundary', haystack: $bySlug['multi-tenancy']['reason']);
	}//end testAMockedPipelineIsNotAdvertisedStable()
}//end class
