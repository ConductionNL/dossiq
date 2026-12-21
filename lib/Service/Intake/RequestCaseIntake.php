<?php

/**
 * Dossiq request case intake
 *
 * THE ONE PATH A WOO REQUEST IS OPENED BY (hydra woo-citizen-journey, C5). A
 * resident starting a request from their dossier on the portal and a KCC
 * employee converting a question in pipelinq both land here, so the two can
 * never open different kinds of case. pipelinq reaches this class by name
 * through the container (duck-typed, no hard dependency); dossiq's portal
 * receiver calls it after verifying portaliq's assertion.
 *
 * The caller is never a Nextcloud user with rights on these records: it is a
 * portal subject or a service call. A portal forward even arrives with no
 * Nextcloud user at all, and OpenRegister then scopes a plain read to nobody
 * (the dossier looked missing to every resident). So every read and write
 * runs as the system AND unscoped (`_rbac: false, _multitenancy: false`) on a
 * register and schema this class pins itself, and the one authorization is
 * the ownership check on the dossier:
 * its `owner` must be the `subjectRef` the request names. A dossier that does
 * not exist and one that belongs to someone else give the same refusal, so
 * nobody can probe which ids exist.
 *
 * @category Intake
 * @package  OCA\Dossiq\Service\Intake
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-request-intake/spec.md#requirement-one-service-creates-every-woo-request-req-wri-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Intake;

use OCA\Dossiq\Disclosure\DisclosureReceivedAnswers;
use OCA\Dossiq\Disclosure\DisclosureReceivedTerm;
use OCA\Dossiq\Disclosure\DisclosureRequestForm;
use OCA\Dossiq\Disclosure\DisclosureRequestRefused;
use OCA\Dossiq\Disclosure\DisclosureRequesterProperties;
use OCA\Dossiq\Disclosure\IntakeRegister;
use OCA\Dossiq\Kernel\Contracts\CollectionLinkQueueInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureRequestIntakeInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;

/**
 * Opens a Woo request case for a resident, optionally from their dossier.
 *
 * @spec openspec/specs/woo-request-intake/spec.md#requirement-one-service-creates-every-woo-request-req-wri-002
 * @spec openspec/specs/woo-request-intake/spec.md#requirement-dossiq-receives-a-woo-request-in-opencatalogis-shape-req-wto-001
 */
class RequestCaseIntake implements DisclosureRequestIntakeInterface {

	/**
	 * The case object type of a publication from a dossier.
	 */
	public const OBJECT_TYPE = CollectionCaseLinks::OBJECT_TYPE;

	/**
	 * Where a request may come from.
	 */
	public const ORIGINS = ['portal', 'pipelinq', 'portal-form', 'opencatalogi'];

	/**
	 * The origins receive() takes, which need no resident subject: an
	 * anonymous portal form, and a request opencatalogi took in (REQ-WTO-001).
	 */
	public const SUBJECTLESS_ORIGINS = ['portal-form', 'opencatalogi'];

	/**
	 * The prefix of the reference a dossier keeps in `sourceOf`.
	 */
	public const SOURCE_PREFIX = CollectionCaseLinks::SOURCE_PREFIX;

	/**
	 * The case's `intakeChannel` per origin, in the case schema's own enum.
	 * The origin itself is kept in `wooRequest.origin`.
	 */
	public const INTAKE_CHANNEL = [
		'portal' => 'website',
		'pipelinq' => 'other',
		'portal-form' => 'website',
		'opencatalogi' => 'other',
	];

	/**
	 * How a portal subject logged in, per audience of portaliq's verified
	 * assertion, in the case schema's `intakeIdentification` enum: a resident
	 * (`citizen`, `client`) logs in with DigiD, a business with eHerkenning.
	 */
	public const IDENTIFICATION_BY_AUDIENCE = [
		'citizen' => 'digid',
		'client' => 'digid',
		'business' => 'eherkenning',
	];

	/**
	 * Reads the case type and the case, and writes the case, as the system.
	 *
	 * @var SystemCaseStore
	 */
	private readonly SystemCaseStore $cases;

	/**
	 * Reads the resident's own dossier and links it to the case.
	 *
	 * @var CollectionCaseLinks
	 */
	private readonly CollectionCaseLinks $collections;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Register, schemas and OpenRegister.
	 * @param IURLGenerator   $urlGenerator    Makes the publication and case links absolute.
	 * @param LoggerInterface $logger          Logger.
	 * @param DisclosureReceivedTerm|null $receivedTerm Reads back the term a received case got. Null
	 *                                           only where receive() is never called.
	 * @param DisclosureReceivedAnswers|null $receivedAnswers Maps the received answers, and reads when the
	 *                                                 requester sent it. Null only where receive()
	 *                                                 is never called.
	 * @param SystemCaseStore|null $cases Writes the case as the system and announces it; the
	 *                                    container hands it the announcer. A store that cannot
	 *                                    announce when null.
	 * @param CollectionLinkQueueInterface|null $linkQueue Links a dossier to its case after the case is
	 *                                            answered (REQ-PSM-002); linked inline when null.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly IURLGenerator $urlGenerator,
		private readonly LoggerInterface $logger,
		private readonly ?DisclosureReceivedTerm $receivedTerm = null,
		private readonly ?DisclosureReceivedAnswers $receivedAnswers = null,
		?SystemCaseStore $cases = null,
		private readonly ?CollectionLinkQueueInterface $linkQueue = null,
	) {
		$this->cases       = ($cases ?? new SystemCaseStore(settingsService: $settingsService, logger: $logger));
		$this->collections = new CollectionCaseLinks(settingsService: $settingsService, urlGenerator: $urlGenerator, logger: $logger);
	}//end __construct()

	/**
	 * Open a Woo request.
	 *
	 * @param array<string, mixed> $request `{subjectRef, collectionId?, onderwerp, omschrijving,
	 *                                      periodeVan, periodeTot, origin, originReference}`.
	 *
	 * @return array{caseId: string, caseUrl: string, identifier?: string, deadline?: string}
	 *
	 * @throws DisclosureRequestRefused When the request is unusable, the dossier belongs to someone else,
	 *                           or the register or case type is missing.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-one-service-creates-every-woo-request-req-wri-002
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-only-the-owners-dossier-starts-a-request-req-wri-003
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-the-dossier-records-the-request-it-started-req-wri-004
	 * @spec openspec/changes/archive/2026-11-28-portal-submission-is-made-once/specs/woo-request-intake/spec.md#requirement-the-dossier-is-linked-to-the-case-after-the-case-is-answered-req-psm-002
	 */
	public function start(array $request): array {
		$wooRequest = (new DisclosureRequestForm())->normalise(request: $request);
		$subjectRef = trim((string)$request['subjectRef']);

		[$objectService, $register] = $this->availableRegister();
		$collection = $this->ownedCollection(objectService: $objectService, owner: ['wooRequest' => $wooRequest, 'subjectRef' => $subjectRef]);

		$target = new IntakeRegister(objectService: $objectService, register: $register);
		$caseType = $this->caseType(target: $target);
		$started = $this->startedRequest(request: $request, wooRequest: $wooRequest);
		$saved = $this->writeCase(target: $target, filing: ['caseType' => $caseType, 'request' => $started]);
		$caseId = $saved['id'];

		if ($collection !== null) {
			$this->linkLater(target: $target, pending: ['caseId' => $caseId, 'collection' => $collection, 'subjectRef' => $subjectRef]);
		}

		// THE CASE NUMBER AND THE DATE, READ BACK FROM WHAT WAS WRITTEN, so
		// the confirmation names the case the resident can look up and not a
		// number this method made up (site-woo-request-in-steps D4). A case
		// whose `deadline` is not computed yet leaves the key out rather than
		// answering an empty value, and the confirmation then drops that
		// sentence instead of promising a date of ''.
		$caseUrl = $this->urlGenerator->getAbsoluteURL('/index.php/apps/dossiq/cases/' . $caseId);
		return ['caseId' => $caseId, 'caseUrl' => $caseUrl] + $saved['answer'];
	}//end start()

	/**
	 * The object service and the dossiq register, or a refusal when either is missing.
	 *
	 * @return array{0: object, 1: string} The object service and the register.
	 *
	 * @throws DisclosureRequestRefused When OpenRegister or the dossiq register is missing.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-one-service-creates-every-woo-request-req-wri-002
	 */
	private function availableRegister(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '') {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'OpenRegister or the dossiq register is missing.');
		}

		return [$objectService, $register];
	}//end availableRegister()

	/**
	 * The requester's own dossier the request starts from, or null when it names none.
	 *
	 * @param object                                                       $objectService OpenRegister's object service.
	 * @param array{wooRequest: array<string, string>, subjectRef: string} $owner         `wooRequest` the request as the case keeps it;
	 *                                                                                    `subjectRef` the requester.
	 *
	 * @return array<string, mixed>|null The dossier.
	 *
	 * @throws DisclosureRequestRefused When the dossier does not exist or belongs to someone else.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-only-the-owners-dossier-starts-a-request-req-wri-003
	 */
	private function ownedCollection(object $objectService, array $owner): ?array {
		[$wooRequest, $subjectRef] = [$owner['wooRequest'], $owner['subjectRef']];
		$collection = null;
		if ($wooRequest['collectionId'] !== '') {
			$collection = $this->collections->owned(objectService: $objectService, collectionId: $wooRequest['collectionId'], subjectRef: $subjectRef);
			if ($collection === null) {
				throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::NOT_FOUND, detail: 'No such dossier.');
			}
		}

		return $collection;
	}//end ownedCollection()

	/**
	 * The request `start()` writes, as {@see self::writeCase()} takes it.
	 *
	 * @param array<string, mixed>  $request    The request as it came in.
	 * @param array<string, string> $wooRequest The request as the case keeps it.
	 *
	 * @return array<string, mixed>
	 */
	private function startedRequest(array $request, array $wooRequest): array {
		$subjectRef = trim((string)$request['subjectRef']);
		$intake = [
			// No startDate: dossiq sets it inside the create, from the
			// receipt and the term start (decision 181, Q11), so a request
			// sent on Sunday does not count its P28D from Sunday.
			'portalSubject' => $subjectRef,
			// THE PARTY THE CASE BELONGS TO, typed as portaliq's mandates name
			// it. The assertion carries the subject only, so a request is the
			// person's own until portaliq signs a company or a mandate into it
			// (site-business-and-authorisation D2). Never a BSN.
			'portalParty' => 'subject:' . $subjectRef,
			'intakeChannel' => self::INTAKE_CHANNEL[(string)$wooRequest['origin']],
		] + $this->identification(request: $request);

		return [
			'wooRequest' => $wooRequest,
			'intake' => $intake,
			'startFrom' => trim((string)($request['startFrom'] ?? '')),
			'branch' => $this->branchOf(request: $request),
		];
	}//end startedRequest()

	/**
	 * How the requester logged in and the portal the request came through,
	 * for a request from the portal only: the means from the audience the
	 * receiver read off the verified assertion, the name from portaliq's
	 * config. An unknown audience and an empty name are left out.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return array{intakeIdentification?: string, intakeSourceName?: string}
	 *
	 * @spec openspec/specs/requester-identified-at-intake/spec.md#requirement-a-portal-intake-records-how-the-requester-logged-in-and-where
	 */
	private function identification(array $request): array {
		if (($request['origin'] ?? '') !== 'portal') {
			return [];
		}

		$out = [];
		$means = (self::IDENTIFICATION_BY_AUDIENCE[(string)($request['audience'] ?? '')] ?? '');
		if ($means !== '') {
			$out['intakeIdentification'] = $means;
		}

		$source = $this->settingsService->getPortalName();
		if ($source !== '') {
			$out['intakeSourceName'] = $source;
		}

		return $out;
	}//end identification()

	/**
	 * Link the dossier to the case after the case is answered.
	 *
	 * The link is one read and one write per dossier item plus a write on the
	 * dossier; done before answering, it kept the portal's forward waiting
	 * past its timeout while the case already existed. A background job does
	 * it right after; without a job list it is done here, as before.
	 *
	 * @param IntakeRegister                                                              $target  The OpenRegister ObjectService and the dossiq
	 *                                                                                             register.
	 * @param array{caseId: string, collection: array<string, mixed>, subjectRef: string} $pending `caseId` the case; `collection` the dossier,
	 *                                                                                             already proven the resident's; `subjectRef` the
	 *                                                                                             resident.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-portal-submission-is-made-once/specs/woo-request-intake/spec.md#requirement-the-dossier-is-linked-to-the-case-after-the-case-is-answered-req-psm-002
	 */
	private function linkLater(IntakeRegister $target, array $pending): void {
		[$caseId, $collection, $subjectRef] = [$pending['caseId'], $pending['collection'], $pending['subjectRef']];
		$register = $target->register;
		if ($this->linkQueue === null) {
			$this->collections->link(objectService: $target->objectService, register: $register, caseId: $caseId, collection: $collection);
			return;
		}

		$this->linkQueue->queue(register: $register, caseId: $caseId, collectionId: (string)$collection['id'], subjectRef: $subjectRef);
	}//end linkLater()

	/**
	 * Receive a Woo request in opencatalogi's shape and open its case.
	 *
	 * The form submit creates the case directly (decision 179): nothing is
	 * queued in between, and a request that cannot become a valid case is
	 * refused here with nothing written.
	 *
	 * @param array<string, mixed> $answers    `{requestedInformation, requesterName?, requesterEmail?,
	 *                                         requesterPhone?, requesterAddress?, channel?, subjectRef?,
	 *                                         originReference?}`.
	 * @param string               $receivedAt When the requester sent it (ISO 8601); now when empty or unreadable.
	 * @param string               $origin     `portal-form` or `opencatalogi`.
	 *
	 * @return array{outcome: string, requestId: string, reference: string, dueAt: string, message: string, caseUrl: string}
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-dossiq-receives-a-woo-request-in-opencatalogis-shape-req-wto-001
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-armed-means-a-term-runs-counted-from-when-the-requester-sent-it-req-wto-002
	 */
	public function receive(array $answers, string $receivedAt = '', string $origin = 'portal-form'): array {
		try {
			$request = $this->requestAndIntake(answers: $answers, arrival: ['receivedAt' => $receivedAt, 'origin' => $origin]);
			[$objectService, $register, $receivedTerm] = $this->writeTarget();

			$target = new IntakeRegister(objectService: $objectService, register: $register);
			$caseType = $this->caseType(target: $target);
			$saved = $this->writeCase(target: $target, filing: ['caseType' => $caseType, 'request' => $request]);
		} catch (DisclosureRequestRefused $e) {
			// An unavailable dependency is `unavailable`; every other refusal is `refused`.
			$outcome = ([DisclosureRequestRefused::UNAVAILABLE => 'unavailable'][$e->getReason()] ?? 'refused');

			return array_merge(DisclosureReceivedAnswers::EMPTY_ANSWER, ['outcome' => $outcome, 'message' => $e->getDetail()]);
		}//end try

		return $this->termAnswer(receivedTerm: $receivedTerm, filed: ['target' => $target, 'caseId' => $saved['id']]);
	}//end receive()

	/**
	 * The normalised Woo request and its intake, read from the answers.
	 *
	 * @param array<string, mixed>                      $answers The answers in opencatalogi's shape.
	 * @param array{receivedAt: string, origin: string} $arrival `receivedAt` when the requester sent it (ISO 8601); `origin` `portal-form` or
	 *                                                           `opencatalogi`.
	 *
	 * @return array{wooRequest: array<string, mixed>, intake: array<string, mixed>} The request to write.
	 *
	 * @throws DisclosureRequestRefused When the date reader is unavailable or the answers are refused.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-dossiq-receives-a-woo-request-in-opencatalogis-shape-req-wto-001
	 */
	private function requestAndIntake(array $answers, array $arrival): array {
		[$receivedAt, $origin] = [$arrival['receivedAt'], $arrival['origin']];
		$answersMap = $this->receivedAnswers;
		if ($answersMap === null) {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'The date reader is not available.');
		}

		$wooRequest = (new DisclosureRequestForm())->normalise(request: $answersMap->toRequest(answers: $answers, origin: $origin));
		$intake = $answersMap->intake(answers: $answers, origin: $origin, receivedAt: $receivedAt);

		return ['wooRequest' => $wooRequest, 'intake' => $intake];
	}//end requestAndIntake()

	/**
	 * The object service, register and term engine the case is written with.
	 *
	 * @return array{0: object, 1: string, 2: DisclosureReceivedTerm} The object service, register and term engine.
	 *
	 * @throws DisclosureRequestRefused When OpenRegister, the register or the term engine is unavailable.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-armed-means-a-term-runs-counted-from-when-the-requester-sent-it-req-wto-002
	 */
	private function writeTarget(): array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $register === '') {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'OpenRegister or the dossiq register is missing.');
		}

		// NO TERM ENGINE, NO CASE. A Woo request without a running
		// statutory term is the state this intake exists to prevent, so
		// it is refused before anything is written (REQ-WTO-002).
		$receivedTerm = $this->receivedTerm;
		if ($receivedTerm === null || $receivedTerm->isAvailable() === false) {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'The term engine is not available.');
		}

		return [$objectService, $register, $receivedTerm];
	}//end writeTarget()

	/**
	 * Armed only when the written case's statutory term runs.
	 *
	 * Read back, never assumed: the case must have a statutory term instance,
	 * that instance an engine timer, and the case `deadline` must be the
	 * instance's rolled `endDateCurrent`. Anything less answers `not-armed`
	 * and leaves an internal timeline entry on the case saying why.
	 *
	 * @param DisclosureReceivedTerm                               $receivedTerm Reads the term back.
	 * @param array{target: IntakeRegister, caseId: string} $filed        `target` the OpenRegister ObjectService and the dossiq register; `caseId`
	 *                                                                    the written case.
	 *
	 * @return array{outcome: string, requestId: string, reference: string, dueAt: string, message: string, caseUrl: string}
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-armed-means-a-term-runs-counted-from-when-the-requester-sent-it-req-wto-002
	 */
	private function termAnswer(DisclosureReceivedTerm $receivedTerm, array $filed): array {
		[$target, $caseId] = [$filed['target'], $filed['caseId']];
		return $receivedTerm->answer(
			caseId: $caseId,
			case: $this->cases->readCase(objectService: $target->objectService, register: $target->register, caseId: $caseId),
			caseUrl: $this->urlGenerator->getAbsoluteURL('/index.php/apps/dossiq/cases/' . $caseId)
		);
	}//end termAnswer()

	/**
	 * The version of the seeded Woo request case type that new cases get.
	 *
	 * @param IntakeRegister $target The OpenRegister ObjectService and the dossiq register.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws DisclosureRequestRefused UNAVAILABLE when it is not there.
	 */
	private function caseType(IntakeRegister $target): array {
		$caseType = $this->cases->currentCaseType(objectService: $target->objectService, register: $target->register, caseTypeId: self::CASE_TYPE_ID);
		if ($caseType === null) {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'The Woo request case type is not installed.');
		}

		return $caseType;
	}//end caseType()

	/**
	 * The branch number a request carries, or '' when it carries none or no
	 * twelve-digit vestigingsnummer.
	 *
	 * @param array<string, mixed> $request The request as it came in.
	 *
	 * @return string The branch, or ''.
	 */
	private function branchOf(array $request): string {
		$value  = ($request['branch'] ?? null);
		$branch = '';
		if (is_scalar($value) === true) {
			$branch = trim((string)$value);
		}

		if (preg_match('/^[0-9]{12}$/', $branch) !== 1) {
			return '';
		}

		return $branch;
	}//end branchOf()

	/**
	 * Write the case and answer its uuid.
	 *
	 * @param IntakeRegister       $target The OpenRegister ObjectService and the dossiq register.
	 * @param array<string, mixed> $filing The Woo request case type (`caseType`) and the request (`request`):
	 *                                     `wooRequest` (the request as the case keeps it), `intake`
	 *                                     (how it came in: `startDate`, `intakeChannel`, and when known
	 *                                     `portalSubject` and `receivedAt`), and optionally `startFrom`
	 *                                     (an earlier Woo case this request starts from) and `branch`
	 *                                     (the branch number a company filed under).
	 *
	 * @return array{id: string, answer: array<string, string>} The case uuid, and the number and date it carries.
	 *
	 * @throws DisclosureRequestRefused UNAVAILABLE when the write fails.
	 *
	 * @spec openspec/specs/woo-request-intake/spec.md#requirement-a-case-filed-for-a-resident-names-who-asked-req-wri-006
	 */
	private function writeCase(IntakeRegister $target, array $filing): array {
		[$caseType, $request] = [$filing['caseType'], $filing['request']];
		$objectService = $target->objectService;
		$register = $target->register;
		$case = $this->caseFields(caseType: $caseType, request: $request);

		$properties = $this->requesterProperties(target: $target, caseType: $caseType, request: $request);
		if ($properties !== []) {
			$case['properties'] = $properties;
		}

		$case = $this->withRequesterAndStatus(case: $case, caseType: $caseType);

		return $this->writtenCase(
			written: $this->cases->write(objectService: $objectService, register: $register, case: $case, caseType: $caseType)
		);
	}//end writeCase()

	/**
	 * The requester details as the case type's own property answers.
	 *
	 * The Woo type declares verzoekerNaam, verzoekerEmail and verzoekerType as
	 * property definitions, which is where a handler reads them on the case
	 * screen; `wooRequest` is where the request as sent is kept. Both, because
	 * they answer different questions: what this case knows about its
	 * requester, and what the resident filled in at the time
	 * (site-woo-request-in-steps REQ-SWS-010).
	 *
	 * @param IntakeRegister       $target   The register to read definitions from.
	 * @param array<string, mixed> $caseType The Woo request case type.
	 * @param array<string, mixed> $request  See {@see self::writeCase()}.
	 *
	 * @return array<int, array<string, string>> The properties, empty when none apply.
	 */
	private function requesterProperties(IntakeRegister $target, array $caseType, array $request): array {
		return (new DisclosureRequesterProperties(
			settingsService: $this->settingsService,
			logger: $this->logger
		))->forCaseType(
			objectService: $target->objectService,
			register: $target->register,
			caseTypeId: (string)($caseType['id'] ?? self::CASE_TYPE_ID),
			wooRequest: $request['wooRequest']
		);
	}//end requesterProperties()

	/**
	 * The case fields from the request, before the requester properties.
	 *
	 * @param array<string, mixed> $caseType The Woo request case type.
	 * @param array<string, mixed> $request  See {@see self::writeCase()}.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function caseFields(array $caseType, array $request): array {
		$wooRequest = $request['wooRequest'];
		$case = [
			'title' => $wooRequest['onderwerp'],
			'description' => $wooRequest['omschrijving'],
			'caseType' => (string)($caseType['id'] ?? self::CASE_TYPE_ID),
		] + $request['intake'] + ['wooRequest' => $wooRequest];

		return $case + $this->optionalFields(request: $request);
	}//end caseFields()

	/**
	 * The fields a request only sometimes carries: the request it starts from and the branch.
	 *
	 * @param array<string, mixed> $request See {@see self::writeCase()}.
	 *
	 * @return array<string, string> The fields that are present.
	 */
	private function optionalFields(array $request): array {
		$fields = [];
		// A request that starts from an earlier one names it; DisclosureStartFromListener
		// copies that request's configuration once the case exists (REQ-WRC-005).
		$startFrom = (string)($request['startFrom'] ?? '');
		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $startFrom) === 1) {
			$fields['wooStartFrom'] = $startFrom;
		}

		// THE BRANCH A COMPANY FILED UNDER, so a session restricted to that
		// branch lists the case (portal-case-list-declarations D3).
		$branch = (string)($request['branch'] ?? '');
		if ($branch !== '') {
			$fields['portalBranch'] = $branch;
		}

		return $fields;
	}//end optionalFields()

	/**
	 * The case with who asked, by name, and the case type's initial status.
	 *
	 * @param array<string, mixed> $case     The case so far.
	 * @param array<string, mixed> $caseType The Woo request case type.
	 *
	 * @return array<string, mixed> The case.
	 */
	private function withRequesterAndStatus(array $case, array $caseType): array {
		// WHO ASKED, BY NAME. The case's Requester reads `initiatorDisplayName`
		// when no register row was picked; a resident on the portal is not one.
		$requester = trim((string)($case['wooRequest']['verzoekerNaam'] ?? ''));
		if ($requester !== '' && trim((string)($case['initiatorDisplayName'] ?? '')) === '') {
			$case['initiatorDisplayName'] = $requester;
		}

		$initial = trim((string)($caseType['initialStatus'] ?? ''));
		if ($initial !== '') {
			$case['status'] = $initial;
		}

		return $case;
	}//end withRequesterAndStatus()

	/**
	 * What the case store answered on the write, refused when it wrote nothing usable.
	 *
	 * @param array{id: string, answer: array<string, string>}|null $written The write's answer.
	 *
	 * @return array{id: string, answer: array<string, string>}
	 *
	 * @throws DisclosureRequestRefused UNAVAILABLE when the write fails.
	 */
	private function writtenCase(?array $written): array {
		if ($written === null) {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'The case could not be written.');
		}

		if ($written['id'] === '') {
			throw new DisclosureRequestRefused(reason: DisclosureRequestRefused::UNAVAILABLE, detail: 'The case was written without an id.');
		}

		return $written;
	}//end writtenCase()

}//end class
