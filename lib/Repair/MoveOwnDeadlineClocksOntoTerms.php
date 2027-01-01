<?php

/**
 * Dossiq MoveOwnDeadlineClocksOntoTerms repair step
 *
 * Before one-term-capability an open permit case from the national intake
 * counted its own deadline (40 or 130 working days, `deadlineDate`) on its own
 * timer (`<case>:dso`). New cases run their case type's statutory term. This
 * step moves the open ones made before that: a term instance is bound when the
 * case has none, its own timer is cancelled, a moved date is recorded as a
 * `rebound` event and listed. Then the two lead settings that timer read are
 * converted into the rungs they meant, reported, and deleted.
 *
 * Idempotent: a case with a statutory term only has its old timer cancelled
 * again. Never fails the upgrade: an unreadable store is a warning.
 *
 * @category Repair
 * @package  OCA\Dossiq\Repair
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\Support\CaseClockRebind;
use OCA\Dossiq\Repair\Support\CaseTimerSweep;
use OCA\Dossiq\Repair\Support\CaseTimerSweeper;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Binds the statutory term to every open case that counted its own deadline.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
 */
class MoveOwnDeadlineClocksOntoTerms implements IRepairStep {
	/**
	 * The statuses in which the old clock ran.
	 *
	 * @var array<int, string>
	 */
	private const OPEN_STATUSES = ['submitted', 'in_handling'];

	/**
	 * The lead settings the old timer read, in working days, with the default it fell back to.
	 *
	 * @var array<string, int>
	 */
	private const LEADS = [
		'dso_deadline_warning_weeks_warning' => 14,
		'dso_deadline_warning_weeks_critical' => 5,
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService               $settingsService Reaches OpenRegister, the case schema and the timer engine.
	 * @param TermServiceInterface          $terms           The case's term instances.
	 * @param TermResolutionInterface       $resolution      Which definition a case gets.
	 * @param CaseTypeSlugResolverInterface $slugs           The case type uuid to its slug.
	 * @param IntakeTermStartInterface      $intake          When a term starts.
	 * @param IAppConfig                    $appConfig       The two lead settings.
	 * @param LoggerInterface               $logger          The run's summary.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TermServiceInterface $terms,
		private readonly TermResolutionInterface $resolution,
		private readonly CaseTypeSlugResolverInterface $slugs,
		private readonly IntakeTermStartInterface $intake,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function getName(): string {
		return 'Move open cases that counted their own deadline onto their statutory term';
	}//end getName()

	/**
	 * Move every open case, then retire the two lead settings.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-every-clock-on-a-case-is-a-term-instance-req-term-one-01
	 */
	public function run(IOutput $output): void {
		$counts = [CaseClockRebind::BOUND => 0, CaseClockRebind::KEPT => 0, CaseClockRebind::UNBOUND => 0, 'moved' => 0];
		$rebind = $this->rebind();

		$sweep = $this->sweepOf(
			each: function (array $case) use ($rebind, $output, &$counts): void {
				$this->count(answer: $rebind->rebind(case: $case), case: $case, output: $output, counts: $counts);
			}
		);
		if ((new CaseTimerSweeper(settingsService: $this->settingsService, logger: $this->logger))->sweep(sweep: $sweep) === false) {
			$output->warning('OpenRegister or the case schema is not available. Skipping the move onto statutory terms.');
			return;
		}

		$this->report(output: $output, counts: $counts);
		$this->retireLeads(output: $output);
	}//end run()

	/**
	 * The rebind that moves one case's own deadline clock onto its statutory term.
	 *
	 * @return CaseClockRebind The rebind.
	 */
	private function rebind(): CaseClockRebind {
		return new CaseClockRebind(
			terms: $this->terms,
			resolution: $this->resolution,
			slugs: $this->slugs,
			intake: $this->intake,
			timers: new FlowTimerEngine(settingsService: $this->settingsService, logger: $this->logger, owner: 'Dossiq', timer: 'own deadline timer'),
			timerSuffix: ':dso',
		);
	}//end rebind()

	/**
	 * The sweep over every open case.
	 *
	 * @param \Closure $each What to do with one case.
	 *
	 * @return CaseTimerSweep The sweep.
	 */
	private function sweepOf($each): CaseTimerSweep {
		$sweep = new CaseTimerSweep();
		$sweep->migration = 'own deadline clock';
		$sweep->filters = ['dsoStatus' => self::OPEN_STATUSES, '_limit' => 1000];
		$sweep->each = $each;
		return $sweep;
	}//end sweepOf()

	/**
	 * Log and print how many cases were bound, kept, left unbound and moved.
	 *
	 * @param IOutput            $output The upgrade output.
	 * @param array<string, int> $counts The counts.
	 *
	 * @return void
	 */
	private function report(IOutput $output, array $counts): void {
		$this->logger->info('Dossiq: open cases moved onto their statutory term', $counts);
		$output->info(
			sprintf(
				'Statutory terms: %d bound, %d already bound, %d without a term definition, %d dates moved.',
				$counts[CaseClockRebind::BOUND],
				$counts[CaseClockRebind::KEPT],
				$counts[CaseClockRebind::UNBOUND],
				$counts['moved']
			)
		);
	}//end report()

	/**
	 * Count one case's outcome, and list it when its date moved or no term could be bound.
	 *
	 * @param array{outcome: string, from: string, to: string} $answer What the rebind did.
	 * @param array<string, mixed>                             $case   The case.
	 * @param IOutput                                          $output The upgrade output.
	 * @param array<string, int>                               $counts The running counts.
	 *
	 * @return void
	 */
	private function count(array $answer, array $case, IOutput $output, array &$counts): void {
		$counts[$answer['outcome']]++;
		$name = (string)($case['identifier'] ?? ($case['id'] ?? ''));
		if ($answer['outcome'] === CaseClockRebind::UNBOUND) {
			$output->warning(sprintf('Case %s: its case type declares no statutory term, so none was bound.', $name));
		}

		if ($answer['from'] !== '') {
			$counts['moved']++;
			$output->info(sprintf('Case %s: deadline %s is now %s.', $name, $answer['from'], $answer['to']));
		}
	}//end count()

	/**
	 * Report an administrator's own lead as the rungs it meant, then delete both settings.
	 *
	 * The old leads counted working days before the end; a definition's
	 * rungs count calendar days, so a lead converts as days x 7 / 5, rounded up.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 */
	private function retireLeads(IOutput $output): void {
		$rungs = [];
		$own = false;
		foreach (self::LEADS as $key => $default) {
			$value = (int)$this->appConfig->getValueString(app: AppIdentity::APP_ID, key: $key, default: (string)$default);
			if ($value <= 0) {
				$value = $default;
			}

			$own = ($own === true || $value !== $default);
			$rungs[] = (int)ceil($value * 7 / 5);
			$this->appConfig->deleteKey(app: AppIdentity::APP_ID, key: $key);
		}

		if ($own === true) {
			$rungs[] = 0;
			$output->warning(
				sprintf(
					'The permit deadline warning leads were changed on this instance. '
					. 'Set "Tell the handler at" to [%s] on the omgevingsvergunning term definitions to keep them.',
					implode(', ', $rungs)
				)
			);
		}
	}//end retireLeads()
}//end class
