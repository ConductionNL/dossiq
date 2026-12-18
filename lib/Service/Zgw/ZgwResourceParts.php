<?php

/**
 * The parts behind the five ZGW resource operations, each built on first use.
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
 * Builds the lister, the reader, the writer, the stored-object reader and the deleter of a
 * ZGW resource once, so a create and its store share one inbound and outbound mapping.
 *
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */
class ZgwResourceParts {

	/**
	 * The parts, by name, each built on first use.
	 *
	 * @var array<string, object>
	 */
	private array $parts = [];

	/**
	 * Constructor.
	 *
	 * @param ZgwService                   $zgw           The ZGW service the parts map and answer through
	 * @param ZgwPaginationHelper          $pagination    Pages a list
	 * @param ZgwBusinessRulesService      $rules         The business rules of a write
	 * @param object|null                  $objectService The OpenRegister ObjectService; null when it is not installed
	 * @param LoggerInterface              $logger        Logs a failed read or write
	 */
	public function __construct(
		private readonly ZgwService $zgw,
		private readonly ZgwPaginationHelper $pagination,
		private readonly ZgwBusinessRulesService $rules,
		private readonly ?object $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The lister of one page of a resource.
	 *
	 * @return ZgwResourceList
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function lister(): ZgwResourceList {
		return ($this->parts['list'] ??= new ZgwResourceList(
			zgw: $this->zgw,
			pagination: $this->pagination,
			objectService: $this->objectService,
			logger: $this->logger
		));
	}//end lister()

	/**
	 * The reader of one object of a resource.
	 *
	 * @return ZgwResourceShow
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function reader(): ZgwResourceShow {
		return ($this->parts['show'] ??= new ZgwResourceShow(zgw: $this->zgw, objectService: $this->objectService, logger: $this->logger));
	}//end reader()

	/**
	 * The create and update of one object.
	 *
	 * @return ZgwResourceWrite
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function writer(): ZgwResourceWrite {
		if (isset($this->parts['write']) === false) {
			$mapping = new ZgwWriteMapping(zgw: $this->zgw);
			$this->parts['write'] = new ZgwResourceWrite(
				zgw: $this->zgw,
				rules: $this->writeRules(),
				mapping: $mapping,
				store: new ZgwWriteStore(zgw: $this->zgw, mapping: $mapping, objectService: $this->objectService, logger: $this->logger),
				logger: $this->logger
			);
		}

		return $this->parts['write'];
	}//end writer()

	/**
	 * The reader of the stored object an update or delete acts on.
	 *
	 * @return ZgwStoredObject
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function storedObject(): ZgwStoredObject {
		return ($this->parts['stored'] ??= new ZgwStoredObject(zgw: $this->zgw, objectService: $this->objectService));
	}//end storedObject()

	/**
	 * The delete of one stored object.
	 *
	 * @return ZgwResourceDestroy
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function destroyer(): ZgwResourceDestroy {
		return ($this->parts['destroy'] ??= new ZgwResourceDestroy(zgw: $this->zgw, rules: $this->writeRules(), objectService: $this->objectService));
	}//end destroyer()

	/**
	 * The business rules every ZGW write is checked against.
	 *
	 * @return ZgwBusinessRulesService
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function rules(): ZgwBusinessRulesService {
		return $this->rules;
	}//end rules()

	/**
	 * The business rules of a write, shared by the writer and the deleter.
	 *
	 * @return ZgwWriteRules
	 */
	private function writeRules(): ZgwWriteRules {
		return ($this->parts['rules'] ??= new ZgwWriteRules(zgw: $this->zgw, rules: $this->rules, objectService: $this->objectService));
	}//end writeRules()
}//end class
