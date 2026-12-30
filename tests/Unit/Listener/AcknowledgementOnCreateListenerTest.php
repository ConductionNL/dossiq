<?php

/**
 * AcknowledgementOnCreateListener unit tests.
 *
 * The trigger the ontvangstbevestiging never had, and the three ways it could
 * fail to be one: firing for objects that are not cases, short-circuiting on
 * every object because the schema guard reads an id where it expects a slug, or
 * sending inline and taking a case creation down with a mail server.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/burger-notifications/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\BackgroundJob\AcknowledgementDispatchJob;
use OCA\Dossiq\Listener\AcknowledgementOnCreateListener;
use OCA\Dossiq\Service\ObjectSchemaSlugResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectActivatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A created case queues its acknowledgement, and nothing else does.
 */
#[CoversClass(\OCA\Dossiq\Listener\AcknowledgementOnCreateListener::class)]
#[UsesClass(\OCA\Dossiq\Service\Intake\ReceiptMoment::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(\OCA\Dossiq\Service\WorkQueueService::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\QuietWrite::class)]
class AcknowledgementOnCreateListenerTest extends TestCase {

	/**
	 * Build a listener whose resolver answers with a given slug.
	 *
	 * @param string   $slug    The slug the resolver returns.
	 * @param IJobList $jobList The job list, usually a mock.
	 *
	 * @return AcknowledgementOnCreateListener The listener.
	 */
	private function listener(string $slug, IJobList $jobList): AcknowledgementOnCreateListener {
		$resolver = $this->createMock(ObjectSchemaSlugResolver::class);
		$resolver->method('resolveFromPayload')->willReturn($slug);

		return new AcknowledgementOnCreateListener(
			jobList: $jobList,
			slugResolver: $resolver,
			logger: $this->createMock(LoggerInterface::class),
		);
	}//end listener()

	/**
	 * An OpenRegister event carrying one case.
	 *
	 * @param array<string, mixed> $object The case payload.
	 *
	 * @return ObjectCreatedEvent The event.
	 */
	private function event(array $object): ObjectCreatedEvent {
		$entity = new ObjectEntity();
		$entity->setUuid((string)($object['id'] ?? 'c1'));
		$entity->setObject($object);

		return new ObjectCreatedEvent($entity);
	}//end event()

	/**
	 * A created case queues an acknowledgement, and queues it once.
	 *
	 * The intake channel is not read here on purpose: the listener queues and
	 * the service decides. Deciding in the listener would put the rule in two
	 * places, and the second copy is the one that goes stale.
	 *
	 * @return void
	 */
	public function testACreatedCaseQueuesItsAcknowledgement(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->once())
			->method('add')
			->with(
				AcknowledgementDispatchJob::class,
				['caseId' => 'case-9', 'attempt' => 1]
			);

		$this->listener(slug: 'case', jobList: $jobList)->handle(
			$this->event(object: ['id' => 'case-9', 'intakeChannel' => 'website'])
		);
	}//end testACreatedCaseQueuesItsAcknowledgement()

	/**
	 * A case a resync re-imports is not acknowledged again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/quiet-resync-notifies-nobody/specs/case-notifications/spec.md
	 */
	public function testAQuietlyWrittenCaseQueuesNoAcknowledgement(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		$entity = new ObjectEntity();
		$entity->setUuid('case-9');
		$entity->setObject(['id' => 'case-9']);
		$quiet = new class($entity) extends ObjectCreatedEvent {
			public function isQuiet(): bool {
				return true;
			}
		};

		$this->listener(slug: 'case', jobList: $jobList)->handle($quiet);
	}//end testAQuietlyWrittenCaseQueuesNoAcknowledgement()

	/**
	 * An object of another schema is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		$this->listener(slug: 'caseTask', jobList: $jobList)->handle($this->event(object: ['id' => 't1']));
	}//end testAnotherSchemaIsLeftAlone()

	/**
	 * A schema that cannot be resolved is fail-closed, not fail-open.
	 *
	 * 🔴 THIS IS THE ASSERTION THAT MATTERS MOST. Its sibling
	 * `DeadlineCaseCreatedListener` read the schema straight off the payload,
	 * where it is an ID and never a slug, so its guard short-circuited on EVERY
	 * object and no term was ever bound, silently, for months. An unresolvable
	 * schema must queue nothing rather than queue everything.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaQueuesNothing(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		$this->listener(slug: '', jobList: $jobList)->handle($this->event(object: ['id' => 'x1']));
	}//end testAnUnresolvableSchemaQueuesNothing()

	/**
	 * A case created without an id queues nothing, because nothing could run.
	 *
	 * @return void
	 */
	public function testACaseWithoutAnIdQueuesNothing(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->never())->method('add');

		$entity = new ObjectEntity();
		$entity->setObject(['intakeChannel' => 'email']);

		$this->listener(slug: 'case', jobList: $jobList)->handle(new ObjectCreatedEvent($entity));
	}//end testACaseWithoutAnIdQueuesNothing()

	/**
	 * A draft create queues no acknowledgement; sending the draft queues exactly one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-07-a-request-form-opens-the-case-at-once/specs/case-intake-destination/spec.md#requirement-the-case-create-must-carry-its-term-fields
	 */
	public function testADraftIsAcknowledgedWhenItIsSentNotWhenItIsSaved(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->expects($this->once())
			->method('add')
			->with(AcknowledgementDispatchJob::class, ['caseId' => 'case-d', 'attempt' => 1]);
		$listener = $this->listener(slug: 'case', jobList: $jobList);

		$draft = new ObjectEntity();
		$draft->setUuid('case-d');
		$draft->setObject(['id' => 'case-d']);
		$draft->setStatus('draft');
		$listener->handle(new ObjectCreatedEvent($draft));

		$sent = new ObjectEntity();
		$sent->setUuid('case-d');
		$sent->setObject(['id' => 'case-d']);
		$sent->setStatus('active');
		$listener->handle(new ObjectActivatedEvent($sent, new \DateTimeImmutable('2026-10-11T21:40:00+02:00')));
	}//end testADraftIsAcknowledgedWhenItIsSentNotWhenItIsSaved()
}//end class
