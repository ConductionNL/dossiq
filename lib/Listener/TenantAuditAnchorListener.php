<?php

/**
 * Makes sure a tenant has its audit anchor once a record names it.
 *
 * Every procest.tenant.* audit entry is written on the tenant's audit anchor
 * (a `tenant` object with the Organisation's uuid) and is refused, fail-closed,
 * when the anchor is missing (REQ-TOO-006). Onboarding creates the anchor, but a
 * tenant whose records arrive another way, an example set or an import, had
 * none: the Zuiddrecht set's Gemeente Waterland logged every tenant audit entry
 * and persisted none of them.
 *
 * A saved record that names a tenant (`tenantRef`) now makes sure the anchor
 * exists. TenantService::ensureAuditAnchor() is idempotent, and each tenant is
 * looked up at most once per process.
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
 * @spec openspec/specs/tenant-compliance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\TenantServiceInterface;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Ensures the audit anchor of the tenant a created record names.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/tenant-compliance/spec.md
 */
class TenantAuditAnchorListener implements IEventListener {

	/**
	 * The field a tenant-scoped record names its tenant in.
	 *
	 * @var string
	 */
	public const TENANT_FIELD = 'tenantRef';

	/**
	 * Tenants already seen in this process, by Organisation uuid.
	 *
	 * @var array<string, bool>
	 */
	private array $seen = [];

	/**
	 * Constructor.
	 *
	 * @param TenantServiceInterface $tenants Writes the anchor when it is missing.
	 * @param LoggerInterface        $logger  Logger.
	 */
	public function __construct(
		private readonly TenantServiceInterface $tenants,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ensure the anchor of the tenant the saved record names.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/tenant-compliance/spec.md
	 */
	public function handle(Event $event): void {
		$object = null;
		if (($event instanceof ObjectCreatedEvent) === true) {
			$object = $event->getObject();
		} else if (($event instanceof ObjectUpdatedEvent) === true) {
			// An example set's install reaches dossiq as updates of its records.
			$object = $event->getNewObject();
		}

		if ($object === null) {
			return;
		}

		try {
			$data = (array)$object->getObject();
			$tenant = (new ReferenceId())->idOf(value: ($data[self::TENANT_FIELD] ?? ''));
			if ($tenant === '' || isset($this->seen[$tenant]) === true) {
				return;
			}

			$this->seen[$tenant] = true;
			$this->tenants->ensureAuditAnchor(organisationUuid: $tenant);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the audit anchor of a tenant could not be ensured; the record is saved',
				['exception' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
