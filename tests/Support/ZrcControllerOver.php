<?php

/**
 * Builds a ZrcController over the services its parts take, as the container builds it.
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

use OCA\Dossiq\Controller\Support\ZrcCaseParts;
use OCA\Dossiq\Controller\Support\ZrcWriteParts;
use OCA\Dossiq\Controller\ZrcController;
use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * The controller takes its write parts from the container; a test hands the services in one call.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
final class ZrcControllerOver {
	/**
	 * A ZrcController whose case and write parts are built over the given services.
	 *
	 * @param IRequest                     $request             The request.
	 * @param ZgwServiceInterface          $zgwService          The ZGW service.
	 * @param IL10N                        $l10n                The localization service.
	 * @param CaseRelationServiceInterface $caseRelationService The case relation service.
	 * @param ZrcStatusEffectsInterface    $statusEffects       What a new status or resultaat does to its zaak.
	 * @param DocumentJoinHomingInterface  $joinHoming          The document join homing.
	 * @param ZgwMappingServiceInterface   $mappings            The ZGW mapping configurations.
	 * @param LoggerInterface              $logger              The logger.
	 * @param OpenRegisterBridge           $openRegister        The OpenRegister bridge.
	 *
	 * @return ZrcController
	 */
	public static function build(
		IRequest $request,
		ZgwServiceInterface $zgwService,
		IL10N $l10n,
		CaseRelationServiceInterface $caseRelationService,
		ZrcStatusEffectsInterface $statusEffects,
		DocumentJoinHomingInterface $joinHoming,
		ZgwMappingServiceInterface $mappings,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	): ZrcController {
		$caseParts = new ZrcCaseParts(
			zgwService: $zgwService,
			request: $request,
			l10n: $l10n,
			caseRelationService: $caseRelationService,
			mappings: $mappings,
			logger: $logger,
			openRegister: $openRegister
		);

		return new ZrcController(
			request: $request,
			zgwService: $zgwService,
			writeParts: new ZrcWriteParts(caseParts: $caseParts, statusEffects: $statusEffects, joinHoming: $joinHoming),
			logger: $logger,
			openRegister: $openRegister
		);
	}//end build()
}//end class
