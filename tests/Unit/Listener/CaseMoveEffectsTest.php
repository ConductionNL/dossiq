<?php

/**
 * Unit tests for CaseMoveEffects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Lifecycle\CaseMoveNotes;
use OCA\Dossiq\Listener\CaseMoveEffects;
use OCA\Dossiq\Service\Transitions\CaseDeclarations;
use OCA\Dossiq\Service\Transitions\CaseMoveLedger;
use OCA\Dossiq\Service\Transitions\TransitionLabel;
use OCA\Dossiq\Service\Transitions\TransitionSpecReader;
use OCA\Dossiq\Service\WorkflowTemplateLoader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Lifecycle\TransitionActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionMove;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * CaseMoveEffects runs a committed case move's after-effects in the engine's order.
 */
class CaseMoveEffectsTest extends TestCase {

	private const EDGE = ['id' => 'edge-start', 'fromStatus' => 'st-ontvangen', 'toStatus' => 'st-behandeling', 'label' => 'In behandeling nemen'];

	private ObjectSchemaSlugResolverInterface&MockObject $slugs;

	private WorkflowTemplateLoader&MockObject $templates;

	private CaseDeclarations&MockObject $declarations;

	private TransitionSpecReader&MockObject $specReader;

	private CaseMoveLedger&MockObject $ledger;

	private TransitionLabel&MockObject $labels;

	private LoggerInterface&MockObject $logger;

	private CaseMoveNotes $notes;

	protected function setUp(): void {
		$this->slugs = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$this->templates = $this->createMock(WorkflowTemplateLoader::class);
		$this->declarations = $this->createMock(CaseDeclarations::class);
		$this->specReader = $this->createMock(TransitionSpecReader::class);
		$this->ledger = $this->createMock(CaseMoveLedger::class);
		$this->labels = $this->createMock(TransitionLabel::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->notes = new CaseMoveNotes();
	}

	private function listener(): CaseMoveEffects {
		return new CaseMoveEffects(
			slugResolver: $this->slugs,
			templates: $this->templates,
			declarations: $this->declarations,
			specReader: $this->specReader,
			ledger: $this->ledger,
			labels: $this->labels,
			logger: $this->logger,
			notes: $this->notes,
		);
	}

	private function event(bool $automatic=false, ?string $userId='behandelaar'): ObjectTransitionedEvent {
		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setObject(['caseType' => 'ct-1', 'status' => 'st-behandeling']);
		return new ObjectTransitionedEvent(
			object: $entity,
			move: new TransitionMove(action: 'edge-start', from: 'st-ontvangen', to: 'st-behandeling'),
			scope: new RegisterSchemaRef(register: 'dossiq', schema: 'case'),
			actor: new TransitionActor(userId: $userId, automatic: $automatic),
		);
	}

	/**
	 * A committed case move retimes, records, dispatches checklist actions before the edge's, and writes back.
	 */
	public function testCommittedMoveRunsItsEffectsInOrder(): void {
		$case = ['caseType' => 'ct-1', 'status' => 'st-behandeling', 'id' => 'case-1'];
		$order = [];
		$this->slugs->method('resolveFromPayload')->willReturn('case');
		$this->templates->expects($this->once())->method('getTransitionForCase')->with($case, 'edge-start')->willReturn(self::EDGE);
		$this->labels->method('source')->willReturn('In behandeling nemen');
		$this->declarations->expects($this->once())->method('retime')->with('case-1', 'st-behandeling')
			->willReturnCallback(static function () use (&$order): void {
				$order[] = 'retime';
			});
		$this->declarations->method('checklistActions')->with('st-behandeling', $case, 'behandelaar')->willReturn([['type' => 'createTask', 'title' => 'Dossier compleet']]);
		$this->specReader->method('extractActions')->with(self::EDGE)->willReturn([['type' => 'sendEmail']]);
		$this->ledger->expects($this->once())->method('record')
			->with('case-1', $this->callback(static fn (array $move): bool => $move['fromStatus'] === 'st-ontvangen' && $move['label'] === 'In behandeling nemen' && $move['actor'] === 'behandelaar' && $move['via'] === ''))
			->willReturnCallback(static function () use (&$order): array {
				$order[] = 'record';
				return ['id' => 'rec-1'];
			});
		$this->ledger->expects($this->once())->method('dispatch')
			->with([['type' => 'createTask', 'title' => 'Dossier compleet'], ['type' => 'sendEmail']], $case, $this->anything(), ['id' => 'rec-1'])
			->willReturnCallback(static function () use (&$order): array {
				$order[] = 'dispatch';
				return [['type' => 'sendEmail', 'status' => 'failed']];
			});
		$this->ledger->expects($this->once())->method('writeBack')->with(['id' => 'rec-1'], [['type' => 'sendEmail', 'status' => 'failed']])
			->willReturnCallback(static function () use (&$order): array {
				$order[] = 'writeBack';
				return [];
			});

		$this->listener()->handle($this->event());

		$this->assertSame(['retime', 'record', 'dispatch', 'writeBack'], $order);
	}

	/**
	 * A move a rule made is recorded as automatic.
	 */
	public function testAutomaticMoveIsRecordedAsSuch(): void {
		$this->slugs->method('resolveFromPayload')->willReturn('case');
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->method('checklistActions')->willReturn([]);
		$this->specReader->method('extractActions')->willReturn([]);
		$this->ledger->expects($this->once())->method('record')
			->with('case-1', $this->callback(static fn (array $move): bool => $move['via'] === CaseMoveEffects::VIA_AUTOMATIC && $move['actor'] === ''))
			->willReturn([]);
		$this->ledger->method('dispatch')->willReturn([]);

		$this->listener()->handle($this->event(automatic: true, userId: null));
	}

	/**
	 * Another object's transition, and any other event, does nothing.
	 */
	public function testOtherObjectsAndEventsAreIgnored(): void {
		$this->slugs->method('resolveFromPayload')->willReturn('decision');
		$this->ledger->expects($this->never())->method('record');

		$this->listener()->handle($this->event());
		$this->listener()->handle(new Event());
	}

	/**
	 * A failing effect is logged and never thrown back into the committed move.
	 */
	public function testFailingEffectIsLoggedNotThrown(): void {
		$this->slugs->method('resolveFromPayload')->willReturn('case');
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->method('retime')->willThrowException(new RuntimeException('timer store down'));
		$this->logger->expects($this->once())->method('error');

		$this->listener()->handle($this->event());
	}

	/**
	 * The comment the stamp kept before the save lands in the status record, once.
	 */
	public function testKeptCommentLandsInTheRecord(): void {
		$this->slugs->method('resolveFromPayload')->willReturn('case');
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->method('checklistActions')->willReturn([]);
		$this->specReader->method('extractActions')->willReturn([]);
		$this->ledger->method('dispatch')->willReturn([]);
		$this->ledger->method('writeBack')->willReturnArgument(0);
		$this->ledger->expects($this->once())->method('record')
			->with('case-1', $this->callback(static fn (array $move): bool => $move['comment'] === 'Dossier is compleet'))
			->willReturn(['id' => 'rec-1']);
		$this->notes->keep(caseId: 'case-1', comment: 'Dossier is compleet');

		$this->listener()->handle($this->event());

		$this->assertNull($this->notes->take(caseId: 'case-1'));
	}

	/**
	 * The entity's data carries no `@self`, so a case is told by the entity's own schema.
	 */
	public function testACaseIsToldByTheEntitysSchema(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('case-1');
		$entity->setSchema('50');
		$entity->setObject(['caseType' => 'ct-1', 'status' => 'st-behandeling']);
		$event = new ObjectTransitionedEvent(
			object: $entity,
			move: new TransitionMove(action: 'edge-start', from: 'st-ontvangen', to: 'st-behandeling'),
			scope: new RegisterSchemaRef(register: 'dossiq', schema: 'case'),
			actor: new TransitionActor(userId: 'behandelaar', automatic: false),
		);
		$this->slugs->expects($this->once())->method('resolveFromPayload')
			->with($this->callback(static fn (array $payload): bool => ($payload['@self']['schema'] ?? null) === '50'))
			->willReturn('decision');
		$this->ledger->expects($this->never())->method('record');

		$this->listener()->handle($event);
	}

	/**
	 * A move dossiq's engine asked is recorded as the engine knew it, and its outcome goes back.
	 */
	public function testAnAskedMoveIsRecordedAsAskedAndItsOutcomeKept(): void {
		$this->slugs->method('resolveFromPayload')->willReturn('case');
		$this->templates->method('getTransitionForCase')->willReturn(self::EDGE);
		$this->declarations->method('checklistActions')->willReturn([]);
		$this->specReader->method('extractActions')->willReturn([]);
		$guards = [['type' => 'role', 'passed' => true]];
		$this->notes->keepMove(caseId: 'case-1', move: ['label' => 'Asked', 'evaluatedGuards' => $guards, 'via' => 'assistant', 'fromStatus' => 'stale', 'comment' => 'Klaar.']);
		$this->ledger->expects($this->once())->method('record')
			->with('case-1', $this->callback(static fn (array $move): bool => $move['label'] === 'Asked' && $move['evaluatedGuards'] === $guards && $move['via'] === 'assistant' && $move['fromStatus'] === 'st-ontvangen' && $move['comment'] === 'Klaar.'))
			->willReturn(['id' => 'rec-1']);
		$this->ledger->method('dispatch')->willReturn([]);
		$this->ledger->method('writeBack')->willReturn(['id' => 'rec-1', 'dispatchedActions' => []]);

		$this->listener()->handle($this->event());

		$this->assertSame([['id' => 'rec-1', 'dispatchedActions' => []], []], $this->notes->takeOutcome(caseId: 'case-1'));
		$this->assertNull($this->notes->takeMove(caseId: 'case-1'));
	}
}
