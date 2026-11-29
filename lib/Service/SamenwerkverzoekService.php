<?php

/**
 * Samenwerkverzoek Service
 *
 * Manages samenwerkverzoek (cooperation request) objects for DSO omgevingsloket
 * cases where a bevoegd gezag requests input or decision-sharing from another
 * authority. Handles initiation, response processing, and per-object
 * authorization for samenwerkverzoek mutations.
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
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use Exception;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\ActiveOrganisationProfileInterface;
use OCA\Dossiq\Kernel\Contracts\CaseTimelineInterface;
use OCA\Dossiq\Kernel\Contracts\TimelineKindsInterface;
use OCA\Dossiq\Kernel\Contracts\SamenwerkverzoekServiceInterface;
use OCA\Dossiq\Service\Support\SavedObjectArray;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\EventDispatcher\GenericEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for samenwerkverzoek lifecycle management.
 *
 * Creates samenwerkverzoek objects and tracks their state through
 * aangevraagd → geaccepteerd / geweigerd transitions. Authorization
 * is admin-only per VTH policy.
 *
 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
 */
class SamenwerkverzoekService implements SamenwerkverzoekServiceInterface {

	use SearchesObjects;

	/**
	 * Saves an object and answers it as stored.
	 *
	 * @var SavedObjectArray
	 */
	private readonly SavedObjectArray $saves;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The application config service
	 * @param ContainerInterface $container The DI container
	 * @param IEventDispatcher $eventDispatcher The event dispatcher
	 * @param LoggerInterface $logger The logger
	 * @param ObjectServiceInterface $objectService The OpenRegister object service (ADR-084)
	 * @param ActiveOrganisationProfileInterface|null $organisation The handler's active organisation, the initiating
	 *        competent authority when the case names none.
	 * @param CaseTimelineInterface|null $timeline The case history a started collaboration is recorded on.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly ?ActiveOrganisationProfileInterface $organisation = null,
		private readonly ?CaseTimelineInterface $timeline = null,
	) {
		$this->saves = new SavedObjectArray();
	}//end __construct()

	/**
	 * Initiate a samenwerking request for a zaak.
	 *
	 * Creates a samenwerkverzoek object with status 'requested' and
	 * dispatches a SamenwerkverzoekInitiated event for downstream listeners.
	 *
	 * @param string $caseId The UUID of the zaak
	 * @param string $aangezochtGezag The requested authority identifier
	 * @param string $rationale The reason for requesting cooperation
	 *
	 * @return array<string,mixed> The created samenwerkverzoek object
	 *
	 * @throws \RuntimeException When the zaak cannot be found
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	public function initiateSamenwerking(
		string $caseId,
		string $aangezochtGezag,
		string $rationale,
	): array {
		$store = ['objectService' => $this->getObjectService(), 'register' => $this->configString(key: 'register', default: '')];
		$case = $this->requireCase(store: $store, caseId: $caseId);

		$requestRef = (string)($case['permitApplicationRef'] ?? '');

		$store['schema'] = $this->configString(key: 'dso_samenwerkverzoek_schema', default: 'samenwerkverzoek');

		$samenwerkverzoek = [
			'caseId' => $caseId,
			'initiatorCompetentAuthority' => $this->initiator(case: $case),
			'permitApplicationRef' => $requestRef,
			'requestedCompetentAuthority' => $aangezochtGezag,
			'rationale' => $rationale,
			'status' => 'requested',
			'requestedOn' => date('c'),
		];

		return $this->saveAndAnnounce(store: $store, samenwerkverzoek: $samenwerkverzoek);
	}//end initiateSamenwerking()

	/**
	 * The competent authority that starts the collaboration: the one the case names, else the handler's organisation.
	 *
	 * The samenwerkverzoek schema requires it, and nothing else on the request says who asks.
	 *
	 * @param array<string, mixed> $case The case.
	 *
	 * @return string The OIN or name of the initiating authority.
	 *
	 * @throws RefusedException When neither the case nor the active organisation names one (422).
	 *
	 * @spec openspec/changes/vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	private function initiator(array $case): string {
		$named = trim((string)($case['competentAuthority'] ?? ''));
		if ($named === '') {
			$named = trim((string)($this->organisation?->read()['name'] ?? ''));
		}

		if ($named === '') {
			throw new RefusedException(
				rule: 'collaboration-initiator-unknown',
				sentence: 'Neither the case nor your organisation names a competent authority, so no collaboration can be started. Give the organisation a name first.',
				status: RefusedException::STATUS_UNPROCESSABLE,
			);
		}

		return $named;
	}//end initiator()

	/**
	 * Store a new samenwerkverzoek and announce it.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store            The OpenRegister
	 *                                                                                         ObjectService, register
	 *                                                                                         and samenwerkverzoek schema.
	 * @param array<string,mixed>                                             $samenwerkverzoek The samenwerkverzoek as submitted.
	 *
	 * @return array<string,mixed> The created samenwerkverzoek object
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function saveAndAnnounce(array $store, array $samenwerkverzoek): array {
		// The saveObject() call returns an ObjectEntityInterface (which extends
		// JsonSerializable), never an array — returning it straight out of a
		// method declared `: array` is a TypeError.
		$created = $this->saves->save(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			object: $samenwerkverzoek
		);

		$this->announceInitiated(created: $created, samenwerkverzoek: $samenwerkverzoek);
		$this->recordStarted(samenwerkverzoek: $samenwerkverzoek);

		return $created;
	}//end saveAndAnnounce()

	/**
	 * Record a started collaboration on the case history.
	 *
	 * @param array<string,mixed> $samenwerkverzoek The samenwerkverzoek as submitted.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/vth-cases-run-end-to-end/specs/vth-admin-settings/spec.md#requirement-a-case-that-came-in-through-dso-can-be-forwarded-or-shared-from-the-case-req-vas-dso-01
	 */
	private function recordStarted(array $samenwerkverzoek): void {
		$requested = (string)$samenwerkverzoek['requestedCompetentAuthority'];
		$this->timeline?->record(
			caseId: (string)$samenwerkverzoek['caseId'],
			kind: TimelineKindsInterface::MESSAGE,
			message: 'Collaboration requested through the DSO from ' . $requested,
			fields: ['direction' => 'outbound', 'channel' => 'dso', 'subject' => 'Collaboration requested', 'counterpart' => $requested],
		);
	}//end recordStarted()

	/**
	 * Respond to a pending samenwerkverzoek.
	 *
	 * Validates that the verzoek is in 'requested' status, then updates
	 * it to 'accepted' or 'refused' with the provided advies text.
	 *
	 * @param string $samenwerkId The UUID of the samenwerkverzoek
	 * @param bool $accept True to accept, false to reject
	 * @param string $advies The advies/reasoning text for the response
	 *
	 * @return array<string,mixed> The updated samenwerkverzoek object
	 *
	 * @throws \RuntimeException When the verzoek cannot be found or is not in 'requested' status
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	public function respondToSamenwerking(string $samenwerkId, bool $accept, string $advies): array {
		$objectService = $this->getObjectService();

		$register = $this->configString(key: 'register', default: '');
		$requestSchema = $this->configString(key: 'dso_samenwerkverzoek_schema', default: 'samenwerkverzoek');

		$request = $this->findObjectAsArray(
			objectService: $objectService,
			register: $register,
			schema: $requestSchema,
			id: $samenwerkId
		);

		$request = $this->requirePending(request: $request, samenwerkId: $samenwerkId);
		$request = $this->withResponse(request: $request, response: ['accept' => $accept, 'advies' => $advies]);

		return $this->saveResponse(
			store: ['objectService' => $objectService, 'register' => $register, 'schema' => $requestSchema, 'samenwerkId' => $samenwerkId],
			request: $request
		);
	}//end respondToSamenwerking()

	/**
	 * Store the answered samenwerkverzoek and log the response.
	 *
	 * @param array<string, mixed> $store   The OpenRegister ObjectService, the register, the samenwerkverzoek schema
	 *                                      and the samenwerkverzoek's UUID (`samenwerkId`).
	 * @param array<string, mixed> $request The samenwerkverzoek with its response.
	 *
	 * @return array<string,mixed> The updated samenwerkverzoek object
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function saveResponse(array $store, array $request): array {
		// See initiateSamenwerking() — saveObject() returns an entity, not an
		// array.
		$updated = $this->saves->save(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			object: $request
		);

		$this->logger->info(
			'Dossiq SamenwerkverzoekService: samenwerking responded',
			[
				'app' => AppIdentity::APP_ID,
				'samenwerkId' => $store['samenwerkId'],
				'newStatus' => $request['status'],
			]
		);

		return $updated;
	}//end saveResponse()

	/**
	 * Read a string value from this app's config.
	 *
	 * @param string $key     The config key
	 * @param string $default The value when the key is unset
	 *
	 * @return string The configured value
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	private function configString(string $key, string $default): string {
		return $this->appConfig->getValueString(
			app: AppIdentity::APP_ID,
			key: $key,
			default: $default
		);
	}//end configString()

	/**
	 * Load the zaak a samenwerkverzoek is initiated for.
	 *
	 * @param array{objectService: object, register: string} $store  The OpenRegister ObjectService and the register id
	 * @param string                                         $caseId The UUID of the zaak
	 *
	 * @return array<string,mixed> The zaak
	 *
	 * @throws \RuntimeException When the zaak cannot be found
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	private function requireCase(array $store, string $caseId): array {
		$caseSchema = $this->configString(key: 'case_schema', default: '');

		$case = $this->findObjectAsArray(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $caseSchema,
			id: $caseId
		);

		if ($case === null) {
			throw new RuntimeException('Zaak not found: ' . $caseId);
		}

		return $case;
	}//end requireCase()

	/**
	 * Dispatch the SamenwerkverzoekInitiated event and log the initiation.
	 *
	 * @param array<string,mixed> $created          The stored samenwerkverzoek
	 * @param array<string,mixed> $samenwerkverzoek The samenwerkverzoek as submitted
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	private function announceInitiated(array $created, array $samenwerkverzoek): void {
		$event = new GenericEvent(
			subject: $created,
			arguments: [
				'caseId' => $samenwerkverzoek['caseId'],
				'permitApplicationRef' => $samenwerkverzoek['permitApplicationRef'],
				'requestedCompetentAuthority' => $samenwerkverzoek['requestedCompetentAuthority'],
			]
		);
		$this->eventDispatcher->dispatch(
			eventName: 'OCA\Dossiq\Event\SamenwerkverzoekInitiated',
			event: $event
		);

		$this->logger->info(
			'Dossiq SamenwerkverzoekService: samenwerking initiated',
			[
				'app' => AppIdentity::APP_ID,
				'caseId' => $samenwerkverzoek['caseId'],
				'requestedCompetentAuthority' => $samenwerkverzoek['requestedCompetentAuthority'],
			]
		);
	}//end announceInitiated()

	/**
	 * Return the samenwerkverzoek when it exists and still awaits a response.
	 *
	 * @param array<string,mixed>|null $request     The stored samenwerkverzoek, or null
	 * @param string                   $samenwerkId The UUID of the samenwerkverzoek
	 *
	 * @return array<string,mixed> The samenwerkverzoek
	 *
	 * @throws \RuntimeException When the verzoek cannot be found or is not in 'requested' status
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	private function requirePending(?array $request, string $samenwerkId): array {
		if ($request === null) {
			throw new RuntimeException('Samenwerkverzoek not found: ' . $samenwerkId);
		}

		$currentStatus = (string)($request['status'] ?? '');
		if ($currentStatus !== 'requested') {
			throw new RuntimeException(
				'Samenwerkverzoek is not in aangevraagd status; current status: ' . $currentStatus
			);
		}

		return $request;
	}//end requirePending()

	/**
	 * Stamp the response onto a samenwerkverzoek.
	 *
	 * @param array<string,mixed>                  $request  The pending samenwerkverzoek
	 * @param array{accept: bool, advies: string} $response True to accept, false to reject, and the advies/reasoning text
	 *
	 * @return array<string,mixed> The samenwerkverzoek with status, advice and respondedOn set
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 */
	private function withResponse(array $request, array $response): array {
		$request['status'] = 'refused';
		if ($response['accept'] === true) {
			$request['status'] = 'accepted';
		}

		$request['advice'] = $response['advies'];
		$request['respondedOn'] = date('c');

		return $request;
	}//end withResponse()

	/**
	 * Authorise a samenwerkverzoek mutation.
	 *
	 * Only administrators are permitted to modify samenwerkverzoek objects
	 * per VTH inter-authority collaboration policy.
	 *
	 * @param array<string,mixed> $samenwerk The samenwerkverzoek object array
	 * @param IUser $user The authenticated user
	 *
	 * @return void
	 *
	 * @throws \Exception When the user is not an administrator
	 *
	 * @spec openspec/changes/archive/2026-06-13-dso-omgevingsloket/tasks.md#T05
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) — $samenwerk reserved for future ACL
	 */
	public function authorizeSamenwerkMutation(array $samenwerk, IUser $user): void {
		try {
			$groupManager = $this->container->get('OCP\IGroupManager');
			if ($groupManager->isAdmin(uid: $user->getUID()) === true) {
				return;
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Dossiq SamenwerkverzoekService: could not resolve IGroupManager: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
		}

		throw new Exception('Not authorized');
	}//end authorizeSamenwerkMutation()

	/**
	 * Get the ObjectService lazily from the DI container.
	 *
	 * @return object The OpenRegister ObjectService
	 *
	 * No @throws: the service is injected (ADR-083), so this method only reads a
	 * property and cannot throw. The stale `@throws \RuntimeException` described
	 * the old lazy-container lookup that ADR-083 removed; PHPStan 2 reports it as
	 * throws.unusedType.
	 */
	private function getObjectService(): object {
		// Injected (ADR-083), so this cannot fail — a property read throws
		// nothing, and phpstan reports the old try/catch as a dead catch.
		// Absence is now a CONSTRUCTION failure on the route that needed the
		// data, which is what ADR-083 rule 1 asks for.
		return $this->objectService;
	}//end getObjectService()
}//end class
