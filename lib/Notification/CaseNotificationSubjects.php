<?php

/**
 * Dossiq case notification subjects.
 *
 * The subject keys of the notifications about a case, its notes, its roles and its advice
 * requests. Notifier implements this interface, so `Notifier::SUBJECT_*` keeps resolving.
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
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Notification;

/**
 * Subject keys of case, note, role and advice notifications.
 *
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
 */
interface CaseNotificationSubjects {

	/**
	 * The subject key for an @mention in a note.
	 */
	public const SUBJECT_NOTE_MENTION = 'note_mention';

	/**
	 * The subject key a `notify` transition action dispatches.
	 */
	public const SUBJECT_CASE_STATUS_CHANGED = 'case_status_changed';

	/**
	 * The subject key a `notifyRole` automatic action dispatches.
	 */
	public const SUBJECT_CASE_ROLE_NOTIFIED = 'case_role_notified';

	/**
	 * The subject key MilestoneStallActs dispatches for a stalled milestone.
	 */
	public const SUBJECT_MILESTONE_BOTTLENECK = 'milestone_bottleneck';

	/**
	 * The subject key AdviceBottleneckSignal dispatches to a coordinator when
	 * advice requests pile up at one advisory body (dossiq#5293).
	 */
	public const SUBJECT_ADVICE_BOTTLENECK = 'advice_bottleneck';

	/**
	 * The subject key EmployeeComplaintAlert dispatches to the hr coordinator
	 * and the department head when an employee reaches the complaint threshold.
	 */
	public const SUBJECT_EMPLOYEE_COMPLAINT_THRESHOLD = 'employee_complaint_threshold';

	/**
	 * Advice was asked of the recipient. Two keys, one event: AdviceNotifier
	 * raises `advies_aangevraagd` on the status transition and
	 * `advice_requested` when the request object is created. Both are live
	 * senders, so both are rendered, and they read the same because they mean
	 * the same. Collapsing them into one key is a sender change, not a
	 * renderer change, and it belongs with whoever retires the duplicate.
	 */
	public const SUBJECT_ADVICE_REQUESTED_NL = 'advies_aangevraagd';

	/**
	 * Advice was asked of the recipient, raised at object creation.
	 *
	 * {@see self::SUBJECT_ADVICE_REQUESTED_NL} for why there are two.
	 */
	public const SUBJECT_ADVICE_REQUESTED = 'advice_requested';

	/**
	 * The advice the recipient asked for has come back.
	 */
	public const SUBJECT_ADVICE_RECEIVED = 'advies_ontvangen';

	/**
	 * An advice request the recipient owes an answer on is still open.
	 */
	public const SUBJECT_ADVICE_REMINDER = 'advies_herinnering';
}//end interface
