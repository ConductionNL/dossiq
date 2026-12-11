<?php

/**
 * Dossiq case type phase cards.
 *
 * Two cards of board DqCaseType's Phases and tasks tab that no declarative
 * card can fill on its own. Afhandeling shows the handling block through
 * CaseTypeHandling, the one reader, so the legacy handler an un-migrated type
 * keeps is shown rather than an empty row. Herbruikbare stappen lists the
 * reusable steps a case type uses: the step's name, a line in words ("Reusable · lead
 * time 10 working days · used by Omgevingsvergunning regulier and
 * Omgevingsvergunning uitgebreid") and how many case types use it. The steps
 * are references on the case type (`reusableSteps`) and the users are read
 * from every case type, which no declarative card can join.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseType
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseType;

use OCA\Dossiq\Kernel\Contracts\BoundFormsCheckInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypePhaseCardsInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\ReusableProcessStepServiceInterface;
use OCA\Dossiq\Service\Support\LanguageMapText;
use OCP\IL10N;
use Override;

/**
 * Reads the handling block and the reusable steps of a case type for its cards.
 *
 * @spec openspec/specs/case-types/spec.md
 */
class CaseTypePhaseCards implements CaseTypePhaseCardsInterface {

	/**
	 * Up to this many users are named; more are counted.
	 */
	private const NAMED_USERS = 2;

	/**
	 * A translatable name as one string.
	 *
	 * @var LanguageMapText
	 */
	private readonly LanguageMapText $text;

	/**
	 * Constructor.
	 *
	 * @param CaseTypeResolverInterface           $resolver The effective case type, the parent's fields where it is silent.
	 * @param BoundFormsCheckInterface            $forms    The forms of other apps that open a case of a type.
	 * @param ReusableProcessStepServiceInterface $steps    The shared process steps.
	 * @param IL10N                               $l10n     The reader's language.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	public function __construct(
		private readonly CaseTypeResolverInterface $resolver,
		private readonly BoundFormsCheckInterface $forms,
		private readonly ReusableProcessStepServiceInterface $steps,
		private readonly IL10N $l10n,
	) {
		$this->text = new LanguageMapText();
	}//end __construct()

	/**
	 * How a case of this type is handled: the handling block of the effective case type.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{
	 *     defaultGroup: string,
	 *     teams: array<int, string>,
	 *     defaultHandler: string,
	 *     automaticMessages: array<int, string>,
	 *     intakeScreen: string,
	 *     unreadSwitches: array<int, string>
	 * }|null The block, or null when the case type cannot be found. `unreadSwitches`
	 *        names the switches nothing reads, which publishing refuses.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function handlingFor(string $caseTypeId): ?array {
		$caseType = $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		if ($caseType === []) {
			return null;
		}

		// CaseTypeHandling holds no state; it is the one reader, not a collaborator.
		$handling = new CaseTypeHandling();

		return array_merge(
			$handling->block(caseType: $caseType),
			['unreadSwitches' => $handling->unreadSwitches(caseType: $caseType)]
		);
	}//end handlingFor()

	/**
	 * The reusable steps a case type uses, each with a line saying who uses it.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{items: array<int, array{id: string, name: string, summary: string, usage: string, usedByCount: int}>, total: int}|null
	 *         The steps, or null when the register cannot be read.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function reusableStepsFor(string $caseTypeId): ?array {
		$steps = $this->steps->stepsOf(caseTypeId: $caseTypeId);
		if ($steps === null) {
			return null;
		}

		$ids   = array_map(fn (array $step): string => $this->idOf(step: $step), $steps);
		$users = $this->steps->usersOfSteps(stepIds: $ids);
		if ($users === null) {
			return null;
		}

		$items = [];
		foreach ($steps as $index => $step) {
			$titles  = ($users[$ids[$index]] ?? []);
			$items[] = [
				'id'          => $ids[$index],
				'name'        => $this->text->textOf(value: ($step['name'] ?? null)),
				'summary'     => $this->summary(step: $step, users: $titles),
				'usage'       => $this->l10n->n('%n case type', '%n case types', count($titles)),
				'usedByCount' => count($titles),
			];
		}

		return ['items' => $items, 'total' => count($items)];
	}//end reusableStepsFor()

	/**
	 * The forms of other apps that open a case of this type, each with a line and its state.
	 *
	 * @param string $caseTypeId The case type id.
	 *
	 * @return array{items: array<int, array{id: string, title: string, summary: string, fits: bool, problem: string}>, total: int}|null
	 *         The forms, or null when the case type cannot be found.
	 *
	 * @spec openspec/specs/case-types/spec.md
	 */
	#[Override]
	public function boundFormsFor(string $caseTypeId): ?array {
		$caseType = $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		if ($caseType === []) {
			return null;
		}

		$items = array_map(fn (array $form): array => $this->formRow(form: $form), $this->forms->boundForms(caseType: $caseType));

		return ['items' => $items, 'total' => count($items)];
	}//end boundFormsFor()

	/**
	 * One bound form as a list row: its app and what is wrong first, or how many fields it maps.
	 *
	 * @param array{id: string, app: string, title: string, mappedFields: int, findings: array<int, array<string, mixed>>} $form The form.
	 *
	 * @return array{id: string, title: string, summary: string, fits: bool, problem: string} The row.
	 */
	private function formRow(array $form): array {
		$row = [
			'id'      => $form['id'],
			'title'   => $form['title'],
			'summary' => $form['app'].' · '.$this->l10n->n('%n field mapped', '%n fields mapped', $form['mappedFields']),
			'fits'    => true,
			'problem' => '',
		];

		$finding = ($form['findings'][0] ?? null);
		if (is_array($finding) === false) {
			return $row;
		}

		$about = trim((string) ($finding['message'] ?? ''));
		if ($about === '') {
			$about = trim((string) ($finding['property'] ?? '').' '.(string) ($finding['code'] ?? ''));
		}

		$row['summary'] = $form['app'].' · '.$about;
		$row['fits']    = false;
		$row['problem'] = (string) ($finding['code'] ?? '');

		return $row;
	}//end formRow()

	/**
	 * The line under a step's name: reusable, its lead time and who uses it.
	 *
	 * @param array<string, mixed> $step  The step row.
	 * @param array<int, string>   $users The titles of the case types using it.
	 *
	 * @return string The line.
	 */
	private function summary(array $step, array $users): string {
		$parts = [$this->l10n->t('Reusable')];

		$days = (int) ($step['leadTimeDays'] ?? 0);
		if ($days > 0) {
			$parts[] = $this->l10n->n('lead time %n working day', 'lead time %n working days', $days);
		}

		$usedBy = $this->usedBy(users: $users);
		if ($usedBy !== '') {
			$parts[] = $usedBy;
		}

		return implode(' · ', $parts);
	}//end summary()

	/**
	 * Who uses a step: one or two named, more counted.
	 *
	 * @param array<int, string> $users The titles of the case types using it.
	 *
	 * @return string The words, or '' when nobody uses it.
	 */
	private function usedBy(array $users): string {
		$count = count($users);
		if ($count === 0) {
			return '';
		}

		$named = array_values(array_filter($users, static fn (string $title): bool => $title !== ''));
		if ($count > self::NAMED_USERS || count($named) !== $count) {
			return $this->l10n->n('used by %n case type', 'used by %n case types', $count);
		}

		if ($count === 1) {
			return $this->l10n->t('used by %1$s', [$named[0]]);
		}

		return $this->l10n->t('used by %1$s and %2$s', [$named[0], $named[1]]);
	}//end usedBy()

	/**
	 * A step's id, whichever shape the register answered in.
	 *
	 * @param array<string, mixed> $step The step row.
	 *
	 * @return string The id, or the empty string.
	 */
	private function idOf(array $step): string {
		$self = ($step['@self'] ?? []);
		if (is_array($self) === false) {
			$self = [];
		}

		return (string) ($step['id'] ?? ($step['uuid'] ?? ($self['id'] ?? ($self['uuid'] ?? ''))));
	}//end idOf()
}//end class
