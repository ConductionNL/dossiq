<?php

/**
 * The co-applicant seat is written when a case naming one is received, and never breaks the receipt.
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
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Listener\CoApplicantSeatListener;
use OCA\Dossiq\Service\People\CoApplicantSeat;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for CoApplicantSeatListener.
 */
#[UsesClass(\OCA\Dossiq\Service\Intake\ReceiptMoment::class)]
class CoApplicantSeatListenerTest extends TestCase {

	private const CASE_SCHEMA = 'case-schema-id';

	/**
	 * The seat service.
	 *
	 * @var CoApplicantSeat&MockObject
	 */
	private CoApplicantSeat&MockObject $seats;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the stubs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->seats  = $this->createMock(originalClassName: CoApplicantSeat::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The listener under test.
	 *
	 * @return CoApplicantSeatListener
	 */
	private function listener(): CoApplicantSeatListener {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getConfigValue')->willReturnCallback(
			static fn (string $key): string => ['case_schema' => self::CASE_SCHEMA, 'register' => 'dossiq'][$key] ?? ''
		);

		return new CoApplicantSeatListener(settingsService: $settings, seats: $this->seats, logger: $this->logger);
	}//end listener()

	/**
	 * A case entity of the given schema.
	 *
	 * @param array<string, mixed> $payload The case fields.
	 * @param string               $schema  Its schema.
	 * @param string|null          $status  Its status.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $payload, string $schema = self::CASE_SCHEMA, ?string $status = null): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject($payload);
		$entity->setSchema($schema);
		$entity->setUuid('case-1');
		$entity->setStatus($status);

		return $entity;
	}//end entity()

	/**
	 * A received case that names a co-applicant is seated.
	 *
	 * @return void
	 */
	public function testAReceivedCaseNamingACoApplicantIsSeated(): void {
		$this->seats->expects($this->once())->method('seat')->with($this->callback(
			callback: static fn (array $case): bool => ($case['coApplicantSubject'] ?? null) === 'subject-ref-bram'
		))->willReturn('role-1');

		$this->listener()->handle(new ObjectCreatedEvent($this->entity(payload: ['caseType' => 'ct-joint', 'coApplicantSubject' => 'subject-ref-bram'])));
	}//end testAReceivedCaseNamingACoApplicantIsSeated()

	/**
	 * A case naming nobody, a draft, another schema and the pre-save event seat nobody.
	 *
	 * @return void
	 */
	public function testNothingElseIsSeated(): void {
		$this->seats->expects($this->never())->method('seat');
		$listener = $this->listener();

		$listener->handle(new ObjectCreatedEvent($this->entity(payload: ['caseType' => 'ct-joint'])));
		$listener->handle(new ObjectCreatedEvent($this->entity(payload: ['coApplicantSubject' => 's'], status: 'draft')));
		$listener->handle(new ObjectCreatedEvent($this->entity(payload: ['coApplicantSubject' => 's'], schema: 'other-schema')));
		$listener->handle(new ObjectCreatingEvent($this->entity(payload: ['coApplicantSubject' => 's'])));
	}//end testNothingElseIsSeated()

	/**
	 * A failing seat is logged and the receipt goes on.
	 *
	 * @return void
	 */
	public function testAFailingSeatNeverBreaksTheReceipt(): void {
		$this->seats->method('seat')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning');

		$this->listener()->handle(new ObjectCreatedEvent($this->entity(payload: ['coApplicantSubject' => 'subject-ref-bram'])));
	}//end testAFailingSeatNeverBreaksTheReceipt()
}//end class
