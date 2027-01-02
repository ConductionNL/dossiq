<?php

/**
 * Builds the list, show, create, update and delete of a ZGW resource for one ZGW service.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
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

namespace OCA\Dossiq\Service\Zgw;

use OCA\Dossiq\Service\ZgwBusinessRulesService;
use OCA\Dossiq\Service\ZgwPaginationHelper;
use OCA\Dossiq\Service\ZgwService;
use Psr\Log\LoggerInterface;

/**
 * Holds what the resource operations are built from, so the ZGW service only hands over itself
 * and the object store. Built by the container; the decidiq besluit store and records stay null
 * when the container cannot build them (REQ-BRC-022, REQ-BRC-023).
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class ZgwResourceOperationsFactory {

	/**
	 * Constructor.
	 *
	 * @param ZgwPaginationHelper        $pagination     Wraps a page of results.
	 * @param ZgwBusinessRulesService    $rules          The business rules every write is checked against.
	 * @param LoggerInterface            $logger         The logger.
	 * @param DecidiqDecisionStore|null  $besluitStore   Where a new besluit goes when decidiq carries it.
	 * @param DecidiqDecisionRecords|null $besluitRecords The besluiten decidiq holds, read before the local schema.
	 */
	public function __construct(
		private readonly ZgwPaginationHelper $pagination,
		private readonly ZgwBusinessRulesService $rules,
		private readonly LoggerInterface $logger,
		private readonly ?DecidiqDecisionStore $besluitStore = null,
		private readonly ?DecidiqDecisionRecords $besluitRecords = null,
	) {
	}//end __construct()

	/**
	 * The resource operations of one ZGW service over its object store.
	 *
	 * @param ZgwService  $zgw           The ZGW service the operations answer for.
	 * @param object|null $objectService OpenRegister's ObjectService, null without OpenRegister.
	 *
	 * @return ZgwResourceOperations
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function operationsFor(ZgwService $zgw, ?object $objectService): ZgwResourceOperations {
		return new ZgwResourceOperations(
			zgw: $zgw,
			parts: new ZgwResourceParts(
				zgw: $zgw,
				pagination: $this->pagination,
				rules: $this->rules,
				objectService: $objectService,
				logger: $this->logger
			),
			objectService: $objectService,
			besluitStore: $this->besluitStore,
			besluitRecords: $this->besluitRecords
		);
	}//end operationsFor()
}//end class
