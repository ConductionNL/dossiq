<?php

/**
 * Dossiq Woo contract registrar
 *
 * @category  Woo
 * @package   OCA\Dossiq\Woo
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

namespace OCA\Dossiq\Woo;

use OCA\Dossiq\Kernel\Contracts\WooReportReadLogInterface;
use OCA\Dossiq\Kernel\Contracts\WooRequestIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\WooThroughputReportInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the Kernel contracts the Woo component implements, so callers in
 * other components get the same shared instance through the contract. This
 * one binds the intake of a request and the reports; gathering the documents
 * is bound by {@see CollectionContractRegistrar} and delivering them by
 * {@see DeliveryContractRegistrar}, which this one calls.
 *
 * @category Woo
 * @package  OCA\Dossiq\Woo
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class WooContractRegistrar {
	/**
	 * Alias each contract to its implementation.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerServiceAlias(WooReportReadLogInterface::class, WooReportReadLog::class);
		$context->registerServiceAlias(WooRequestIntakeInterface::class, WooRequestIntake::class);
		$context->registerServiceAlias(WooThroughputReportInterface::class, WooThroughputReport::class);
		(new CollectionContractRegistrar())->register(context: $context);
		(new DeliveryContractRegistrar())->register(context: $context);
	}//end register()
}//end class
