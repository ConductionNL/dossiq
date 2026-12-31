<?php

/**
 * Dossiq Tenant Audit Trail Service
 *
 * Emits tenant-stamped audit-trail entries for every mutating action so
 * REQ-010 (compliance — tenant-stamped audit log on data access) is met.
 *
 * Entries carry: action, actor (NC user ID), role, resource, ts, ip, ua,
 * tenant_id, and (when available) enterprise BIO context (deviceId,
 * geoLocation, mfaVerified, sessionDuration).
 *
 * Persistence is OpenRegister's hash-chained, natively-immutable audit trail
 * (ADR-022 / consume-or-audit-trail-fleet-wide). Before 2026-07-16 `emit()` only wrote
 * an INFO log line, while `hardeningChecklist()` attested that every mandate,
 * status and provisioning mutation "emits an audit entry" (procest#223 finding
 * 1). A log line is not a durable, queryable, tamper-evident audit record, so
 * that attestation asserted a control the app did not implement. `emit()` now
 * writes a real audit row and reports whether it landed; the checklist derives
 * its status from the live sink and FAILS CLOSED to `unverified` when the sink
 * is unavailable, rather than claiming a control it cannot back.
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
 * @spec openspec/changes/archive/2026-06-13-tenant-zaaksysteem-saas-12-isolation-tests-compliance/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TenantAuditLogServiceInterface;
use OCA\Dossiq\Service\Support\ObjectAuditEvents;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Tenant-stamped audit-trail emitter.
 *
 * @spec openspec/specs/tenant-compliance/spec.md
 */
class TenantAuditTrailService implements TenantAuditLogServiceInterface {
	/**
	 * OpenRegister register + schema holding tenant objects. An audit row is
	 * anchored to the tenant ObjectEntity it concerns.
	 */
	// FROZEN: the OpenRegister register SLUG, not this app's id. OR resolves
	// registers by slug, so renaming it with the app id would address a
	// register that does not exist and every durable audit row would fail to
	// be written — a compliance surface going quiet, not erroring.
	private const REGISTER = 'dossiq';

	/**
	 * Schema slug for tenant objects.
	 */
	private const SCHEMA_TENANT = 'tenant';

	/**
	 * Schema slug for case objects.
	 */
	private const SCHEMA_CASE = 'case';

	/**
	 * The `anchor` of a row that belongs to a case rather than to a tenant.
	 *
	 * A cross-organisation federation action names the case it is about in
	 * `resource`, and its `tenantId` is the OTHER organisation's cloud id (or
	 * nothing), which never names a tenant object here. Anchored on the
	 * tenant, every such row was lost: live between two instances each one
	 * logged "durable audit row NOT written" (dossiq#1296). Decided 8 Dec
	 * 2026: these rows anchor on the case object, and `tenantId` stays a field
	 * of the row.
	 */
	public const ANCHOR_CASE = 'case';

	/**
	 * The tenant-scoped-query and audit-logging controls; the live evidence and status are filled in per request.
	 *
	 * @var array<int, array{key:string, description:string, evidence:string, status:string}>
	 */
	private const QUERY_AND_AUDIT_CONTROLS = [
		[
			'key' => 'tenant_scoped_queries',
			'description' => 'Every object query is filtered to the active organisation',
			'evidence' => '',
			'status' => '',
		],
		[
			'key' => 'audit_logged_mutations',
			'description' => 'Mandate decisions and tenant status changes, provisioning included, each write a hash-chained OpenRegister audit row',
			'evidence' => 'TenantAuditTrailService::emit -> AuditTrailMapper::recordObjectEvent '
				. '(probed live); MandateValidationMiddleware::logDecision; '
				. 'OrganisationStatusChangeListener on OpenRegister\'s OrganisationUpdatedEvent',
			'status' => '',
		],
	];

	/**
	 * The hardcoded-secret and tenant-leak controls; the leak control's live evidence prefix and status are filled in per request.
	 *
	 * @var array<int, array{key:string, description:string, evidence:string, status:string}>
	 */
	private const SECRET_AND_LEAK_CONTROLS = [
		[
			'key' => 'no_hardcoded_secrets',
			'description' => 'JWT signing secret + Shillinq credentials resolved from app config',
			'evidence' => 'PortalAssertionVerifier reads jwt_signing_secret from app config; '
				. 'shillinq is asked in-process (BillablePeriodClosedEvent), so no Shillinq credential exists',
			'status' => 'pass',
		],
		[
			'key' => 'no_tenant_info_leak',
			'description' => 'Cross-tenant queries return 404 (not 403) to prevent existence leak',
			'evidence' => '; another organisation\'s object finds no row, so the lookup answers 404',
			'status' => '',
		],
	];

	/**
	 * The dependency-audit and isolation pen-test controls.
	 *
	 * @var array<int, array{key:string, description:string, evidence:string, status:string}>
	 */
	private const SUPPLY_CHAIN_CONTROLS = [
		[
			'key' => 'composer_audit',
			'description' => 'composer audit passes with zero high-severity CVEs',
			'evidence' => 'hydra-gate-composer-audit (Hydra gate 4)',
			'status' => 'pass',
		],
		[
			'key' => 'isolation_pen_test',
			'description' => 'Cross-tenant pen-test asserts that the organisation row filter returns no row of another organisation',
			'evidence' => 'Deferred to a live-OR fixture; no automated pen-test executes today',
			'status' => 'unverified',
		],
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger (SIEM stream; NOT the audit sink of record).
	 * @param IAppManager $appManager App manager (OpenRegister availability check).
	 * @param ContainerInterface $container DI container (graceful OR resolution).
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Emit an audit-trail entry: write one hash-chained OpenRegister audit row
	 * anchored to the tenant ObjectEntity, and mirror it to the log for SIEM
	 * ingestion. Returns the normalised entry, including a `persisted` flag
	 * reporting whether the durable row actually landed.
	 *
	 * Audit-write failures are swallowed — a failed audit MUST NOT break the
	 * mutation the caller is performing — but they are reported truthfully via
	 * `persisted:false` and an error log, and they turn the hardening
	 * checklist's `audit_logged_mutations` claim to `unverified` (fail-closed).
	 *
	 * Payload keys: action (string), actor (string), role (?string),
	 * resource (?string), tenantId (string), ip (?string), ua (?string),
	 * bio (?array<string, mixed>).
	 *
	 * @param array<string, mixed> $payload Audit payload.
	 *
	 * @return array<string,mixed> Normalised entry (with `persisted`).
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	#[Override]
	public function emit(array $payload): array {
		$entry = $this->entryFrom(payload: $payload);
		$entry['persisted'] = $this->persist(entry: $entry);

		$this->logger->info('Dossiq AUDIT', $entry);
		return $entry;
	}//end emit()

	/**
	 * The normalised audit entry for a payload, before it is persisted.
	 *
	 * @param array<string, mixed> $payload Audit payload.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function entryFrom(array $payload): array {
		$entry = ['ts' => (new DateTimeImmutable('now'))->format(DATE_ATOM)];
		foreach (['action', 'actor', 'role', 'resource', 'tenantId', 'ip', 'ua'] as $key) {
			$entry[$key] = (string)($payload[$key] ?? '');
		}

		$entry['bio'] = $this->sanitiseBio(bio: (array)($payload['bio'] ?? []));
		$entry['anchor'] = (string)($payload['anchor'] ?? self::SCHEMA_TENANT);
		if ($entry['anchor'] === self::ANCHOR_CASE) {
			// The other organisation of a federation row, as a field of its
			// own: the row belongs to the local organisation through its case
			// (decided 8 Dec 2026, 16:21Z).
			$entry['counterparty'] = (string)($payload['counterparty'] ?? $entry['tenantId']);
		}

		return $entry;
	}//end entryFrom()

	/**
	 * Write the entry to OpenRegister's hash-chained audit trail, anchored to
	 * the tenant ObjectEntity named by the payload, or to the case it names
	 * when its `anchor` is {@see self::ANCHOR_CASE}.
	 *
	 * @param array<string, mixed> $entry Normalised audit entry.
	 *
	 * @return bool True when a durable audit row was written.
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#every-cross-org-federation-action-is-audited
	 */
	private function persist(array $entry): bool {
		$anchor = $this->anchorOf(entry: $entry);
		if ($anchor === null) {
			return false;
		}

		try {
			return $this->writeRow(entry: $entry, anchor: $anchor);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq AUDIT: durable audit row failed', ['exception' => $e->getMessage()] + $entry);
			return false;
		}//end try
	}//end persist()

	/**
	 * The schema and id of the object the row anchors to, or null (logged) when the entry names none.
	 *
	 * @param array<string, mixed> $entry Normalised audit entry.
	 *
	 * @return array{schema: string, id: string}|null The anchor.
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#every-cross-org-federation-action-is-audited
	 */
	private function anchorOf(array $entry): ?array {
		if ($entry['anchor'] === self::ANCHOR_CASE) {
			if ($entry['resource'] === '') {
				$this->logger->error('Dossiq AUDIT: no case to anchor on — durable audit row NOT written', $entry);
				return null;
			}

			return ['schema' => self::SCHEMA_CASE, 'id' => (string)$entry['resource']];
		}

		if ($entry['tenantId'] === '') {
			$this->logger->error('Dossiq AUDIT: no tenantId — durable audit row NOT written', $entry);
			return null;
		}

		return ['schema' => self::SCHEMA_TENANT, 'id' => (string)$entry['tenantId']];
	}//end anchorOf()

	/**
	 * Record the entry on the anchor's ObjectEntity through the audit trail mapper.
	 *
	 * @param array<string, mixed>              $entry  Normalised audit entry.
	 * @param array{schema: string, id: string} $anchor The object the row is anchored to.
	 *
	 * @return bool True when a durable audit row was written.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function writeRow(array $entry, array $anchor): bool {
		$mapper = $this->getAuditTrailMapper();
		$object = $this->resolveAnchorEntity(schema: $anchor['schema'], id: $anchor['id']);
		if ($mapper === null || $object === null) {
			$this->logger->error('Dossiq AUDIT: OpenRegister audit sink unavailable — durable audit row NOT written', $entry);
			return false;
		}

		$mapper->recordObjectEvent(event: (new ObjectAuditEvents())->eventFor(
			object: $object,
			// FROZEN PREFIX — still `procest.`, deliberately. Written into
			// OpenRegister's append-only audit trail; every existing tenant
			// audit row already carries it and readers filter on it, so a
			// rename splits the trail and shows a partial history as though
			// it were complete.
			action: 'procest.tenant.' . $entry['action'],
			context: $entry,
		));

		return true;
	}//end writeRow()

	/**
	 * Report whether the durable audit sink is currently resolvable. Backs the
	 * honest `audit_logged_mutations` checklist status — this is a live probe,
	 * not a static claim.
	 *
	 * @return bool True when OpenRegister's audit trail can be written to.
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	public function auditSinkAvailable(): bool {
		return $this->getAuditTrailMapper() !== null;
	}//end auditSinkAvailable()

	/**
	 * Resolve OpenRegister's AuditTrailMapper, or null when OR is unavailable.
	 *
	 * @return mixed The mapper, or null.
	 */
	private function getAuditTrailMapper(): mixed {
		// IAppManager::getInstalledApps() declares its array return in PHPDoc
		// only, so normalise defensively before the membership test.
		$installed = (array)$this->appManager->getInstalledApps();
		if (in_array('openregister', $installed, true) === false) {
			return null;
		}

		try {
			return $this->container->get('OCA\\OpenRegister\\Db\\AuditTrailMapper');
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: could not resolve AuditTrailMapper', ['exception' => $e->getMessage()]);
			return null;
		}
	}//end getAuditTrailMapper()

	/**
	 * Report whether OpenRegister's organisation row filter is on.
	 *
	 * Tenant isolation is OpenRegister's `MagicSearchHandler`, which adds a
	 * WHERE on the organisation column when multitenancy is on. This asks
	 * OpenRegister's `SettingsService::isMultiTenancyEnabled()` live. A false
	 * answer, an exception, or an absent OpenRegister all read as false, so
	 * the checklist fails closed to `unverified`.
	 *
	 * @return bool True only when OpenRegister says multitenancy is on.
	 *
	 * @spec openspec/specs/tenant-isolation/spec.md
	 */
	public function rowFilterEnabled(): bool {
		$installed = (array)$this->appManager->getInstalledApps();
		if (in_array('openregister', $installed, true) === false) {
			return false;
		}

		try {
			$settings = $this->container->get('OCA\\OpenRegister\\Service\\SettingsService');
			return $settings->isMultiTenancyEnabled() === true;
		} catch (Throwable $e) {
			$failure = ['exception' => $e->getMessage()];
			$this->logger->warning('Dossiq: could not probe OpenRegister multitenancy; tenant isolation reads unverified', $failure);
			return false;
		}
	}//end rowFilterEnabled()

	/**
	 * Resolve the ObjectEntity an audit row anchors to: a tenant, or a case.
	 *
	 * The anchor is a system record (decision Q6), so it is read without RBAC
	 * and without the caller's organisation filter: whoever's request writes
	 * the entry, the anchor must be found. That includes the other instance's
	 * token call, which has no session. No anchor means no row, and the caller
	 * logs that.
	 *
	 * @param string $schema The anchor's schema slug.
	 * @param string $id     The anchor's UUID.
	 *
	 * @return mixed The ObjectEntity, or null.
	 *
	 * @spec openspec/specs/federated-case-collaboration/spec.md#every-cross-org-federation-action-is-audited
	 */
	private function resolveAnchorEntity(string $schema, string $id): mixed {
		try {
			$objectService = $this->container->get('OCA\\OpenRegister\\Service\\ObjectService');
			$options = new ObjectFindOptions(register: self::REGISTER, schema: $schema);

			return $objectService->find($id, $options, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$failure = ['schema' => $schema, 'id' => $id, 'exception' => $e->getMessage()];
			$this->logger->error('Dossiq AUDIT: could not resolve ' . $schema . ' ObjectEntity', $failure);
			return null;
		}
	}//end resolveAnchorEntity()

	/**
	 * Whitelist enterprise BIO context fields. Drops anything we don't
	 * recognise to keep the audit shape stable.
	 *
	 * @param array<string, mixed> $bio Raw BIO context.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	public function sanitiseBio(array $bio): array {
		$out = [];
		foreach (['deviceId', 'geoLocation', 'mfaVerified', 'sessionDuration'] as $field) {
			if (array_key_exists($field, $bio) === true) {
				$out[$field] = $bio[$field];
			}
		}

		return $out;
	}//end sanitiseBio()

	/**
	 * Compile the security-hardening checklist used by the chain-member-12
	 * compliance audit.
	 *
	 * HONESTY CONTRACT (procest#223 finding 1): this checklist is a compliance
	 * attestation for a government system, so it MUST NOT assert a control the
	 * app cannot back. Every entry therefore carries an explicit `status`:
	 *
	 * - `pass`       — the control is implemented AND verified here or by a named gate.
	 * - `unverified` — the control is claimed by design but not proven at runtime;
	 *                  it is NOT an assertion of compliance.
	 *
	 * `audit_logged_mutations` is probed LIVE against the durable audit sink and
	 * fails closed to `unverified` when OpenRegister's audit trail is
	 * unreachable — previously it hardcoded a pass while `emit()` wrote nothing
	 * but a log line.
	 *
	 * `tenant_scoped_queries` and `no_tenant_info_leak` cite OpenRegister's
	 * organisation row filter, the control that actually runs, and pass only
	 * when `rowFilterEnabled()` says multitenancy is on. They used to cite a
	 * search_path middleware that isolated nothing (dossiq#2470).
	 *
	 * @return array<int, array{key:string, description:string, evidence:string, status:string}>
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	public function hardeningChecklist(): array {
		// Live probe — never a hardcoded pass.
		$auditStatus = $this->auditStatus();

		$isolationStatus = $this->isolationStatus();

		$rowFilter = $this->rowFilterEvidence();

		return [
			...$this->queryAndAuditControls(evidence: ['rowFilter' => $rowFilter, 'isolationStatus' => $isolationStatus, 'auditStatus' => $auditStatus]),
			...$this->secretAndLeakControls(rowFilter: $rowFilter, isolationStatus: $isolationStatus),
			...$this->supplyChainControls(),
		];
	}//end hardeningChecklist()

	/**
	 * The live status of the durable audit sink.
	 *
	 * @return string `pass` when OpenRegister's audit trail is reachable, `unverified` otherwise.
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function auditStatus(): string {
		$auditStatus = 'unverified';
		if ($this->auditSinkAvailable() === true) {
			$auditStatus = 'pass';
		}

		return $auditStatus;
	}//end auditStatus()

	/**
	 * The live status of OpenRegister's organisation row filter.
	 *
	 * @return string `pass` when multitenancy is on, `unverified` otherwise.
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function isolationStatus(): string {
		$isolationStatus = 'unverified';
		if ($this->rowFilterEnabled() === true) {
			$isolationStatus = 'pass';
		}

		return $isolationStatus;
	}//end isolationStatus()

	/**
	 * The evidence line naming the organisation row filter.
	 *
	 * @return string The evidence.
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function rowFilterEvidence(): string {
		return 'OpenRegister organisation row filter (MagicSearchHandler adds a WHERE on the organisation column '
			. 'when multitenancy is on), probed live through SettingsService::isMultiTenancyEnabled()';
	}//end rowFilterEvidence()

	/**
	 * The tenant-scoped-query and audit-logging controls.
	 *
	 * @param array{rowFilter: string, isolationStatus: string, auditStatus: string} $evidence The row filter evidence
	 *        line, the live row filter status and the live audit sink status.
	 *
	 * @return array<int, array{key:string, description:string, evidence:string, status:string}>
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function queryAndAuditControls(array $evidence): array {
		$controls = self::QUERY_AND_AUDIT_CONTROLS;
		$controls[0]['evidence'] = $evidence['rowFilter'];
		$controls[0]['status'] = $evidence['isolationStatus'];
		$controls[1]['status'] = $evidence['auditStatus'];

		return $controls;
	}//end queryAndAuditControls()

	/**
	 * The hardcoded-secret and tenant-leak controls.
	 *
	 * @param string $rowFilter       The row filter evidence line.
	 * @param string $isolationStatus The live row filter status.
	 *
	 * @return array<int, array{key:string, description:string, evidence:string, status:string}>
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function secretAndLeakControls(string $rowFilter, string $isolationStatus): array {
		$controls = self::SECRET_AND_LEAK_CONTROLS;
		$controls[1]['evidence'] = $rowFilter . $controls[1]['evidence'];
		$controls[1]['status'] = $isolationStatus;

		return $controls;
	}//end secretAndLeakControls()

	/**
	 * The dependency-audit and isolation pen-test controls.
	 *
	 * @return array<int, array{key:string, description:string, evidence:string, status:string}>
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function supplyChainControls(): array {
		return self::SUPPLY_CHAIN_CONTROLS;
	}//end supplyChainControls()
}//end class
