<?php

/**
 * Dossiq lifecycle registrar.
 *
 * Owns what this app hands to OpenRegister's lifecycle engine. Split out of
 * Application for the reason every registrar here is: the class references a
 * subsystem needs belong next to that subsystem, not on the bootstrap class.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Lifecycle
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Lifecycle;

use OCA\Dossiq\Listener\CaseMoveEffects;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the listener that follows a case's committed moves.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class LifecycleRegistrar {

	/**
	 * Register what the case lifecycle hands to OpenRegister.
	 *
	 * The `case` schema moves on OpenRegister's edges lifecycle
	 * (case-status-on-the-openregister-edges-lifecycle). OpenRegister resolves
	 * the edge guard and the stamp the schema names through the server
	 * container, which autowires them here; what this app registers itself is
	 * the listener that follows every committed move.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// The case's status moves on OpenRegister's edges lifecycle: after
		// every committed move OpenRegister fires this event, and the listener
		// records it, retimes the clocks and dispatches the actions
		// (case-status-on-the-openregister-edges-lifecycle D-3).
		$context->registerEventListener(event: ObjectTransitionedEvent::class, listener: CaseMoveEffects::class);
	}//end register()
}//end class
