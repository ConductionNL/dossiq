<?php

/**
 * Builds the two Documenten API controllers over the services their helpers take, as the container builds them.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Support;

use OCA\Dossiq\Controller\DrcController;
use OCA\Dossiq\Controller\DrcFileController;
use OCA\Dossiq\Controller\Support\DrcDocumentDownload;
use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * A test hands the services in one call; the download the file controller takes from the container is built here.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
final class DrcControllers {
	/**
	 * A DrcController over the given services; the mappings are for the download only and are not used.
	 *
	 * @param string                      $appName      The app name.
	 * @param IRequest                    $request      The request.
	 * @param ZgwServiceInterface         $zgwService   The ZGW service.
	 * @param IL10N                       $l10n         The localization service.
	 * @param ZgwDocumentServiceInterface $documents    Stores and reads the document files.
	 * @param ZgwMappingServiceInterface  $mappings     The ZGW mapping configurations (not used by this controller).
	 * @param LoggerInterface             $logger       The logger.
	 * @param OpenRegisterBridge          $openRegister The OpenRegister bridge.
	 *
	 * @return DrcController
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 */
	public static function documents(
		string $appName,
		IRequest $request,
		ZgwServiceInterface $zgwService,
		IL10N $l10n,
		ZgwDocumentServiceInterface $documents,
		ZgwMappingServiceInterface $mappings,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	): DrcController {
		return new DrcController(
			appName: $appName,
			request: $request,
			zgwService: $zgwService,
			l10n: $l10n,
			documents: $documents,
			logger: $logger,
			openRegister: $openRegister
		);
	}//end documents()

	/**
	 * A DrcFileController over the given services, with the download built over the mappings.
	 *
	 * @param string                      $appName      The app name.
	 * @param IRequest                    $request      The request.
	 * @param ZgwServiceInterface         $zgwService   The ZGW service.
	 * @param IL10N                       $l10n         The localization service.
	 * @param ZgwDocumentServiceInterface $documents    Stores and reads the document files.
	 * @param ZgwMappingServiceInterface  $mappings     The ZGW mapping configurations.
	 * @param LoggerInterface             $logger       The logger.
	 * @param OpenRegisterBridge          $openRegister The OpenRegister bridge.
	 *
	 * @return DrcFileController
	 */
	public static function files(
		string $appName,
		IRequest $request,
		ZgwServiceInterface $zgwService,
		IL10N $l10n,
		ZgwDocumentServiceInterface $documents,
		ZgwMappingServiceInterface $mappings,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	): DrcFileController {
		return new DrcFileController(
			appName: $appName,
			request: $request,
			zgwService: $zgwService,
			l10n: $l10n,
			documents: $documents,
			download: new DrcDocumentDownload(
				zgwService: $zgwService,
				documents: $documents,
				l10n: $l10n,
				objects: new MappedObjectCalls(),
				mappings: $mappings,
				logger: $logger,
				openRegister: $openRegister
			),
			logger: $logger,
			openRegister: $openRegister
		);
	}//end files()
}//end class
