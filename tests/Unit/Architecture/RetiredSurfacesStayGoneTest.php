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

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Structural assertions over source files, not behaviour.
 */
#[CoversNothing]
class RetiredSurfacesStayGoneTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * Every file under a directory with one of the extensions, as path => source.
	 *
	 * @param string $directory The directory, relative to the root.
	 * @param array<int, string> $extensions The extensions.
	 *
	 * @return array<string, string> Relative path => source.
	 */
	private function sources(string $directory, array $extensions): array {
		$files = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/' . $directory));
		foreach ($iterator as $file) {
			if ($file->isFile() === false || in_array($file->getExtension(), $extensions, true) === false) {
				continue;
			}

			$files[$directory . substr($file->getPathname(), strlen(self::ROOT . '/' . $directory))] = (string)file_get_contents($file->getPathname());
		}

		self::assertGreaterThan(100, count($files), 'The sweep found almost nothing under ' . $directory . '.');
		return $files;
	}//end sources()

	/**
	 * The files whose source matches a pattern.
	 *
	 * @param array<string, string> $sources Path => source.
	 * @param string $pattern The pattern.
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
		return (string)file_get_contents(self::ROOT . '/appinfo/routes.php');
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
		self::assertFileDoesNotExist(self::ROOT . '/lib/Service/AppointmentBackend/LocalBackend.php');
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
		self::assertStringNotContainsString('leaflet.markercluster', (string)file_get_contents(self::ROOT . '/package.json'));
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
			self::assertSame(0, preg_match("#'/api/stuf/" . $path . "(/|')#", $routes), '/api/stuf/' . $path . ' is routed');
		}

		foreach (['endpoints', 'messages', 'outbound'] as $path) {
			self::assertStringContainsString("'/api/stuf/" . $path, $routes, '/api/stuf/' . $path . ' is no longer routed');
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
		self::assertFileDoesNotExist(self::ROOT . '/src/services/pdokService.js');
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
		$source = (string)file_get_contents(self::ROOT . '/lib/Service/Publication/OpenCatalogiApiClient.php');
		$code = (string)preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $source);

		self::assertNotSame('', $code);
		self::assertStringNotContainsString('/apps/openregister/api/objects/', $code);
	}//end testTheOpenCatalogiClientCarriesNoObjectsApiUrl()

	/**
	 * Every schema the shipped register files declare, by name.
	 *
	 * @return array<int, string> The schema names.
	 */
	private function declaredSchemas(): array {
		$names = [];
		foreach ($this->sources('lib/Settings', ['json']) as $source) {
			$decoded = json_decode($source, true);
			if (is_array($decoded) === true && is_array($decoded['components']['schemas'] ?? null) === true) {
				$names = array_merge($names, array_map('strval', array_keys($decoded['components']['schemas'])));
			}
		}

		self::assertNotSame([], $names, 'No register file declared a schema: the sweep is reading the wrong tree.');
		return array_values(array_unique($names));
	}//end declaredSchemas()

	/**
	 * The procurement records keep no table of their own: no mapper class stores them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-tender-management/spec.md
	 * @spec openspec/specs/dossiq-procurement-contract-lifecycle/spec.md
	 * @spec openspec/specs/dossiq-procurement-publication-platform/spec.md
	 * @spec openspec/specs/dossiq-procurement-supplier-management/spec.md
	 */
	public function testNoMapperStoresProcurementRecords(): void {
		$lib = $this->sources('lib', ['php']);
		$mappers = self::matching($lib, '/\bextends\s+(QBMapper|Mapper)\b/');
		$procurement = self::matching(
			array_intersect_key($lib, array_flip($mappers)),
			"/'(?:oc_)?(tender_|aanbesteding_|aankondiging_|contract_|overeenkomst_|mantel_|publication_|notice_|bekendmaking_|supplier_|vendor_|crediteur_)/i"
		);

		self::assertSame([], $procurement);
		self::assertSame([], array_values(array_filter(array_keys($lib), static fn (string $path): bool => str_starts_with($path, 'lib/Db/'))));
	}//end testNoMapperStoresProcurementRecords()

	/**
	 * dossiq renders no PDF itself: no PDF engine is used in lib/.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-evaluation-award/spec.md
	 */
	public function testNoPdfEngineInLib(): void {
		self::assertSame([], self::matching($this->sources('lib', ['php']), '/\b(TCPDF|Mpdf|Dompdf|wkhtmltopdf)\b/'));
	}//end testNoPdfEngineInLib()

	/**
	 * Awards are decisions: no Award register is declared.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossiq-procurement-evaluation-award/spec.md
	 */
	public function testNoAwardSchemaIsDeclared(): void {
		self::assertSame([], preg_grep('/^(award|gunning|gunningsbesluit)$/i', $this->declaredSchemas()));
	}//end testNoAwardSchemaIsDeclared()

	/**
	 * Mail is the email leaf's and Nextcloud Mail's: no email schema, table or bespoke UI.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-email-integration/spec.md
	 */
	public function testNoParallelEmailStorageOrUi(): void {
		self::assertSame([], array_values(array_intersect(['emailMessage', 'emailThread'], $this->declaredSchemas())));

		$paths = array_merge(array_keys($this->sources('lib', ['php'])), array_keys($this->sources('src', ['js', 'ts', 'vue'])));
		self::assertSame([], array_values(preg_grep('#^lib/Db/.*email|^lib/Mapper/.*Email|/(EmailComposer|EmailThread|EmailTab|UnlinkedQueue)\.vue$#i', $paths)));
	}//end testNoParallelEmailStorageOrUi()

	/**
	 * Step routing rides OpenRegister's RBAC: no permission store of dossiq's own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/role-routing-via-or-rbac/spec.md
	 */
	public function testNoPermissionStoreOfItsOwn(): void {
		self::assertSame([], array_values(preg_grep('/Permission|AccessRule/i', $this->declaredSchemas())));

		$migrations = array_filter(
			$this->sources('lib', ['php']),
			static fn (string $path): bool => str_starts_with($path, 'lib/Migration/'),
			ARRAY_FILTER_USE_KEY
		);
		self::assertSame([], self::matching($migrations, "/createTable\\(\\s*'[^']*_perm/"));
	}//end testNoPermissionStoreOfItsOwn()

	/**
	 * The manifest and its fragments, as path => source.
	 *
	 * @return array<string, string> Path => source.
	 */
	private function manifests(): array {
		$files = ['src/manifest.json' => (string)file_get_contents(self::ROOT . '/src/manifest.json')];
		foreach ((glob(self::ROOT . '/src/manifest.d/*.json') ?: []) as $path) {
			$files['src/manifest.d/' . basename($path)] = (string)file_get_contents($path);
		}

		return $files;
	}//end manifests()

	/**
	 * No manifest asks the humaniq register directly: hours come through the leaf.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-hours-via-humaniq-leaf/spec.md
	 */
	public function testNoManifestQueriesTheHumaniqRegister(): void {
		self::assertSame([], self::matching($this->manifests(), '/"register"\\s*:\\s*"humaniq"/'));
	}//end testNoManifestQueriesTheHumaniqRegister()

	/**
	 * No integration widget declares requiredApp: the registry decides availability.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-hours-via-humaniq-leaf/spec.md
	 */
	public function testNoIntegrationWidgetDeclaresRequiredApp(): void {
		$widgets = [];
		$walk = static function (mixed $node) use (&$walk, &$widgets): void {
			if (is_array($node) === false) {
				return;
			}

			if (($node['type'] ?? null) === 'integration') {
				$widgets[] = $node;
			}

			foreach ($node as $child) {
				$walk($child);
			}
		};
		foreach ($this->manifests() as $source) {
			$walk(json_decode($source, true));
		}

		self::assertNotSame([], $widgets, 'No integration widget found: the sweep is reading the wrong manifest.');
		self::assertSame([], array_values(array_filter($widgets, static fn (array $widget): bool => array_key_exists('requiredApp', $widget))));
	}//end testNoIntegrationWidgetDeclaresRequiredApp()
}//end class
