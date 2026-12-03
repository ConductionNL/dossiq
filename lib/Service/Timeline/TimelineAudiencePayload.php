<?php

/**
 * Dossiq timeline audience payload.
 *
 * Puts the groups an entry is for onto its payload, but only where the
 * installed OpenRegister keeps an entry for named groups
 * (a-timeline-entry-for-named-groups-only). An older one would store the
 * groups nowhere and serve the entry to every internal reader, so there the
 * answer is null and no entry is written.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Timeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Timeline;

/**
 * An entry's payload with its audience groups, where OpenRegister keeps them.
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class TimelineAudiencePayload {
	/**
	 * Constructor.
	 *
	 * @param string $entryClass OpenRegister's timeline entry, by name so this app never imports it.
	 */
	public function __construct(
		private readonly string $entryClass = 'OCA\\OpenRegister\\Notifications\\Db\\TimelineEntry',
	) {
	}//end __construct()

	/**
	 * The payload carrying the groups, the payload unchanged when none are
	 * named, or null when groups are named and OpenRegister cannot keep them.
	 *
	 * @param array<string, mixed> $data   The entry payload.
	 * @param array<int, string>   $groups The groups the entry is for.
	 *
	 * @return array<string, mixed>|null The payload, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function withGroups(array $data, array $groups): ?array {
		if ($groups === []) {
			return $data;
		}

		if (class_exists($this->entryClass) === false || method_exists($this->entryClass, 'audienceGroupList') === false) {
			return null;
		}

		$data['audienceGroups'] = array_values($groups);

		return $data;
	}//end withGroups()
}//end class
