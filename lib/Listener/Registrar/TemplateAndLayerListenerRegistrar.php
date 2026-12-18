<?php

/**
 * Dossiq email template and map layer listener registrar.
 *
 * Two object-lifecycle listeners that belong to no subsystem registrar: the
 * email template version stamp (before a save) and the map layer host check
 * (after a save). Wired by {@see ObjectListenerRegistrar}, each at its own
 * point in that registrar's order.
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Registrar;

use OCA\Dossiq\Listener\EmailTemplateVersionListener;
use OCA\Dossiq\Listener\MapLayerHostListener;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Registers the email template version and map layer host listeners.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class TemplateAndLayerListenerRegistrar {

	/**
	 * Register the email template version listener on create and update.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function registerEmailTemplateVersion(IRegistrationContext $context): void {
		foreach ([ObjectCreatingEvent::class, ObjectUpdatingEvent::class] as $templateEvent) {
			(new PreSaveBlock())->register(
				context: $context,
				event: $templateEvent,
				listener: EmailTemplateVersionListener::class
			);
		}
	}//end registerEmailTemplateVersion()

	/**
	 * Register the map layer host listener on create and update.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/gis-integration/spec.md
	 */
	public function registerMapLayerHost(IRegistrationContext $context): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $layerEvent) {
			$context->registerEventListener(
				event: $layerEvent,
				listener: MapLayerHostListener::class
			);
		}
	}//end registerMapLayerHost()
}//end class
