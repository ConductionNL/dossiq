<?php

/**
 * Dossiq date-reached guard evaluator.
 *
 * Guard config shape: `{type: 'dateReached', field: 'closingDate', offsetDays: 1, label: '...'}`.
 * Passes from the day the date in `case[field]` (or the case-type answer of
 * that name), moved by `offsetDays`, is reached. Fails while that day lies in
 * the future, and when the case holds no date in the field.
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Transitions;

use DateTimeImmutable;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use Throwable;

/**
 * Guard: a step that may only be taken once a date on the case is reached.
 *
 * @spec openspec/changes/tenders-run-on-the-tender-case-type/specs/dossiq-procurement-tender-management/spec.md
 */
class DateReachedGuard implements GuardEvaluatorInterface {

	/**
	 * Constructor.
	 *
	 * @param IL10N           $l10n   Translates the refusal.
	 * @param ITimeFactory    $time   Gives today.
	 * @param CaseFieldReader $fields Reads the field from the case.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly ITimeFactory $time,
		private readonly CaseFieldReader $fields = new CaseFieldReader(),
	) {
	}//end __construct()

	/**
	 * Evaluate the date-reached guard.
	 *
	 * @param array<string, mixed> $guardConfig Guard configuration
	 * @param array<string, mixed> $case        Case object
	 * @param string               $userId      Current user UID (unused)
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/changes/tenders-run-on-the-tender-case-type/specs/dossiq-procurement-tender-management/spec.md
	 */
	public function evaluate(array $guardConfig, array $case, string $userId): GuardResult {
		$field = (string)($guardConfig['field'] ?? '');
		if ($field === '') {
			return new GuardResult(passed: false, failureMessage: 'Date-reached guard missing field');
		}

		$label = (string)($guardConfig['label'] ?? $field);
		$date = $this->dateOf(value: $this->fields->value(case: $case, field: $field));
		if ($date === null) {
			return new GuardResult(
				passed: false,
				failureMessage: $this->l10n->t('This step needs a date in %s.', [$field]),
				details: ['field' => $field],
			);
		}

		$offset = (int)($guardConfig['offsetDays'] ?? 0);
		$opensOn = $date->modify(sprintf('%+d days', $offset));
		$today = (new DateTimeImmutable('@' . $this->time->getTime()))->setTime(0, 0);
		if ($today < $opensOn) {
			return new GuardResult(
				passed: false,
				failureMessage: $this->l10n->t('This step is possible from %1$s, %2$s.', [$opensOn->format('d-m-Y'), $label]),
				details: ['field' => $field, 'opensOn' => $opensOn->format('Y-m-d')],
			);
		}

		return new GuardResult(passed: true, details: ['field' => $field, 'opensOn' => $opensOn->format('Y-m-d')]);
	}//end evaluate()

	/**
	 * The day a stored value names, at midnight.
	 *
	 * @param mixed $value A date or date-time string.
	 *
	 * @return DateTimeImmutable|null The day, or null when the value is no date.
	 */
	private function dateOf(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return (new DateTimeImmutable(substr(trim($value), 0, 10)))->setTime(0, 0);
		} catch (Throwable) {
			return null;
		}
	}//end dateOf()
}//end class
