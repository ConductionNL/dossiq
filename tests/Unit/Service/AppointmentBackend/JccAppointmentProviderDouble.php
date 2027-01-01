<?php

/**
 * A stand-in for integriq's REST appointment provider.
 *
 * Integriq is not installed in the unit tests, so this class mirrors
 * OCA\Integriq\Appointment\RestAppointmentProvider (same calls, same log
 * lines) and lets the tests see what dossiq hands to the seam.
 *
 * @category Test
 * @package  OCA\Dossiq\Tests\Unit\Service\AppointmentBackend
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\AppointmentBackend;

/**
 * Stands in for integriq's JCC provider: it turns the API key into the bearer header and hands the call on.
 */
class JccAppointmentProviderDouble {
	/**
	 * @param AppointmentProviderDouble $rest The stand-in REST provider that makes the calls.
	 */
	public function __construct(
		private readonly AppointmentProviderDouble $rest,
	) {
	}//end __construct()

	/**
	 * @param array<string, mixed> $request The target plus path and query.
	 *
	 * @return mixed
	 */
	public function fetch(array $request): mixed {
		return $this->rest->fetch(request: $this->signed(target: $request));
	}//end fetch()

	/**
	 * @param array<string, mixed> $target The target.
	 * @param array<string, mixed> $data   The booking.
	 *
	 * @return array<string, mixed>
	 */
	public function book(array $target, array $data): array {
		return $this->rest->book(target: $this->signed(target: $target), data: $data);
	}//end book()

	/**
	 * @param array<string, mixed> $target     The target.
	 * @param string               $externalId The appointment id.
	 *
	 * @return bool
	 */
	public function cancel(array $target, string $externalId): bool {
		return $this->rest->cancel(target: $this->signed(target: $target), externalId: $externalId);
	}//end cancel()

	/**
	 * @param array<string, mixed> $target The target.
	 *
	 * @return array<string, mixed>
	 */
	private function signed(array $target): array {
		$target['headers'] = ['Authorization' => 'Bearer ' . ($target['apiKey'] ?? '')];
		unset($target['apiKey']);

		return $target;
	}//end signed()
}//end class
