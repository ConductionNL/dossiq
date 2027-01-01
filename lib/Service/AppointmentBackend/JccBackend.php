<?php

/**
 * Dossiq JCC Afspraken Backend.
 *
 * Integration with the JCC Afspraken REST API used by many Dutch
 * municipalities for balie appointment management.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\AppointmentBackend
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/appointment-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\AppointmentBackend;

use Override;

/**
 * JCC Afspraken API backend for appointment scheduling.
 *
 * Integrates with the JCC Afspraken REST API used by many Dutch municipalities
 * for balie appointment management.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class JccBackend extends RestAppointmentBackend {
	/**
	 * Constructor.
	 *
	 * @param IntegriqAppointmentSeam $seam The appointment seam.
	 * @param string $apiUrl The JCC API base URL.
	 * @param string $apiKey The JCC API bearer key.
	 */
	public function __construct(
		protected IntegriqAppointmentSeam $seam,
		protected string $apiUrl,
		protected string $apiKey,
	) {
	}//end __construct()

	/**
	 * Fetch available timeslots from the JCC API.
	 *
	 * @param string $productId The JCC product identifier.
	 * @param string $locationId The JCC location identifier.
	 * @param string $date The date (YYYY-MM-DD).
	 *
	 * @return array<int, array<string, mixed>> List of available timeslots.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function getTimeslots(string $productId, string $locationId, string $date): array {
		return $this->getJson(
			path: '/timeslots',
			query: [
				'product' => $productId,
				'location' => $locationId,
				'date' => $date,
			]
		);
	}//end getTimeslots()

	/**
	 * No headers: integriq's JCC provider turns the API key into the bearer header.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	#[Override]
	protected function authHeaders(): array {
		return [];
	}//end authHeaders()

	/**
	 * The name JCC error log lines start with.
	 *
	 * @return string
	 */
	#[Override]
	protected function vendor(): string {
		return 'JCC';
	}//end vendor()

	/**
	 * Reschedule an appointment via the JCC API (cancel then book).
	 *
	 * @param string $externalId The JCC appointment id.
	 * @param string $newDateTime The new datetime (ISO 8601).
	 *
	 * @return array<string, mixed> The new booking result.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	#[Override]
	public function rescheduleAppointment(string $externalId, string $newDateTime): array {
		$this->cancelAppointment(externalId: $externalId);
		return $this->bookAppointment(data: ['dateTime' => $newDateTime, 'externalId' => $externalId]);
	}//end rescheduleAppointment()

	/**
	 * Hand the API key to integriq's JCC provider, which builds the bearer header.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	#[Override]
	protected function keyEntry(): array {
		return ['apiKey' => $this->apiKey];
	}//end keyEntry()
}//end class
