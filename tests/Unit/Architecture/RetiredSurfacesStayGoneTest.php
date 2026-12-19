<?php

/**
 * Surfaces that moved to another app, or were retired, stay gone.
 *
 * Each test sweeps the shipped tree for one retired surface and goes red
 * naming the file that brings it back. Every sweep also checks that it
 * scanned something, so an empty tree never passes as a clean one.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @coversNothing Structural assertions over source files, not behaviour.
 */
class RetiredSurfacesStayGoneTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__.'/../../..';

	/**
	 * Every file under a directory with one of the extensions, as path => source.
	 *
	 * @param string             $directory  The directory, relative to the root.
	 * @param array<int, string> $extensions The extensions.
	 *
	 * @return array<string, string> Relative path => source.
	 */
	private function sources(string $directory, array $extensions): array {
		$files = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT.'/'.$directory));
		foreach ($iterator as $file) {
			if ($file->isFile() === false || in_array($file->getExtension(), $extensions, true) === false) {
				continue;
			}

			$files[$directory.substr($file->getPathname(), strlen(self::ROOT.'/'.$directory))] = (string) file_get_contents($file->getPathname());
		}

		self::assertGreaterThan(100, count($files), 'The sweep found almost nothing under '.$directory.'.');
		return $files;
	}//end sources()

	/**
	 * The files whose source matches a pattern.
	 *
	 * @param array<string, string> $sources Path => source.
	 * @param string                $pattern The pattern.
	 *
	 * @return array<int, string> The matching paths.
	 */
	private static function matching(array $sources, string $pattern): array {
		return array_keys(array_filter($sources, static fn (string $source): bool => preg_match($pattern, $source) === 1));
	}//end matching()

	/**
	 * The route table.
	 *
	 * @return string The source of appinfo/routes.php.
	 */
	private function routes(): string {
		return (string) file_get_contents(self::ROOT.'/appinfo/routes.php');
	}//end routes()

	/**
	 * No parallel bezwaar or beroep workflow engine lives in lib/.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
	 */
	public function testNoParallelObjectionWorkflowEngine(): void {
		self::assertSame([], self::matching($this->sources('lib', ['php']), '/\b(class|interface|trait)\s+(BezwaarService|BezwaarWorkflow|BezwaarTermijnService|BeroepService)\b/'));
	}//end testNoParallelObjectionWorkflowEngine()

	/**
	 * The in-app appointment backend is gone, and with it the local scheduling path.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-appointment-via-calendar-leaf/spec.md
	 */
	public function testTheLocalAppointmentBackendIsGone(): void {
		self::assertFileDoesNotExist(self::ROOT.'/lib/Service/AppointmentBackend/LocalBackend.php');
		self::assertSame([], self::matching($this->sources('lib', ['php']), '/new\s+LocalBackend\b|LocalBackend::class/'));
	}//end testTheLocalAppointmentBackendIsGone()

	/**
	 * dossiq does not poll decidiq for a contract decision itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	public function testNoLocalPollOfTheDecisionApp(): void {
		self::assertSame([], self::matching($this->sources('lib', ['php']), '/\b(consumeOutcome|getDecisionOutcome|getLeaf)\b|OCA\\\\OpenRegister\\\\Service\\\\IntegrationService\b/'));
	}//end testNoLocalPollOfTheDecisionApp()

	/**
	 * leaflet.markercluster is not used and not a direct dependency.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-build-hygiene/spec.md
	 */
	public function testMarkerClusterHasNoConsumerAndIsNoDirectDependency(): void {
		self::assertSame([], self::matching($this->sources('src', ['js', 'ts', 'vue']), '/leaflet\.markercluster|MarkerCluster|markerClusterGroup/'));
		self::assertStringNotContainsString('leaflet.markercluster', (string) file_get_contents(self::ROOT.'/package.json'));
	}//end testMarkerClusterHasNoConsumerAndIsNoDirectDependency()

	/**
	 * No dossiq route takes a DSO STAM intake payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dso-omgevingsloket-client/spec.md
	 */
	public function testNoRouteTakesAStamPayload(): void {
		self::assertSame(0, preg_match('/dsoIntake#|\/dso\/intake/i', $this->routes()));
	}//end testNoRouteTakesAStamPayload()

	/**
	 * The StUF case, person and inbound URLs are not dossiq's; the admin routes remain.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/stuf-integration/spec.md
	 * @spec openspec/specs/stuf-zkn-outbound/spec.md
	 */
	public function testTheRetiredStufUrlsAreNotRoutedAndTheAdminRoutesRemain(): void {
		$routes = $this->routes();
		foreach (['cases', 'persons', 'zaken', 'personen', 'inbound', 'inkomend'] as $path) {
			self::assertSame(0, preg_match("#'/api/stuf/".$path."(/|')#", $routes), '/api/stuf/'.$path.' is routed');
		}

		foreach (['endpoints', 'messages', 'outbound'] as $path) {
			self::assertStringContainsString("'/api/stuf/".$path, $routes, '/api/stuf/'.$path.' is no longer routed');
		}
	}//end testTheRetiredStufUrlsAreNotRoutedAndTheAdminRoutesRemain()

	/**
	 * The frontend does not call PDOK directly.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdok-consumer/spec.md
	 */
	public function testNoDirectPdokCallInTheFrontend(): void {
		self::assertFileDoesNotExist(self::ROOT.'/src/services/pdokService.js');
		self::assertSame([], self::matching($this->sources('src', ['js', 'ts', 'vue']), '/api\.pdok\.nl/'));
	}//end testNoDirectPdokCallInTheFrontend()

	/**
	 * The opencatalogi client reaches OpenRegister through its services, not its objects API URL.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-publication-via-opencatalogi/spec.md
	 */
	public function testTheOpenCatalogiClientCarriesNoObjectsApiUrl(): void {
		$source = (string) file_get_contents(self::ROOT.'/lib/Service/Publication/OpenCatalogiApiClient.php');
		$code = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $source);

		self::assertNotSame('', $code);
		self::assertStringNotContainsString('/apps/openregister/api/objects/', $code);
	}//end testTheOpenCatalogiClientCarriesNoObjectsApiUrl()
}//end class
