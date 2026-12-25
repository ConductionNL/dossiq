<?php

/**
 * Dossiq Status Move value object.
 *
 * The status a `setStatus` step asks for, read once off the step config and
 * the case: the role and the literal name it names, the case's own case type,
 * and whether the flow author declared the phase optional.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Transitions
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/status-transition-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

/**
 * The status one `setStatus` step asks for, on one case.
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
final class StatusMove {
	/**
	 * The literal status name the step named, or ''.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * The status role the step named, or ''.
	 *
	 * @var string
	 */
	public readonly string $role;

	/**
	 * The case's own case type, or ''.
	 *
	 * @var string
	 */
	public readonly string $caseTypeId;

	/**
	 * Whether the step declared its phase optional: only an explicit false
	 * `required` does.
	 *
	 * @var boolean
	 */
	public readonly bool $optional;

	/**
	 * Read the step and the case.
	 *
	 * @param array $actionConfig The step config: `status`, `role`, `statusFrom`, `required`.
	 * @param array $case         The case being walked.
	 */
	public function __construct(array $actionConfig, public readonly array $case) {
		$this->role = trim((string)($actionConfig['role'] ?? ''));
		$this->name = $this->nameFor(actionConfig: $actionConfig, case: $case);
		$this->caseTypeId = (string)($case['caseType'] ?? '');
		$this->optional = ($actionConfig['required'] ?? true) === false;
	}//end __construct()

	/**
	 * The status name: the literal one, else the one `statusFrom` reads from the case.
	 *
	 * A literal `status` or a `role` wins, so `statusFrom` only fills a step that names neither.
	 *
	 * @param array $actionConfig The step config.
	 * @param array $case         The item the step runs on.
	 *
	 * @return string The trimmed name, or ''.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function nameFor(array $actionConfig, array $case): string {
		$literal = trim((string)($actionConfig['status'] ?? ''));
		if ($literal !== '' || $this->role !== '') {
			return $literal;
		}

		return $this->valueAt(path: trim((string)($actionConfig['statusFrom'] ?? '')), item: $case);
	}//end nameFor()

	/**
	 * The trimmed scalar a dot path reads from the item, or '' when it reads nothing.
	 *
	 * @param string $path The dot path.
	 * @param array  $item The item to read.
	 *
	 * @return string The value, or ''.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function valueAt(string $path, array $item): string {
		$value = $item;
		foreach (explode('.', $path) as $segment) {
			$value = $this->child(value: $value, segment: $segment);
		}

		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end valueAt()

	/**
	 * One step down a path: the entry named by the segment, or null when there is none.
	 *
	 * @param mixed  $value   The value reached so far.
	 * @param string $segment The next path segment.
	 *
	 * @return mixed The entry, or null (which every later step keeps).
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	private function child(mixed $value, string $segment): mixed {
		if ($segment === '' || is_array($value) === false) {
			return null;
		}

		return ($value[$segment] ?? null);
	}//end child()

	/**
	 * Why this step cannot move the case at all, or null when it can try.
	 *
	 * @return string|null The error code.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function refusal(): ?string {
		if ($this->name === '' && $this->role === '') {
			return 'set_status_missing_status';
		}

		if ($this->caseTypeId === '') {
			return 'case_has_no_case_type';
		}

		return null;
	}//end refusal()

	/**
	 * What was tried, both directions when both were given: `role "x" or name "y"`.
	 *
	 * @return string The words.
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	public function tried(): string {
		$tried = [];
		if ($this->role !== '') {
			$tried[] = 'role "' . $this->role . '"';
		}

		if ($this->name !== '') {
			$tried[] = 'name "' . $this->name . '"';
		}

		return implode(' or ', $tried);
	}//end tried()
}//end class
