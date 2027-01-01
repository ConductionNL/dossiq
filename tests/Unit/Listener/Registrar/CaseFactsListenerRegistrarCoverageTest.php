<?php

/**
 * CaseFactsListenerRegistrar coverage tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener\Registrar;

use OCA\Dossiq\Listener\CaseFlowPinListener;
use OCA\Dossiq\Listener\CaseOpeningDefaultsListener;
use OCA\Dossiq\Listener\CaseTeamAccessListener;
use OCA\Dossiq\Listener\HandlerPublicNameListener;
use OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCA\Dossiq\Listener\RequestCaseFactsListener;
use OCA\Dossiq\Tests\Unit\AppInfo\RecordsRegistrations;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\PreSaveBlockRows;

/**
 * The case facts listeners are registered in order, each with its priority.
 */
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseFactsListenerRegistrar::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
class CaseFactsListenerRegistrarCoverageTest extends TestCase {
	use RecordsRegistrations;

	/**
	 * Every listener, its event and its priority, in registration order.
	 *
	 * @return void
	 */
	public function testRegistersEveryCaseFactsListenerInOrder(): void {
		(new CaseFactsListenerRegistrar())->register(context: $this->recordingContext());

		$this->assertSame(
			// The priority-0 pre-save rows are subscribed at boot in the pre-save block.
			expected: PreSaveBlockRows::outside(rows: [
				[ObjectCreatingEvent::class, CaseOpeningDefaultsListener::class, 0],
				[ObjectCreatingEvent::class, CaseFlowPinListener::class, 0],
				[ObjectCreatingEvent::class, RequestCaseFactsListener::class, 0],
				[ObjectCreatedEvent::class, CaseTeamAccessListener::class, 0],
				[ObjectUpdatedEvent::class, CaseTeamAccessListener::class, 0],
			]),
			actual: $this->listeners
		);
	}//end testRegistersEveryCaseFactsListenerInOrder()

	/**
	 * The handler's public name subscribes from boot() at its priority; without
	 * an OpenRegister that takes a subscription priority it is the plain
	 * service listener at that priority, as before.
	 *
	 * @return void
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	public function testSubscribesTheHandlerPublicNameAtItsPriority(): void {
		(new CaseFactsListenerRegistrar())->subscribe(dispatcher: $this->recordingDispatcher(), via: new PrioritisedSubscription());

		$this->assertSame(
			expected: [
				[ObjectCreatingEvent::class, HandlerPublicNameListener::class, -130],
				[ObjectUpdatingEvent::class, HandlerPublicNameListener::class, -130],
			],
			actual: $this->listeners
		);
	}//end testSubscribesTheHandlerPublicNameAtItsPriority()
}//end class
