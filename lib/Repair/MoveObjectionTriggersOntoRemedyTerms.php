<?php

/**
 * Dossiq MoveObjectionTriggersOntoRemedyTerms repair step
 *
 * Before one-term-capability every decision that went out wrote an
 * objection-period trigger with its own timer, which archived the decision
 * when the period ran out. The remedy term now does that, declared on the case
 * type (`remedy.onExpiry`). This step hands every active trigger over: the
 * decision gets its remedy term when its case has none, the trigger's timer is
 * cancelled and the trigger switched off. A trigger that cannot be bound (its
 * case type declares no remedy, its decision or case is gone, no announcement
 * day) keeps its timer and is listed; the old schema is drained only once that
 * list is empty on the live instances.
 *
 * Idempotent: a switched-off trigger is not read again.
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
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */

declare(strict_types=1);

namespace OCA\Dossiq\Repair;

use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\Support\ObjectionTriggerRebind;
use OCA\Dossiq\Repair\Support\RunsUnderSystemIdentity;
use OCA\Dossiq\Service\DecisionDocument\CaseRemedy;
use OCA\Dossiq\Service\DecisionDocument\DecisionDocumentRepository;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Hands every active objection-period trigger to the remedy term of its decision.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
 */
class MoveObjectionTriggersOntoRemedyTerms implements IRepairStep {
	use RunsUnderSystemIdentity;
	use SearchesObjects;

	/**
	 * The settings key of the trigger schema.
	 */
	private const SCHEMA_KEY = 'bezwaar_trigger_schema';

	/**
	 * Constructor.
	 *
	 * @param SettingsService            $settingsService Reaches OpenRegister, the schema and the timer engine.
	 * @param TermServiceInterface       $terms           The case's term instances.
	 * @param CaseRemedy                 $remedies        Binds a decision's remedy term.
	 * @param DecisionDocumentRepository $decisions       Reads a trigger's decision.
	 * @param LoggerInterface            $logger          The run's summary.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TermServiceInterface $terms,
		private readonly CaseRemedy $remedies,
		private readonly DecisionDocumentRepository $decisions,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	#[Override]
	public function getName(): string {
		return 'Move active objection-period triggers onto the remedy term of their decision';
	}//end getName()

	/**
	 * Hand every active trigger over and report the ones that could not be.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/specs/termijn-binding/spec.md#requirement-what-happens-when-a-remedy-term-expires-is-declared-req-term-one-02
	 */
	#[Override]
	public function run(IOutput $output): void {
		$target = $this->triggerTarget();
		if ($target === null) {
			$output->warning('OpenRegister or the objection-period trigger schema is not available. Skipping the move onto remedy terms.');
			return;
		}

		$counts = [];
		$work = function () use ($target, $output, &$counts): void {
			$counts = $this->rebindAll(target: $target, output: $output);
		};
		$this->withSystemIdentity(objectService: $target[0], work: $work);
		$this->report(output: $output, counts: $counts);
	}//end run()

	/**
	 * OpenRegister's object service, the register and the trigger schema, or null when one is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null Where the triggers live.
	 */
	private function triggerTarget(): array|null {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue(self::SCHEMA_KEY);
		if ($this->settingsService->isOpenRegisterAvailable() === false || $objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end triggerTarget()

	/**
	 * Hand every active trigger over, switch each off, and count the outcomes.
	 *
	 * @param array{0: object, 1: string, 2: string} $target Where the triggers live.
	 * @param IOutput                                $output The upgrade output.
	 *
	 * @return array<string, int> The bound, kept and unbound counts.
	 */
	private function rebindAll(array $target, IOutput $output): array {
		[$objectService, $register, $schema] = $target;
		$counts = [ObjectionTriggerRebind::BOUND => 0, ObjectionTriggerRebind::KEPT => 0, ObjectionTriggerRebind::UNBOUND => 0];
		$rebind = $this->rebinder();
		foreach ($this->activeTriggers(objectService: $objectService, register: $register, schema: $schema) as $trigger) {
			$outcome = $rebind->rebind(trigger: $trigger);
			$counts[$outcome]++;
			if ($outcome === ObjectionTriggerRebind::UNBOUND) {
				$this->warnUnbound(trigger: $trigger, output: $output);
				continue;
			}

			$this->switchOff(trigger: $trigger, target: $target);
		}

		return $counts;
	}//end rebindAll()

	/**
	 * Log and print how many triggers were bound, already bound and left on their own timer.
	 *
	 * @param IOutput            $output The upgrade output.
	 * @param array<string, int> $counts The counts.
	 *
	 * @return void
	 */
	private function report(IOutput $output, array $counts): void {
		$this->logger->info('Dossiq: objection-period triggers moved onto remedy terms', $counts);
		$output->info(
			sprintf(
				'Remedy terms: %d bound, %d already bound, %d triggers left on their own timer.',
				$counts[ObjectionTriggerRebind::BOUND],
				$counts[ObjectionTriggerRebind::KEPT],
				$counts[ObjectionTriggerRebind::UNBOUND]
			)
		);
	}//end report()

	/**
	 * The per-trigger handover.
	 *
	 * @return ObjectionTriggerRebind
	 */
	private function rebinder(): ObjectionTriggerRebind {
		return new ObjectionTriggerRebind(
			terms: $this->terms,
			remedies: $this->remedies,
			decisions: $this->decisions,
			timers: new FlowTimerEngine(settingsService: $this->settingsService, logger: $this->logger, owner: 'Dossiq', timer: 'objection-period timer'),
		);
	}//end rebinder()

	/**
	 * List a trigger that stays on its own timer.
	 *
	 * @param array<string, mixed> $trigger The trigger.
	 * @param IOutput              $output  The upgrade output.
	 *
	 * @return void
	 */
	private function warnUnbound(array $trigger, IOutput $output): void {
		$output->warning(
			sprintf(
				'Objection-period trigger %s (decision %s) could not be bound and keeps its own timer.',
				(string)($trigger['id'] ?? ($trigger['uuid'] ?? '')),
				(string)($trigger['decisionId'] ?? '')
			)
		);
	}//end warnUnbound()

	/**
	 * Switch a handed-over trigger off.
	 *
	 * @param array<string, mixed>                   $trigger The trigger.
	 * @param array{0: object, 1: string, 2: string} $target  The object service, the register and the schema.
	 *
	 * @return void
	 */
	private function switchOff(array $trigger, array $target): void {
		$triggerId = (string)($trigger['id'] ?? ($trigger['uuid'] ?? ''));
		try {
			$this->patchObjectAsArray(
				objectService: $target[0],
				register: $target[1],
				schema: $target[2],
				id: $triggerId,
				changes: ['archiveTriggerActive' => false]
			);
		} catch (Throwable $e) {
			$this->warnNotSwitchedOff(triggerId: $triggerId, error: $e);
		}
	}//end switchOff()

	/**
	 * Log a handed-over trigger that could not be switched off.
	 *
	 * @param string    $triggerId The trigger id.
	 * @param Throwable $error     The failure.
	 *
	 * @return void
	 */
	private function warnNotSwitchedOff(string $triggerId, Throwable $error): void {
		$this->logger->warning(
			'Dossiq: a handed-over objection-period trigger could not be switched off',
			['trigger' => $triggerId, 'error' => $error->getMessage()]
		);
	}//end warnNotSwitchedOff()

	/**
	 * The active triggers, or none when they cannot be read (logged).
	 *
	 * @param object $objectService OpenRegister's object service.
	 * @param string $register      The register.
	 * @param string $schema        The trigger schema.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function activeTriggers(object $objectService, string $register, string $schema): array {
		try {
			return $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['archiveTriggerActive' => true, '_limit' => 1000],
			);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq: the objection-period triggers could not be read', ['error' => $e->getMessage()]);
			return [];
		}
	}//end activeTriggers()
}//end class
