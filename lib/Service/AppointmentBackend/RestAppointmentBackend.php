<?php

/**
 * Dossiq REST Appointment Backend.
 *
 * The calls the JCC and Qmatic backends share: the vendor's base address and
 * auth header, handed to the appointment seam. Integriq holds the HTTP client.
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
 * An appointment backend that talks to a vendor REST API through the seam.
 *
 * Booking and cancelling are the same call for every vendor; only the auth
 * header and the vendor name differ. Dossiq sends no request itself: the
 * seam hands the call to integriq's REST appointment provider.
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
 */
abstract class RestAppointmentBackend implements AppointmentBackendInterface {
	/**
	 * The appointment seam.
	 *
	 * @var IntegriqAppointmentSeam
	 */
	protected IntegriqAppointmentSeam $seam;

	/**
	 * The vendor API base URL.
	 *
	 * @var string
	 */
	protected string $apiUrl;

	/**
	 * The vendor API key.
	 *
	 * @var string
	 */
	protected string $apiKey;

	/**
	 * Book an appointment via the vendor API.
	 *
	 * @param array<string, mixed> $data Appointment data to POST to the vendor.
	 *
	 * @return array<string, mixed> Booking result from the vendor, or error payload.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	#[Override]
	public function bookAppointment(array $data): array {
		return $this->seam->book(target: $this->target(), data: $data);
	}//end bookAppointment()

	/**
	 * Cancel an appointment via the vendor API.
	 *
	 * @param string $externalId The vendor appointment id.
	 *
	 * @return bool True on success, false on API error.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	#[Override]
	public function cancelAppointment(string $externalId): bool {
		return $this->seam->cancel(target: $this->target(), externalId: $externalId);
	}//end cancelAppointment()

	/**
	 * Read a JSON document from the vendor API through the seam.
	 *
	 * @param string                $path  The path below the vendor base URL.
	 * @param array<string, string> $query The query parameters.
	 *
	 * @return mixed The decoded body, or [] when there is none.
	 */
	protected function getJson(string $path, array $query=[]): mixed {
		return $this->seam->fetch(request: ($this->target() + ['path' => $path, 'query' => $query]));
	}//end getJson()

	/**
	 * The backend the seam calls: base address, auth headers and vendor name.
	 *
	 * @return array{apiUrl: string, headers: array<string, string>, vendor: string, apiKey?: string}
	 */
	private function target(): array {
		return ['apiUrl' => $this->apiUrl, 'headers' => $this->authHeaders(), 'vendor' => $this->vendor()] + $this->keyEntry();
	}//end target()

	/**
	 * The API key entry for the target; empty unless the vendor's provider builds the auth itself.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	protected function keyEntry(): array {
		return [];
	}//end keyEntry()

	/**
	 * The vendor name the error log lines start with.
	 *
	 * @return string
	 */
	abstract protected function vendor(): string;

	/**
	 * The headers that authenticate a call to the vendor API.
	 *
	 * @return array<string, string>
	 */
	abstract protected function authHeaders(): array;
}//end class
