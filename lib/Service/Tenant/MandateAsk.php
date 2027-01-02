<?php

/**
 * Dossiq Mandate Ask
 *
 * One action a user asks to take: a verb on a path, and the controller it
 * reaches when it comes from a request.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Tenant
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Tenant;

/**
 * The action `TenantMandateGate::enforce()` decides on.
 *
 * @spec openspec/specs/tenant-organisation-boundary/spec.md
 */
final class MandateAsk {
	/**
	 * Constructor.
	 *
	 * @param string      $userId          The signed-in uid.
	 * @param string      $verb            HTTP verb.
	 * @param string      $path            Request URI.
	 * @param string|null $controllerClass The dispatched controller, or null for an entry of a batch.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly string $verb,
		public readonly string $path,
		public readonly ?string $controllerClass=null,
	) {
	}//end __construct()
}//end class
