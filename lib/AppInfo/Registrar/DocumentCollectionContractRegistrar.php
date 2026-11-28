<?php

/**
 * Dossiq document collection contract registrar
 *
 * @category  AppInfo
 * @package   OCA\Dossiq\AppInfo\Registrar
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

namespace OCA\Dossiq\AppInfo\Registrar;

use OCA\Dossiq\Kernel\Contracts\WooCaseDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\WooCollectionInterface;
use OCA\Dossiq\Kernel\Contracts\WooCollectionQueriesInterface;
use OCA\Dossiq\Kernel\Contracts\WooGatherAddInterface;
use OCA\Dossiq\Kernel\Contracts\WooSearchPlansInterface;
use OCA\Dossiq\Kernel\Contracts\WooSourcesInterface;
use OCA\Dossiq\Woo\WooCaseDocuments;
use OCA\Dossiq\Woo\WooCollection;
use OCA\Dossiq\Woo\WooCollectionQueries;
use OCA\Dossiq\Woo\WooGatherAdd;
use OCA\Dossiq\Woo\WooSearchPlans;
use OCA\Dossiq\Woo\WooSources;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the Kernel contracts for gathering a request's documents: the
 * sources searched, the search plan and its recorded queries, adding what was
 * found, the collection and the documents on the case. Called by
 * {@see ComponentContractRegistrar} after the Woo component's own registrar.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\AppInfo\Registrar
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Composition root wiring, no functional requirement.
 */
class DocumentCollectionContractRegistrar {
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
		$context->registerServiceAlias(WooCaseDocumentsInterface::class, WooCaseDocuments::class);
		$context->registerServiceAlias(WooCollectionInterface::class, WooCollection::class);
		$context->registerServiceAlias(WooCollectionQueriesInterface::class, WooCollectionQueries::class);
		$context->registerServiceAlias(WooGatherAddInterface::class, WooGatherAdd::class);
		$context->registerServiceAlias(WooSearchPlansInterface::class, WooSearchPlans::class);
		$context->registerServiceAlias(WooSourcesInterface::class, WooSources::class);
	}//end register()
}//end class
