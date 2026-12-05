<?php

/**
 * The ZRC parts every zaak route reads through, built on first use.
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController} (method-decomposition 8zc1):
 * the controller built ten collaborators itself, which put its coupling at 21. The
 * parts that read or check one zaak (the body checks, the relevanteAndereZaken
 * mapping, who may read which zaak, the DRC document links and the zaak delete)
 * are built here, once per controller, and the forbidden answer they share is
 * written here once.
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

use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\ZgwParentStateResolver;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Builds and keeps the parts that read or check one zaak.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCaseParts {

	/**
	 * The zaak body checks, built on first use.
	 *
	 * @var ZrcCaseBodyChecks|null
	 */
	private ?ZrcCaseBodyChecks $bodyChecks = null;

	/**
	 * The relevanteAndereZaken mapping, built on first use.
	 *
	 * @var ZrcRelatedCases|null
	 */
	private ?ZrcRelatedCases $relatedCases = null;

	/**
	 * Who may read which zaak, built on first use.
	 *
	 * @var ZrcCaseReadAccess|null
	 */
	private ?ZrcCaseReadAccess $caseReadAccess = null;

	/**
	 * The DRC document links, built on first use.
	 *
	 * @var ZrcDocumentLinkSync|null
	 */
	private ?ZrcDocumentLinkSync $documentLinks = null;

	/**
	 * The permission denied answer, built on first use.
	 *
	 * @var ZrcPermissionDenied|null
	 */
	private ?ZrcPermissionDenied $permissionDenied = null;

	/**
	 * The resolver for the parent zaak's state, built on first use.
	 *
	 * @var ZgwParentStateResolver|null
	 */
	private ?ZgwParentStateResolver $parentState = null;

	/**
	 * Constructor.
	 *
	 * @param ZgwServiceInterface          $zgwService          The shared ZGW service (the write paths use it too).
	 * @param IRequest                     $request             The incoming request (the write paths use it too).
	 * @param IL10N                        $l10n                The localization service.
	 * @param CaseRelationServiceInterface $caseRelationService The guarded case relation service.
	 * @param ZgwMappingServiceInterface   $mappings            The ZGW mapping configurations, by resource key.
	 * @param LoggerInterface              $logger              Where a failure of a zaak part is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 */
	public function __construct(
		public readonly ZgwServiceInterface $zgwService,
		public readonly IRequest $request,
		private readonly IL10N $l10n,
		private readonly CaseRelationServiceInterface $caseRelationService,
		public readonly ZgwMappingServiceInterface $mappings,
		public readonly LoggerInterface $logger,
		public readonly OpenRegisterBridge $openRegister,
	) {
	}//end __construct()

	/**
	 * The uuid in the request path, else the injected one: a body "uuid" can override controller args.
	 *
	 * @param string $uuid The controller-injected uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function pathUuid(string $uuid): string {
		return (new ZgwRequestParts())->pathUuid(request: $this->request, uuid: $uuid);
	}//end pathUuid()

	/**
	 * The resolver for the parent zaak's state, built on first use.
	 *
	 * @return ZgwParentStateResolver
	 *
	 * @spec openspec/changes/zgw-service-split-by-concern/tasks.md
	 */
	public function parentState(): ZgwParentStateResolver {
		return $this->parentState ??= new ZgwParentStateResolver(
			zgwMappingService: $this->mappings,
			logger: $this->logger
		);
	}//end parentState()

	/**
	 * The zaak body checks.
	 *
	 * @return ZrcCaseBodyChecks
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function bodyChecks(): ZrcCaseBodyChecks {
		return $this->bodyChecks ??= new ZrcCaseBodyChecks(
			zgwService: $this->zgwService,
			request: $this->request,
			l10n: $this->l10n,
			mappings: $this->mappings,
			logger: $this->logger,
			openRegister: $this->openRegister
		);
	}//end bodyChecks()

	/**
	 * The relevanteAndereZaken mapping.
	 *
	 * @return ZrcRelatedCases
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function relatedCases(): ZrcRelatedCases {
		return $this->relatedCases ??= new ZrcRelatedCases(
			caseRelationService: $this->caseRelationService,
			zgwService: $this->zgwService,
			request: $this->request
		);
	}//end relatedCases()

	/**
	 * Who may read which zaak; a refusal is the shared forbidden answer.
	 *
	 * @return ZrcCaseReadAccess
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function caseReadAccess(): ZrcCaseReadAccess {
		return $this->caseReadAccess ??= new ZrcCaseReadAccess(
			zgwService: $this->zgwService,
			request: $this->request,
			denied: fn (): JSONResponse => $this->deniedResponse(),
			logger: $this->logger,
			openRegister: $this->openRegister
		);
	}//end caseReadAccess()

	/**
	 * The DRC document links.
	 *
	 * @return ZrcDocumentLinkSync
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function documentLinks(): ZrcDocumentLinkSync {
		return $this->documentLinks ??= new ZrcDocumentLinkSync(
			zgwService: $this->zgwService,
			request: $this->request,
			l10n: $this->l10n,
			mappings: $this->mappings,
			logger: $this->logger,
			openRegister: $this->openRegister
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
			zgwService: $this->zgwService,
			request: $this->request,
			l10n: $this->l10n,
			caseRelationService: $this->caseRelationService,
			logger: $this->logger
		);
	}//end caseRemoval()

	/**
	 * The 403 answer for a consumer that lacks a scope or may not read the zaak.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function deniedResponse(): JSONResponse {
		$this->permissionDenied ??= new ZrcPermissionDenied(l10n: $this->l10n);
		return $this->permissionDenied->response();
	}//end deniedResponse()
}//end class
