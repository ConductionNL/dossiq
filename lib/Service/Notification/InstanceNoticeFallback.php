<?php

/**
 * The instance text for a moment a case type declares but has no template for.
 *
 * A case type tells its applicant about a status change or a decision through
 * its own message template on that moment. Where it declares the moment in
 * `notificationMoments` and switched it on, but has no template, the
 * administrator's instance-wide notice text (the `status-changed` or
 * `decision-made` noticeTemplate row, 'Tekst per melding' on the General tab)
 * goes out instead.
 *
 * 🔑 NO MAIL WHERE NONE WENT BEFORE (DECISION 2026-12-07T04:26:23Z, option (a)).
 * A moment the case type did not declare, or declared and switched off, sends
 * nothing; so does one whose `automaticMessages` list leaves the text out. A
 * case type with its own template keeps it, because this class is only asked
 * when there is none.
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

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Service\CaseType\CaseTypeHandling;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\Transitions\CaseStatusStore;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends the instance text for a declared moment without a template.
 *
 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
 */
class InstanceNoticeFallback {

	/**
	 * The message moment, mapped onto the moment a case type declares and the instance text it sends.
	 *
	 * @var array<string, array{declared: string, template: string}>
	 */
	public const MOMENTS = [
		MessageMoments::STATUS_CHANGED => ['declared' => 'status-changed', 'template' => 'status-changed'],
		MessageMoments::DECISION_MADE  => ['declared' => 'case-decided', 'template' => 'decision-made'],
	];

	/**
	 * Constructor.
	 *
	 * @param CaseTypeResolverInterface $caseTypes The effective case type, parents included.
	 * @param ApplicantMessage          $messages  Checks the declaration and sends the message.
	 * @param CaseStatusStore           $statuses  Names the status the case moved to.
	 * @param LoggerInterface           $logger    Says why nothing went out.
	 */
	public function __construct(
		private readonly CaseTypeResolverInterface $caseTypes,
		private readonly ApplicantMessage $messages,
		private readonly CaseStatusStore $statuses,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Send the instance text for this moment, when the case type declares it.
	 *
	 * @param array<string, mixed> $case       The stored case.
	 * @param string               $moment     The message moment the save reached.
	 * @param string               $occurrence Tells this time from the next one.
	 *
	 * @return boolean TRUE when the instance text was sent (now or before).
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/burger-notifications/spec.md#requirement-a-declared-moment-without-a-case-type-template-gets-the-instance-text-req-ntx-002
	 */
	public function send(array $case, string $moment, string $occurrence): bool {
		$mapped = (self::MOMENTS[$moment] ?? null);
		$caseTypeId = (new ReferenceId())->idOf(value: ($case['caseType'] ?? null));
		if ($mapped === null || $caseTypeId === '') {
			return false;
		}

		$caseType = $this->caseTypeOf(caseTypeId: $caseTypeId);
		if ($this->messages->declares(caseType: $caseType, moment: $mapped['declared']) === false
			|| (new CaseTypeHandling())->sends(caseType: $caseType, message: $mapped['template']) === false
		) {
			// Not declared, switched off, or left out of an explicit
			// `automaticMessages` list: nothing goes out.
			return false;
		}

		$outcome = $this->messages->send(
			case: $case,
			caseType: $caseType,
			moment: $mapped['declared'],
			template: $mapped['template'],
			context: $this->contextFor(case: $case, moment: $moment, occurrence: $occurrence),
		);
		if (($outcome['sent'] ?? false) !== true) {
			$this->logger->info(
				'Dossiq message moment: the instance text was not sent',
				['moment' => $moment, 'reason' => (string)($outcome['reason'] ?? '')]
			);
			return false;
		}

		return true;
	}//end send()

	/**
	 * What the instance text needs beside the case number, and its once-key.
	 *
	 * @param array<string, mixed> $case       The stored case.
	 * @param string               $moment     The message moment.
	 * @param string               $occurrence The occurrence.
	 *
	 * @return array<string, mixed> The render context.
	 */
	private function contextFor(array $case, string $moment, string $occurrence): array {
		$context = [
			'subject' => trim((string)($case['title'] ?? '')),
			'dedupeKey' => 'message-moment:' . $moment . ':instance:' . (string)($case['id'] ?? ($case['uuid'] ?? '')) . ':' . $occurrence,
		];
		if ($moment === MessageMoments::STATUS_CHANGED) {
			$context['status'] = $this->statusNameOf(case: $case);
		}

		return $context;
	}//end contextFor()

	/**
	 * The name of the status the case is in, or ''.
	 *
	 * @param array<string, mixed> $case The stored case.
	 *
	 * @return string The status name.
	 */
	private function statusNameOf(array $case): string {
		$statusId = (new ReferenceId())->idOf(value: ($case['status'] ?? null));
		if ($statusId === '') {
			return '';
		}

		try {
			return $this->statuses->lookupStatusName(statusTypeId: $statusId);
		} catch (Throwable) {
			return '';
		}
	}//end statusNameOf()

	/**
	 * The effective case type, or [] when it cannot be read (which declares nothing).
	 *
	 * @param string $caseTypeId The case type.
	 *
	 * @return array<string, mixed> The case type row.
	 */
	private function caseTypeOf(string $caseTypeId): array {
		try {
			return $this->caseTypes->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq message moment: the case type could not be read', ['caseType' => $caseTypeId, 'error' => $e->getMessage()]);
			return [];
		}
	}//end caseTypeOf()
}//end class
