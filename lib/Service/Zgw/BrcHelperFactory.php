<?php

/**
 * Dossiq BrcHelperFactory
 *
 * @category  Service
 * @package   OCA\Dossiq\Service\Zgw
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Kernel\Contracts\BrcCrossRegisterSyncInterface;
use OCA\Dossiq\Kernel\Contracts\BrcDocumentLinkHandlerInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use Psr\Log\LoggerInterface;

/**
 * Builds the BRC helpers the ZGW controllers use, so the controllers name
 * the helpers' contracts rather than their implementations.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec exclude Structural factory, no functional requirement.
 */
final class BrcHelperFactory {
	/**
	 * The BRC cross-register sync.
	 *
	 * @param ZgwServiceInterface      $zgwService      The ZGW service.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param LoggerInterface          $logger          Where a failed sync is written.
	 * @param OpenRegisterBridge       $openRegister    Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @return BrcCrossRegisterSyncInterface
	 *
	 * @spec exclude Structural factory, no functional requirement.
	 */
	public function brcCrossRegisterSync(
		ZgwServiceInterface $zgwService,
		SettingsServiceInterface $settingsService,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	): BrcCrossRegisterSyncInterface {
		return new BrcCrossRegisterSync(
			zgwService: $zgwService,
			settingsService: $settingsService,
			logger: $logger,
			openRegister: $openRegister
		);
	}//end brcCrossRegisterSync()

	/**
	 * The BRC document-link handler.
	 *
	 * @param ZgwServiceInterface           $zgwService The ZGW service.
	 * @param BrcCrossRegisterSyncInterface $sync       The cross-register sync.
	 * @param LoggerInterface               $logger     Where a failure is written.
	 * @param OpenRegisterBridge            $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @return BrcDocumentLinkHandlerInterface
	 *
	 * @spec exclude Structural factory, no functional requirement.
	 */
	public function brcDocumentLinkHandler(
		ZgwServiceInterface $zgwService,
		BrcCrossRegisterSyncInterface $sync,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	): BrcDocumentLinkHandlerInterface {
		return new BrcDocumentLinkHandler(zgwService: $zgwService, sync: $sync, logger: $logger, openRegister: $openRegister);
	}//end brcDocumentLinkHandler()
}//end class
