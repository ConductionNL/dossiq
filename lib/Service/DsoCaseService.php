<?php

/**
 * DSO Case Service
 *
 * Core service for the DSO Omgevingsloket integration. Handles vergunningaanvraag
 * intake (zaak creation), status transitions, deadline computation, and per-object
 * authorization for DSO-related cases. All workflow side-effects (notifications,
 * event dispatch) are routed through this service to keep the controller layer thin.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\DsoCaseServiceInterface;
use OCA\Dossiq\Service\Intake\IntakeSourceRecords;
use OCA\Dossiq\Service\Dso\DsoCaseSteps;
use OCA\Dossiq\Service\Support\AssigneeOrAdminGuard;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for DSO Omgevingsloket case management.
 *
 * Creates Dossiq zaken from DSO vergunningaanvragen, transitions statuses,
 * and computes statutory deadlines in working days (excluding weekends and
 * Dutch national holidays).
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
 *
 * Reading the case and the intake record, and syncing the record's status, is
 * IntakeSourceRecords; who may change a case is AssigneeOrAdminGuard. Both are built
 * here from this class's own collaborators, so the constructor and the
 * container wiring are unchanged.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class DsoCaseService implements DsoCaseServiceInterface {

	use SearchesObjects;

	/**
	 * The case and the intake record a DSO act reads, and the record's status sync.
	 *
	 * @var IntakeSourceRecords
	 */
	private readonly IntakeSourceRecords $records;

	/**
	 * Who may change a DSO case.
	 *
	 * @var AssigneeOrAdminGuard
	 */
	private readonly AssigneeOrAdminGuard $guard;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The application config service
	 * @param ContainerInterface $container The DI container (IGroupManager resolved lazily)
	 * @param DsoCaseSteps $steps The status change notifier, the intake case payload and the case journal.
	 * @param LoggerInterface $logger The logger
	 * @param ObjectServiceInterface $objectService The OpenRegister object service (ADR-084)
	 * @param WorkingDayCalculator $workingDays Weekend and Dutch-holiday
	 *                                          arithmetic for the statutory deadlines
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly DsoCaseSteps $steps,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly WorkingDayCalculator $workingDays,
	) {
		$this->records = new IntakeSourceRecords(objectService: $objectService, appConfig: $appConfig, logger: $logger);
		$this->guard = new AssigneeOrAdminGuard(container: $container, logger: $logger);
	}//end __construct()

	/**
	 * Create a Dossiq zaak from a DSO intake record.
	 *
	 * The record is either integriq's `dso_verzoek` after mapping (it carries
	 * `mappedCaseTypes`, `mappedTitle`, `submissionDate`, `rawRequest`) or a
	 * legacy vergunningaanvraag (`title`, `indieningsdatum`, `activiteiten`).
	 * The listener hands the record it was given; without one it is read from
	 * the legacy `dso` register.
	 *
	 * The case is written in the shape the case schema accepts: `caseType` is
	 * the uuid of the case type the activity mapping names, `status` is that
	 * type's initial status type, and `dsoStatus` is `submitted`, the DSO-LV
	 * status the DSO term timer (DsoDeadlineTimer) arms on. A record that names no case type that
	 * resolves writes nothing and throws: a case on a guessed type is worse
	 * than a verzoek still waiting in integriq's list.
	 *
	 * One record makes one case. A second event for the same record answers
	 * the case the first one made.
	 *
	 * @param string                    $permitApplicationId The UUID of the intake record
	 * @param array<string, mixed>|null $permitApplication   The record itself, when the caller holds it
	 *
	 * @return array<string,mixed> The created (or already existing) zaak object
	 *
	 * @throws \RuntimeException When the record is missing or names no case type that resolves
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function createZaakFromVergunningaanvraag(string $permitApplicationId, ?array $permitApplication = null): array {
		$objectService = $this->objectService;
		$permitApplication = ($permitApplication ?? $this->records->requirePermitApplication(permitApplicationId: $permitApplicationId));

		$register = $this->config(key: 'register');
		$caseSchema = $this->config(key: 'case_schema');

		$existing = $this->searchObjectsAsArrays(
			objectService: $objectService,
			register: $register,
			schema: $caseSchema,
			filters: ['permitApplicationRef' => $permitApplicationId, '_limit' => 1]
		);
		if ($existing !== []) {
			return $existing[0];
		}

		$case = $this->steps->intakeCases->payloadFor(permitApplicationId: $permitApplicationId, permitApplication: $permitApplication);
		$case['deadlineDate'] = $this->computeDeadline(submissionDate: $case['startDate'], procedureType: $case['procedureType']);

		// The saveObject() call returns an ObjectEntityInterface (ADR-084); this
		// method declares `: array`. Normalise, exactly as findObjectAsArray()
		// does on the read side.
		$created = $this->saveObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $caseSchema,
			object: $case
		) ?? [];
		$this->logCreated(permitApplicationId: $permitApplicationId, case: $case);

		return $created;
	}//end createZaakFromVergunningaanvraag()

	/**
	 * Log a case made from an intake record.
	 *
	 * @param string               $permitApplicationId The UUID of the intake record.
	 * @param array<string, mixed> $case                The case as it was written.
	 *
	 * @return void
	 */
	private function logCreated(string $permitApplicationId, array $case): void {
		$this->logger->info(
			'Dossiq DsoCaseService: zaak created',
			[
				'app' => AppIdentity::APP_ID,
				'vergunningaanvraagId' => $permitApplicationId,
				'caseType' => $case['caseType'],
				'procedureType' => $case['procedureType'],
				'deadlineDate' => $case['deadlineDate'],
			]
		);
	}//end logCreated()

	/**
	 * Transition the DSO status of a DSO zaak.
	 *
	 * `newStatus` is a DSO-LV value (submitted, in_handling, granted, refused,
	 * withdrawn), and it lands on `dsoStatus`, the field the schema declares
	 * for it. The case's own `status` is the uuid of a status type and moves
	 * through StatusTransitionService, never through a DSO value. The write is
	 * a patch of the fields this act owns, so the case's computed fields are
	 * not sent back. The linked vergunningaanvraag is synced and a
	 * VergunningStatusChangedEvent is dispatched for downstream listeners.
	 *
	 * @param string $caseId The UUID of the zaak
	 * @param string $newStatus The target DSO status value
	 * @param string|null $besluitdatum Optional ISO 8601 decision date
	 * @param string|null $notes Optional explanation text
	 * @param string $userId The Nextcloud user UID performing the action
	 *
	 * @return array<string,mixed> The updated zaak object
	 *
	 * @throws \RuntimeException When the zaak cannot be found
	 *
	 * @spec openspec/specs/vth-dso-integration/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function transitionStatus(
		string $caseId,
		string $newStatus,
		?string $besluitdatum,
		?string $notes,
		string $userId,
	): array {
		$objectService = $this->objectService;

		$where = ['register' => $this->config(key: 'register'), 'schema' => $this->config(key: 'case_schema')];
		$case = $this->records->requireCase(caseId: $caseId, where: $where);

		$change = ['requestRef' => (string)($case['permitApplicationRef'] ?? ''), 'oldStatus' => (string)($case['dsoStatus'] ?? '')];
		$change += ['newStatus' => $newStatus, 'besluitdatum' => $besluitdatum, 'notes' => $notes, 'userId' => $userId];

		$target = ['objectService' => $objectService, 'id' => $caseId] + $where;
		$updatedCase = $this->patchCase(target: $target, changes: $this->steps->statusChanges(case: $case, change: $change));

		$this->announce(change: $change);

		return $updatedCase;
	}//end transitionStatus()

	/**
	 * Patch the fields a DSO status act owns on the case.
	 *
	 * @param array<string, mixed> $target  The objectService, register, schema and case id.
	 * @param array<string, mixed> $changes The fields to patch.
	 *
	 * @return array<string, mixed> The updated case, or an empty array.
	 */
	private function patchCase(array $target, array $changes): array {
		// Same as above: this method returns an array to its caller.
		return $this->patchObjectAsArray(
			objectService: $target['objectService'],
			register: $target['register'],
			schema: $target['schema'],
			id: $target['id'],
			changes: $changes
		) ?? [];
	}//end patchCase()

	/**
	 * Sync the linked vergunningaanvraag when there is one, then dispatch the change.
	 *
	 * @param array<string, string|null> $change The change: requestRef, oldStatus, newStatus, besluitdatum, notes, userId.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function announce(array $change): void {
		if ($change['requestRef'] !== '') {
			$this->records->syncPermitApplicationStatus(change: $change);
		}

		$this->steps->notifier->dispatchStatusChanged(
			requestRef: $change['requestRef'],
			oldStatus: $change['oldStatus'],
			newStatus: $change['newStatus'],
			besluitdatum: $change['besluitdatum'],
			notes: $change['notes'],
			userId: $change['userId'],
		);
	}//end announce()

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
	 * Compute the statutory deadline for a vergunningaanvraag.
	 *
	 * Reguliere procedure: 40 working days (8 weeks).
	 * Uitgebreide procedure: 130 working days (26 weeks).
	 * Working days exclude weekends (Saturday = 6, Sunday = 7 per date('N'))
	 * and a fixed set of Dutch national holidays.
	 *
	 * @param string $submissionDate ISO 8601 date of submission
	 * @param string $procedureType 'reguliere' or 'uitgebreide'
	 *
	 * @return string ISO 8601 date string of the computed deadline
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
	 */
	public function computeDeadline(string $submissionDate, string $procedureType): string {
		$workingDaysTarget = 40;
		if ($procedureType === 'uitgebreide') {
			$workingDaysTarget = 130;
		}

		$current = new DateTimeImmutable($submissionDate);
		$workingDays = 0;

		while ($workingDays < $workingDaysTarget) {
			$current = $current->modify('+1 day');
			if ($this->isWorkingDay(date: $current) === true) {
				$workingDays++;
			}
		}

		return $current->format('Y-m-d');
	}//end computeDeadline()

	/**
	 * Authorise a zaak mutation for the given user.
	 *
	 * Checks whether the user is either the assigned user on the zaak or
	 * a Nextcloud administrator. Throws an exception if not authorised so
	 * that the controller can catch and return a 403 response.
	 *
	 * @param array<string,mixed> $case The zaak object array
	 * @param IUser $user The authenticated user
	 *
	 * @return void
	 *
	 * @throws \Exception When the user is not authorised to mutate the zaak
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T03
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function authorizeZaakMutation(array $case, IUser $user): void {
		$this->guard->authorize(case: $case, user: $user);
	}//end authorizeZaakMutation()

	/**
	 * Check whether a given date is a working day.
	 *
	 * Delegates to WorkingDayCalculator, the app's single implementation of
	 * the weekend and Dutch-holiday rules.
	 *
	 * @param \DateTimeImmutable $date The date to check
	 *
	 * @return bool True when the date is a working day
	 */
	private function isWorkingDay(\DateTimeImmutable $date): bool {
		return $this->workingDays->isWorkingDay(date: $date);
	}//end isWorkingDay()
}//end class
