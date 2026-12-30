<?php

/**
 * dossiq names no procurement platform or signing provider and opens no raw HTTP client for them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Source scans over lib/: transport to tender platforms, publication platforms,
 * e-invoicing networks and signing providers flows through OpenConnector sources,
 * so no host of theirs is hard-coded and the contract and publication code
 * opens no curl or Guzzle client of its own.
 */
class NoDirectProcurementTransportTest extends TestCase {

	/**
	 * Hosts per spec, taken from each "Reviewer scans for forbidden HTTP" scenario.
	 *
	 * @var array<string, list<string>>
	 */
	private const FORBIDDEN_HOSTS = [
		'dossiq-procurement-tender-management'      => ['tenderned.nl', 'mercell.com', 'negometrix.com'],
		'dossiq-procurement-system-integration'     => ['tenderned.nl', 'mercell.com', 'negometrix.com', 'peppol.eu', 'ghx.com'],
		'dossiq-procurement-contract-lifecycle'     => ['docusign.net', 'validsign.eu'],
		'dossiq-procurement-publication-platform'   => ['ted.europa.eu', 'simap.europa.eu', 'tenderned.nl'],
	];

	/**
	 * The raw clients the scenarios forbid.
	 *
	 * @var list<string>
	 */
	private const FORBIDDEN_CLIENTS = ['curl_init', 'GuzzleHttp\\Client'];

	/**
	 * Every PHP and JSON file under a directory of lib/, path to source.
	 *
	 * @param string $dir The directory below lib/, '' for all of it.
	 *
	 * @return array<string, string>
	 */
	private static function sources(string $dir): array {
		$root    = dirname(__DIR__, 3) . '/lib/' . $dir;
		$sources = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
			if ($file->isFile() === true && in_array($file->getExtension(), ['php', 'json'], true) === true) {
				$sources[$file->getPathname()] = (string)file_get_contents($file->getPathname());
			}
		}

		return $sources;
	}//end sources()

	/**
	 * Files of the given sources that mention any of the tokens, case-insensitively.
	 *
	 * @param array<string, string> $sources Path to source.
	 * @param list<string>          $tokens  The strings to look for.
	 *
	 * @return list<string>
	 */
	private static function mentioning(array $sources, array $tokens): array {
		$found = [];
		foreach ($sources as $path => $source) {
			foreach ($tokens as $token) {
				if (stripos($source, $token) !== false) {
					$found[] = $path . ' names ' . $token;
				}
			}
		}

		return $found;
	}//end mentioning()

	/**
	 * No file under lib/ hard-codes a host of a platform or provider a spec reserves for OpenConnector.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-tender-management/spec.md#scenario-reviewer-scans-for-forbidden-http
	 * @spec openspec/specs/dossiq-procurement-system-integration/spec.md#scenario-reviewer-scans-for-forbidden-http
	 * @spec openspec/specs/dossiq-procurement-contract-lifecycle/spec.md#scenario-reviewer-scans-for-forbidden-http
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#scenario-reviewer-scans-for-forbidden-http
	 */
	public function testNoForbiddenPlatformHostIsHardCoded(): void {
		$sources = self::sources(dir: '');
		$this->assertGreaterThan(expected: 500, actual: count($sources), message: 'lib/ was read');

		foreach (self::FORBIDDEN_HOSTS as $spec => $hosts) {
			$this->assertSame(expected: [], actual: self::mentioning(sources: $sources, tokens: $hosts), message: $spec);
		}
	}//end testNoForbiddenPlatformHostIsHardCoded()

	/**
	 * The contract and publication code opens no curl or Guzzle client of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-contract-lifecycle/spec.md#scenario-reviewer-scans-for-forbidden-http
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md#scenario-reviewer-scans-for-forbidden-http
	 */
	public function testContractAndPublicationCodeOpenNoRawClient(): void {
		$sources = self::sources(dir: 'Service/Contract') + self::sources(dir: 'Service/Publication');
		$this->assertGreaterThan(expected: 10, actual: count($sources), message: 'the contract and publication code was read');

		$this->assertSame(expected: [], actual: self::mentioning(sources: $sources, tokens: self::FORBIDDEN_CLIENTS));
	}//end testContractAndPublicationCodeOpenNoRawClient()

	/**
	 * The scan sees a violation: a planted source with a forbidden host and client is reported.
	 *
	 * @return void
	 */
	public function testTheScanReportsAForbiddenHostAndClient(): void {
		$planted = ['x.php' => '$c = curl_init("https://api.TenderNed.nl/x");'];

		$this->assertCount(expectedCount: 1, haystack: self::mentioning(sources: $planted, tokens: self::FORBIDDEN_CLIENTS));
		$hosts = self::FORBIDDEN_HOSTS['dossiq-procurement-tender-management'];
		$this->assertCount(expectedCount: 1, haystack: self::mentioning(sources: $planted, tokens: $hosts));
	}//end testTheScanReportsAForbiddenHostAndClient()
}//end class
