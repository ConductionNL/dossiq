<?php

/**
 * Dossiq TermDefinitionReadings.
 *
 * What one term definition row says on its own: the mode it counts in,
 * whether it sets the statutory term, and the planned clock a case gets
 * from it.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Service\TermKind;

/**
 * The readings of one term definition row. A stateless reader: callers build
 * it with `new` where they ask, so no caller reaches it statically.
 *
 * Moved off {@see TermDefinitions}, whose three static methods made every
 * caller outside it carry a StaticAccess suppression (method-decomposition 8td4).
 * One reader for every caller keeps the rule that decides calendar against
 * working days in one place: two readings of one declaration is how the badge
 * and the engine come to count down to different dates.
 *
 * @spec openspec/specs/termijnbewaking-schemas/spec.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class TermDefinitionReadings {
	/**
	 * The counting mode a definition declares.
	 *
	 * An absent or unknown value reads as calendar days: every definition
	 * written before this property existed counts them, and an Awb
	 * beslistermijn counts them by law.
	 *
	 * @param array<string, mixed> $definitie The definition.
	 *
	 * @return string One of the two modes.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function countingModeOf(array $definitie): string {
		$declared = trim((string)($definitie['countingMode'] ?? ''));

		if ($declared === WorkingDayRoll::MODE_WORKING_DAYS) {
			return WorkingDayRoll::MODE_WORKING_DAYS;
		}

		return WorkingDayRoll::MODE_CALENDAR_DAYS;
	}//end countingModeOf()

	/**
	 * Whether a definition sets the statutory term.
	 *
	 * An absent kind reads as statutory, because every definition written
	 * before the kinds existed is one; an unknown kind reads as statutory too,
	 * the same reading {@see TermKind::ofInstance()} gives an instance.
	 *
	 * @param array<string, mixed> $definitie The definition.
	 *
	 * @return bool True when it sets the statutory term.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function isStatutory(array $definitie): bool {
		$declared = trim((string)($definitie['kind'] ?? ''));
		if ($declared === '' || in_array($declared, TermKind::ALL, true) === false) {
			return true;
		}

		return $declared === TermKind::STATUTORY;
	}//end isStatutory()

	/**
	 * The planned clock a case gets: the case type's own lead time, else the
	 * service norm a `planned` definition declares.
	 *
	 * THE CASE TYPE'S OWN LEAD TIME WINS. A planned definition fills in only
	 * when the case type declares none, so no case type that already carries
	 * a planned lead time moves. That lead time counts working days, as its
	 * schema says; a definition counts in the mode it declares, and the
	 * shipped service norms count calendar days so they end on the
	 * processing deadline the case type shows.
	 *
	 * @param int                       $declaredDays The case type's `plannedLeadTime` in days, 0 when undeclared.
	 * @param array<string, mixed>|null $definition   The `planned` definition that resolved, if any.
	 *
	 * @return array{days: int, mode: string, extra: array<string, string>} The clock, with the
	 *         fields to write on its instance. Zero days means no planned clock.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function plannedClock(int $declaredDays, ?array $definition): array {
		if ($declaredDays > 0 || $definition === null) {
			return ['days' => $declaredDays, 'mode' => WorkingDayRoll::MODE_WORKING_DAYS, 'extra' => []];
		}

		$extra = [];
		$definitionId = trim((string)($definition['id'] ?? ''));
		if ($definitionId !== '') {
			$extra['deadlineDefinition'] = $definitionId;
		}

		return [
			'days' => (int)($definition['standardDurationDays'] ?? 0),
			'mode' => $this->countingModeOf(definitie: $definition),
			'extra' => $extra,
		];
	}//end plannedClock()
}//end class
