<?php

/**
 * Dossiq's appointment seam: the one place a booking leaves for integriq.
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

use OCA\Dossiq\Support\FleetAppId;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;

/**
 * Hands appointment calls to integriq's appointment providers: JCC to the JCC provider, every other vendor to the REST provider.
 *
 * Dossiq holds no HTTP client for appointments. Without integriq a call
 * answers `integriq-not-installed` (an error payload, false or an empty
 * list), never a made-up success.
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
 */
class IntegriqAppointmentSeam {
	/**
	 * The reason given when integriq is not installed.
	 */
	public const REASON_NOT_INSTALLED = 'integriq-not-installed';

	/**
	 * Where integriq's provider lives, below its app root.
	 */
	public const PROVIDER = 'Appointment\\RestAppointmentProvider';

	/**
	 * Where integriq's JCC provider lives, below its app root.
	 */
	public const JCC_PROVIDER = 'Appointment\\JccAppointmentProvider';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  The DI container.
	 * @param IAppManager        $appManager The Nextcloud app manager.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Read a JSON document from the backend.
	 *
	 * @param array<string, mixed> $request The backend (apiUrl, headers, vendor), the path below
	 *                                      the base address and the query parameters.
	 *
	 * @return mixed The decoded body, or [] when there is none.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	public function fetch(array $request): mixed {
		$provider = $this->provider(vendor: ($request['vendor'] ?? ''));
		if ($provider === null) {
			return [];
		}

		return $provider->fetch($request);
	}//end fetch()

	/**
	 * Book an appointment.
	 *
	 * @param array<string, mixed> $target The backend.
	 * @param array<string, mixed> $data   The appointment data.
	 *
	 * @return array<string, mixed> The backend's answer, or an error payload.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	public function book(array $target, array $data): array {
		$provider = $this->provider(vendor: ($target['vendor'] ?? ''));
		if ($provider === null) {
			return ['error' => self::REASON_NOT_INSTALLED];
		}

		return $provider->book($target, $data);
	}//end book()

	/**
	 * Cancel an appointment.
	 *
	 * @param array<string, mixed> $target     The backend.
	 * @param string               $externalId The backend's appointment id.
	 *
	 * @return bool True when the backend accepted the cancellation.
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	public function cancel(array $target, string $externalId): bool {
		$provider = $this->provider(vendor: ($target['vendor'] ?? ''));
		if ($provider === null) {
			return false;
		}

		return $provider->cancel($target, $externalId);
	}//end cancel()

	/**
	 * Integriq's provider for a vendor, or null when integriq is not installed or offers none.
	 *
	 * @param mixed $vendor The vendor name the target carries; JCC has its own provider.
	 *
	 * @return object|null
	 *
	 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md
	 */
	private function provider(mixed $vendor): ?object {
		if (FleetAppId::isInstalled(appManager: $this->appManager, canonical: 'integriq') === false) {
			return null;
		}

		$relative = self::PROVIDER;
		if ($vendor === 'JCC') {
			$relative = self::JCC_PROVIDER;
		}

		$provider = FleetAppId::getService(container: $this->container, canonical: 'integriq', relative: $relative);
		if ($provider === null || method_exists($provider, 'book') === false) {
			return null;
		}

		return $provider;
	}//end provider()
}//end class
