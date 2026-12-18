<?php

/**
 * Dossiq platform hook registrar.
 *
 * Registers the Nextcloud platform hooks that read accounts: the setup checks
 * that name the background service account and the API consumers without a
 * user, and the cases provider in the top bar's unified search. The other
 * platform hooks (the DSO intake check, the capability and the config lexicon)
 * stay in Application::register(), where their tests read them.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\AppInfo\Registrar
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\AppInfo\Registrar;

use OCA\Dossiq\Search\CaseSearchProvider;
use OCA\Dossiq\SetupCheck\ApiConsumerUserCheck;
use OCA\Dossiq\SetupCheck\BackgroundServiceAccountCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the account-facing setup checks and the unified search provider.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class PlatformHookRegistrar {
	/**
	 * Register the setup checks and the search provider.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		// The background jobs write as an account an admin picks, never as
		// Anonymous and never with RBAC off; the overview says when none is set.
		$context->registerSetupCheck(BackgroundServiceAccountCheck::class);
		// Names the API consumers whose ZGW calls would run without a user.
		$context->registerSetupCheck(ApiConsumerUserCheck::class);
		// Cases in the top bar's unified search, from any app.
		$context->registerSearchProvider(CaseSearchProvider::class);
	}//end register()
}//end class
