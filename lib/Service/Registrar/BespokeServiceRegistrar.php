<?php

/**
 * Dossiq bespoke-plumbing registrar.
 *
 * Re-asserts the six dossiq-specific plumbing classes that the AppHost engine
 * has just aliased to its generics. Split out of Application so the explicit
 * factories — and the concrete Settings / Dashboard class references they need
 * — stay together in one place.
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Registrar;

use OCA\Dossiq\Controller\DashboardController;
use OCA\Dossiq\Controller\Support\SurfaceLoadEvents;
use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Repair\InitializeSettings;
use OCA\Dossiq\Sections\SettingsSection;
use OCA\Dossiq\Service\Access\CaseFieldRoleProjector;
use OCA\Dossiq\Service\Access\CaseTeamAccessProjector;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Settings\AdminSettings;
use OCA\Dossiq\Settings\AdminSettingsReads;
use OCA\Dossiq\Settings\AdminTabState;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Re-registers the dossiq-bespoke plumbing the AppHost engine aliased to generics.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class BespokeServiceRegistrar {
	/**
	 * Re-register the dossiq-bespoke plumbing classes.
	 *
	 * A concrete-to-self alias (registerServiceAlias(X, X)) infinitely recurses
	 * on NC's container (the alias resolves itself), so each bespoke class is
	 * re-registered with an explicit factory that constructs the REAL dossiq
	 * class — overriding the Bootstrap generic factory for the same key.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerDashboardController(context: $context);
		$this->registerSettingsController(context: $context);
		$this->registerSettingsService(context: $context);
		$this->registerInitializeSettings(context: $context);
		$this->registerAdminSettings(context: $context);
		$this->registerSettingsSection(context: $context);
	}//end register()

	/**
	 * Register the explicit factory for the real DashboardController.
	 *
	 * The controller gets the container too: its public entry points resolve
	 * OpenRegister's public-page resolver through it, and a null container
	 * made every declared public page a 404.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	private function registerDashboardController(IRegistrationContext $context): void {
		$context->registerService(
			DashboardController::class,
			static function (ContainerInterface $c): DashboardController {
				return new DashboardController(
					request: $c->get('OCP\\IRequest'),
					initialState: $c->get('OCP\\AppFramework\\Services\\IInitialState'),
					appConfig: $c->get('OCP\\IAppConfig'),
					surfaces: new SurfaceLoadEvents(eventDispatcher: $c->get('OCP\\EventDispatcher\\IEventDispatcher')),
					// The container is how the controller reaches OpenRegister's
					// public-page resolver (PublicEntryPoints::publicPageResolver).
					// Without it every /public/... page answered Nextcloud's 404.
					container: $c
				);
			}
		);
	}//end registerDashboardController()

	/**
	 * Register the explicit factory for the real SettingsController.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
	 */
	private function registerSettingsController(IRegistrationContext $context): void {
		$context->registerService(
			SettingsController::class,
			static function (ContainerInterface $c): SettingsController {
				return new SettingsController(
					request: $c->get('OCP\\IRequest'),
					container: $c,
					appManager: $c->get('OCP\\App\\IAppManager'),
					settingsService: $c->get(SettingsService::class),
					adminCaller: $c->get('OCA\\Dossiq\\Controller\\Support\\AdminCaller'),
					l10n: $c->get('OCP\\IL10N')
				);
			}
		);
	}//end registerSettingsController()

	/**
	 * Register the explicit factory for the real SettingsService.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function registerSettingsService(IRegistrationContext $context): void {
		$context->registerService(
			SettingsService::class,
			static function (ContainerInterface $c): SettingsService {
				return new SettingsService(
					appConfig: $c->get('OCP\\IAppConfig'),
					appManager: $c->get('OCP\\App\\IAppManager'),
					container: $c,
					logger: $c->get('Psr\\Log\\LoggerInterface')
				);
			}
		);
	}//end registerSettingsService()

	/**
	 * Register the explicit factory for the real InitializeSettings.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function registerInitializeSettings(IRegistrationContext $context): void {
		$context->registerService(
			InitializeSettings::class,
			static function (ContainerInterface $c): InitializeSettings {
				return new InitializeSettings(
					settingsService: $c->get(SettingsService::class),
					fieldRoles: $c->get(CaseFieldRoleProjector::class),
					teamAccess: $c->get(CaseTeamAccessProjector::class),
					logger: $c->get('Psr\\Log\\LoggerInterface')
				);
			}
		);
	}//end registerInitializeSettings()

	/**
	 * Register the explicit factory for the real AdminSettings.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function registerAdminSettings(IRegistrationContext $context): void {
		$context->registerService(
			AdminSettings::class,
			static function (ContainerInterface $c): AdminSettings {
				return new AdminSettings(
					appManager: $c->get('OCP\\App\\IAppManager'),
					initialState: $c->get('OCP\\AppFramework\\Services\\IInitialState'),
					serverVersion: $c->get('OCP\\ServerVersion'),
					tabState: new AdminTabState(
						settingsService: $c->get('OCA\\Dossiq\\Service\\SettingsService'),
						queueUrgency: $c->get('OCA\\Dossiq\\Service\\Queue\\QueueUrgencySettings'),
						packageTabs: $c->get('OCA\\Dossiq\\Kernel\\Contracts\\PackageAdminTabsInterface')
					),
					reads: new AdminSettingsReads(container: $c)
				);
			}
		);
	}//end registerAdminSettings()

	/**
	 * Register the explicit factory for the real SettingsSection.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	private function registerSettingsSection(IRegistrationContext $context): void {
		$context->registerService(
			SettingsSection::class,
			static function (ContainerInterface $c): SettingsSection {
				return new SettingsSection(
					l: $c->get('OCP\\IL10N'),
					urlGenerator: $c->get('OCP\\IURLGenerator')
				);
			}
		);
	}//end registerSettingsSection()
}//end class
