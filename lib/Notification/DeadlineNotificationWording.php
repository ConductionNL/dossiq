<?php

/**
 * Dossiq deadline notification wording.
 *
 * The [subject, message] pairs of the Woo, case term and permit deadline
 * notifications, split out of {@see Notifier} so that class stays within the
 * complexity budget. Pure wording: no lookups, no state.
 *
 * @category Notification
 * @package  OCA\Dossiq\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
 */

declare(strict_types=1);

namespace OCA\Dossiq\Notification;

/**
 * Words the deadline notifications.
 *
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
 */
final class DeadlineNotificationWording {

	/**
	 * The two Woo deadline wordings.
	 *
	 * The Woo keys carry `daysRemaining`; the permit keys carry only the case,
	 * because the retired DSO timer decided the tier itself and sent the tier rather
	 * than the count. So the Woo warning names a number and the permit warning
	 * does not, which is the honest split: inventing a count the sender never
	 * measured would read as precision the notification does not have.
	 *
	 * @param NotificationText $text The notification being worded (`caseId`, `daysRemaining`).
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	public function woo(NotificationText $text): array {
		$l = $text->l;
		if ($text->subjectKey === Notifier::SUBJECT_WOO_DEADLINE_OVERDUE) {
			return [
				$l->t('A Woo deadline has passed'),
				$l->t('The legal term has run out. Decide on this request now.'),
			];
		}

		$daysRemaining = (int)($text->parameters['daysRemaining'] ?? 0);
		$subject = $l->t('A Woo request is nearing its deadline');
		if ($daysRemaining > 0) {
			return [
				$subject,
				$l->t('Days left to decide: %s. Open the request.', [$daysRemaining]),
			];
		}

		return [$subject, $l->t('Open the request and plan the decision.')];
	}//end woo()

	/**
	 * The two case term wordings.
	 *
	 * @param NotificationText $text The notification being worded (`caseId`, `daysRemaining`).
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	public function term(NotificationText $text): array {
		$l = $text->l;
		if ($text->subjectKey === Notifier::SUBJECT_TERM_EXCEEDED) {
			return [
				$l->t('A case deadline has passed'),
				$l->t('The legal term has run out. Decide on this case now.'),
			];
		}

		return [
			$l->t('A case is nearing its deadline'),
			$l->t('Days left to decide: %s. Open the case.', [(int)($text->parameters['daysRemaining'] ?? 0)]),
		];
	}//end term()

	/**
	 * The three permit deadline wordings; the permit keys carry the tier, not a count.
	 *
	 * @param string     $subjectKey The subject key being rendered.
	 * @param \OCP\IL10N $l          The recipient-language localisation.
	 *
	 * @return array{0:string,1:string} The [subject, message] pair.
	 *
	 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md#REQ-W2L-005
	 */
	public function permit(string $subjectKey, \OCP\IL10N $l): array {
		if ($subjectKey === Notifier::SUBJECT_DSO_DEADLINE_OVERDUE) {
			return [
				$l->t('A permit deadline has passed'),
				$l->t('The legal term has run out. Decide on this case now.'),
			];
		}

		if ($subjectKey === Notifier::SUBJECT_DSO_DEADLINE_CRITICAL) {
			return [
				$l->t('A permit deadline is close'),
				$l->t('Little time is left. Open the case and decide.'),
			];
		}

		return [
			$l->t('A permit case is nearing its deadline'),
			$l->t('Open the case and plan the decision.'),
		];
	}//end permit()
}//end class
