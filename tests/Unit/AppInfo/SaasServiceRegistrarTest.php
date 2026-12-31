<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\AppInfo;

use OCA\Dossiq\Listener\OrganisationStatusChangeListener;
use OCA\Dossiq\Listener\QuotaConsumptionListener;
use OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\PreSaveBlockRows;

/**
 * An organisation's status change is followed, and quota is checked before a
 * create and counted after it.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\AppInfo
 */
#[UsesClass(\OCA\Dossiq\Listener\Registrar\PreSaveBlock::class)]
#[CoversClass(\OCA\Dossiq\Listener\Registrar\SaasServiceRegistrar::class)]
class SaasServiceRegistrarTest extends TestCase {
	use RecordsRegistrations;

	public function testStatusChangesAndQuotaOnBothSidesOfACreateAreFollowed(): void {
		(new SaasServiceRegistrar())->register(context: $this->recordingContext());

		self::assertSame(
			[
				[OrganisationUpdatedEvent::class, OrganisationStatusChangeListener::class, 0],
				[ObjectCreatedEvent::class, QuotaConsumptionListener::class, 0],
			],
			$this->listeners
		);
		// The refusing side, before the save, is subscribed at boot in the pre-save block.
		self::assertSame(
			[],
			PreSaveBlockRows::outside(rows: [[ObjectCreatingEvent::class, QuotaConsumptionListener::class, 0]])
		);
	}//end testStatusChangesAndQuotaOnBothSidesOfACreateAreFollowed()
}//end class
