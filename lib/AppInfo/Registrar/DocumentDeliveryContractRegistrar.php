<?php

/**
 * Dossiq document delivery contract registrar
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

use OCA\Dossiq\Kernel\Contracts\DisclosureDeliveredSetVerifierInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureDeliveredSetWriterInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureDossierReturnInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureReceivedAnswersInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRecordedDeliveryInterface;
use OCA\Dossiq\Service\Publication\SourceCollectionReturn;
use OCA\Dossiq\Disclosure\DisclosureDeliveredSetVerifier;
use OCA\Dossiq\Disclosure\DisclosureDeliveredSetWriter;
use OCA\Dossiq\Disclosure\DisclosureReceivedAnswers;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the Kernel contracts for delivering what was gathered: writing and
 * verifying the delivered set, the recorded delivery, the answers received
 * from the source, and returning a source's collection. Called by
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
class DocumentDeliveryContractRegistrar {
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
		$context->registerServiceAlias(DisclosureDeliveredSetVerifierInterface::class, DisclosureDeliveredSetVerifier::class);
		$context->registerServiceAlias(DisclosureDeliveredSetWriterInterface::class, DisclosureDeliveredSetWriter::class);
		$context->registerServiceAlias(DisclosureDossierReturnInterface::class, SourceCollectionReturn::class);
		$context->registerServiceAlias(DisclosureReceivedAnswersInterface::class, DisclosureReceivedAnswers::class);
		$context->registerServiceAlias(DisclosureRecordedDeliveryInterface::class, DisclosureDeliveredSetWriter::class);
	}//end register()
}//end class
