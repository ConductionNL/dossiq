<?php

/**
 * Dossiq Co-applicant Seat Listener
 *
 * When a case is received (created outside draft, or a draft sent), seats the
 * co-applicant its portal filing named as a co_initiator role row
 * ({@see CoApplicantSeat}). A failure never stops the receipt: the case is
 * stored, and the seat can be added by a handler.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Listener\Support\SchemaMembership;
use OCA\Dossiq\Service\Intake\ReceiptMoment;
use OCA\Dossiq\Service\People\CoApplicantSeat;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Seats a received case's named co-applicant.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
 */
class CoApplicantSeatListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The case schema.
	 * @param CoApplicantSeat          $seats           Writes the seat.
	 * @param LoggerInterface          $logger          Says why a seat failed.
	 * @param ReceiptMoment            $receipt         Tells a received case from a draft.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CoApplicantSeat $seats,
		private readonly LoggerInterface $logger,
		private readonly ReceiptMoment $receipt = new ReceiptMoment(),
	) {
	}//end __construct()

	/**
	 * Seat the co-applicant of a received case that names one.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-co-applicant-named-on-the-portal-is-seated-on-the-case-req-portal-032
	 */
	#[Override]
	public function handle(Event $event): void {
		try {
			$case = $this->receipt->receivedObject(event: $event, for: self::class);
			if ($case === null || trim((string)($case[CoApplicantSeat::SUBJECT_FIELD] ?? '')) === '') {
				return;
			}

			$isCase = (new SchemaMembership())->belongsTo(
				object: $case,
				expected: (string)$this->settingsService->getConfigValue('case_schema')
			);
			if ($isCase === true) {
				$this->seats->seat(case: $case);
			}
		} catch (Throwable $e) {
			$this->logger->warning('Dossiq: seating a named co-applicant failed', ['exception' => $e->getMessage()]);
		}
	}//end handle()
}//end class
