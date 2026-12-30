<?php

/**
 * Dossiq termijn: which statutory term decides a case's deadline, read off the term rows alone.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Kernel\Contracts\CaseDeadlineMirrorInterface;
use OCA\Dossiq\Service\TermKind;

/**
 * Reads term rows for {@see CaseDeadlineMirror}: the deciding instance, its end date, its settled mark,
 * whether a term is statutory and whether a case already carries the deadline. No store, no state.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
final class StatutoryTermReading {

	/**
	 * The statutory instance that decides, out of a case's instances.
	 *
	 * The newest statutory instance that is not completed. When every one is
	 * completed, the newest: its date is the date the case was decided
	 * against, and a list that dropped it would show the calculated date
	 * instead, which is the disagreement this class exists to end. Planned,
	 * internal and phase instances never decide.
	 *
	 * @param array<int, array<string, mixed>> $instances The case's instances, newest start first.
	 *
	 * @return array<string, mixed>|null The deciding instance, or null when there is no statutory one.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function decidingInstance(array $instances): ?array {
		$newest = null;
		foreach ($instances as $instance) {
			if ($this->canDecide(instance: $instance) === false) {
				continue;
			}

			if ((string)($instance['status'] ?? '') !== 'completed') {
				return $instance;
			}

			$newest = ($newest ?? $instance);
		}

		return $newest;
	}//end decidingInstance()

	/**
	 * Whether an instance can decide the case deadline: a statutory one with an end date.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return bool
	 */
	private function canDecide(array $instance): bool {
		return $this->isStatutory(instance: $instance) === true && $this->endOf(instance: $instance) !== '';
	}//end canDecide()

	/**
	 * The rule {@see TermKind::ofInstance()} applies, read off its constants: an
	 * instance is statutory unless it names another known kind, so one written
	 * before kinds existed is statutory too.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return bool True for a statutory term.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function isStatutory(array $instance): bool {
		$kind = (string)($instance['kind'] ?? '');

		return $kind === TermKind::STATUTORY || in_array($kind, TermKind::ALL, true) === false;
	}//end isStatutory()

	/**
	 * What identifies an instance as saved, for the settled memo: its uuid and every field that decides.
	 *
	 * @param array<string, mixed> $instance The instance as stored.
	 *
	 * @return string|null The mark, or null when the instance carries no uuid.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function settledMark(array $instance): ?string {
		$uuid = trim((string)($instance['id'] ?? ($instance['uuid'] ?? '')));
		if ($uuid === '') {
			return null;
		}

		return implode("\n", [$uuid, ...$this->decidingFields(instance: $instance)]);
	}//end settledMark()

	/**
	 * The fields of an instance that decide: kind, status, start date and end date.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return array<int, string>
	 */
	private function decidingFields(array $instance): array {
		return [
			(string)($instance['kind'] ?? ''),
			(string)($instance['status'] ?? ''),
			(string)($instance['startDate'] ?? ''),
			$this->endOf(instance: $instance),
		];
	}//end decidingFields()

	/**
	 * The end date of an instance as `Y-m-d`, or the empty string.
	 *
	 * @param array<string, mixed> $instance The instance.
	 *
	 * @return string The current end date.
	 * @spec openspec/specs/termijn-binding/spec.md#requirement-the-case-deadline-is-the-statutory-terms-current-end-req-ote-01
	 */
	public function endOf(array $instance): string {
		$end = trim((string)($instance['endDateCurrent'] ?? ($instance['endDateCalculated'] ?? '')));

		return substr($end, 0, 10);
	}//end endOf()

	/**
	 * Whether a stored case already carries this deadline, as `deadline` and as its mirror.
	 *
	 * @param array<string, mixed> $case     The stored case.
	 * @param string               $deadline The `Y-m-d` deadline.
	 *
	 * @return bool True when nothing needs writing.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function agrees(array $case, string $deadline): bool {
		$stored = substr(trim((string)($case['deadline'] ?? '')), 0, 10);
		$mirrored = substr(trim((string)($case[CaseDeadlineMirrorInterface::FIELD] ?? '')), 0, 10);

		return $stored === $deadline && $mirrored === $deadline;
	}//end agrees()

	/**
	 * The case's stored terms with the instance being saved in place of its stored version, newest start first.
	 *
	 * @param array<string, mixed> $instance The instance as it is being saved.
	 * @param string               $uuid     Its uuid, '' when it has none yet.
	 * @param array<int, array<string, mixed>> $stored The case's stored terms.
	 *
	 * @return array<int, array<string, mixed>> The instances.
	 *
	 * @spec openspec/specs/termijn-binding/spec.md
	 */
	public function withIncoming(array $instance, string $uuid, array $stored): array {
		$instances = [$instance];
		foreach ($stored as $row) {
			$storedUuid = (string)($row['id'] ?? ($row['uuid'] ?? ''));
			if ($uuid === '' || $storedUuid !== $uuid) {
				$instances[] = $row;
			}
		}

		usort($instances, static fn (array $a, array $b): int => strcmp((string)($b['startDate'] ?? ''), (string)($a['startDate'] ?? '')));

		return $instances;
	}//end withIncoming()
}//end class
