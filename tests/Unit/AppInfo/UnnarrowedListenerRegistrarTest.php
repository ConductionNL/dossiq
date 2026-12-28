<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\ObjectionAdviceRequestedListener;
use OCA\Dossiq\Listener\ObjectionDecisionListener;
use OCA\Dossiq\Listener\ObjectionDecisionOutcomeListener;
use OCA\Dossiq\Listener\DeliberationStartGuard;
use OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar;
use OCA\Dossiq\Service\InternalWriteMarker;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The objection status listeners follow updates, the deliberation guard runs
 * before both kinds of save, and one internal write marker is shared.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[UsesClass(\OCA\Dossiq\Service\InternalWriteMarker::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\UnnarrowedListenerRegistrar::class)]
class UnnarrowedListenerRegistrarTest extends TestCase {
	use RecordsRegistrations;

	public function testTheStatusListenersAndTheGuardAreRegistered(): void {
		(new UnnarrowedListenerRegistrar())->register(context: $this->recordingContext());

		$expected = [
			[ObjectUpdatedEvent::class, ObjectionAdviceRequestedListener::class, 0],
			[ObjectUpdatedEvent::class, ObjectionDecisionListener::class, 0],
			[ObjectCreatingEvent::class, DeliberationStartGuard::class, 0],
			[ObjectUpdatingEvent::class, DeliberationStartGuard::class, 0],
		];
		// The decision app is optional: its conclusion is listened to under whichever namespace exists.
		foreach (['OCA\Decidiq\Event\DecisionConcludedEvent', 'OCA\Decidesk\Event\DecisionConcludedEvent'] as $event) {
			if (class_exists($event) === true) {
				$expected[] = [$event, ObjectionDecisionOutcomeListener::class, 0];
			}
		}

		self::assertSame(
			$expected,
			$this->listeners
		);
	}//end testTheStatusListenersAndTheGuardAreRegistered()

	public function testOneSharedInternalWriteMarkerIsRegistered(): void {
		(new UnnarrowedListenerRegistrar())->register(context: $this->recordingContext());

		self::assertCount(1, $this->services);
		[$name, $factory, $shared] = $this->services[0];
		self::assertSame(InternalWriteMarker::class, $name);
		self::assertTrue($shared, 'The marker is one per request, so a write marked by one service is seen by the listener.');
		self::assertInstanceOf(InternalWriteMarker::class, $factory());
	}//end testOneSharedInternalWriteMarkerIsRegistered()
}//end class
