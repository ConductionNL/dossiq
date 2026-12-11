<?php

/**
 * What a saved ZRC create does beside its own save (related zaken, status and result effects, the DRC link of a join).
 *
 * Split out of {@see \OCA\Dossiq\Controller\ZrcController} with
 * {@see ZrcCreate} (method-decomposition slice 8zr5): a created zaak routes
 * its inbound relevanteAndereZaken through the guarded relation service and
 * answers them, a status or resultaat applies its effect on its zaak, and a
 * created zaak-document join gets its DRC objectinformatieobject and its file
 * moved into the case. Bodies moved unchanged.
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

use OCA\Dossiq\Controller\ZrcCreateRun;
use OCA\Dossiq\Kernel\Contracts\DocumentJoinHomingInterface;
use OCA\Dossiq\Kernel\Contracts\ZrcStatusEffectsInterface;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The side effects of a saved ZRC create.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZrcCreateEffects {

	/**
	 * Constructor.
	 *
	 * @param ZrcRelatedCases             $relatedCases  The zaak's relevanteAndereZaken, both ways.
	 * @param ZrcDocumentLinkSync         $documentLinks The DRC side of a zaak-document join.
	 * @param ZrcStatusEffectsInterface   $statusEffects What a new status or resultaat does to its zaak.
	 * @param DocumentJoinHomingInterface $joinHoming    Moves a joined file into its case.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly ZrcRelatedCases $relatedCases,
		private readonly ZrcDocumentLinkSync $documentLinks,
		private readonly ZrcStatusEffectsInterface $statusEffects,
		private readonly DocumentJoinHomingInterface $joinHoming,
	) {
	}//end __construct()

	/**
	 * The side effects of a saved create: related zaken, status and result effects.
	 *
	 * @param ZrcCreateRun $create     The resource and the body as received.
	 * @param string       $objectUuid The saved object.
	 * @param array        $objectData The saved object.
	 *
	 * @return JSONResponse|null A refusal of the related zaken, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function afterSave(ZrcCreateRun $create, string $objectUuid, array $objectData): ?JSONResponse {
		// Related-case-linking: a relation URL that does not resolve to a local
		// case is rejected with the standard ZGW validation error shape.
		if ($create->resource === 'zaken') {
			return $this->relatedCases->applyInboundRelevanteAndereCases(caseUuid: $objectUuid, body: $create->originalBody);
		}

		if ($create->resource === 'statussen') {
			$this->statusEffects->applyStatusEffect(body: $create->originalBody, objectData: $objectData);
		}

		// Zrc-021: a resultaat derives archiefactiedatum and archiefnominatie on its zaak.
		if ($create->resource === 'resultaten') {
			$this->statusEffects->applyResultEffect(body: $create->originalBody);
		}

		return null;
	}//end afterSave()

	/**
	 * The relevanteAndereZaken a created zaak answers: always an array, empty when it names none.
	 *
	 * @param array $mapped The outbound-mapped zaak.
	 *
	 * @return array
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function relatedOf(array $mapped): array {
		return $this->relatedCases->buildRelevanteAndereCases(caseData: $mapped);
	}//end relatedOf()

	/**
	 * Create the DRC objectinformatieobject of a created join and home its file (zrc-005a).
	 *
	 * @param string $caseUrl The zaak the join names.
	 * @param mixed  $ioUrl   The informatieobject the join names.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function linkJoin(string $caseUrl, mixed $ioUrl): void {
		$this->documentLinks->syncCreateObjectInformatieObject(caseUrl: $caseUrl, ioUrl: $ioUrl);

		// Documents live on the case: the first join moves the file into the case.
		$this->joinHoming->home(caseUrl: $caseUrl, informatieobjectUrl: (string)$ioUrl);
	}//end linkJoin()
}//end class
