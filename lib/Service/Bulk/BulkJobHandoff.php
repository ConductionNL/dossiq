<?php

/**
 * Dossiq: hand a bulk act on cases to OpenRegister's job.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Bulk
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Bulk;

use InvalidArgumentException;
use OCA\Dossiq\BulkAction\LifecycleCasesAction;
use OCA\Dossiq\BulkAction\MoveCaseTypeVersionAction;
use OCA\Dossiq\BulkAction\ReassignCasesAction;
use OCA\Dossiq\BulkAction\SetCaseAttributeAction;
use OCA\Dossiq\BulkAction\TransitionCasesAction;
use OCA\Dossiq\Kernel\Contracts\BulkJobHandoffInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SerialisedResult;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * The whole of dossiq's side of a bulk act.
 *
 * It does four things and no more: it names dossiq's register and schema so
 * the job knows what it is walking, it refuses what dossiq's case policy
 * refuses, it hands the act over, and it answers the previewed job. There is
 * no loop here, no queue, no progress and no retry: those belong to
 * OpenRegister, and a copy of them here would be a second job model (D-1).
 *
 * The justification is required on this side rather than the other, because
 * OpenRegister's job does not know that reassigning four hundred statutory
 * cases is a thing a coordinator has to explain (D-3). The action declares it
 * too, so an act handed over by any other caller is refused just the same.
 *
 * @spec openspec/specs/case-management/spec.md
 */
class BulkJobHandoff implements BulkJobHandoffInterface {

	/**
	 * OpenRegister's job service, resolved by name so dossiq stays installable
	 * without it.
	 *
	 * @var string
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private const JOB_SERVICE = 'OCA\OpenRegister\Service\BulkJob\BulkJobService';

	/**
	 * The mapper that loads a job by id. `BulkJobService` has no finder.
	 *
	 * @var string
	 */
	private const JOB_MAPPER = 'OCA\OpenRegister\Db\BulkJobMapper';

	/**
	 * The request a job is created from: the action, the selection, the actor
	 * and the reason, as `BulkJobService::createFromRequest()` takes it.
	 *
	 * @var string
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-bulk-act-is-handed-to-a-job-and-reports-per-row-req-blk-01
	 */
	private const JOB_REQUEST = 'OCA\OpenRegister\Service\BulkJob\BulkJobRequest';

	/**
	 * The actions dossiq offers over cases, and whether each needs a reason.
	 *
	 * Read by the catalogue endpoint so a caller sees dossiq's own without
	 * having to know OpenRegister's whole registry.
	 *
	 * @var array<int, string>
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public const ACTIONS = [
		TransitionCasesAction::ID,
		LifecycleCasesAction::ID,
		ReassignCasesAction::ID,
		SetCaseAttributeAction::ID,
		MoveCaseTypeVersionAction::ID,
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService     $settingsService Register/schema configuration.
	 * @param CaseTypeVersionGuard $versionGuard   The selection-time version refusal.
	 * @param LoggerInterface     $logger          The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseTypeVersionGuard $versionGuard,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Create a previewed bulk job over cases.
	 *
	 * @param string               $actionId      The dossiq action to run.
	 * @param array<string, mixed> $parameters    The action's parameters.
	 * @param array<string, mixed> $selection     Either `{"ids": [...]}` or `{"query": {...}}`.
	 * @param string|null          $justification The reason the coordinator typed.
	 * @param string               $actorUid      Who is doing it.
	 *
	 * @return array<string, mixed> The previewed job, as the job serialises itself.
	 *
	 * @throws InvalidArgumentException When the action is not one of dossiq's.
	 * @throws MixedCaseTypeVersionsException When the selection spans case type versions.
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	#[Override]
	public function create(
		string $actionId,
		array $parameters,
		array $selection,
		?string $justification,
		string $actorUid,
	): array {
		if (in_array($actionId, self::ACTIONS, true) === false) {
			throw new InvalidArgumentException('Unknown dossiq bulk action: ' . $actionId);
		}

		$this->guardSelection(actionId: $actionId, selection: $selection);

		return $this->createJob(
			actionId: $actionId,
			request: ['parameters' => $parameters, 'selection' => $selection, 'justification' => $justification, 'actorUid' => $actorUid]
		);
	}//end create()

	/**
	 * Create the previewed job in OpenRegister's bulk-job service, scoped to dossiq's case register and schema.
	 *
	 * @param string               $actionId The dossiq action to run.
	 * @param array<string, mixed> $request  The action's `parameters`, the `selection`, the coordinator's
	 *                                       `justification` and the `actorUid` doing it.
	 *
	 * @return array<string, mixed> The previewed job, as the job serialises itself.
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-bulk-act-is-handed-to-a-job-and-reports-per-row-req-blk-01
	 */
	private function createJob(string $actionId, array $request): array {
		$service = $this->jobService();
		[$registerId, $schemaId] = $this->scope();

		// OpenRegister takes ONE request object (`createFromRequest`). The
		// seven-argument `create()` this used to call is gone from its
		// BulkJobService, and every bulk act answered 500 "could not be
		// started" live (29 Nov 2026) while the unit double still had it.
		$requestClass = self::JOB_REQUEST;
		if (class_exists($requestClass) === false) {
			throw new RuntimeException('OpenRegister bulk jobs are not available');
		}

		$job = $service->createFromRequest(
			request: new $requestClass(
				call: $service->actionCall(actionId: $actionId, parameters: $request['parameters']),
				selection: $service->selection(criteria: $request['selection'], registerId: $registerId, schemaId: $schemaId),
				actorUid: $request['actorUid'],
				justification: $request['justification'],
			)
		);

		return $this->asArray(job: $job);
	}//end createJob()

	/**
	 * Start a rehearsed job. This is the call that writes.
	 *
	 * Offered because one gesture on dossiq's side is not a proposal: an
	 * administrator handing over a leaver's work is executing an act somebody
	 * already decided, where a coordinator releasing a caseload is deciding.
	 * Both reach the same job.
	 *
	 * @param array<string, mixed> $job           The previewed job.
	 * @param string|null          $justification The reason, when one is owed.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	public function commit(array $job, ?string $justification = null): array {
		$id = ($job['id'] ?? null);
		if ($id === null) {
			return $job;
		}

		// The job is loaded through the MAPPER, not the service: `BulkJobService`
		// takes a `BulkJob` and has no finder of its own. Reaching for a
		// `find()` on the service would have been a method the real class does
		// not have, and a double that added it would have passed.
		$mapper = $this->settingsService->getOpenRegisterClass(self::JOB_MAPPER);
		if ($mapper === null) {
			throw new RuntimeException('OpenRegister is not available, so a bulk act cannot be started');
		}

		$service = $this->jobService();

		return $this->asArray(job: $service->commit(job: $mapper->find((int)$id), justification: $justification));
	}//end commit()

	/**
	 * Run dossiq's own refusals over the selection, before anything is
	 * rehearsed.
	 *
	 * Two acts are guarded and three are not. A transition, a lifecycle gesture
	 * and a redistribution all mean the same thing on every version of a case
	 * type, so refusing them would refuse a selection there is no reason to
	 * refuse. The attribute write means two different things across two
	 * versions. The version move takes ONE target version, so a selection
	 * spanning two would move half the cases and tell the other half they are
	 * already there; the target is chosen from one version's chain, and a case
	 * from another chain is not on it at all.
	 *
	 * A selection given as a QUERY is not resolved here. OpenRegister's own
	 * `homogeneity` guard still refuses it at creation, before a single object
	 * is touched; what it cannot do is name the case type versions, because it
	 * reads schema versions. That is the cost of not resolving the query twice.
	 *
	 * @param string               $actionId  The action being handed over.
	 * @param array<string, mixed> $selection The caller's selection.
	 *
	 * @return void
	 *
	 * @throws MixedCaseTypeVersionsException When the selection spans case type versions.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function guardSelection(string $actionId, array $selection): void {
		$guarded = [SetCaseAttributeAction::ID, MoveCaseTypeVersionAction::ID];
		if (in_array($actionId, $guarded, true) === false) {
			return;
		}

		$ids = ($selection['ids'] ?? null);
		if (is_array($ids) === false || $ids === []) {
			return;
		}

		$this->versionGuard->assertOneVersion(caseIds: array_map('strval', $ids));
	}//end guardSelection()

	/**
	 * The register and schema the job walks, as numeric ids.
	 *
	 * The job's scope is required and numeric: a query naming neither returns
	 * an empty result rather than an error, which would present as a finished
	 * preview over nothing.
	 *
	 * @return array{0: int, 1: int} The register id and the schema id.
	 *
	 * @throws RuntimeException When either cannot be resolved.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function scope(): array {
		$registerId = $this->registerId(slug: (string)$this->settingsService->getConfigValue('register'));
		$schemaId = (int)$this->settingsService->getConfigValue('case_schema');

		if ($registerId === 0 || $schemaId === 0) {
			throw new RuntimeException('The dossiq register and case schema are not configured');
		}

		return [$registerId, $schemaId];
	}//end scope()

	/**
	 * Resolve a register slug to its numeric id.
	 *
	 * A slug that is already numeric is its own id, which is what the setting
	 * holds on an instance provisioned by id rather than by slug.
	 *
	 * @param string $slug The register slug or id.
	 *
	 * @return int The numeric id, or 0 when it cannot be resolved.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function registerId(string $slug): int {
		$slug = trim($slug);
		if ($slug === '') {
			return 0;
		}

		if (ctype_digit($slug) === true) {
			return (int)$slug;
		}

		try {
			$mapper = $this->settingsService->getOpenRegisterClass('OCA\OpenRegister\Db\RegisterMapper');
			if ($mapper === null) {
				return 0;
			}

			$register = $mapper->find($slug, _rbac: false, _multitenancy: false);

			return (int)$register->getId();
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: could not resolve the register for a bulk job',
				['slug' => $slug, 'exception' => $e->getMessage()],
			);

			return 0;
		}//end try
	}//end registerId()

	/**
	 * OpenRegister's job service, or a refusal saying it is absent.
	 *
	 * @return object The job service.
	 *
	 * @throws RuntimeException When OpenRegister is not installed or enabled.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 */
	private function jobService(): object {
		$service = $this->settingsService->getOpenRegisterClass(self::JOB_SERVICE);
		if ($service === null) {
			throw new RuntimeException('OpenRegister is not available, so a bulk act cannot be handed over');
		}

		return $service;
	}//end jobService()

	/**
	 * Read the job the service answered as an array.
	 *
	 * @param mixed $job Whatever the job service returned.
	 *
	 * @return array<string, mixed> The job.
	 *
	 * @spec openspec/specs/case-management/spec.md
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function asArray(mixed $job): array {
		return (new SerialisedResult())->arrayOf(value: $job);
	}//end asArray()
}//end class
