<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\CaseMarkerDerivationListener;
use OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar;
use OCA\Dossiq\Listener\Registrar\PrioritisedSubscription;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The marker derivation runs before a case is created and before it is
 * updated, at its own priority.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PrioritisedSubscription::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\CaseMarkerListenerRegistrar::class)]
class CaseMarkerListenerRegistrarTest extends TestCase {
	use RecordsRegistrations;

	public function testTheMarkerDerivationListensToBothPreSaveEvents(): void {
		(new CaseMarkerListenerRegistrar())->subscribe(dispatcher: $this->recordingDispatcher(), via: new PrioritisedSubscription());

		self::assertSame(
			[
				[ObjectCreatingEvent::class, CaseMarkerDerivationListener::class, -300],
				[ObjectUpdatingEvent::class, CaseMarkerDerivationListener::class, -300],
			],
			$this->listeners
		);
	}//end testTheMarkerDerivationListensToBothPreSaveEvents()
}//end class
