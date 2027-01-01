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

use OCP\Http\Client\IClientService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Talks JSON over REST to an appointment backend and logs a failure under the
 * vendor's name. It never throws: a failed call is an empty or error answer.
 */
class AppointmentProviderDouble {
	/**
	 * @param IClientService  $clientService The HTTP client service.
	 * @param LoggerInterface $logger        The logger.
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * @return mixed
	 */
	public function fetch(array $request): mixed {
		$target = $request;
		try {
			$options = ['headers' => ($target['headers'] ?? [])];
			$query   = ($request['query'] ?? []);
			if ($query !== []) {
				$options = ['query' => $query, 'headers' => ($target['headers'] ?? [])];
			}

			$response = $this->clientService->newClient()->get($target['apiUrl'] . $request['path'], $options);

			return (json_decode($response->getBody(), true) ?? []);
		} catch (Throwable $e) {
			$this->logger->error($this->vendor(target: $target) . ' API error: ' . $e->getMessage());

			return [];
		}
	}//end fetch()

	/**
	 * @return mixed
	 */
	public function book(array $target, array $data): array {
		try {
			$response = $this->clientService->newClient()->post(
				$target['apiUrl'] . '/appointments',
				['json' => $data, 'headers' => ($target['headers'] ?? [])]
			);

			return (json_decode($response->getBody(), true) ?? []);
		} catch (Throwable $e) {
			$this->logger->error($this->vendor(target: $target) . ' booking error: ' . $e->getMessage());

			return ['error' => $e->getMessage()];
		}
	}//end book()

	/**
	 * @return mixed
	 */
	public function cancel(array $target, string $externalId): bool {
		try {
			$this->clientService->newClient()->delete(
				$target['apiUrl'] . '/appointments/' . $externalId,
				['headers' => ($target['headers'] ?? [])]
			);

			return true;
		} catch (Throwable $e) {
			$this->logger->error($this->vendor(target: $target) . ' cancel error: ' . $e->getMessage());

			return false;
		}
	}//end cancel()

	/**
	 * The vendor name the log lines start with.
	 *
	 * @param array<string, mixed> $target The backend.
	 *
	 * @return string
	 */
	private function vendor(array $target): string {
		$vendor = ($target['vendor'] ?? '');

		return (is_string($vendor) === true && $vendor !== '') ? $vendor : 'REST';
	}//end vendor()
}//end class
