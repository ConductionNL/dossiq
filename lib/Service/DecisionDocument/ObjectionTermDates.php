<?php

/**
 * Dossiq ObjectionTermDates.
 *
 * The dates of the Awb 6:7 bezwaartermijn a beschikking starts the day it is
 * made public: the end of the term and the reminder one week before it. The
 * decision stores both; the clock that runs out is the case's remedy term
 * (`CaseRemedy::bindTerm`), whose breach archives the decision.
 *
 * What is left of ObjectionTermScheduler once the `bezwaarTrigger` record and
 * its own timer were drained and removed (one-term-capability task 4.4).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\DecisionDocument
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\DecisionDocument;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Service\TermTimerService;

/**
 * Computes the Awb 6:7 bezwaartermijn dates of a beschikking.
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class ObjectionTermDates {
	/**
	 * Constructor.
	 *
	 * @param TermTimerService|null $timerService Rolls an end date onto a working day where the term says so.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?TermTimerService $timerService = null,
	) {
	}//end __construct()

	/**
	 * Compute the bezwaartermijn end date and its reminder date.
	 *
	 * Six weeks from bekendmaking (Awb 6:7), reminder one week before. Six weeks
	 * is the term; where it LANDS is Algemene termijnenwet art. 1, so both dates
	 * go through the calendar the organisation administers. The reminder rolls
	 * too: one that falls on Tweede Kerstdag reaches nobody.
	 *
	 * The case type may declare its own term, and then that term is the one:
	 * the clause printed on the decision and the date stored on it come from
	 * one declaration, so a besluit cannot say forty-two days over a clock that
	 * runs for six weeks. A case type that declares nothing keeps the six weeks
	 * the Awb sets, which is what every case type did before the declaration
	 * existed.
	 *
	 * @param string $bekendmaking The bekendmaking date (Y-m-d).
	 * @param array<string, mixed> $definitie The term definition, when one is known;
	 *        `rollToWorkingDay` false returns the raw dates.
	 * @param integer $termDays The declared term in days, 0 for the statutory six weeks.
	 *
	 * @return array{endDate: string, herinnering: string} Both as `Y-m-d`.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function computeTermijn(string $bekendmaking, array $definitie = [], int $termDays = 0): array {
		$span = new DateInterval('P6W');
		if ($termDays > 0) {
			$span = new DateInterval('P' . $termDays . 'D');
		}

		$endDate = (new DateTimeImmutable($bekendmaking))->add($span);
		$herinnering = $endDate->sub(new DateInterval('P1W'));

		return [
			'endDate' => ($this->timerService?->rollTermEndFor(date: $endDate, definitie: $definitie) ?? $endDate)->format('Y-m-d'),
			'herinnering' => ($this->timerService?->rollTermEndFor(date: $herinnering, definitie: $definitie) ?? $herinnering)->format('Y-m-d'),
		];
	}//end computeTermijn()
}//end class
