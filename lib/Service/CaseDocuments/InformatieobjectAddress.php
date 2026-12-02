<?php

/**
 * Dossiq Informatieobject Address
 *
 * The absolute address of an informatieobject, for the `document` URI a case
 * document link names.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Service\SettingsService;
use OCP\IURLGenerator;

/**
 * An informatieobject's OpenRegister address, ending in its id.
 *
 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
 */
class InformatieobjectAddress {

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The register and schema configuration.
	 * @param IURLGenerator $urls Builds absolute addresses.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly IURLGenerator $urls,
	) {
	}//end __construct()

	/**
	 * The absolute address of one informatieobject.
	 *
	 * @param string $id The informatieobject id.
	 *
	 * @return string The address, or '' for an empty id.
	 *
	 * @spec openspec/changes/inbound-mail-files-the-message-on-its-case/tasks.md
	 */
	public function forId(string $id): string {
		if ($id === '') {
			return '';
		}

		return $this->urls->linkToRouteAbsolute(
			'openregister.objects.show',
			[
				'register' => $this->settingsService->getConfigValue(key: 'register'),
				'schema' => $this->settingsService->getConfigValue(key: 'dossier_informatieobject_schema'),
				'id' => $id,
			]
		);
	}//end forId()
}//end class
