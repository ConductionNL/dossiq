<?php

/**
 * Dossiq case type carry registrar.
 *
 * The pre-save listeners that copy what a case's case type declares onto the
 * case itself, in the fields their readers use: the portal theme, the
 * properties shown to the resident, the governance body a decision is taken
 * under, and the extension rule the deadline card reads. Wired by
 * {@see CaseTypeListenerRegistrar} per pre-persist event, in this order,
 * after its milestone cycle guard.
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
use OCA\Dossiq\Listener\CaseTypeExtensionStampListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listeners that carry case type fields onto a case, on one pre-persist event.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypeCarryRegistrar {

	/**
	 * The listeners, in the order they run.
	 *
	 * @var array<int, class-string>
	 */
	public const LISTENERS = [
		// The case type's portal theme, the field the portal's theme page reads it by.
		CasePortalThemeListener::class,
		// The properties the case type shows the resident, read by the portal's case page.
		CasePortalFactsListener::class,
		// The governance body a decision a flow raises about the case is decided under in decidiq.
		CaseGovernanceBodyListener::class,
		// The extension rule, the fields the deadline card reads to offer Extend (CM-06e/06f).
		CaseTypeExtensionStampListener::class,
	];

	/**
	 * Register every carry listener on the event.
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
			(new PreSaveBlock())->register(context: $context, event: $event, listener: $listener);
		}
	}//end register()
}//end class
