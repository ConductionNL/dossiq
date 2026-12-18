<?php

/**
 * Dossiq anchored case deadline listener.
 *
 * A case type that declares `deadlineRule` counts its cases' deadline from
 * dates on the case ({@see AnchoredDeadline}). OpenRegister's declarative
 * calculation reads only `startDate` plus the type's processing deadline, so
 * this listener writes `deadline`, `deadlineOpensAt` and `deadlineBasis` into
 * every create and update of such a case. Running on every save is what moves
 * the deadline when an anchor date changes.
 *
 * Registered after the calculation and the inherited deadline and before the
 * statutory term (see `CaseTypeListenerRegistrar`), so a bound statutory term
 * still decides the deadline.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Listener\Support\PreSaveCheck;
use OCA\Dossiq\Listener\Support\ReadsCaseWrites;
use OCA\Dossiq\Service\Support\ReferenceId;
use OCA\Dossiq\Service\Term\AnchoredDeadline;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Override;

/**
 * Write the deadline a case type's rule counts from dates on the case.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
 */
class CaseAnchoredDeadlineListener implements IEventListener {
	use ReadsCaseWrites;

	/**
	 * The check named in the log when a payload cannot be read.
	 */
	private const PAYLOAD_CHECK = 'anchored deadline listener';

	/**
	 * The rule's arithmetic, with the term-end roll.
	 *
	 * @var AnchoredDeadline
	 */
	private readonly AnchoredDeadline $deadlines;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService Schema slug bridge.
	 * @param CaseTypeResolverInterface $resolver        The effective case type, with an inherited rule.
	 * @param LoggerInterface           $logger          Structured logger.
	 * @param TermTimerServiceInterface|null $calendar  The term-end roll a rule with
	 *        `rollToWorkingDay` goes through.
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeResolverInterface $resolver,
		private readonly LoggerInterface $logger,
		?TermTimerServiceInterface $calendar = null,
	) {
		$this->deadlines = new AnchoredDeadline(calendar: $calendar);
	}//end __construct()

	/**
	 * Fill in the anchored deadline on a case about to be written.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-deadlines-anchored-on-case-dates/specs/termijn-binding/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		(new PreSaveCheck(logger: $this->logger))->inspect(event: $event, inspect: $this->apply(...));
	}//end handle()

	/**
	 * Write `deadline`, `deadlineOpensAt` and `deadlineBasis` from the case type's rule.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The case being written.
	 *
	 * @return void
	 */
	private function apply(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): void {
		$case = $this->caseAsSaved(event: $event, entity: $entity);
		if ($case === null) {
			return;
		}

		$caseTypeId = (new ReferenceId())->idOf(value: ($case['caseType'] ?? null));
		if ($caseTypeId === '') {
			return;
		}

		$rule = ($this->resolver->effectiveCaseType(caseTypeId: $caseTypeId)['deadlineRule'] ?? null);
		if ($this->deadlines->isDeclared(rule: $rule) === false) {
			return;
		}

		$computed = $this->deadlines->compute(rule: $rule, case: $case);
		$written = ['deadlineOpensAt' => $computed['opensAt'], 'deadlineBasis' => $computed['basis']];
		// While no term's anchor holds a date, the calculated fallback stands.
		if ($computed['deadline'] !== '') {
			$written['deadline'] = $computed['deadline'];
		}

		$event->setModifiedData(array_merge($event->getModifiedData(), $written));
	}//end apply()
}//end class
