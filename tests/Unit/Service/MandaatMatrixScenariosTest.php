<?php

/**
 * Scenario-level tests for the mandaat-matrix spec, against the real services over one store.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Dossiq\Service\ConflictOfInterestService;
use OCA\Dossiq\Service\Mandaat\MandaatCsvParser;
use OCA\Dossiq\Service\Mandaat\MandaatRepository;
use OCA\Dossiq\Service\MandaatCheckService;
use OCA\Dossiq\Service\MandaatEscalatieService;
use OCA\Dossiq\Service\MandaatGebruikService;
use OCA\Dossiq\Service\MandaatImportService;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The mandaat-matrix scenarios the services answer on their own.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */
class MandaatMatrixScenariosTest extends TestCase {

	/**
	 * The shared object store.
	 *
	 * @var FakeTermijnStore
	 */
	private FakeTermijnStore $objects;

	/**
	 * The settings, resolving every mandaat-matrix schema to a store slug.
	 *
	 * @var SettingsService
	 */
	private SettingsService $settings;

	/**
	 * Build the store and the settings.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = new FakeTermijnStore();
		$this->settings = $this->createMock(SettingsService::class);
		$this->settings->method('getObjectService')->willReturn($this->objects);
		$this->settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'mandaat_schema' => 'mandate',
				'medewerker_rol_toewijzing_schema' => 'medewerkerRolToewijzing',
				'mandaat_escalatie_schema' => 'mandaatEscalatie',
				'mandaterings_besluit_schema' => 'mandateDecision',
				'organisatie_rol_schema' => 'organisatieRol',
				default => '',
			},
		);
	}//end setUp()

	/**
	 * A waarnemer holds the covered role's authority inside the coverage period only, flagged as waarnemer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-waarnemer-role-resolution
	 */
	public function testAWaarnemerIsAuthorizedOnlyInsideTheCoveragePeriod(): void {
		$this->objects->seed('mandate', [
			'id' => 'm-hoofd-vth',
			'mandaatNummer' => 'VTH-1',
			'mandateeRole' => 'rol-hoofd-vth',
			'terms' => ['plafondCents' => 10000000, 'decisionTypes' => ['vergunning_verlenen']],
			'validFrom' => '2026-01-01',
			'status' => 'active',
		]);
		$this->objects->seed('medewerkerRolToewijzing', [
			'userId' => 'hoofd.stadsbeheer',
			'roleId' => 'rol-hoofd-vth',
			'allocationType' => 'observer',
			'observerFor' => 'hoofd.vth',
			'validFrom' => '2026-06-15',
			'validUntil' => '2026-06-30',
		]);
		$service = new MandaatCheckService(
			$this->settings,
			$this->createMock(LoggerInterface::class),
			new ConflictOfInterestService($this->createMock(LoggerInterface::class)),
		);

		$during = new DateTimeImmutable('2026-06-22');
		$role = $service->resolveUserRole('hoofd.stadsbeheer', $during);
		self::assertSame('rol-hoofd-vth', $role['roleId']);
		self::assertSame('observer', $role['allocationType']);
		self::assertSame('hoofd.vth', $role['observerFor']);

		$verdict = $service->isAuthorized('hoofd.stadsbeheer', 'vergunning_verlenen', 'Z/2026/W1', ['bedragCents' => 7500000], $during);
		self::assertTrue($verdict['authorized']);
		self::assertSame('m-hoofd-vth', $verdict['mandaatId']);

		$after = $service->isAuthorized('hoofd.stadsbeheer', 'vergunning_verlenen', 'Z/2026/W1', ['bedragCents' => 7500000], new DateTimeImmutable('2026-07-01'));
		self::assertFalse($after['authorized']);
		self::assertSame(MandaatCheckService::REDEN_NIET_BEVOEGD, $after['reason']);
	}//end testAWaarnemerIsAuthorizedOnlyInsideTheCoveragePeriod()

	/**
	 * An import creates one concept besluit and one concept mandate per row, each pointing at the besluit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-decidesk-mandate-import
	 */
	public function testAnImportCreatesConceptRecordsThatReferenceTheBesluit(): void {
		$this->objects->seed('organisatieRol', ['id' => 'rol-vv', 'roleName' => 'Vergunningverlener']);
		$this->objects->seed('organisatieRol', ['id' => 'rol-hvv', 'roleName' => 'Hoofd Vergunningverlening']);
		$service = new MandaatImportService(
			repository: new MandaatRepository($this->settings, $this->createMock(LoggerInterface::class)),
			csvParser: new MandaatCsvParser(),
		);

		$csv = "mandaatNummer,omschrijving,rolNaam,plafondCents\n"
			. "M.3.1.1,Vergunning verlenen tot 50k,Vergunningverlener,5000000\n"
			. "M.3.1.3,Vergunning verlenen tot 500k,Hoofd Vergunningverlening,50000000\n";
		$result = $service->importFromCsv('CR 2026-001', 'Algemene mandaatregeling gemeente 2026', 'decidesk-2026', $csv);

		$besluit = $this->objects->store['mandateDecision'][$result['mandateDecisionId']];
		self::assertSame('draft', $besluit['status']);
		self::assertSame('decidesk-2026', $besluit['decideskUuid']);

		$mandates = array_values($this->objects->store['mandate']);
		self::assertCount(2, $mandates);
		$byNumber = array_column($mandates, null, 'mandateNumber');
		self::assertSame(['M.3.1.1', 'M.3.1.3'], array_keys($byNumber));
		foreach ($mandates as $mandate) {
			self::assertSame('draft', $mandate['status']);
			self::assertSame($result['mandateDecisionId'], $mandate['mandateDecision']);
		}

		self::assertSame('rol-vv', $byNumber['M.3.1.1']['mandateeRole']);
		self::assertSame(5000000, $byNumber['M.3.1.1']['terms']['plafondCents']);
		self::assertSame('rol-hvv', $byNumber['M.3.1.3']['mandateeRole']);
	}//end testAnImportCreatesConceptRecordsThatReferenceTheBesluit()

	/**
	 * The audit trail of a zaak returns every logged use of that zaak with its snapshot as stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-immutable-mandaatgebruik-audit-log
	 */
	public function testTheAuditTrailOfAZaakKeepsItsSnapshots(): void {
		$first = $this->objects->seed('mandaat-gebruik', [
			'caseId' => 'Z/2026/A1',
			'mandaatId' => 'M.3.1.1',
			'roleSnapshot' => ['roleId' => 'rol-vv', 'allocationType' => 'primair'],
			'conditionsUsed' => ['plafondCents' => 5000000],
		]);
		$second = $this->objects->seed('mandaat-gebruik', [
			'caseId' => 'Z/2026/A1',
			'mandaatId' => 'M.3.1.3',
			'roleSnapshot' => ['roleId' => 'rol-hvv', 'allocationType' => 'observer'],
			'conditionsUsed' => ['plafondCents' => 50000000],
		]);
		$this->objects->seed('mandaat-gebruik', ['caseId' => 'Z/2026/OTHER', 'mandaatId' => 'M.3.1.1']);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => match ($key) {
				'register' => 'dossiq',
				'mandaat_gebruik_schema' => 'mandaat-gebruik',
				default => '',
			},
		);
		$service = new MandaatGebruikService($settings, $this->createMock(LoggerInterface::class));

		self::assertEquals([$first, $second], $service->getDecisionAuditTrail(caseId: 'Z/2026/A1'));
	}//end testTheAuditTrailOfAZaakKeepsItsSnapshots()

	/**
	 * Approving an import determines the new besluit, activates its mandates and lapses the prior besluit.
	 *
	 * The code names the states determined and lapsed; the spec's vastgesteld and vervallen are the Dutch
	 * words for them, and the prior besluit's expiry date is the new besluit's in-force date, not the day before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md#requirement-decidesk-mandate-import
	 */
	public function testApprovingAnImportActivatesTheNewBesluitAndLapsesThePriorOne(): void {
		$this->objects->seed('organisatieRol', ['id' => 'rol-vv', 'roleName' => 'Vergunningverlener']);
		$service = new MandaatImportService(
			repository: new MandaatRepository($this->settings, $this->createMock(LoggerInterface::class)),
			csvParser: new MandaatCsvParser(),
		);
		$csv = "mandaatNummer,omschrijving,rolNaam,plafondCents\nM.3.1.1,Vergunning verlenen tot 50k,Vergunningverlener,5000000\n";
		$prior = $service->importFromCsv('CR 2026-001', 'Mandaatregeling 2025', 'decidesk-2025', $csv);
		$service->approveImport((string)$prior['mandateDecisionId']);
		$new = $service->importFromCsv('CR 2026-001', 'Mandaatregeling 2026', 'decidesk-2026', $csv);

		$approved = $service->approveImport((string)$new['mandateDecisionId']);

		self::assertSame('determined', $approved['status']);
		self::assertSame('determined', $this->objects->store['mandateDecision'][$new['mandateDecisionId']]['status']);
		$activated = array_filter(
			$this->objects->store['mandate'],
			static fn (array $mandate): bool => $mandate['mandateDecision'] === $new['mandateDecisionId']
		);
		self::assertCount(1, $activated);
		foreach ($activated as $mandate) {
			self::assertSame('active', $mandate['status']);
			self::assertSame($approved['effectiveFrom'], $mandate['validFrom']);
		}

		$lapsed = $this->objects->store['mandateDecision'][$prior['mandateDecisionId']];
		self::assertSame('lapsed', $lapsed['status']);
		self::assertSame($approved['effectiveFrom'], $lapsed['expiryDate']);
	}//end testApprovingAnImportActivatesTheNewBesluitAndLapsesThePriorOne()
}//end class
