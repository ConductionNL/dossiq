<?php

/**
 * Intake Source Records
 *
 * The objects a status act on an intake-made case reads and writes beside the
 * case itself: the case it moves, the source record the case was made from,
 * and the status that record carries once the case moves.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads the case and the source record of a status act, and syncs the record's status.
 *
 * The register and the schema config key of the source record are the ones
 * DsoCaseService used. The bodies are the ones it held; the log lines still
 * name that service, so what an administrator reads in the log is unchanged.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
final class IntakeSourceRecords {

	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param IAppConfig             $appConfig     The application config service.
	 * @param LoggerInterface        $logger        The logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The intake record, read from its register.
	 *
	 * @param string $permitApplicationId The UUID of the intake record.
	 *
	 * @return array<string, mixed> The record.
	 *
	 * @throws \RuntimeException When the record is missing.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function requirePermitApplication(string $permitApplicationId): array {
		$permitApplication = $this->findObjectAsArray(
			objectService: $this->objectService,
			register: 'dso',
			schema: $this->config(key: 'dso_vergunningaanvraag_schema'),
			id: $permitApplicationId
		);
		if ($permitApplication === null) {
			throw new RuntimeException('Vergunningaanvraag not found: ' . $permitApplicationId);
		}

		return $permitApplication;
	}//end requirePermitApplication()

	/**
	 * The case a transition moves, as an array.
	 *
	 * @param string                                  $caseId The UUID of the zaak.
	 * @param array{register: string, schema: string} $where  Where the case lives.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws \RuntimeException When the zaak cannot be found.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function requireCase(string $caseId, array $where): array {
		$case = $this->findObjectAsArray(
			objectService: $this->objectService,
			register: $where['register'],
			schema: $where['schema'],
			id: $caseId
		);

		if ($case === null) {
			throw new RuntimeException('Zaak not found: ' . $caseId);
		}

		return $this->normalizeToArray(value: $case);
	}//end requireCase()

	/**
	 * Sync the vergunningaanvraag status to match the zaak's new status, and its
	 * besluitdatum when given. Nothing is written when the vergunningaanvraag
	 * schema is not configured or the vergunningaanvraag is not found.
	 *
	 * Best-effort: errors are logged but do not propagate to the caller.
	 *
	 * @param array<string, string|null> $change The vergunningaanvraag UUID (requestRef), newStatus and the optional besluitdatum
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function syncPermitApplicationStatus(array $change): void {
		try {
			$this->writePermitStatus(change: $change);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq DsoCaseService: could not sync vergunningaanvraag status: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'permitApplicationRef' => $change['requestRef']]
			);
		}
	}//end syncPermitApplicationStatus()

	/**
	 * Write the new status, and the decision date when given, onto the permit application.
	 *
	 * Nothing happens when no permit application schema is configured or the application is not found.
	 *
	 * @param array<string, string|null> $change The vergunningaanvraag UUID (requestRef), newStatus and the optional besluitdatum
	 *
	 * @return void
	 */
	private function writePermitStatus(array $change): void {
		$requestSchema = $this->config(key: 'dso_vergunningaanvraag_schema');
		if ($requestSchema === '') {
			return;
		}

		$request = $this->findObjectAsArray(objectService: $this->objectService, register: 'dso', schema: $requestSchema, id: $change['requestRef']);
		if ($request === null) {
			return;
		}

		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: 'dso', schema: $requestSchema));
		$this->objectService->saveObject(object: self::withStatus(request: $request, change: $change), options: $options);
	}//end writePermitStatus()

	/**
	 * The permit application with its new status, and its decision date when given.
	 *
	 * @param array<string, mixed>       $request The permit application.
	 * @param array<string, string|null> $change  The newStatus and the optional besluitdatum.
	 *
	 * @return array<string, mixed> The updated application.
	 */
	private static function withStatus(array $request, array $change): array {
		$request['status'] = $change['newStatus'];
		if ($change['besluitdatum'] !== null) {
			$request['besluitdatum'] = $change['besluitdatum'];
		}

		return $request;
	}//end withStatus()

	/**
	 * One of this app's config values.
	 *
	 * @param string $key The key
	 *
	 * @return string The value, or '' when unset
	 */
	private function config(string $key): string {
		return $this->appConfig->getValueString(app: AppIdentity::APP_ID, key: $key, default: '');
	}//end config()

	/**
	 * Normalise an OpenRegister object (array or entity) to an associative array.
	 *
	 * ObjectService::findObject() returns either an array or an entity object
	 * (which exposes jsonSerialize()); this collapses both into a predictable
	 * array<string, mixed> so callers can use offset access safely.
	 *
	 * @param mixed $value The value returned by the ObjectService.
	 *
	 * @return array<string, mixed> The normalised array (empty when not coercible).
	 */
	private function normalizeToArray(mixed $value): array {
		return ($this->objectToArrayOrNull(value: $value) ?? []);
	}//end normalizeToArray()
}//end class
