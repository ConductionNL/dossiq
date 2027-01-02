<?php

/**
 * One mention as it is queued: who was mentioned, by whom, in what, and the note carrying it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Queue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Queue;

/**
 * One mention as it is queued: who was mentioned, by whom, in what, and the note carrying it.
 *
 * @spec exclude Parameter object, no functional requirement.
 */
final class MentionRecord {
	/**
	 * Constructor.
	 *
	 * @param string $person      Who was mentioned
	 * @param string $actor       Who mentioned them
	 * @param string $subjectType What they were mentioned in: usually a case
	 * @param string $subjectId   The subject's id
	 * @param string $noteId      The note carrying the mention
	 */
	public function __construct(
		public readonly string $person,
		public readonly string $actor,
		public readonly string $subjectType,
		public readonly string $subjectId,
		public readonly string $noteId,
	) {
	}//end __construct()
}//end class
