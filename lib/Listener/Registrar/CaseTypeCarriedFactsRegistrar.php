<?php

/**
 * Dossiq case type carried facts registrar.
 *
 * The three listeners that stamp a case with what its case type declares for
 * the resident: the portal theme, the portal facts and the governance body.
 * Wired by {@see CaseTypeListenerRegistrar} per pre-persist event, in this
 * order, between its milestone cycle guard and its extension stamp.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CaseGovernanceBodyListener;
use OCA\Dossiq\Listener\CasePortalFactsListener;
use OCA\Dossiq\Listener\CasePortalThemeListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners that copy a case type's declared facts onto a case, on one pre-persist event.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypeCarriedFactsRegistrar {

	/**
	 * The listeners, in the order they run.
	 *
	 * @var array<int, class-string>
	 */
	public const LISTENERS = [
		CasePortalThemeListener::class,
		CasePortalFactsListener::class,
		CaseGovernanceBodyListener::class,
	];

	/**
	 * Register every carried-facts listener on the event.
	 *
	 * @param IRegistrationContext $context The app's registration context.
	 * @param string               $event   The pre-persist event class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function register(IRegistrationContext $context, string $event): void {
		foreach (self::LISTENERS as $listener) {
			$context->registerEventListener(event: $event, listener: $listener);
		}
	}//end register()
}//end class
