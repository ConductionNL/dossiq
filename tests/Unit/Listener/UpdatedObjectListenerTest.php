<?php

/**
 * UpdatedObjectListener characterisation.
 *
 * Pins the frame the best-effort update listeners share: only an object update
 * reaches the work, and a failure in the work is handed to the listener's own
 * failure handling instead of reaching the save.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\UpdatedObjectListener;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * The shared frame of the update listeners.
 *
 * @covers \OCA\Dossiq\Listener\UpdatedObjectListener
 */
class UpdatedObjectListenerTest extends TestCase {

	/**
	 * An object update reaches the work and nothing is reported.
	 *
	 * @return void
	 */
	public function testAnObjectUpdateReachesTheWork(): void {
		$listener = $this->listener(failure: null);

		$listener->handle($this->createMock(ObjectUpdatedEvent::class));

		self::assertSame(1, $listener->worked);
		self::assertSame([], $listener->reported);
	}//end testAnObjectUpdateReachesTheWork()

	/**
	 * Any other event is ignored.
	 *
	 * @return void
	 */
	public function testAnotherEventIsIgnored(): void {
		$listener = $this->listener(failure: new RuntimeException('never'));

		$listener->handle(new Event());

		self::assertSame(0, $listener->worked);
		self::assertSame([], $listener->reported);
	}//end testAnotherEventIsIgnored()

	/**
	 * A failure in the work is reported and does not reach the caller.
	 *
	 * @return void
	 */
	public function testAFailureIsReportedAndNotThrown(): void {
		$listener = $this->listener(failure: new RuntimeException('boom'));

		$listener->handle($this->createMock(ObjectUpdatedEvent::class));

		self::assertSame(['boom'], $listener->reported);
	}//end testAFailureIsReportedAndNotThrown()

	/**
	 * A listener whose work throws the given failure, or works when there is none.
	 *
	 * @param Throwable|null $failure What the work throws.
	 *
	 * @return UpdatedObjectListener&object{worked: int, reported: array<int, string>}
	 */
	private function listener(?Throwable $failure): UpdatedObjectListener {
		return new class ($failure) extends UpdatedObjectListener {
			/**
			 * How many times the work ran.
			 *
			 * @var int
			 */
			public int $worked = 0;

			/**
			 * The messages of the reported failures.
			 *
			 * @var array<int, string>
			 */
			public array $reported = [];

			/**
			 * @param Throwable|null $failure What the work throws.
			 */
			public function __construct(private readonly ?Throwable $failure) {
			}

			/**
			 * @param ObjectUpdatedEvent $event The update.
			 *
			 * @return void
			 */
			protected function updated(ObjectUpdatedEvent $event): void {
				$this->worked++;
				if ($this->failure !== null) {
					throw $this->failure;
				}
			}

			/**
			 * @param Throwable $error What went wrong.
			 *
			 * @return void
			 */
			protected function failed(Throwable $error): void {
				$this->reported[] = $error->getMessage();
			}
		};
	}//end listener()
}//end class
