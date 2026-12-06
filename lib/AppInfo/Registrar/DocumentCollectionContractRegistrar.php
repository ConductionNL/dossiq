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

use OCA\Dossiq\Kernel\Contracts\DisclosureCaseDocumentsInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureCollectionQueriesInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureGatherAddInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSearchPlansInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureSourcesInterface;
use OCA\Dossiq\Disclosure\DisclosureCaseDocuments;
use OCA\Dossiq\Disclosure\DisclosureCollection;
use OCA\Dossiq\Disclosure\DisclosureCollectionQueries;
use OCA\Dossiq\Disclosure\DisclosureGatherAdd;
use OCA\Dossiq\Disclosure\DisclosureSearchPlans;
use OCA\Dossiq\Disclosure\DisclosureSources;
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
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$context->registerServiceAlias(DisclosureCaseDocumentsInterface::class, DisclosureCaseDocuments::class);
		$context->registerServiceAlias(DisclosureCollectionInterface::class, DisclosureCollection::class);
		$context->registerServiceAlias(DisclosureCollectionQueriesInterface::class, DisclosureCollectionQueries::class);
		$context->registerServiceAlias(DisclosureGatherAddInterface::class, DisclosureGatherAdd::class);
		$context->registerServiceAlias(DisclosureSearchPlansInterface::class, DisclosureSearchPlans::class);
		$context->registerServiceAlias(DisclosureSourcesInterface::class, DisclosureSources::class);
	}//end register()
}//end class
