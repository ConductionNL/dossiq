<?php

/**
 * Dossiq listener slot (boot-time).
 *
 * One prioritised case listener subscription: the event, the listener and
 * where it sits, narrowed to the schemas its own guard accepts.
 *
 * @category AppInfo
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
 * @spec openspec/specs/case-priority/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

/**
 * The slot of one prioritised listener subscription.
 *
 * @spec openspec/specs/case-priority/spec.md
 */
final class ListenerSlot {
	/**
	 * Constructor.
	 *
	 * @param string                    $event    OpenRegister event class name.
	 * @param string                    $listener Listener class name.
	 * @param int                       $priority Dispatcher priority, as the listener had before.
	 * @param array<string,string>|null $schemas  Setting key => slug of each schema the listener's own
	 *                                            guard accepts (default: the case schema); null
	 *                                            subscribes it unfiltered, in the same slot.
	 */
	public function __construct(
		public readonly string $event,
		public readonly string $listener,
		public readonly int $priority,
		public readonly ?array $schemas=PrioritisedSubscription::CASE,
	) {
	}//end __construct()
}//end class
