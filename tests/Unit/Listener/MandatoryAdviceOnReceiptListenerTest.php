<?php

/**
 * A received case queues its mandatory-advice job only when it names both itself and its case type.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\BackgroundJob\MandatoryAdviceJob;
use OCA\Dossiq\Kernel\Contracts\ObjectSchemaSlugResolverInterface;
use OCA\Dossiq\Listener\MandatoryAdviceOnReceiptListener;
use OCA\Dossiq\Service\Intake\ReceiptMoment;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Dossiq\Listener\MandatoryAdviceOnReceiptListener::class)]
class MandatoryAdviceOnReceiptListenerTest extends TestCase {

	/**
	 * The jobs queued for one received object.
	 *
	 * @param array<string, mixed>|null $received The object the receipt answers, or null for none.
	 * @param string                    $slug     The schema slug the object resolves to.
	 *
	 * @return array<int, array<int, mixed>> The queued [job, argument] pairs.
	 */
	private function queuedFor(?array $received, string $slug='case'): array {
		$receipt = $this->createMock(ReceiptMoment::class);
		$receipt->method('receivedObject')->willReturn($received);
		$schemas = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$schemas->method('resolveFromPayload')->willReturn($slug);

		$queued = [];
		$queue = $this->createMock(IJobList::class);
		$queue->method('add')->willReturnCallback(
			static function (string $job, mixed $argument) use (&$queued): void {
				$queued[] = [$job, $argument];
			}
		);

		(new MandatoryAdviceOnReceiptListener(schemas: $schemas, queue: $queue, receipt: $receipt))->handle(new Event());

		return $queued;
	}//end queuedFor()

	/**
	 * A received case with an id and a case type queues one job for it.
	 *
	 * @return void
	 */
	public function testAReceivedCaseQueuesItsAdviceJob(): void {
		$this->assertSame(
			expected: [[MandatoryAdviceJob::class, ['caseId' => 'case-1', 'caseTypeId' => 'type-1']]],
			actual: $this->queuedFor(received: ['uuid' => 'case-1', 'caseType' => 'type-1'])
		);
	}//end testAReceivedCaseQueuesItsAdviceJob()

	/**
	 * A case without a case type, or without an id, queues nothing: the job could not find either.
	 *
	 * @return void
	 */
	public function testACaseMissingItsIdOrCaseTypeQueuesNothing(): void {
		$this->assertSame(expected: [], actual: $this->queuedFor(received: ['id' => 'case-1']));
		$this->assertSame(expected: [], actual: $this->queuedFor(received: ['caseType' => 'type-1']));
	}//end testACaseMissingItsIdOrCaseTypeQueuesNothing()

	/**
	 * Nothing received, or another schema's object, queues nothing.
	 *
	 * @return void
	 */
	public function testNothingReceivedOrAnotherObjectQueuesNothing(): void {
		$this->assertSame(expected: [], actual: $this->queuedFor(received: null));
		$this->assertSame(expected: [], actual: $this->queuedFor(received: ['id' => 'x', 'caseType' => 'y'], slug: 'task'));
	}//end testNothingReceivedOrAnotherObjectQueuesNothing()

	/**
	 * A quiet event asks no adviser for advice, even for a case that looks received.
	 *
	 * @return void
	 */
	public function testAQuietEventQueuesNothing(): void {
		$receipt = $this->createMock(ReceiptMoment::class);
		$receipt->method('receivedObject')->willReturn(['uuid' => 'case-1', 'caseType' => 'type-1']);
		$schemas = $this->createMock(ObjectSchemaSlugResolverInterface::class);
		$schemas->method('resolveFromPayload')->willReturn('case');
		$queue = $this->createMock(IJobList::class);
		$queue->expects($this->never())->method('add');

		$quiet = new class() extends Event {
			/**
			 * Reports whether the write was quiet.
			 *
			 * @return bool
			 */
			public function isQuiet(): bool {
				return true;
			}
		};
		(new MandatoryAdviceOnReceiptListener(schemas: $schemas, queue: $queue, receipt: $receipt))->handle($quiet);
	}//end testAQuietEventQueuesNothing()
}//end class
