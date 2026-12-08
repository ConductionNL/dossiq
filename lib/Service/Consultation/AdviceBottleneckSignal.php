<?php

/**
 * Dossiq AdviceBottleneckSignal.
 *
 * The coordinator's daily signal when advice requests pile up at one advisory
 * body (board DqDashboard, "Signaal voor de coördinator"; dossiq#5293). The day
 * runs on OpenRegister's timer engine, not on a dossiq clock: one timer under
 * {@see self::SUBJECT} breaches each day, and
 * {@see \OCA\Dossiq\Listener\AdviceBottleneckTimerFiredListener} calls
 * {@see self::run()}, which tells the coordinators about each advisory body
 * newly past the bottleneck threshold, and then {@see self::arm()} for the
 * next day.
 *
 * A body that stays flagged is signalled once, not every day: the bodies
 * signalled last are kept, and only a body that was not flagged at the last
 * run is told again. A body that drops below the threshold and later passes
 * it again is a new signal.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consultation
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
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consultation;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Signals the coordinators once per advisory body newly past the bottleneck threshold.
 *
 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
 */
class AdviceBottleneckSignal {

	/**
	 * The `source` the timer's metadata carries, so its fire is told apart from other timers.
	 */
	public const METADATA_SOURCE = 'dossiq-advice-bottleneck';

	/**
	 * The subject of the one daily timer.
	 */
	public const SUBJECT = 'dossiq-advice-bottleneck';

	/**
	 * The app setting holding the advisory bodies signalled at the last run, as a JSON list.
	 */
	public const SIGNALLED_KEY = 'consultation_bottleneck_signalled';

	/**
	 * Constructor.
	 *
	 * @param ConsultationRepository       $repository      The stored advice requests.
	 * @param ConsultationTerms            $terms           The Adviseringsbeheer settings, applied.
	 * @param SettingsService              $settingsService Resolves the timer engine.
	 * @param AdviceBottleneckNotice       $notice          Tells the coordinators.
	 * @param IAppConfig                   $appConfig       Keeps the bodies signalled last.
	 * @param LoggerInterface              $logger          Logs what could not be sent.
	 * @param ConsultationTaskListing|null $tasks           The consultations from their tasks (advice-onto-task 4.3).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConsultationRepository $repository,
		private readonly ConsultationTerms $terms,
		private readonly SettingsService $settingsService,
		private readonly AdviceBottleneckNotice $notice,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly ?ConsultationTaskListing $tasks = null,
	) {
	}//end __construct()

	/**
	 * Tell the coordinators about each advisory body newly past the threshold.
	 *
	 * @return int The number of advisory bodies signalled.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	public function run(): int {
		$signals = $this->signals();
		$earlier = $this->signalledBefore();
		$fresh   = array_values(
			array_filter($signals, static fn (array $signal): bool => in_array($signal['adviceAuthority'], $earlier, true) === false)
		);

		$this->notice->tellCoordinators(signals: $fresh);

		$this->appConfig->setValueString(
			AppIdentity::APP_ID,
			self::SIGNALLED_KEY,
			(string) json_encode(array_column($signals, 'adviceAuthority'))
		);

		return count($fresh);
	}//end run()

	/**
	 * The flagged advisory bodies now, each with its overdue requests and response time against the window before.
	 *
	 * The same figures the coordinator's Dashboard card reads, over every request rather than one reader's.
	 *
	 * @return array<int, array<string, mixed>> One row per flagged body: `adviceAuthority`, `overdue`, `averageDays`, `previousAverageDays`, `rising`.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-dashboard-must-show-consultation-kpis
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The board's figure functions are pure; the card and this signal share them.
	 */
	public function signals(): array {
		$days    = ConsultationTerms::BOTTLENECK_WINDOW_DAYS;
		$today   = (new DateTimeImmutable('today'))->format('Y-m-d');
		$since   = (new DateTimeImmutable($today))->modify('-' . $days . ' days')->format('Y-m-d');
		$twice   = ($this->tasks?->recent(days: 2 * $days) ?? $this->repository->getRecentConsultations(days: 2 * $days));
		$waiting = ($this->tasks?->waiting() ?? $this->repository->getWaitingConsultations());
		$recent  = array_values(
			array_filter($twice, static fn (array $request): bool => substr((string) ($request['createdAt'] ?? ''), 0, 10) >= $since)
		);

		$bodies = AdviceRequestBoard::bodyFigures(report: $this->terms->bottlenecks(consultations: $recent), recent: $recent, today: $today);

		return AdviceRequestBoard::bottleneckSignals(
			bodies: $bodies,
			waiting: $waiting,
			requests: $twice,
			window: ['today' => $today, 'since' => $since]
		);
	}//end signals()

	/**
	 * Arm the one timer that breaches tomorrow, replacing any armed before.
	 *
	 * @return string FlowTimerEngine::ARMED, or UNAVAILABLE when the engine is absent or refused.
	 *
	 * @spec openspec/specs/consultation-management/spec.md#requirement-advisory-bodies-past-the-bottleneck-threshold-are-flagged
	 */
	public function arm(): string {
		$timers    = $this->timers();
		$cancelled = $timers->cancel(subjectUuid: self::SUBJECT, reason: 'Superseded by the next daily run', logContext: ['timer' => self::SUBJECT]);
		if ($cancelled !== null) {
			return $cancelled;
		}

		return $timers->arm(config: fn (): array => $this->timerConfig(timers: $timers), logContext: ['timer' => self::SUBJECT]);
	}//end arm()

	/**
	 * The timer configuration: one calendar day from midnight today.
	 *
	 * @param FlowTimerEngine $timers The engine wrapper, for the escalation rule.
	 *
	 * @return array<string, mixed> The timer configuration.
	 */
	private function timerConfig(FlowTimerEngine $timers): array {
		return [
			'subjectType'     => 'object',
			'subjectUuid'     => self::SUBJECT,
			'appId'           => AppIdentity::APP_ID,
			'title'           => 'Knelpunt bij een adviesinstantie',
			'purpose'         => 'due',
			'legalEffect'     => 'none',
			'sla'             => ['value' => 1, 'unit' => 'calendarDays'],
			'escalationRules' => [$timers->rule(trigger: 'slaBreached', offset: 0, unit: 'calendarDays', message: 'advies-knelpunt')],
			'anchorEvent'     => 'advice_bottleneck_check',
			'anchorEventAt'   => new DateTimeImmutable('today'),
			'metadata'        => ['source' => self::METADATA_SOURCE],
		];
	}//end timerConfig()

	/**
	 * The advisory bodies signalled at the last run.
	 *
	 * @return array<int, string> The bodies.
	 */
	private function signalledBefore(): array {
		$stored = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, self::SIGNALLED_KEY, '[]'), true);
		if (is_array($stored) === false) {
			return [];
		}

		return array_values(array_filter($stored, 'is_string'));
	}//end signalledBefore()

	/**
	 * OpenRegister's flow timer engine for this timer.
	 *
	 * @return FlowTimerEngine
	 */
	private function timers(): FlowTimerEngine {
		return new FlowTimerEngine(settingsService: $this->settingsService, logger: $this->logger, owner: 'Dossiq advice', timer: 'bottleneck timer');
	}//end timers()
}//end class
