<?php

/**
 * Late submission admission guard test.
 *
 * A late bid stays out of the evaluation unless the buyer admits it with a
 * reason (board DqTender, coordinator decision 3 Dec 2026).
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
 * @spec openspec/changes/archive/2026-12-04-tenders-run-on-the-tender-case-type
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\LateSubmissionAdmissionGuard;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Dossiq\Listener\LateSubmissionAdmissionGuard::class)]
#[UsesClass(\OCA\Dossiq\Listener\Support\SchemaMembership::class)]
class LateSubmissionAdmissionGuardTest extends TestCase {

	/**
	 * The guard, with the bid schema configured.
	 *
	 * @return LateSubmissionAdmissionGuard
	 */
	private function guard(): LateSubmissionAdmissionGuard {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ($key === 'bid_schema' ? 'bid-schema-id' : '')
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new LateSubmissionAdmissionGuard(settingsService: $settings, l10n: $l10n, logger: $this->createMock(LoggerInterface::class));
	}//end guard()

	/**
	 * A bid record.
	 *
	 * @param array<string, mixed> $fields   The bid's fields.
	 * @param string               $schemaId The schema it lives in.
	 *
	 * @return ObjectEntity
	 */
	private function bid(array $fields, string $schemaId = 'bid-schema-id'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject(array_merge(['tender' => 't-1', 'state' => 'received'], $fields));
		$entity->setSchema($schemaId);

		return $entity;
	}//end bid()

	/**
	 * Update the stored bid to the new one and return the event.
	 *
	 * @param array<string, mixed> $old The stored bid.
	 * @param array<string, mixed> $new The bid as it will be saved.
	 * @param string               $schemaId The schema.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function update(array $old, array $new, string $schemaId = 'bid-schema-id'): ObjectUpdatingEvent {
		$event = new ObjectUpdatingEvent($this->bid($new, $schemaId), $this->bid($old, $schemaId));
		$this->guard()->handle($event);

		return $event;
	}//end update()

	/**
	 * Admitting a late bid with no reason is refused with its code.
	 *
	 * @return void
	 */
	public function testALateBidIsNotAdmittedWithoutAReason(): void {
		$event = $this->update(['timeliness' => 'late'], ['timeliness' => 'late', 'state' => 'admissible', 'admissibilityNotes' => ' ']);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(LateSubmissionAdmissionGuard::REFUSAL_CODE, $event->getErrors()['code']);
	}//end testALateBidIsNotAdmittedWithoutAReason()

	/**
	 * A late bid admitted with a reason, a late bid declared inadmissible, and an on-time bid admitted are all let through.
	 *
	 * @return void
	 */
	public function testAReasonAnInadmissibleBidAndAnOnTimeBidPass(): void {
		$this->assertFalse($this->update(['timeliness' => 'late'], ['timeliness' => 'late', 'state' => 'admissible', 'admissibilityNotes' => 'Storing bij TenderNed, aangetoond.'])->isPropagationStopped());
		$this->assertFalse($this->update(['timeliness' => 'late'], ['timeliness' => 'late', 'state' => 'inadmissible'])->isPropagationStopped());
		$this->assertFalse($this->update(['timeliness' => 'on-time'], ['timeliness' => 'on-time', 'state' => 'admissible'])->isPropagationStopped());
		$this->assertFalse($this->update(['timeliness' => 'late', 'state' => 'admissible', 'admissibilityNotes' => 'x'], ['timeliness' => 'late', 'state' => 'admissible'])->isPropagationStopped(), 'an already admitted bid is not admitted again');
	}//end testAReasonAnInadmissibleBidAndAnOnTimeBidPass()

	/**
	 * A record of another schema, and a create, are left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaAndACreateAreLeftAlone(): void {
		$this->assertFalse($this->update(['timeliness' => 'late'], ['timeliness' => 'late', 'state' => 'admissible'], 'other-schema')->isPropagationStopped());

		$create = new ObjectCreatingEvent($this->bid(['timeliness' => 'late', 'state' => 'admissible']));
		$this->guard()->handle($create);
		$this->assertFalse($create->isPropagationStopped());
	}//end testAnotherSchemaAndACreateAreLeftAlone()
}//end class
