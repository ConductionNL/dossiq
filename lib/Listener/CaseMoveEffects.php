<?php

/**
 * Dossiq case move effects.
 *
 * Listens to OpenRegister's ObjectTransitionedEvent, which TransitionEngine
 * dispatches after a committed lifecycle move, and does for a case what
 * dossiq's own engine did after its save (change
 * case-status-on-the-openregister-edges-lifecycle, D-3): stop the old status's
 * clock and start the new one's, write the case status record, dispatch the new
 * status's checklist actions and then the edge's automatic actions, and write
 * their outcome back onto the record, which is where the partial outcome of
 * REQ-STE-14 is read from.
 *
 * Here and not in an OpenRegister lifecycle action, because those run before
 * the save: a mail sent for a save that then fails reports a move that never
 * happened.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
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

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Lifecycle\CaseMoveAftermath;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\TransitionLabel;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs a committed case move's after-effects.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/status-transition-engine/spec.md
 */
class CaseMoveEffects implements IEventListener {

	/**
	 * The `via` a status record carries when a rule, not a person, made the move.
	 */
	public const VIA_AUTOMATIC = 'automatic';

	/**
	 * Retimes, records, dispatches and writes back, as the engine does.
	 *
	 * @var CaseMoveAftermath
	 */
	private readonly CaseMoveAftermath $aftermath;

	/**
	 * Constructor.
	 *
	 * @param ObjectSchemaSlugResolverInterface $slugResolver Tells a case from any other object
	 * @param WorkflowTemplateLoader            $templates    Reads the performed edge from the case's template
	 * @param CaseDeclarations                  $declarations The status clock and the entered status's checklist actions
	 * @param TransitionSpecReader              $specReader   The edge's automatic actions
	 * @param CaseMoveLedger                    $ledger       Writes the status record, dispatches, writes back
	 * @param TransitionLabel                   $labels       The edge label's source text for the record
	 * @param LoggerInterface                   $logger       Reports an effect that could not run
	 * @param CaseMoveNotes                     $notes        The comment the move's stamp kept for the record
	 */
	public function __construct(
		private readonly ObjectSchemaSlugResolverInterface $slugResolver,
		private readonly WorkflowTemplateLoader $templates,
		CaseDeclarations $declarations,
		TransitionSpecReader $specReader,
		CaseMoveLedger $ledger,
		private readonly TransitionLabel $labels,
		private readonly LoggerInterface $logger,
		private readonly CaseMoveNotes $notes,
	) {
		$this->aftermath = new CaseMoveAftermath(declarations: $declarations, specReader: $specReader, ledger: $ledger);
	}//end __construct()

	/**
	 * Handle a committed transition; anything but a case is ignored.
	 *
	 * @param Event $event The event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/status-transition-engine/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectTransitionedEvent) === false) {
			return;
		}

		try {
			$this->carryOut(event: $event);
		} catch (Throwable $e) {
			// The move is committed; an effect that failed must not undo it.
			// The error is the operator's signal that the record or an action is missing.
			$this->logger->error(
				'Dossiq case move: the after-effects of a committed move did not run',
				['action' => $event->getAction(), 'error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Retime, record, dispatch and write back for one committed case move.
	 *
	 * @param ObjectTransitionedEvent $event The committed move
	 *
	 * @return void
	 */
	private function carryOut(ObjectTransitionedEvent $event): void {
		$entity = $event->getObject();
		$case = $entity->getObject();
		$caseId = (string)$entity->getUuid();
		$case['id'] = ($case['id'] ?? $caseId);
		// The entity's data carries no `@self`, so its schema is read off the entity.
		$schemaOf = ['@self' => ['schema' => (string)$entity->getSchema()]];
		if ($caseId === '' || $this->slugResolver->resolveFromPayload(payload: array_replace($schemaOf, $case)) !== 'case') {
			return;
		}

		$transition = ($this->templates->getTransitionForCase(case: $case, transitionId: $event->getAction()) ?? []);
		$actor = (string)($event->getUserId() ?? '');

		$outcome = $this->aftermath->follow(
			caseId: $caseId,
			case: $case,
			transition: $transition,
			move: $this->move(event: $event, transition: $transition, actor: $actor, caseId: $caseId)
		);
		$this->notes->keepOutcome(caseId: $caseId, outcome: $outcome);
	}//end carryOut()


	/**
	 * The move as the status record holds it.
	 *
	 * @param ObjectTransitionedEvent $event      The committed move
	 * @param array<string, mixed>    $transition The performed edge, or [] when the template no longer lists it
	 * @param string                  $actor      The actor
	 * @param string                  $caseId     The case's id, to take the move's kept comment
	 *
	 * @return array<string, mixed>
	 */
	private function move(ObjectTransitionedEvent $event, array $transition, string $actor, string $caseId): array {
		$label = '';
		if (array_key_exists('label', $transition) === true) {
			$label = $this->labels->source(transition: $transition);
		}

		$via = '';
		if ($event->isAutomatic() === true) {
			$via = self::VIA_AUTOMATIC;
		}

		$comment = $this->notes->take(caseId: $caseId);

		// A move dossiq's engine asked: its record says what the engine knew
		// (label, guards evaluated, via, comment); from, to and actor are OpenRegister's.
		$asked = ($this->notes->takeMove(caseId: $caseId) ?? []);

		return array_replace([
			'fromStatus' => $event->getFrom(),
			'toStatus' => $event->getTo(),
			'label' => $label,
			'comment' => $comment,
			'actor' => $actor,
			'via' => $via,
			'evaluatedGuards' => [],
			'noWorkflowTemplate' => false,
		], $asked, ['fromStatus' => $event->getFrom(), 'toStatus' => $event->getTo()]);
	}//end move()
}//end class
