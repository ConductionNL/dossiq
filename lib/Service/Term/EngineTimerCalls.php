<?php

/**
 * Dossiq Engine Timer Calls
 *
 * Every call dossiq makes on the engine's FlowTimerService for a term: arm
 * one, and suspend, resume, extend or cancel the ones armed. An absent or
 * refusing engine is logged and answered as nothing done, so the domain flow
 * proceeds on case data.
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
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\TermTimerServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\TimerChange;
use OCA\OpenRegister\Kernel\Contracts\TimerSubjectRef;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerAct;
use OCA\OpenRegister\Service\Flow\Timer\TimerDecision;
use OCA\OpenRegister\Service\Flow\Timer\TimerExtensionRequest;
use OCA\OpenRegister\Service\Flow\Timer\TimerSuspension;
use Psr\Log\LoggerInterface;

/**
 * The engine timer calls of a term.
 *
 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class EngineTimerCalls {

	/**
	 * Whether the absent engine was logged already, so a request with many
	 * timer calls logs it once.
	 *
	 * @var boolean
	 */
	private bool $absenceLogged = false;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Lazy OpenRegister access.
	 * @param LoggerInterface $logger          Logger.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Arm one timer, returning the persisted uuid.
	 *
	 * @param array<string, mixed>                 $config The engine arm configuration.
	 * @param array{kind: string, instance: string} $term   Which term kind and which instance, for logging.
	 *
	 * @return string|null The timer uuid, or null on an unavailable or refusing engine.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function arm(array $config, array $term): ?string {
		$engine = $this->engine();
		if ($engine === null) {
			return null;
		}

		try {
			return $this->armOn(engine: $engine, arm: ['config' => $config, 'term' => $term]);
		} catch (\Throwable $e) {
			$this->logFailure(operation: 'arm ' . $term['kind'], timerId: $term['instance'], error: $e);
			return null;
		}
	}//end arm()

	/**
	 * Arm one timer on the engine and log it.
	 *
	 * @param object                                $engine The engine timer service.
	 * @param array{config: array<string, mixed>, term: array{kind: string, instance: string}} $arm The arm config and the term, for logging.
	 *
	 * @return string The timer uuid.
	 *
	 * @throws \Throwable When the engine refuses.
	 */
	private function armOn(object $engine, array $arm): string {
		['config' => $config, 'term' => $term] = $arm;
		$uuid = (string)$engine->arm(config: $config, actor: null)->getUuid();
		$this->logger->info(
			'Dossiq termijn: engine timer armed',
			['kind' => $term['kind'], 'instance' => $term['instance'], 'timer' => $uuid]
		);
		return $uuid;
	}//end armOn()

	/**
	 * Suspend the beslistermijn timer (opschorting, AWB 4:5).
	 *
	 * The engine banks the consumed budget: while suspended the timer
	 * neither fires nor escalates nor reports overdue, and resuming
	 * re-projects from the unconsumed remainder.
	 *
	 * @param string $timerId The engine timer uuid ('' when the term has none).
	 * @param string $reason The opschorting rationale (recorded as evidence).
	 * @param DateTimeImmutable|null $until The expected pause end, display-only.
	 *
	 * @return bool True when the engine suspended the timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function suspend(string $timerId, string $reason, ?DateTimeImmutable $until): bool {
		$engine = $this->engineFor(timerId: $timerId);
		if ($engine === null) {
			return false;
		}

		try {
			$engine->suspend(new TimerSuspension(uuid: $timerId, reason: $reason, until: $until, basis: 'Awb 4:5'), $this->act(actor: null));
			return true;
		} catch (\Throwable $e) {
			$this->logFailure(operation: 'suspend', timerId: $timerId, error: $e);
			return false;
		}
	}//end suspend()

	/**
	 * Resume the beslistermijn timer after an aanvulling (AWB 4:15).
	 *
	 * @param string $timerId The engine timer uuid ('' when the term has none).
	 * @param string $reason Why the term resumes.
	 *
	 * @return bool True when the engine resumed the timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function resume(string $timerId, string $reason): bool {
		$engine = $this->engineFor(timerId: $timerId);
		if ($engine === null) {
			return false;
		}

		try {
			$engine->resume(new TimerDecision(uuid: $timerId, reason: $reason), $this->act(actor: null));
			return true;
		} catch (\Throwable $e) {
			$this->logFailure(operation: 'resume', timerId: $timerId, error: $e);
			return false;
		}
	}//end resume()

	/**
	 * Mirror a verdaging (AWB 4:14) to the engine timer.
	 *
	 * The standard mode uses the engine's bounded `extend()`; the
	 * supervisor mode (AWB 4:14 lid 3) uses the separately authorized
	 * `extendWithOverride()`. Dossiq's own ceiling check has already run:
	 * the domain is authoritative, the engine records the same decision on
	 * the clock.
	 *
	 * @param string $timerId The engine timer uuid ('' when the term has none).
	 * @param int $days How many days the deadline moves.
	 * @param string $rationale The verdaging motivering.
	 * @param bool $supervisor True for the AWB 4:14 lid 3 override path.
	 *
	 * @return bool True when the engine extended the timer.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function extendBy(string $timerId, int $days, string $rationale, bool $supervisor): bool {
		$engine = null;
		if ($days > 0) {
			$engine = $this->engineFor(timerId: $timerId);
		}

		if ($engine === null) {
			return false;
		}

		return $this->extend(
			engine: $engine,
			extension: ['timerId' => $timerId, 'days' => $days, 'rationale' => $rationale, 'supervisor' => $supervisor]
		);
	}//end extendBy()

	/**
	 * Extend the engine timer, through the supervisor override when asked; a refusal is logged.
	 *
	 * @param object                                                               $engine    The engine timer service.
	 * @param array{timerId: string, days: int, rationale: string, supervisor: bool} $extension The timer, how many days the
	 *                                                                                        deadline moves, the motivering
	 *                                                                                        and whether it is the override.
	 *
	 * @return bool True when the engine extended the timer.
	 */
	private function extend(object $engine, array $extension): bool {
		try {
			$this->requestExtension(engine: $engine, extension: $extension);
			return true;
		} catch (\Throwable $e) {
			$this->logFailure(operation: 'extend', timerId: $extension['timerId'], error: $e);
			return false;
		}
	}//end extend()

	/**
	 * Ask the engine to extend the timer, through the supervisor override when asked.
	 *
	 * @param object                                                               $engine    The engine timer service.
	 * @param array{timerId: string, days: int, rationale: string, supervisor: bool} $extension The extension.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the engine refuses.
	 */
	private function requestExtension(object $engine, array $extension): void {
		$request = new TimerExtensionRequest(
			uuid: $extension['timerId'],
			amount: $extension['days'],
			unit: 'calendarDays',
			rationale: $extension['rationale']
		);
		if ($extension['supervisor'] === true) {
			$engine->extendWithOverride($request, $this->act(actor: 'supervisor'));
			return;
		}

		$engine->extend($request, $this->act(actor: null));
	}//end requestExtension()

	/**
	 * Cancel every open timer of an instance, in the operation that made
	 * the term terminal.
	 *
	 * @param string $instanceId The TermijnInstance id.
	 * @param string $reason Why, recorded on each timer.
	 *
	 * @return int How many timers were cancelled.
	 *
	 * @spec openspec/changes/archive/2026-11-21-termijnbewaking-op-engine-timers/tasks.md
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function cancel(string $instanceId, string $reason): int {
		$engine = $this->engineFor(timerId: $instanceId);
		if ($engine === null) {
			return 0;
		}

		try {
			return (int)$engine->cancelForSubject(
				subject: new TimerSubjectRef(type: 'object', uuid: $instanceId),
				change: new TimerChange(reason: $reason, actor: null)
			);
		} catch (\Throwable $e) {
			$this->logFailure(operation: 'cancel', timerId: $instanceId, error: $e);
			return 0;
		}
	}//end cancel()

	/**
	 * The act an engine call is made under: who, and now.
	 *
	 * @param string|null $actor Who acts; null for the system.
	 *
	 * @return FlowTimerAct The act.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `FlowTimerAct::of()` is OpenRegister's named constructor: it takes the
	 *  instant from the engine's own `FlowTimerValues`, which a plain `new` would bypass. One place makes the act, so
	 *  every call on a timer is stamped the same way the engine stamps it.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function act(?string $actor): FlowTimerAct {
		return FlowTimerAct::of(actor: $actor);
	}//end act()

	/**
	 * Resolve the engine, or null when OpenRegister (or the timer stack) is absent.
	 *
	 * An absent engine is logged once, naming it: the domain flow carries on
	 * on case data, and the warning is the operator's signal that no engine
	 * clock runs beside it.
	 *
	 * @return object|null The FlowTimerService.
	 *
	 * @spec openspec/specs/quality-gates/spec.md
	 */
	private function engine(): ?object {
		$engine = $this->settingsService->getOpenRegisterClass(TermTimerServiceInterface::ENGINE_CLASS);
		if ($engine === null && $this->absenceLogged === false) {
			$this->absenceLogged = true;
			$this->logger->warning(
				'Dossiq termijn: timer engine unavailable, domain flow continues on case data',
				['engine' => TermTimerServiceInterface::ENGINE_CLASS]
			);
		}

		return $engine;
	}//end engine()

	/**
	 * The engine, for a call on one timer: none when the timer is not known.
	 *
	 * @param string $timerId The timer or instance the call is about.
	 *
	 * @return object|null The engine, or null when there is no timer or no engine.
	 */
	private function engineFor(string $timerId): ?object {
		if ($timerId === '') {
			return null;
		}

		return $this->engine();
	}//end engineFor()

	/**
	 * Log a degraded engine call. The domain flow proceeds on case data;
	 * the log line is the operator's signal that the clocks diverged.
	 *
	 * @param string $operation Which lifecycle call failed.
	 * @param string $timerId The timer or instance involved.
	 * @param \Throwable $error The failure.
	 *
	 * @return void
	 */
	private function logFailure(string $operation, string $timerId, \Throwable $error): void {
		$this->logger->warning(
			'Dossiq termijn: engine timer call failed, domain flow continues on case data',
			['operation' => $operation, 'id' => $timerId, 'error' => $error->getMessage()]
		);
	}//end logFailure()
}//end class
