<?php

/**
 * Dossiq beschikking adapter registrar.
 *
 * Binds the beschikking archival seam to the implementation this instance
 * has. Signing is no longer a seam here: filinq signs, and dossiq asks it
 * through Service/Signing/DocumentSigningRequester (signing-through-filinq).
 *
 * The THIRD seam, template render, moved to {@see SubstitutableAdapterRegistrar}.
 * It is not a seam dossiq can satisfy: the renderer is filinq's, so the binding
 * is a config-named class rather than a class this repo ships, and it belongs
 * with the Berichtenbox seam that has the same shape.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Service\Registrar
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
 * @spec openspec/specs/decision-generation/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registrar;

use OCA\Dossiq\Service\DecisionDocument\ArchivalAdapterInterface;
use OCA\Dossiq\Service\DecisionDocument\DeclaredKindReference;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentLifecycle;
use OCA\Dossiq\Service\DecisionDocument\OpenRegisterArchivalAdapter;
use OCA\Dossiq\Service\DecisionDocument\PackageKindMoves;
use OCA\Dossiq\Service\Grant\GrantDecisionService;
use OCA\Dossiq\Service\Grant\GrantService;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\TermTimerService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the beschikking archival adapter.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/decision-generation/spec.md
 */
class DecisionDocumentAdapterRegistrar {

	/**
	 * Register the beschikking cross-app integration adapters.
	 *
	 * Background jobs are declared in appinfo/info.xml under
	 * <background-jobs>; Nextcloud auto-registers them with the IJobList.
	 * IRegistrationContext has no registerJob() method.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decision-generation/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// Beschikking archival is repointed onto OpenRegister's declarative
		// archival pipeline (ADR-022 / migrate-archival-to-or): retention/
		// destruction are governed by x-openregister-archival on the case
		// schema; this adapter records the archival marker + Archiefwet
		// vernietigingsdatum. The former app-local MockArchivalAdapter is retired.
		$context->registerServiceAlias(ArchivalAdapterInterface::class, OpenRegisterArchivalAdapter::class);

		// The grant decision is the decision kind the subsidie package declares; the service is
		// handed its moves rather than built around a class of its own for the kind.
		$context->registerService(
			GrantDecisionService::class,
			static function (ContainerInterface $container): GrantDecisionService {
				return new GrantDecisionService(
					settingsService: $container->get(SettingsService::class),
					subsidyService: $container->get(GrantService::class),
					userSession: $container->get(IUserSession::class),
					logger: $container->get(LoggerInterface::class),
					moves: new PackageKindMoves(
						lifecycle: $container->get(DecisionDocumentLifecycle::class),
						reference: new DeclaredKindReference(
							package: GrantDecisionService::PACKAGE,
							kind: GrantDecisionService::KIND,
							olderStatuses: GrantDecisionService::OLDER_STATUSES
						)
					),
					timerService: $container->get(TermTimerService::class),
				);
			}
		);
	}//end register()
}//end class
