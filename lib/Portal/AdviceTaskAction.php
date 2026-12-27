<?php

/**
 * The portal action an advisory body answers its advice task with.
 *
 * Change advice-onto-task, task 4.5b (design D7, REQ-ADV-TASK-08).
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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
 * @spec openspec/changes/advice-onto-task/design.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Portal;

use OCA\Dossiq\Service\Advice\AdvicePortalParty;

/**
 * The advisory body's portal account answers the advice task it is assigned.
 *
 * An endpoint action, not a flat write, as the inspector's checklist action
 * is: the task names this action in `metadata.completeVia`, portaliq's task
 * list opens this form with the task uuid preset under `taskField`, and
 * dossiq checks the subject against the task's stored party reference before
 * the task is completed ({@see \OCA\Dossiq\Service\Advice\ExternalAdviceCompletion}).
 *
 * @spec openspec/changes/advice-onto-task/design.md
 */
final class AdviceTaskAction {

	/**
	 * The action, as the supplier contribution lists it.
	 *
	 * @var array<string, mixed>
	 */
	public const DEFINITION = [
		'id' => AdvicePortalParty::ACTION,
		'label' => 'Advies geven',
		'endpoint' => '/index.php/apps/dossiq/api/portal/advies/antwoord',
		'method' => 'POST',
		'taskField' => 'taskId',
		'minTrust' => 'low',
		'fields' => ['conclusion', 'comment'],
		'requiredFields' => ['conclusion'],
		'files' => [
			'field' => AdvicePortalParty::DOCUMENT_FIELD,
			'max' => 1,
			'maxBytes' => AdvicePortalParty::DOCUMENT_MAX_BYTES,
			'label' => 'Adviesdocument (PDF)',
		],
		'fieldConfigs' => [
			'conclusion' => [
				'label' => 'Advies',
				'options' => [
					'positive' => 'Positief',
					'positief_with_terms' => 'Positief met voorwaarden',
					'negative' => 'Negatief',
					'non_from_application' => 'Niet van toepassing',
				],
			],
			'comment' => ['label' => 'Toelichting', 'size' => 'large', 'maxLength' => 4000],
		],
		'submitLabel' => 'Advies versturen',
		'successMessage' => 'Wij hebben uw advies ontvangen.',
	];
}//end class
