<?php

/**
 * Satellite Orphan Scanner
 *
 * Reports satellite rows whose `tenantRef` resolves to no Organisation.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\SatelliteOrphanScannerInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Finds satellite rows pointing at a tenant that does not exist.
 *
 * A read-only audit of the five satellites. It reported beside the tenant
 * migration (`occ dossiq:migrate-tenants`) until that migration was removed
 * once it counted nothing left (tenancy-onto-openregister-organisation 6.4);
 * its tier-template references still tell the quota carry-over which rows
 * are templates, not tenants.
 *
 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
 */
class SatelliteOrphanScanner implements SatelliteOrphanScannerInterface {

	use SearchesObjects;

	/**
	 * Register slug holding this app's schemas.
	 */
	private const REGISTER_SLUG = 'dossiq';

	/**
	 * The five satellites that reference a tenant and stay in dossiq.
	 *
	 * `tenantOnboardingTask` is not here on purpose: it is re-filed onto the
	 * engine `Task` as follow-up 7.1 of remove-casetask, and it still points at
	 * the `tenant` schema.
	 *
	 * @var array<int, string>
	 */
	private const SATELLITE_SCHEMAS = [
		'tenantConfiguration',
		'tenantQuota',
		'tenantUser',
		'tenantMandate',
		'tenantBillingEvent',
	];

	/**
	 * The `tenantRef` values that are shipped seed data, not a broken reference.
	 *
	 * These are the three tier quota templates in `lib/Settings/dossiq_register.json`,
	 * one sentinel per tier, four `tenantQuota` rows each. They belong to no
	 * tenant by design and they are on EVERY install, so an orphan report that
	 * did not know them would open with twelve false alarms and teach an
	 * operator to skim the list. tasks.md 2b read the same twelve rows off the
	 * dev instance and called them test fixtures written on 2026-08-30; they
	 * are not, they are the register seed.
	 *
	 * @var array<int, string>
	 */
	public const TIER_TEMPLATE_REFS = [
		'00000000-0000-0000-0000-000000000000',
		'00000000-0000-0000-0000-000000000001',
		'00000000-0000-0000-0000-000000000002',
	];

	/**
	 * How many satellite rows to read per schema when scanning for orphans.
	 */
	private const ORPHAN_SCAN_LIMIT = 5000;

	/**
	 * Constructor.
	 *
	 * @param SettingsService    $settingsService Dossiq settings bridge, provides the ObjectService.
	 * @param ContainerInterface $container       DI container, resolves OpenRegister's OrganisationMapper.
	 * @param IAppManager        $appManager      Detects whether OpenRegister is installed.
	 * @param LoggerInterface    $logger          PSR-3 logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Report every satellite row whose `tenantRef` resolves to nothing.
	 *
	 * 🔴 REPORTED, NEVER MAPPED. An orphan is a row pointing at a tenant that
	 * does not exist, and there is no safe guess about which organisation it
	 * meant. Attaching it to the nearest candidate would give one tenant
	 * another tenant's mandates or quotas, and every scoping filter downstream
	 * would then agree, because the row really would say so. So this method
	 * reads and counts. It writes nothing, and it has no repair mode.
	 *
	 * Safe to run before the migration, after it, or instead of it.
	 *
	 * @return array{scanned:int, orphans:int, templates:int,
	 *               bySchema:array<string, array{scanned:int, orphans:int, templates:int}>,
	 *               rows:array<int, array{schema:string, row:string, tenantRef:string}>}
	 *               What was scanned and what does not resolve.
	 *
	 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
	 */
	#[Override]
	public function reportOrphans(): array {
		$report = $this->emptyReport();

		$objectService = $this->settingsService->getObjectService();
		$mapper = $this->getOrganisationMapper();
		if ($objectService === null || $mapper === null) {
			$this->logger->warning('Dossiq: orphan scan skipped, OpenRegister organisation services unavailable');
			return $report;
		}

		$report = $this->scanAll(objectService: $objectService, mapper: $mapper);

		$this->logScan(report: $report);

		return $report;
	}//end reportOrphans()

	/**
	 * The report of a scan that read nothing.
	 *
	 * @return array{scanned:int, orphans:int, templates:int,
	 *               bySchema:array<string, array{scanned:int, orphans:int, templates:int}>,
	 *               rows:array<int, array{schema:string, row:string, tenantRef:string}>}
	 *
	 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
	 */
	private function emptyReport(): array {
		return [
			'scanned' => 0,
			'orphans' => 0,
			'templates' => 0,
			'bySchema' => [],
			'rows' => [],
		];
	}//end emptyReport()

	/**
	 * Scan every satellite schema into the report.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param object $mapper        The organisation mapper.
	 *
	 * @return array{scanned:int, orphans:int, templates:int,
	 *               bySchema:array<string, array{scanned:int, orphans:int, templates:int}>,
	 *               rows:array<int, array{schema:string, row:string, tenantRef:string}>}
	 *
	 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
	 */
	private function scanAll(object $objectService, object $mapper): array {
		$report = $this->emptyReport();

		// Resolution is cached per tenantRef: a register with thousands of
		// satellite rows holds only a handful of distinct tenants, and the
		// uncached form is one mapper read per row.
		$tenants = ['mapper' => $mapper, 'resolves' => []];

		foreach (self::SATELLITE_SCHEMAS as $schema) {
			$scan = $this->scanSchema(source: [$objectService, $schema], tenants: $tenants);
			$perSchema = $scan['counts'];
			array_push($report['rows'], ...$scan['rows']);

			$report['bySchema'][$schema] = $perSchema;
			$report['scanned'] += $perSchema['scanned'];
			$report['orphans'] += $perSchema['orphans'];
			$report['templates'] += $perSchema['templates'];
		}

		return $report;
	}//end scanAll()

	/**
	 * Log the totals of a completed scan.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
	 */
	private function logScan(array $report): void {
		$this->logger->info(
			'Dossiq: satellite orphan scan complete',
			[
				'scanned' => $report['scanned'],
				'orphans' => $report['orphans'],
				'templates' => $report['templates'],
			],
		);
	}//end logScan()

	/**
	 * Count one satellite schema's rows and collect the ones that resolve to nothing.
	 *
	 * @param array{0: object, 1: string}                               $source  OpenRegister's ObjectService and the satellite schema slug.
	 * @param array{mapper: object, resolves: array<string, bool>} $tenants The organisation mapper, and the per-tenantRef
	 *                                                                     resolution cache shared across schemas.
	 *
	 * @return array{counts: array{scanned:int, orphans:int, templates:int},
	 *               rows: array<int, array{schema:string, row:string, tenantRef:string}>}
	 *               The counts and orphan rows of this schema.
	 *
	 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
	 */
	private function scanSchema(array $source, array &$tenants): array {
		[$objectService, $schema] = $source;
		$perSchema = ['scanned' => 0, 'orphans' => 0, 'templates' => 0];
		$rows = [];

		foreach ($this->readSatelliteRows(objectService: $objectService, schema: $schema) as $row) {
			$perSchema['scanned']++;
			$tenantRef = trim((string)($row['tenantRef'] ?? ''));

			if (in_array($tenantRef, self::TIER_TEMPLATE_REFS, true) === true) {
				$perSchema['templates']++;
				continue;
			}

			if ($this->tenantResolves(tenants: $tenants, tenantRef: $tenantRef) === true) {
				continue;
			}

			$perSchema['orphans']++;
			$rows[] = [
				'schema' => $schema,
				'row' => (string)($row['id'] ?? ($row['uuid'] ?? '')),
				'tenantRef' => $tenantRef,
			];
		}

		return ['counts' => $perSchema, 'rows' => $rows];
	}//end scanSchema()

	/**
	 * Whether a tenantRef names an existing organisation, cached per tenantRef.
	 *
	 * @param array{mapper: object, resolves: array<string, bool>} $tenants   The organisation mapper, and the per-tenantRef resolution cache.
	 * @param string                                               $tenantRef The row's tenantRef.
	 *
	 * @return bool True when the organisation exists.
	 *
	 * @spec openspec/changes/archive/2026-12-07-tenancy-onto-openregister-organisation/tasks.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function tenantResolves(array &$tenants, string $tenantRef): bool {
		if (array_key_exists($tenantRef, $tenants['resolves']) === false) {
			$lookup = new OrganisationLookup(appManager: $this->appManager, container: $this->container);
			$tenants['resolves'][$tenantRef] = ($tenantRef !== ''
				&& $lookup->byUuid(mapper: $tenants['mapper'], uuid: $tenantRef) !== null);
		}

		return $tenants['resolves'][$tenantRef];
	}//end tenantResolves()

	/**
	 * Read one satellite schema's rows, or none when the schema is absent.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $schema        The satellite schema slug.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function readSatelliteRows(object $objectService, string $schema): array {
		try {
			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: self::REGISTER_SLUG,
				schema: $schema,
				filters: ['_limit' => self::ORPHAN_SCAN_LIMIT],
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: orphan scan could not read a satellite schema',
				['schema' => $schema, 'exception' => $e->getMessage()],
			);
			return [];
		}
	}//end readSatelliteRows()

	/**
	 * Resolve OpenRegister's OrganisationMapper from the DI container.
	 *
	 * @return object|null The mapper, or null when OpenRegister is unavailable.
	 */
	private function getOrganisationMapper(): ?object {
		$lookup = new OrganisationLookup(appManager: $this->appManager, container: $this->container);
		return $lookup->mapper(logger: $this->logger, failureMessage: 'Dossiq: could not resolve OrganisationMapper for the satellite orphan scan');
	}//end getOrganisationMapper()
}//end class
