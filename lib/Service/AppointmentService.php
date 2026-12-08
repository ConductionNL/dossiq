<?php

/**
 * Dossiq Appointment Service.
 *
 * Orchestrates citizen appointments against EXTERNAL municipal scheduling
 * systems (JCC Afspraken, Qmatic Orchestra) and persists the resulting
 * appointment records — plus their zaak-specific metadata — in OpenRegister.
 *
 * The former in-app `LocalBackend` scheduling path has been removed: internal
 * (non-external) case appointments are now scheduled and surfaced through
 * OpenRegister's `calendar` integration leaf on the case detail page (ADR-022).
 * External Qmatic/JCC timeslot booking is an ADR-022 exception the leaf cannot
 * host (see docs/adr/0001-external-appointment-backends-exception.md).
 *
 * @category Service
 * @package  OCA\Dossiq\Service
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

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\AppointmentServiceInterface;
use OCA\Dossiq\Service\AppointmentBackend\AppointmentBackendInterface;
use OCA\Dossiq\Service\AppointmentBackend\JccBackend;
use OCA\Dossiq\Service\AppointmentBackend\QmaticBackend;
use OCA\Dossiq\Service\Support\OwningCaseResolver;
use OCA\Dossiq\Service\Support\ResolvesLoggedObjectService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for managing appointments linked to cases.
 *
 * Dispatches to the configured EXTERNAL backend (JCC or Qmatic) and stores
 * appointment records in OpenRegister. There is no local fallback — internal
 * scheduling lives in the OR calendar leaf.
 *
 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
 */
class AppointmentService implements AppointmentServiceInterface {

	use ResolvesLoggedObjectService;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service.
	 * @param IAppManager $appManager The Nextcloud app manager.
	 * @param IClientService $clientService The HTTP client service.
	 * @param ContainerInterface $container The DI container.
	 * @param LoggerInterface $logger The logger.
	 * @param OwningCaseResolver $owningCase Resolves an appointment's owning case.
	 */
	public function __construct(
		private SettingsService $settingsService,
		private IAppManager $appManager,
		private IClientService $clientService,
		private ContainerInterface $container,
		private LoggerInterface $logger,
		private readonly OwningCaseResolver $owningCase,
	) {
	}//end __construct()

	/**
	 * Get available timeslots via the configured backend.
	 *
	 * @param string $productId The product identifier.
	 * @param string $locationId The location identifier.
	 * @param string $date The date (YYYY-MM-DD).
	 *
	 * @return array<int, array<string, mixed>> List of available timeslots.
	 *
	 * @spec openspec/specs/appointment-booking/spec.md
	 */
	public function getTimeslots(string $productId, string $locationId, string $date): array {
		return $this->getBackend()->getTimeslots($productId, $locationId, $date);
	}//end getTimeslots()

	/**
	 * Book an appointment linked to a case.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<string, mixed> $data Appointment data (product, location, dateTime, citizen info).
	 *
	 * @return array<string, mixed> The stored appointment record or an error payload.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function bookAppointment(string $caseId, array $data): array {
		// The keys of Support\CallerIdentity::KEYS, written out to keep this class's coupling down.
		$data = array_diff_key($data, ['id' => true, 'uuid' => true, '@self' => true]);
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['error' => 'OpenRegister is not available'];
		}

		// Book in external backend.
		$backendResult = $this->getBackend()->bookAppointment($data);

		// Store in OpenRegister.
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('appointment_schema');

		$appointmentData = $this->appointmentRecord(caseId: $caseId, data: $data, backendResult: $backendResult);

		// A store that throws releases the backend booking, and the throw goes on to the caller.
		$stored = false;
		try {
			$result = $objectService->saveObject(
				object: $appointmentData,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: (int)$register, schema: (int)$schema))
			);
			$stored = true;
		} finally {
			if ($stored === false) {
				$this->releaseBooking(externalId: (string)($backendResult['externalId'] ?? ''), caseId: $caseId);
			}
		}

		$this->logBooked(caseId: $caseId, result: $result);

		return $result->jsonSerialize();
	}//end bookAppointment()

	/**
	 * Cancel a backend booking the record of which could not be stored.
	 *
	 * Without this the citizen holds a slot dossiq has no record of (#601 f).
	 * A failed cancel is logged: the store failure is what the caller sees.
	 *
	 * @param string $externalId The backend's booking id, or '' when it gave none.
	 * @param string $caseId     The case UUID, for the log.
	 *
	 * @return void
	 */
	private function releaseBooking(string $externalId, string $caseId): void {
		if ($externalId === '') {
			return;
		}

		// The backends answer false on a failed cancel; they do not throw.
		if ($this->getBackend()->cancelAppointment($externalId) === false) {
			$this->logger->error(
				'Dossiq: an appointment was booked but not stored, and the backend booking could not be cancelled',
				['caseId' => $caseId, 'externalId' => $externalId]
			);
		}
	}//end releaseBooking()

	/**
	 * The appointment record to store: the submitted data, linked to the case and the backend booking.
	 *
	 * @param string $caseId The case UUID.
	 * @param array<string, mixed> $data Appointment data.
	 * @param array<string, mixed> $backendResult What the booking backend answered.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function appointmentRecord(string $caseId, array $data, array $backendResult): array {
		return array_merge(
			$data,
			[
				'caseId' => $caseId,
				'status' => 'scheduled',
				'externalId' => $backendResult['externalId'] ?? null,
				'cancelToken' => bin2hex(random_bytes(16)),
			]
		);
	}//end appointmentRecord()

	/**
	 * Log the booked appointment.
	 *
	 * @param string $caseId The case UUID.
	 * @param object $result The stored appointment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	private function logBooked(string $caseId, $result): void {
		$this->logger->info(
			'Dossiq: Appointment booked',
			[
				'caseId' => $caseId,
				'appointmentId' => $result->getUuid(),
			]
		);
	}//end logBooked()

	/**
	 * Resolve the case an appointment belongs to.
	 *
	 * `cancel()` and `noShow()` carry only an appointment id, so there is
	 * nothing in their signature to authorise against. This resolves the owning
	 * case so the controller can apply the same per-case guard as the rest of
	 * the file. An unresolvable appointment returns null, which the caller
	 * treats as DENY — so an unknown id is not an existence oracle.
	 *
	 * @param string $appointmentId The appointment UUID.
	 *
	 * @return string|null The owning case UUID, or null when unresolvable.
	 *
	 * @spec openspec/specs/authz-bypass-fixes/spec.md
	 */
	public function getCaseIdForAppointment(string $appointmentId): ?string {
		return $this->owningCase->resolve(
			objectId: $appointmentId,
			schemaKey: 'appointment_schema',
			caseField: 'caseId',
		);
	}//end getCaseIdForAppointment()

	/**
	 * Cancel an appointment.
	 *
	 * @param string $appointmentId The appointment UUID.
	 *
	 * @return array<string, mixed> The updated appointment record.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function cancelAppointment(string $appointmentId): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['error' => 'OpenRegister is not available'];
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('appointment_schema');

		$appointment = $objectService->find($appointmentId, new ObjectFindOptions(register: (int)$register, schema: (int)$schema));
		$data = $appointment->jsonSerialize();

		// Cancel in backend.
		if (empty($data['externalId']) === false) {
			$this->getBackend()->cancelAppointment($data['externalId']);
		}

		$data['status'] = 'cancelled';
		$result = $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: (int)$register, schema: (int)$schema))
		);

		return $result->jsonSerialize();
	}//end cancelAppointment()

	/**
	 * Mark an appointment as no-show.
	 *
	 * @param string $appointmentId The appointment UUID.
	 *
	 * @return array<string, mixed> The updated appointment record.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function markNoShow(string $appointmentId): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return ['error' => 'OpenRegister is not available'];
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('appointment_schema');

		$appointment = $objectService->find($appointmentId, new ObjectFindOptions(register: (int)$register, schema: (int)$schema));
		$data = $appointment->jsonSerialize();
		$data['status'] = 'no_show';

		$result = $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: (int)$register, schema: (int)$schema))
		);
		return $result->jsonSerialize();
	}//end markNoShow()

	/**
	 * Get appointments for a case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<int, mixed> List of appointments for the case.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getAppointmentsForCase(string $caseId): array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('appointment_schema');

		return $objectService->findAll(
			['filters' => ['register' => (int)$register, 'schema' => (int)$schema, 'caseId' => $caseId]],
		);
	}//end getAppointmentsForCase()

	/**
	 * Validate cancel token and return appointment.
	 *
	 * @param string $token The appointment public token.
	 *
	 * @return array<string, mixed>|null The appointment data, or null if not found.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function getAppointmentByToken(string $token): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('appointment_schema');

		$appointments = $objectService->findAll(
			['filters' => ['register' => (int)$register, 'schema' => (int)$schema, 'cancelToken' => $token]],
		);
		if (empty($appointments) === true) {
			return null;
		}

		$apt = reset($appointments);
		if (is_object($apt) === true) {
			return $apt->jsonSerialize();
		}

		return $apt;
	}//end getAppointmentByToken()

	/**
	 * Get the configured EXTERNAL appointment backend (JCC or Qmatic).
	 *
	 * The in-app `LocalBackend` fallback was removed when internal scheduling
	 * moved to the OR calendar leaf (ADR-022). Only external municipal-system
	 * backends remain; an unconfigured or unknown backend is a configuration
	 * error rather than a silent local fallback.
	 *
	 * @return AppointmentBackendInterface The external backend instance.
	 *
	 * @throws RuntimeException When no supported external backend is configured.
	 */
	private function getBackend(): AppointmentBackendInterface {
		$backendType = $this->settingsService->getConfigValue('appointment_backend');

		$apiUrl = $this->settingsService->getConfigValue('appointment_backend_url');
		$apiKey = $this->settingsService->getConfigValue('appointment_backend_api_key');

		switch ($backendType) {
			case 'jcc':
				return new JccBackend(
					clientService: $this->clientService,
					logger: $this->logger,
					apiUrl: $apiUrl,
					apiKey: $apiKey
				);
			case 'qmatic':
				return new QmaticBackend(
					clientService: $this->clientService,
					logger: $this->logger,
					apiUrl: $apiUrl,
					apiKey: $apiKey
				);
			default:
				throw new RuntimeException(
					'No external appointment backend configured. Configure JCC or Qmatic, '
					. 'or schedule internal appointments through the OpenRegister calendar leaf.'
				);
		}//end switch
	}//end getBackend()
}//end class
