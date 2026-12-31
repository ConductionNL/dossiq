<?php

/**
 * Dossiq payment schedule raiser.
 *
 * A decision can carry a payment schedule: the payee and a list of
 * instalments, each with a due date and an amount. Every instalment that is
 * due, and whose condition is met when it has one, is raised once with the
 * finance app as a payable. The payable id written back on the instalment is
 * what makes a second run raise nothing.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use DateTimeImmutable;
use OCA\Dossiq\Command\Backfill\OpenRegisterRowNormaliser;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\PaymentScheduleRaiserInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Raise the due instalments of every decision's payment schedule, once each.
 *
 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
 */
class PaymentScheduleRaiser implements PaymentScheduleRaiserInterface {
	/**
	 * The schema whose objects carry a payment schedule.
	 */
	public const DECISION_SCHEMA = 'beschikking';

	/**
	 * Decisions read per page.
	 */
	private const PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param SettingsService           $settings      Reaches OpenRegister's ObjectService.
	 * @param PayoutRequester           $payouts       Raises a payable in the finance app.
	 * @param LoggerInterface           $logger        Logger.
	 * @param OpenRegisterRowNormaliser $rowNormaliser Reads a findAll() row as an array.
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly PayoutRequester $payouts,
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterRowNormaliser $rowNormaliser = new OpenRegisterRowNormaliser(),
	) {
	}//end __construct()

	/**
	 * Raise every due instalment on every decision.
	 *
	 * @param DateTimeImmutable $today The day the run counts as.
	 *
	 * @return int How many instalments were raised.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
	 */
	#[Override]
	public function raiseDue(DateTimeImmutable $today): int {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			return 0;
		}

		$raised = 0;
		$offset = 0;
		do {
			$rows = $this->page(objectService: $objectService, offset: $offset);
			foreach ($rows as $row) {
				$decision = $this->rowNormaliser->normalise(row: $row)['data'];
				if (empty($decision['paymentSchedule']['instalments']) === false) {
					$raised += $this->raiseForDecision(objectService: $objectService, decision: $decision, today: $today);
				}
			}

			$offset  += self::PAGE_SIZE;
			$fullPage = count($rows) === self::PAGE_SIZE;
		} while ($fullPage === true);

		return $raised;
	}//end raiseDue()

	/**
	 * Raise the case's next open instalment now, ahead of its due date.
	 *
	 * The next open instalment is the unraised one with the earliest due date
	 * across the case's decisions, among those with an amount and no unmet
	 * condition. It goes to finance through the same path as the daily run,
	 * due today, and its payable id is written back, so the daily run never
	 * raises it a second time.
	 *
	 * @param string            $caseId The case uuid.
	 * @param DateTimeImmutable $today  The day the advance counts as.
	 *
	 * @return array{decisionId: string, instalment: int, label: string, amountCents: int, plannedOn: string, payableId: string}|null
	 *         The raised instalment, or null when none is open.
	 *
	 * @throws RuntimeException When OpenRegister or the finance app is unavailable, or finance refuses the payout.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	#[Override]
	public function advanceNext(string $caseId, DateTimeImmutable $today): ?array {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$next = $this->nextOpen(objectService: $objectService, caseId: $caseId);
		if ($next === null) {
			return null;
		}

		$payableId = $this->raiseNext(next: $next, today: $today);
		$raised    = ['payableId' => $payableId, 'raisedAt' => $today->format('Y-m-d')];
		$this->saveSchedule(objectService: $objectService, decision: $this->markRaised(next: $next, raised: $raised));

		return $this->advanced(next: $next, payableId: $payableId);
	}//end advanceNext()

	/**
	 * Raise the next open instalment with finance, due today, and answer its payable id.
	 *
	 * @param array{0: array<string, mixed>, 1: int|string} $next  The decision and the instalment's position.
	 * @param DateTimeImmutable                           $today The day the advance counts as.
	 *
	 * @return string The payable id finance answered.
	 *
	 * @throws RuntimeException When no finance app answers the payout.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	private function raiseNext(array $next, DateTimeImmutable $today): string {
		[$decision, $index] = $next;
		$schedule   = (array)$decision['paymentSchedule'];
		$instalment = (array)$schedule['instalments'][$index];
		$payable    = $this->raise(
			decision: $decision,
			schedule: $schedule,
			instalment: array_merge($instalment, ['dueOn' => $today->format('Y-m-d')]),
			index: (int)$index
		);
		if ($payable === null) {
			throw new RuntimeException('No finance app answered the payout.');
		}

		return (string)$payable['payableId'];
	}//end raiseNext()

	/**
	 * The decision with the advanced instalment marked raised.
	 *
	 * @param array{0: array<string, mixed>, 1: int|string} $next   The decision and the instalment's position.
	 * @param array{payableId: string, raisedAt: string}  $raised The payable id and the day it was raised.
	 *
	 * @return array<string, mixed> The decision.
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	private function markRaised(array $next, array $raised): array {
		[$decision, $index] = $next;
		$schedule = (array)$decision['paymentSchedule'];
		$schedule['instalments'][$index]['payableId'] = $raised['payableId'];
		$schedule['instalments'][$index]['raisedAt']  = $raised['raisedAt'];
		$decision['paymentSchedule'] = $schedule;

		return $decision;
	}//end markRaised()

	/**
	 * What the advance answers: the decision, the instalment as planned, and its payable.
	 *
	 * @param array{0: array<string, mixed>, 1: int|string} $next      The decision and the instalment's position.
	 * @param string                                      $payableId The payable id finance answered.
	 *
	 * @return array{decisionId: string, instalment: int, label: string, amountCents: int, plannedOn: string, payableId: string}
	 *
	 * @spec openspec/specs/case-type-header-actions/spec.md#requirement-the-shipped-complaint-and-grant-types-declare-the-boards-rows
	 */
	private function advanced(array $next, string $payableId): array {
		[$decision, $index] = $next;
		$instalment = (array)$decision['paymentSchedule']['instalments'][$index];

		return [
			'decisionId'  => (string)($decision['id'] ?? $decision['uuid'] ?? ''),
			'instalment'  => (int)$index + 1,
			'label'       => (string)($instalment['label'] ?? ''),
			'amountCents' => (int)$instalment['amountCents'],
			'plannedOn'   => substr((string)($instalment['dueOn'] ?? ''), 0, 10),
			'payableId'   => $payableId,
		];
	}//end advanced()

	/**
	 * The case's open instalment with the earliest due date, with its decision.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $caseId        The case uuid.
	 *
	 * @return array{0: array<string, mixed>, 1: int|string}|null The decision and the instalment's position, or null.
	 */
	private function nextOpen(object $objectService, string $caseId): ?array {
		$next   = null;
		$nextOn = '';
		$rows   = $objectService->findAll(
			[
				'filters' => ['register' => AppIdentity::REGISTER_SLUG, 'schema' => self::DECISION_SCHEMA, 'caseId' => $caseId],
				'limit' => self::PAGE_SIZE,
				'offset' => 0,
			]
		);
		foreach ((array)$rows as $row) {
			$decision = $this->rowNormaliser->normalise(row: $row)['data'];
			foreach ((array)($decision['paymentSchedule']['instalments'] ?? []) as $index => $instalment) {
				$dueOn = substr((string)($instalment['dueOn'] ?? ''), 0, 10);
				if ($this->isOpen(instalment: (array)$instalment) === true && ($next === null || $dueOn < $nextOn)) {
					$next   = [$decision, $index];
					$nextOn = $dueOn;
				}
			}
		}

		return $next;
	}//end nextOpen()

	/**
	 * Whether an instalment can still be raised: unraised, with an amount and no unmet condition.
	 *
	 * @param array<string, mixed> $instalment The instalment.
	 *
	 * @return bool
	 */
	private function isOpen(array $instalment): bool {
		if ((string)($instalment['dueOn'] ?? '') === '' || (string)($instalment['payableId'] ?? '') !== '' || (int)($instalment['amountCents'] ?? 0) <= 0) {
			return false;
		}

		return (string)($instalment['condition'] ?? '') === '' || ($instalment['conditionMet'] ?? false) === true;
	}//end isOpen()

	/**
	 * Raise the due instalments of one decision and save what was raised.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $decision      The decision.
	 * @param DateTimeImmutable    $today         The day the run counts as.
	 *
	 * @return int How many instalments were raised.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
	 */
	public function raiseForDecision(object $objectService, array $decision, DateTimeImmutable $today): int {
		[$schedule, $raised] = $this->raiseInstalments(decision: $decision, today: $today);

		if ($raised > 0) {
			$decision['paymentSchedule'] = $schedule;
			$this->saveSchedule(objectService: $objectService, decision: $decision);
		}

		return $raised;
	}//end raiseForDecision()

	/**
	 * Raise the due instalments of one decision, marking each raised one on the schedule.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param DateTimeImmutable $today The day the run counts as.
	 *
	 * @return array{0: array<string, mixed>, 1: int} The schedule and how many instalments were raised.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
	 */
	private function raiseInstalments(array $decision, DateTimeImmutable $today): array {
		$schedule = (array)$decision['paymentSchedule'];
		$raised   = 0;
		foreach (array_keys((array)($schedule['instalments'] ?? [])) as $index) {
			$payable = $this->duePayable(decision: $decision, schedule: $schedule, index: $index, today: $today);
			if ($payable === null) {
				continue;
			}

			$schedule['instalments'][$index]['payableId'] = $payable['payableId'];
			$schedule['instalments'][$index]['raisedAt']  = $today->format('Y-m-d');
			++$raised;
		}

		return [$schedule, $raised];
	}//end raiseInstalments()

	/**
	 * Raise one instalment when it is due; null when it is not due, or finance refused or raised nothing.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param array<string, mixed> $schedule The schedule so far.
	 * @param int|string $index The instalment's position.
	 * @param DateTimeImmutable $today The day the run counts as.
	 *
	 * @return array<string, mixed>|null The payable, or null.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
	 */
	private function duePayable(array $decision, array $schedule, int|string $index, DateTimeImmutable $today): ?array {
		$instalment = (array)$schedule['instalments'][$index];
		if ($this->isDue(instalment: $instalment, today: $today) === false) {
			return null;
		}

		$payable = null;
		try {
			$payable = $this->raise(decision: $decision, schedule: $schedule, instalment: $instalment, index: (int)$index);
		} catch (Throwable $e) {
			$this->logRefused(decision: $decision, index: $index, error: $e);
		}

		return $payable;
	}//end duePayable()

	/**
	 * Log an instalment the finance app refused.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param int|string $index The instalment's position.
	 * @param Throwable $error Why finance refused it.
	 *
	 * @return void
	 */
	private function logRefused(array $decision, int|string $index, Throwable $error): void {
		$this->logger->warning(
			'Dossiq: the finance app refused an instalment; it stays open for the next run',
			['decision' => (string)($decision['id'] ?? ''), 'instalment' => $index, 'exception' => $error->getMessage()]
		);
	}//end logRefused()

	/**
	 * Save the decision with its updated payment schedule.
	 *
	 * @param object               $objectService OpenRegister's ObjectService.
	 * @param array<string, mixed> $decision      The decision, its payment schedule with the raised instalments marked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-advances-are-a-payment-schedule-raised-with-finance-when-due-req-sub-case-02
	 */
	private function saveSchedule(object $objectService, array $decision): void {
		$objectService->saveObject(
			object: $decision,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: AppIdentity::REGISTER_SLUG, schema: self::DECISION_SCHEMA),
				uuid: (string)($decision['id'] ?? $decision['uuid'] ?? '')
			)
		);
	}//end saveSchedule()

	/**
	 * Whether an instalment is due, unraised and free of an unmet condition.
	 *
	 * @param array<string, mixed> $instalment The instalment.
	 * @param DateTimeImmutable    $today      The day the run counts as.
	 *
	 * @return bool
	 */
	private function isDue(array $instalment, DateTimeImmutable $today): bool {
		if ($this->isOpen(instalment: $instalment) === false) {
			return false;
		}

		return substr((string)$instalment['dueOn'], 0, 10) <= $today->format('Y-m-d');
	}//end isDue()

	/**
	 * Raise one instalment with the finance app.
	 *
	 * @param array<string, mixed> $decision   The decision.
	 * @param array<string, mixed> $schedule   Its payment schedule.
	 * @param array<string, mixed> $instalment The instalment.
	 * @param int                  $index      Its place in the schedule.
	 *
	 * @return array{payableId: string, state: string}|null The payable, or null when no finance app answers.
	 *
	 * @throws \RuntimeException When the finance app refuses the payout.
	 */
	private function raise(array $decision, array $schedule, array $instalment, int $index): ?array {
		$decisionId = (string)($decision['id'] ?? $decision['uuid'] ?? '');

		return $this->payouts->request(
			[
				'amountCents' => (int)$instalment['amountCents'],
				'payeeName' => (string)($decision['addressee']['name'] ?? ''),
				'iban' => (string)($schedule['payeeIban'] ?? ''),
				'reference' => (string)($decision['reference'] ?? $decisionId) . '-' . ($index + 1),
				'description' => (string)($instalment['label'] ?? ''),
				'correlationId' => $decisionId,
				'dueOn' => substr((string)$instalment['dueOn'], 0, 10),
				'linkedObjects' => [$decisionId, (string)($decision['caseId'] ?? '')],
			]
		);
	}//end raise()

	/**
	 * One page of decisions.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param int    $offset        Where the page starts.
	 *
	 * @return array<int, mixed>
	 */
	private function page(object $objectService, int $offset): array {
		$rows = $objectService->findAll(
			[
				'filters' => ['register' => AppIdentity::REGISTER_SLUG, 'schema' => self::DECISION_SCHEMA],
				'limit' => self::PAGE_SIZE,
				'offset' => $offset,
			]
		);

		return array_values((array)$rows);
	}//end page()
}//end class
