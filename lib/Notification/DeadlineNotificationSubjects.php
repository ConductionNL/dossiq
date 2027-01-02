<?php

/**
 * Dossiq deadline notification subjects.
 *
 * The subject keys of the Woo and DSO decision-term notifications. Notifier implements
 * this interface, so `Notifier::SUBJECT_*` keeps resolving.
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
 * Subject keys of Woo and DSO deadline notifications.
 *
 * @spec openspec/specs/ncvue-w2-leaves-adoption/spec.md
 */
interface DeadlineNotificationSubjects {

	/**
	 * A Woo request is approaching its decision term.
	 */
	public const SUBJECT_WOO_DEADLINE_WARNING = 'woo_deadline_warning';

	/**
	 * A Woo request has run past its decision term.
	 */
	public const SUBJECT_WOO_DEADLINE_OVERDUE = 'woo_deadline_overdue';

	/**
	 * A permit case is approaching its decision term.
	 */
	public const SUBJECT_DSO_DEADLINE_WARNING = 'dso_deadline_warning';

	/**
	 * A permit case has little time left to decide.
	 */
	public const SUBJECT_DSO_DEADLINE_CRITICAL = 'dso_deadline_critical';

	/**
	 * A permit case has run past its decision term.
	 */
	public const SUBJECT_DSO_DEADLINE_OVERDUE = 'dso_deadline_overdue';

	/**
	 * A DSO verzoek carries an activity no case type answers to (REQ-DSO-013).
	 */
	public const SUBJECT_DSO_TRIAGE = 'dso_triage';
}//end interface
