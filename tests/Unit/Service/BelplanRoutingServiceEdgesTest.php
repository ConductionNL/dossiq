<?php

/**
 * BelplanRoutingService edge-case unit tests
 *
 * The unconfigured and failing lookups (no object service, no register or
 * schema, a search that throws), the blank and inactive belplan paths, the
 * vaardigheid resolution fallbacks and the zero wait of an empty overflow.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-kcc-werkplek-zaaksysteem-bridge/tasks.md#T06
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\BelplanRoutingService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Edge cases of BelplanRoutingService.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\BelplanRoutingService::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\CastArray::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class BelplanRoutingServiceEdgesTest extends TestCase {

	/**
	 * The settings mock.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settingsService;

	/**
	 * The logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The service under test.
	 *
	 * @var BelplanRoutingService
	 */
	private BelplanRoutingService $service;

	/**
	 * Set up fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settingsService = $this->createMock(originalClassName: SettingsService::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->settingsService->method('getKccConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'belplan_overflow_threshold_wachtrij_lengte' => '5',
				default => '0',
			}
		);

		$this->service = new BelplanRoutingService(
			settingsService: $this->settingsService,
			logger: $this->logger,
		);
	}//end setUp()

	/**
	 * Configure register and schemas; any key in $blank answers ''.
	 *
	 * @param array<int, string> $blank The config keys that are unset.
	 *
	 * @return void
	 */
	private function configure(array $blank = []): void {
		$this->settingsService->method('getConfigValue')->willReturnCallback(
			static function (string $key) use ($blank): string {
				if (in_array($key, $blank, true) === true) {
					return '';
				}

				return match ($key) {
					'register' => 'reg',
					'belplan_schema' => 'belplan-schema',
					'specialist_beschikbaarheid_schema' => 'specialist-schema',
					default => '',
				};
			}
		);
	}//end configure()

	/**
	 * An object service answering fixtures per schema, recording each schema searched.
	 *
	 * @param array<int, array<string, mixed>> $belplannen   The belplan records.
	 * @param array<int, array<string, mixed>> $specialisten The specialist records.
	 *
	 * @return object The fake service.
	 */
	private function objectService(array $belplannen, array $specialisten = []): object {
		$service = new class {

			/**
			 * Records per schema.
			 *
			 * @var array<string, array<int, array<string, mixed>>>
			 */
			public array $data = [];

			/**
			 * The schemas searched, in order.
			 *
			 * @var array<int, string>
			 */
			public array $searched = [];

			/**
			 * The read scope of the last search, per schema.
			 *
			 * @var array<string, array<string, bool>>
			 */
			public array $scopes = [];

			/**
			 * Mimic ObjectService::searchObjectsBySlug().
			 *
			 * @param string               $register The register slug.
			 * @param string               $schema   The schema slug.
			 * @param array<string, mixed> $filters  The filters.
			 *
			 * @return array<int, array<string, mixed>> The records.
			 */
			public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->searched[] = $schema;
				$this->scopes[$schema] = ['_rbac' => $_rbac, '_multitenancy' => $_multitenancy];
				return ($this->data[$schema] ?? []);
			}
		};
		$service->data = ['belplan-schema' => $belplannen, 'specialist-schema' => $specialisten];
		$this->settingsService->method('getObjectService')->willReturn($service);

		return $service;
	}//end objectService()

	/**
	 * An object service whose search throws.
	 *
	 * @return void
	 */
	private function failingObjectService(): void {
		$this->settingsService->method('getObjectService')->willReturn(
			new class {

				/**
				 * Always fail.
				 *
				 * @param string               $register The register slug.
				 * @param string               $schema   The schema slug.
				 * @param array<string, mixed> $filters  The filters.
				 *
				 * @return array<int, array<string, mixed>> Never.
				 */
				public function searchObjectsBySlug(string $register, string $schema, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array {
					throw new RuntimeException('register offline');
				}
			}
		);
	}//end failingObjectService()

	/**
	 * A blank number answers null without reading the settings.
	 *
	 * @return void
	 */
	public function testBlankNumberAnswersNullWithoutLookup(): void {
		$this->settingsService->expects($this->never())->method('getObjectService');

		$this->assertNull($this->service->getActiveBelplan(phoneNumber: "  \t "));
	}//end testBlankNumberAnswersNullWithoutLookup()

	/**
	 * An inactive belplan is skipped even when its trigger number matches.
	 *
	 * @return void
	 */
	public function testInactiveBelplanIsSkipped(): void {
		$this->configure();
		$this->objectService(
			belplannen: [
				['name' => 'Oud', 'isActive' => false, 'triggerNumber' => ['14000']],
				['name' => 'Nieuw', 'isActive' => true, 'triggerNumber' => [14000]],
			]
		);

		$this->assertSame('Nieuw', $this->service->getActiveBelplan(phoneNumber: ' 14000 ')['name']);
	}//end testInactiveBelplanIsSkipped()

	/**
	 * Routing reads belplannen past the caller's RBAC (an agent holds no read
	 * grant on them), within the organisation.
	 *
	 * @return void
	 */
	public function testBelplannenAreReadPastTheCallersReadRules(): void {
		$this->configure();
		$objects = $this->objectService(belplannen: [['name' => 'Hoofdnummer', 'triggerNumber' => ['14000']]]);

		$this->assertSame('Hoofdnummer', $this->service->getActiveBelplan(phoneNumber: '14000')['name']);
		$this->assertSame(['_rbac' => false, '_multitenancy' => true], $objects->scopes['belplan-schema']);
	}//end testBelplannenAreReadPastTheCallersReadRules()

	/**
	 * Only an inactive match answers null.
	 *
	 * @return void
	 */
	public function testOnlyInactiveMatchAnswersNull(): void {
		$this->configure();
		$this->objectService(belplannen: [['name' => 'Oud', 'isActive' => false, 'triggerNumber' => ['14000']]]);

		$this->assertNull($this->service->getActiveBelplan(phoneNumber: '14000'));
	}//end testOnlyInactiveMatchAnswersNull()

	/**
	 * Without an object service, no belplan and no specialists are found.
	 *
	 * @return void
	 */
	public function testNoObjectServiceFindsNothing(): void {
		$this->settingsService->method('getObjectService')->willReturn(null);
		$this->settingsService->expects($this->never())->method('getConfigValue');

		$this->assertNull($this->service->getActiveBelplan(phoneNumber: '14000'));
		$this->assertSame([], $this->service->getSpecialistBeschikbaarheid(vaardigheid: 'x'));
	}//end testNoObjectServiceFindsNothing()

	/**
	 * Without a register, neither lookup searches.
	 *
	 * @return void
	 */
	public function testMissingRegisterSearchesNothing(): void {
		$this->configure(blank: ['register']);
		$service = $this->objectService(belplannen: [['triggerNumber' => ['14000']]], specialisten: [['status' => 'beschikbaar']]);

		$this->assertNull($this->service->getActiveBelplan(phoneNumber: '14000'));
		$this->assertSame([], $this->service->getSpecialistBeschikbaarheid());
		$this->assertSame([], $service->searched);
	}//end testMissingRegisterSearchesNothing()

	/**
	 * Without the belplan schema, no belplan is searched; without the
	 * specialist schema, no specialists are.
	 *
	 * @return void
	 */
	public function testMissingSchemasSearchNothing(): void {
		$this->configure(blank: ['belplan_schema', 'specialist_beschikbaarheid_schema']);
		$service = $this->objectService(belplannen: [['triggerNumber' => ['14000']]], specialisten: [['status' => 'beschikbaar']]);

		$this->assertNull($this->service->getActiveBelplan(phoneNumber: '14000'));
		$this->assertSame([], $this->service->getSpecialistBeschikbaarheid());
		$this->assertSame([], $service->searched);
	}//end testMissingSchemasSearchNothing()

	/**
	 * A failing belplan search is logged as an error and finds nothing.
	 *
	 * @return void
	 */
	public function testFailingBelplanSearchIsLogged(): void {
		$this->configure();
		$this->failingObjectService();
		$this->logger->expects($this->once())
			->method('error')
			->with('Dossiq: failed to load belplannen: register offline', ['app' => AppIdentity::APP_ID]);

		$this->assertNull($this->service->getActiveBelplan(phoneNumber: '14000'));
	}//end testFailingBelplanSearchIsLogged()

	/**
	 * A failing specialist search is logged as an error and finds nothing.
	 *
	 * @return void
	 */
	public function testFailingSpecialistSearchIsLogged(): void {
		$this->configure();
		$this->failingObjectService();
		$this->logger->expects($this->once())
			->method('error')
			->with('Dossiq: failed to fetch specialist beschikbaarheid: register offline', ['app' => AppIdentity::APP_ID]);

		$this->assertSame([], $this->service->getSpecialistBeschikbaarheid(vaardigheid: 'x'));
	}//end testFailingSpecialistSearchIsLogged()

	/**
	 * A selection that is itself a vaardigheid value routes to it, lowercased,
	 * past routing steps of another type.
	 *
	 * @return void
	 */
	public function testSelectionThatIsAVaardigheidRoutesToIt(): void {
		$this->configure();
		$this->objectService(
			belplannen: [
				[
					'triggerNumber' => ['14000'],
					'routingSteps' => [
						['type' => 'wachtrij_overflow'],
						['type' => 'vaardigheid_match', 'zaaktype_to_vaardigheid' => ['bezwaar' => 'Juridisch']],
					],
				],
			],
			specialisten: [
				['employeeId' => 'jur-1', 'status' => 'beschikbaar', 'expertises' => ['juridisch'], 'currentQueueLength' => 2, 'averageHandlingDuration' => 60],
				['employeeId' => 'jur-2', 'status' => 'beschikbaar', 'expertises' => ['Juridisch'], 'currentQueueLength' => 0],
			]
		);

		$route = $this->service->routeCall(phoneNumber: '14000', menuSelection: ' JURIDISCH ');

		$this->assertSame(
			[
				'destinationSpecialistId' => 'jur-1',
				'vaardigheid' => 'juridisch',
				'escalatieFlag' => false,
				'estimatedWaitTime' => 120,
				'fallbackRol' => null,
			],
			$route
		);
	}//end testSelectionThatIsAVaardigheidRoutesToIt()

	/**
	 * An unmapped selection falls back to itself, and with no specialists at
	 * all the overflow estimates a zero wait to the default generalist.
	 *
	 * @return void
	 */
	public function testUnmappedSelectionWithNoSpecialistsOverflowsWithZeroWait(): void {
		$this->configure();
		$this->objectService(
			belplannen: [
				[
					'triggerNumber' => ['14000'],
					'routingSteps' => [['type' => 'vaardigheid_match', 'zaaktype_to_vaardigheid' => ['bezwaar' => 'juridisch']]],
				],
			]
		);

		$this->assertSame(
			[
				'destinationSpecialistId' => null,
				'vaardigheid' => 'parkeren',
				'escalatieFlag' => true,
				'estimatedWaitTime' => 0,
				'fallbackRol' => 'generalist',
			],
			$this->service->routeCall(phoneNumber: '14000', menuSelection: 'Parkeren')
		);
	}//end testUnmappedSelectionWithNoSpecialistsOverflowsWithZeroWait()
}//end class
