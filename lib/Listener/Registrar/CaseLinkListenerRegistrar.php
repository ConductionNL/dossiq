<?php

/**
 * Dossiq case link listener registrar.
 *
 * Registers the listener that applies the configured link marker rules after
 * an object is created or updated. One registrar per capability (ADR-118): the
 * rules are configuration, so no procedure gets a registrar of its own.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\Listener\Registrar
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
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\CaseMailConnectedListener;
use OCA\Dossiq\Listener\LinkMarkerListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the link marker listener and the listener that files a connected mail.
 *
 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-a-marker-rule-derives-a-flag-on-the-referenced-object-req-lcr-4
 */
class CaseLinkListenerRegistrar {
	/**
	 * Register the listener on both post-persist events.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-linked-case-with-a-role/specs/linked-case-with-a-role/spec.md#requirement-a-marker-rule-derives-a-flag-on-the-referenced-object-req-lcr-4
	 */
	public function register(IRegistrationContext $context): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $event) {
			$context->registerEventListener(event: $event, listener: LinkMarkerListener::class);
		}

		// A mail connected to a case from Nextcloud Mail is filed on it, after the save.
		$context->registerEventListener(event: ObjectUpdatedEvent::class, listener: CaseMailConnectedListener::class);
	}//end register()
}//end class
