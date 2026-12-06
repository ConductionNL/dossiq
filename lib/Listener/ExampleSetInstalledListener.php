<?php

/**
 * Brings dossiq's derived state up to date after an example set was installed.
 *
 * An example set writes its rows inside a system operation, so OpenRegister
 * withholds every object lifecycle event for them and dossiq never hears of a
 * single row. Two things dossiq derives from its rows were therefore missing
 * after the Zuiddrecht set:
 *
 * - The per-object grants of the records a case keeps private (reviewerAccess):
 *   dossiq's own writers share such a record with the people on its case right
 *   after they create it. The set's Woo assessments were never shared, so the
 *   case's own handler could not read them and the Woo decision he assembled
 *   counted none of them.
 * - The audit anchor of each tenant (a `tenant` object with the Organisation's
 *   uuid), which onboarding creates. Without it every tenant audit entry of the
 *   set's tenant Gemeente Waterland was logged and persisted nowhere.
 *
 * OpenRegister announces the finished install once (ExampleSetInstalledEvent,
 * REQ-EXS-025). For a set that brought a dossiq fragment this listener runs the
 * reconcile walk the upgrade runs (REQ-CRA-012) and makes sure every tenant a
 * tenant record names has its anchor. Both are idempotent. An OpenRegister that
 * does not announce installs never calls this listener.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-records-grants-are-made-after-an-example-set-req-cra-013
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseRecordGrantsBackfillInterface;
use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Service\Access\CaseRecordLookup;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * After a set with a dossiq fragment: reconcile the private records' grants and ensure the tenants' anchors.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-records-grants-are-made-after-an-example-set-req-cra-013
 */
class ExampleSetInstalledListener implements IEventListener {

	/**
	 * OpenRegister's event, named as a string: an OpenRegister without it never dispatches it.
	 *
	 * @var string
	 */
	public const EVENT = 'OCA\\OpenRegister\\Event\\ExampleSetInstalledEvent';

	/**
	 * The dossiq schemas whose records name their tenant in `tenantRef`.
	 *
	 * @var array<int, string>
	 */
	public const TENANT_RECORD_SCHEMAS = [
		'tenantConfiguration',
		'tenantQuota',
		'tenantUser',
		'tenantMandate',
		'tenantBillingEvent',
		'tenantOnboardingTask',
		'tenantSubscription',
	];

	/**
	 * Constructor.
	 *
	 * @param CaseRecordGrantsBackfillInterface $grants  The reconcile walk of every declaring case.
	 * @param TenantServiceInterface            $tenants Writes a tenant's audit anchor when it is missing.
	 * @param CaseRecordLookup                  $lookup  Reads every row of a schema, regardless of the caller.
	 * @param LoggerInterface                   $logger  Logger.
	 */
	public function __construct(
		private readonly CaseRecordGrantsBackfillInterface $grants,
		private readonly TenantServiceInterface $tenants,
		private readonly CaseRecordLookup $lookup,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Catch up after a set that brought a dossiq fragment.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-reviewer-access/spec.md#requirement-a-records-grants-are-made-after-an-example-set-req-cra-013
	 */
	#[Override]
	public function handle(Event $event): void {
		if (is_a($event, self::EVENT) === false || $event->brought(AppIdentity::APP_ID) === false) {
			return;
		}

		$this->reconcileGrants(set: (string)$event->getSet());
		$this->ensureTenantAnchors(set: (string)$event->getSet());
	}//end handle()

	/**
	 * Share every declaring case's private records with the people on it.
	 *
	 * @param string $set The set's name, for the log.
	 *
	 * @return void
	 */
	private function reconcileGrants(string $set): void {
		try {
			$answer = $this->grants->run();
			$this->logger->info(
				'Dossiq: reviewer access reconciled after example set {set}',
				['set' => $set, 'status' => $answer['status'] ?? '', 'cases' => $answer['cases'] ?? 0, 'granted' => $answer['granted'] ?? 0]
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: reviewer access could not be reconciled after example set {set}',
				['set' => $set, 'exception' => $e->getMessage()]
			);
		}
	}//end reconcileGrants()

	/**
	 * Make sure every tenant a tenant record names has its audit anchor.
	 *
	 * @param string $set The set's name, for the log.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	private function ensureTenantAnchors(string $set): void {
		foreach ($this->namedTenants() as $tenant) {
			try {
				$this->tenants->ensureAuditAnchor(organisationUuid: $tenant);
			} catch (Throwable $e) {
				$this->logger->error(
					'Dossiq: the audit anchor of tenant {tenant} could not be made after example set {set}',
					['tenant' => $tenant, 'set' => $set, 'exception' => $e->getMessage()]
				);
			}
		}
	}//end ensureTenantAnchors()

	/**
	 * The tenants the tenant records name, each once.
	 *
	 * @return array<int, string> Organisation uuids.
	 */
	private function namedTenants(): array {
		$tenants = [];
		foreach (self::TENANT_RECORD_SCHEMAS as $schema) {
			try {
				$rows = $this->lookup->everyRowOf(schema: $schema);
			} catch (Throwable $e) {
				$this->logger->warning(
					'Dossiq: the {schema} records could not be read for their tenants',
					['schema' => $schema, 'exception' => $e->getMessage()]
				);
				continue;
			}

			foreach ($rows as $row) {
				$tenant = (new ReferenceId())->idOf(value: ($row['tenantRef'] ?? ''));
				if ($tenant !== '') {
					$tenants[$tenant] = true;
				}
			}
		}

		return array_keys($tenants);
	}//end namedTenants()
}//end class
