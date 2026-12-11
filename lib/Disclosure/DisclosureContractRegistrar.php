<?php

/**
 * Dossiq Woo contract registrar
 *
 * @category  Woo
 * @package   OCA\Dossiq\Disclosure
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Disclosure;

use OCA\Dossiq\Kernel\Contracts\DisclosureReportReadLogInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRequestIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureThroughputReportInterface;
use OCA\Dossiq\Woo\WooRequestIntake;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the Kernel contracts the Woo component implements, so callers in
 * other components get the same shared instance through the contract. This
 * one binds the intake of a request and the reports; gathering the documents
 * and delivering them are bound by the composition root's
 * DocumentCollectionContractRegistrar and DocumentDeliveryContractRegistrar.
 *
 * @category Woo
 * @package  OCA\Dossiq\Disclosure
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class DisclosureContractRegistrar {
	/**
	 * Alias each contract to its implementation.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerServiceAlias(DisclosureReportReadLogInterface::class, DisclosureReportReadLog::class);
		$context->registerServiceAlias(DisclosureRequestIntakeInterface::class, WooRequestIntake::class);
		$context->registerServiceAlias(DisclosureThroughputReportInterface::class, DisclosureThroughputReport::class);
	}//end register()
}//end class
