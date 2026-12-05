<?php

/**
 * The acts of the Documenten API, built once over one set of object calls.
 *
 * Split out of {@see \OCA\Dossiq\Controller\DrcController}: its constructor
 * built seven helpers (create, update, removal, locks, the upload in parts,
 * the download and the reference rules) over one MappedObjectCalls, which
 * coupled the controller to every one of them. They are built here, the same
 * way and in the same order, and the controller reaches each through this
 * holder.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\ZgwDocumentServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwMappingServiceInterface;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCA\Dossiq\Service\Settings\OpenRegisterBridge;
use OCA\Dossiq\Service\Zgw\MappedObjectCalls;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Holds the Documenten API's act helpers, all sharing one MappedObjectCalls.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class DrcDocumentActs {

	/**
	 * Refuses a delete a document's references forbid, and keeps its usage rights in step.
	 *
	 * @var DocumentReferenceRules
	 */
	private readonly DocumentReferenceRules $referenceRules;

	/**
	 * Locks and unlocks a document.
	 *
	 * @var DrcDocumentLocks
	 */
	private readonly DrcDocumentLocks $locks;

	/**
	 * Runs a PUT or PATCH of a document.
	 *
	 * @var DrcDocumentUpdate
	 */
	private readonly DrcDocumentUpdate $update;

	/**
	 * Receives a document's content in parts and lists the parts it waits for.
	 *
	 * @var DrcChunkedUpload
	 */
	private readonly DrcChunkedUpload $chunkedUpload;

	/**
	 * Creates a document from a validated ZGW body.
	 *
	 * @var DrcDocumentCreate
	 */
	private readonly DrcDocumentCreate $create;

	/**
	 * Deletes a document or a usage right and cleans up what it leaves behind.
	 *
	 * @var DrcDocumentRemoval
	 */
	private readonly DrcDocumentRemoval $removal;

	/**
	 * Answers a document's stored file.
	 *
	 * @var DrcDocumentDownload
	 */
	private readonly DrcDocumentDownload $download;

	/**
	 * Constructor: builds every helper over one MappedObjectCalls.
	 *
	 * @param ZgwServiceInterface         $zgwService The shared ZGW service.
	 * @param IRequest                    $request    The incoming request.
	 * @param IL10N                       $l10n       The localization service.
	 * @param ZgwDocumentServiceInterface $documents  Stores and reads the document files.
	 * @param ZgwMappingServiceInterface  $mappings   The ZGW mapping configurations, by resource key.
	 * @param LoggerInterface             $logger     Where a failure is written.
	 * @param OpenRegisterBridge $openRegister Reaches OpenRegister's object store (null without OpenRegister).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		ZgwServiceInterface $zgwService,
		IRequest $request,
		IL10N $l10n,
		ZgwDocumentServiceInterface $documents,
		ZgwMappingServiceInterface $mappings,
		LoggerInterface $logger,
		OpenRegisterBridge $openRegister,
	) {
		$objects              = new MappedObjectCalls();
		$this->referenceRules = new DocumentReferenceRules(
			zgwService: $zgwService,
			l10n: $l10n,
			objects: $objects,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->locks          = new DrcDocumentLocks(zgwService: $zgwService, request: $request, l10n: $l10n, objects: $objects, logger: $logger);
		$this->update         = new DrcDocumentUpdate(
			zgwService: $zgwService,
			documents: $documents,
			request: $request,
			l10n: $l10n,
			objects: $objects,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->chunkedUpload  = new DrcChunkedUpload(
			zgwService: $zgwService,
			documents: $documents,
			request: $request,
			l10n: $l10n,
			objects: $objects,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->create         = new DrcDocumentCreate(
			zgwService: $zgwService,
			documents: $documents,
			request: $request,
			objects: $objects,
			chunkedUpload: $this->chunkedUpload,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->removal        = new DrcDocumentRemoval(
			zgwService: $zgwService,
			documents: $documents,
			request: $request,
			referenceRules: $this->referenceRules,
			objects: $objects,
			logger: $logger,
			openRegister: $openRegister
		);
		$this->download       = new DrcDocumentDownload(
			zgwService: $zgwService,
			documents: $documents,
			l10n: $l10n,
			objects: $objects,
			mappings: $mappings,
			logger: $logger,
			openRegister: $openRegister
		);
	}//end __construct()

	/**
	 * The reference rules of a document.
	 *
	 * @return DocumentReferenceRules
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function referenceRules(): DocumentReferenceRules {
		return $this->referenceRules;
	}//end referenceRules()

	/**
	 * The lock and unlock of a document.
	 *
	 * @return DrcDocumentLocks
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function locks(): DrcDocumentLocks {
		return $this->locks;
	}//end locks()

	/**
	 * The PUT and PATCH of a document.
	 *
	 * @return DrcDocumentUpdate
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function update(): DrcDocumentUpdate {
		return $this->update;
	}//end update()

	/**
	 * The upload of a document's content in parts.
	 *
	 * @return DrcChunkedUpload
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function chunkedUpload(): DrcChunkedUpload {
		return $this->chunkedUpload;
	}//end chunkedUpload()

	/**
	 * The create of a document.
	 *
	 * @return DrcDocumentCreate
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function create(): DrcDocumentCreate {
		return $this->create;
	}//end create()

	/**
	 * The delete of a document or a usage right.
	 *
	 * @return DrcDocumentRemoval
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function removal(): DrcDocumentRemoval {
		return $this->removal;
	}//end removal()

	/**
	 * The download of a document's stored file.
	 *
	 * @return DrcDocumentDownload
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function download(): DrcDocumentDownload {
		return $this->download;
	}//end download()
}//end class
