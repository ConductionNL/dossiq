<?php

/**
 * Dossiq AdviceTransitionNotice
 *
 * What the notification for one advice status transition is told: the advice before the update, its id, the caller and the summary.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Advice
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
 * @spec openspec/specs/advice-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Advice;

/**
 * What the notification for one advice status transition is told.
 *
 * @spec openspec/specs/advice-management/spec.md
 */
final class AdviceTransitionNotice {
	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $current  The advice record before the update.
	 * @param string               $adviceId The advice UUID.
	 * @param string               $callerId The acting caller's UID, or '' in a session-less context.
	 * @param string               $summary  The received advice's conclusion and text, for the notification.
	 */
	public function __construct(
		public readonly array $current,
		public readonly string $adviceId,
		public readonly string $callerId,
		public readonly string $summary = '',
	) {
	}//end __construct()
}//end class
