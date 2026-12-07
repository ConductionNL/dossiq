<?php

/**
 * What a case type sends on a reached message moment: its own templates, else the instance text.
 *
 * {@see \OCA\Dossiq\BackgroundJob\MessageMomentJob} asks this for the case
 * type's active templates on the moment (on any channel). When there are none,
 * it asks for the instance text ({@see InstanceNoticeFallback}), which goes out
 * only on a moment the case type declares (DECISION 2026-12-07T04:26:23Z,
 * option (a)).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use OCA\Dossiq\Kernel\Contracts\EmailTemplateServiceInterface;

/**
 * The templates on a moment, and the instance text when there are none.
 *
 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */
class MomentTemplates {

	/**
	 * Constructor.
	 *
	 * @param EmailTemplateServiceInterface $templates The case type's active templates.
	 * @param InstanceNoticeFallback        $fallback  The instance text for a declared moment.
	 */
	public function __construct(
		private readonly EmailTemplateServiceInterface $templates,
		private readonly InstanceNoticeFallback $fallback,
	) {
	}//end __construct()

	/**
	 * The case type's active templates on this moment, on any channel, each with its `id`.
	 *
	 * @param string $caseTypeId The case type.
	 * @param string $moment     The moment.
	 *
	 * @return array<int, array<string, mixed>> The templates.
	 *
	 * @spec openspec/specs/case-types/spec.md#requirement-a-message-template-goes-out-on-its-moment
	 */
	public function onMoment(string $caseTypeId, string $moment): array {
		$onMoment = [];
		foreach ($this->templates->listTemplates(caseTypeId: $caseTypeId) as $template) {
			$id = (string)($template['id'] ?? ($template['@self']['id'] ?? ''));
			if ($id === '' || (string)($template['moment'] ?? '') !== $moment) {
				continue;
			}

			$template['id'] = $id;
			$onMoment[]     = $template;
		}

		return $onMoment;
	}//end onMoment()

	/**
	 * Send the instance text for a moment the case type has no template on.
	 *
	 * @param array<string, mixed> $case       The case.
	 * @param string               $moment     The moment.
	 * @param string               $occurrence The occurrence.
	 *
	 * @return boolean TRUE when it was sent (now or before).
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	public function sendInstanceText(array $case, string $moment, string $occurrence): bool {
		return $this->fallback->send(case: $case, moment: $moment, occurrence: $occurrence);
	}//end sendInstanceText()
}//end class
