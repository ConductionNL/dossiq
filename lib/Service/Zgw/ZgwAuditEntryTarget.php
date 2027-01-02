<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

/**
 * The one audit trail entry a request asks for: its API group, resource, object and entry id.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
final class ZgwAuditEntryTarget {
	/**
	 * Constructor.
	 *
	 * @param string $zgwApi    The ZGW API group.
	 * @param string $resource  The ZGW resource name.
	 * @param string $uuid      The object UUID.
	 * @param string $auditUuid The audit trail entry UUID.
	 */
	public function __construct(
		public readonly string $zgwApi,
		public readonly string $resource,
		public readonly string $uuid,
		public readonly string $auditUuid,
	) {
	}//end __construct()
}//end class
