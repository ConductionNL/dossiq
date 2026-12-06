<?php

/**
 * The ZRC write paths (create, update and patch, delete), built on first use.
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController} (method-decomposition 8zc1),
 * beside {@see ZrcCaseParts}: the paths that change a zaak or a sub-resource are
 * built here, once per controller, on the same case parts the read routes use,
 * so the relevanteAndereZaken mapping and the DRC document links stay one
 * instance per controller. The scope check the create checks and the delete
 * route share is written here once.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Builds and keeps the paths that change a zaak or one of its sub-resources.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcWriteParts {

	/**
	 * The resolver for the parent zaak's state, built on first use.
	 *
	 * @var ZgwParentStateResolver|null
	 */
	private ?ZgwParentStateResolver $parentState = null;

	/**
	 * The DRC document links, built on first use.
	 *
	 * @var ZrcDocumentLinkSync|null
	 */
	private ?ZrcDocumentLinkSync $documentLinks = null;

	/**
	 * The update and patch path after its refusals, built on first use.
	 *
	 * @var ZrcUpdate|null
	 */
	private ?ZrcUpdate $updatePath = null;

	/**
	 * The delete path of a zaak or a zaak sub-resource, built on first use.
	 *
	 * @var ZrcDestroy|null
	 */
	private ?ZrcDestroy $destroyPath = null;

	/**
	 * The checks a create passes before its save, built on first use.
	 *
	 * @var ZrcCreateChecks|null
	 */
	private ?ZrcCreateChecks $createChecks = null;

	/**
	 * The create path after its refusals, built on first use.
	 *
	 * @var ZrcCreate|null
	 */
	private ?ZrcCreate $createPath = null;

	/**
	 * Constructor.
	 *
	 * @param ZrcCaseParts                $caseParts     The case parts the read routes use, with the ZGW service and request.
	 * @param ZrcStatusEffectsInterface   $statusEffects The status side effects.
	 * @param DocumentJoinHomingInterface $joinHoming    The document join homing rule.
	 */
	public function __construct(
		private readonly ZrcCaseParts $caseParts,
		private readonly ZrcStatusEffectsInterface $statusEffects,
		private readonly DocumentJoinHomingInterface $joinHoming,
	) {
	}//end __construct()

	/**
	 * The update and patch path.
	 *
	 * @return ZrcUpdate
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function updatePath(): ZrcUpdate {
		return $this->updatePath ??= new ZrcUpdate(
			zgwService: $this->caseParts->zgwService,
			request: $this->caseParts->request,
			relatedCases: $this->caseParts->relatedCases(),
			parentState: $this->parentState(),
			logger: $this->caseParts->logger,
			openRegister: $this->caseParts->openRegister
		);
	}//end updatePath()

	/**
	 * The delete path.
	 *
	 * @return ZrcDestroy
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function destroyPath(): ZrcDestroy {
		return $this->destroyPath ??= new ZrcDestroy(
			zgwService: $this->caseParts->zgwService,
			request: $this->caseParts->request,
			documentLinks: $this->documentLinks(),
			caseRemoval: $this->caseRemoval(),
			parentState: $this->parentState(),
			logger: $this->caseParts->logger,
			openRegister: $this->caseParts->openRegister
		);
	}//end destroyPath()

	/**
	 * The checks a create passes before its save.
	 *
	 * @return ZrcCreateChecks
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createChecks(): ZrcCreateChecks {
		return $this->createChecks ??= new ZrcCreateChecks(
			zgwService: $this->caseParts->zgwService,
			statusEffects: $this->statusEffects,
			joinHoming: $this->joinHoming,
			scopeDenial: fn (string $scope): ?JSONResponse => $this->scopeDenial(scope: $scope),
			parentState: $this->parentState(),
			openRegister: $this->caseParts->openRegister
		);
	}//end createChecks()

	/**
	 * The create path.
	 *
	 * @return ZrcCreate
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createPath(): ZrcCreate {
		return $this->createPath ??= new ZrcCreate(
			zgwService: $this->caseParts->zgwService,
			request: $this->caseParts->request,
			checks: $this->createChecks(),
			effects: new ZrcCreateEffects(
				relatedCases: $this->caseParts->relatedCases(),
				documentLinks: $this->documentLinks(),
				statusEffects: $this->statusEffects,
				joinHoming: $this->joinHoming
			),
			logger: $this->caseParts->logger,
			openRegister: $this->caseParts->openRegister
		);
	}//end createPath()

	/**
	 * The forbidden answer when the consumer lacks a ZRC scope, else null.
	 *
	 * @param string $scope The ZRC scope the route needs.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function scopeDenial(string $scope): ?JSONResponse {
		if ($this->caseParts->zgwService->callerAuth()->hasScope($this->caseParts->request, 'zrc', $scope) === false) {
			return $this->caseParts->deniedResponse();
		}

		return null;
	}//end scopeDenial()

	/**
	 * The resolver for the parent zaak's state, built on first use.
	 *
	 * @return ZgwParentStateResolver
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function parentState(): ZgwParentStateResolver {
		return $this->parentState ??= new ZgwParentStateResolver(
			zgwMappingService: $this->caseParts->mappings,
			logger: $this->caseParts->logger
		);
	}//end parentState()

	/**
	 * The DRC document links.
	 *
	 * @return ZrcDocumentLinkSync
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function documentLinks(): ZrcDocumentLinkSync {
		return $this->documentLinks ??= new ZrcDocumentLinkSync(
			zgwService: $this->caseParts->zgwService,
			request: $this->caseParts->request,
			l10n: $this->caseParts->l10n,
			mappings: $this->caseParts->mappings,
			logger: $this->caseParts->logger,
			openRegister: $this->caseParts->openRegister
		);
	}//end documentLinks()

	/**
	 * A new zaak delete, for the destroy path that is built once.
	 *
	 * @return ZrcCaseRemoval
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function caseRemoval(): ZrcCaseRemoval {
		return new ZrcCaseRemoval(
			zgwService: $this->caseParts->zgwService,
			request: $this->caseParts->request,
			l10n: $this->caseParts->l10n,
			caseRelationService: $this->caseParts->caseRelationService,
			logger: $this->caseParts->logger
		);
	}//end caseRemoval()

	/**
	 * The parts that read or check one zaak, which these paths build on.
	 *
	 * @return ZrcCaseParts
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function caseParts(): ZrcCaseParts {
		return $this->caseParts;
	}//end caseParts()
}//end class
