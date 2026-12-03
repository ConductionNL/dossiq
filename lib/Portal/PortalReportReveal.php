<?php

/**
 * Dossiq portal report reveal.
 *
 * One reveal as portaliq tells it: the report, who asked, the custodian who
 * allowed it, why, which fields were shown and when. The values that were
 * shown are not part of it.
 *
 * @category Portal
 * @package  OCA\Dossiq\Portal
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

namespace OCA\Dossiq\Portal;

/**
 * A reveal, without the revealed values.
 *
 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
 */
class PortalReportReveal {
	/**
	 * Constructor.
	 *
	 * @param string             $reportId       The report whose reporter was revealed.
	 * @param string             $requestedBy    Who asked.
	 * @param string             $custodian      The custodian who allowed it.
	 * @param string             $motivation     Why it was asked for.
	 * @param array<int, string> $revealedFields Which fields were shown, by name.
	 * @param string             $occurredAt     When, ISO 8601.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Every parameter is part of the record of the reveal, as on portaliq's event.
	 */
	public function __construct(
		public readonly string $reportId,
		public readonly string $requestedBy,
		public readonly string $custodian,
		public readonly string $motivation,
		public readonly array $revealedFields,
		public readonly string $occurredAt,
	) {
	}//end __construct()

	/**
	 * The line on the timeline: who was shown which fields, and who allowed it.
	 *
	 * Dutch, as every line dossiq writes on a case timeline; the page maps it
	 * through `messageKeys`.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function message(): string {
		$fields = implode(', ', $this->revealedFields);
		if ($fields === '') {
			$fields = 'geen velden';
		}

		return sprintf('Melder onthuld aan %s (%s), toegestaan door %s', $this->requestedBy, $fields, $this->custodian);
	}//end message()

	/**
	 * The entry's fields, as the kind `melder-onthuld` declares them.
	 *
	 * @return array<string, mixed> The fields.
	 *
	 * @spec openspec/changes/archive/2026-12-03-a-report-without-an-account-is-a-case-type/tasks.md
	 */
	public function fields(): array {
		return [
			'requestedBy' => $this->requestedBy,
			'custodian' => $this->custodian,
			'motivation' => $this->motivation,
			'revealedFields' => array_values($this->revealedFields),
			'revealedAt' => $this->occurredAt,
		];
	}//end fields()
}//end class
