<?php

/**
 * Dossiq AC (Autorisaties) Controller
 *
 * Controller for serving ZGW Autorisaties API endpoints (applicaties).
 * Uses ConsumerMapper from OpenRegister to manage API consumers as ZGW
 * applicaties. Does NOT use OpenRegister objects directly.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\ApplicatieDirectory;
use OCA\Dossiq\Controller\Support\ApplicatieRepresentation;
use OCA\Dossiq\Controller\Support\AutorisatieHandler;
use OCA\Dossiq\Kernel\Contracts\ZgwServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * AC (Autorisaties) API Controller
 *
 * Manages ZGW applicaties backed by OpenRegister ConsumerMapper entries.
 * Completely custom logic — no OpenRegister object storage.
 *
 * Implements VNG AC business rules:
 * - ac-001: ClientId uniqueness across applicaties
 * - ac-002: heeftAlleAutorisaties consistency with autorisaties array
 * - ac-003: Scope-based field requirements per component
 *
 * @spec openspec/specs/zgw-autorisaties-api/spec.md
 *
 * @psalm-suppress UnusedClass
 */
class AcController extends ZgwController {
	/**
	 * The scope reading applicaties requires (#603).
	 *
	 * @var string
	 */
	private const READ_SCOPE = 'ac.lezen';

	/**
	 * The ZGW error title of a refused read.
	 *
	 * @var string
	 */
	private const READ_REFUSAL = 'U heeft geen toestemming om autorisaties te lezen.';

	/**
	 * The consumer fields an update body may set (L2: no mass-assignment).
	 *
	 * @var array<int, string>
	 */
	private const UPDATABLE_CONSUMER_FIELDS = [
		'name',
		'description',
		'authorizationType',
		'authorizationConfiguration',
	];

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The incoming request.
	 * @param ZgwServiceInterface $zgwService The shared ZGW service.
	 * @param IL10N $l10n The localization service.
	 * @param LoggerInterface $logger Where a failure is written.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ZgwServiceInterface $zgwService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * List all applicaties, optionally filtered by clientId.
	 *
	 * Supports both 'clientId' and 'clientIds' query parameters.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function index(): JSONResponse {
		// #603: listing applicaties reveals every consumer and its grants, so it
		// needs the ac.lezen scope, as the writes need theirs.
		$refusal = $this->guardScope(scope: self::READ_SCOPE, title: self::READ_REFUSAL);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$directory = $this->directory();
			$filterClientId = $directory->requestedClientId(
				clientId: $this->request->getParam('clientId'),
				clientIds: $this->request->getParam('clientIds')
			);

			return $this->listApplicaties(filterClientId: $filterClientId);
		} catch (\Throwable $e) {
			$this->logger->error('AC list error: ' . $e->getMessage(), ['exception' => $e]);

			return new JSONResponse(
				data: ['detail' => 'Internal server error'],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end index()

	/**
	 * The caller's own applicatie: any verified consumer may read itself, nobody else.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function ownApplicatie(): JSONResponse {
		$refusal = $this->consumerServiceUnavailable();
		if ($refusal !== null) {
			return $refusal;
		}

		$presentedToken = str_replace('Bearer ', '', $this->request->getHeader('Authorization'));
		$clientId = $this->directory()->clientIdOf(presentedToken: $presentedToken);
		if ($clientId === 'onbekend') {
			return $this->notFound();
		}

		try {
			return $this->listApplicaties(filterClientId: $clientId);
		} catch (\Throwable $e) {
			$this->logger->error('AC consumer error: ' . $e->getMessage(), ['exception' => $e]);

			return new JSONResponse(
				data: ['detail' => 'Internal server error'],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end ownApplicatie()

	/**
	 * List the applicaties matching a clientId filter (null lists all).
	 *
	 * @param mixed $filterClientId The clientId to match, or null
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function listApplicaties(mixed $filterClientId): JSONResponse {
		$consumers = $this->directory()->listConsumers(filterClientId: $filterClientId);

		return $this->applicatieList(consumers: $consumers);
	}//end listApplicaties()

	/**
	 * Answer with consumers as a ZGW list of applicaties.
	 *
	 * @param array $consumers The consumers listed
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function applicatieList(array $consumers): JSONResponse {
		$baseUrl = $this->applicatieBaseUrl();
		$results = [];
		foreach ($consumers as $consumer) {
			$results[] = $this->representation()->toApplicatie(consumer: $consumer, baseUrl: $baseUrl);
		}

		return new JSONResponse(
			data: [
				'count' => count($results),
				'next' => null,
				'previous' => null,
				'results' => $results,
			]
		);
	}//end applicatieList()

	/**
	 * Create a new applicatie.
	 *
	 * Validates ac-001 (clientId uniqueness), ac-002 (heeftAlleAutorisaties
	 * consistency), and ac-003 (scope-based field requirements) before saving.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function create(): JSONResponse {
		// C2: Gate writes on the ac.aanmaken scope. The credential, the refusal and
		// the ZGW error body all live in AutorisatieHandler::requireScope().
		$refused = $this->guardScope(
			scope: 'ac.aanmaken',
			title: 'U heeft geen toestemming om autorisaties aan te maken.'
		);
		if ($refused !== null) {
			return $refused;
		}

		try {
			$body = $this->zgwService->requestParts()->body($this->request);

			// C2: Block setting superuser=true unless the requesting consumer is itself a superuser.
			// Then run the AC business rules validation.
			$handler = $this->handler();
			$invalid = $handler->refuseBody(body: $body);
			if ($invalid !== null) {
				return $invalid;
			}

			$consumer = $handler->createAutorisatie(body: $body);

			return $this->applicatieResponse(consumer: $consumer, statusCode: Http::STATUS_CREATED);
		} catch (\Throwable $e) {
			return $this->failedWrite(context: 'AC create error: ', exception: $e);
		}//end try
	}//end create()

	/**
	 * Retrieve a single applicatie by UUID.
	 *
	 * If uuid is 'consumer', delegates to index() with clientId filter.
	 *
	 * @param string $uuid The applicatie UUID or 'consumer'.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_READ, period: 60)]
	public function show(string $uuid): JSONResponse {
		if ($uuid === 'consumer') {
			$authError = $this->handler()->verifyClient();

			return ($authError ?? $this->ownApplicatie());
		}

		// #603: reading another consumer's applicatie needs the ac.lezen scope.
		$refusal = $this->guardScope(scope: self::READ_SCOPE, title: self::READ_REFUSAL);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$consumer = $this->findConsumerByUuid(uuid: $uuid);
			if ($consumer === null) {
				return $this->notFound();
			}

			return $this->applicatieResponse(consumer: $consumer, statusCode: Http::STATUS_OK);
		} catch (\Throwable $e) {
			$this->logger->error('AC show error: ' . $e->getMessage(), ['exception' => $e]);

			return $this->notFound();
		}//end try
	}//end show()

	/**
	 * Full update (PUT) an applicatie by UUID.
	 *
	 * @param string $uuid The applicatie UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function update(string $uuid): JSONResponse {
		// C2: Gate writes on the ac.bijwerken scope. The credential, the refusal and
		// the ZGW error body all live in AutorisatieHandler::requireScope().
		$refused = $this->guardScope(
			scope: 'ac.bijwerken',
			title: 'U heeft geen toestemming om autorisaties bij te werken.'
		);
		if ($refused !== null) {
			return $refused;
		}

		try {
			return $this->updateConsumer(uuid: $uuid);
		} catch (\Throwable $e) {
			return $this->failedWrite(context: 'AC update error: ', exception: $e);
		}//end try
	}//end update()

	/**
	 * Update the consumer behind an applicatie from the request body.
	 *
	 * @param string $uuid The applicatie UUID.
	 *
	 * @return JSONResponse The updated applicatie, or the refusal.
	 */
	private function updateConsumer(string $uuid): JSONResponse {
		$consumer = $this->findConsumerByUuid(uuid: $uuid);
		if ($consumer === null) {
			return $this->notFound();
		}

		$body = $this->zgwService->requestParts()->body($this->request);

		// C1: Block setting heeftAlleAutorisaties=true unless caller has ac.superuser scope,
		// then run the same AC business rules as create (ac-001/002/003). The
		// applicatie being updated is excluded from the clientId uniqueness
		// check, so keeping its own clientIds is not a conflict.
		$validationError = $this->handler()->refuseBody(body: $body, excludeUuid: $uuid);
		if ($validationError !== null) {
			return $validationError;
		}

		$consumerData = $this->representation()->toConsumer(body: $body);
		$this->applyConsumerFields(consumer: $consumer, consumerData: $consumerData);

		$updated = $this->zgwService->callerAuth()->consumers()->update(entity: $consumer);

		return $this->applicatieResponse(consumer: $updated, statusCode: Http::STATUS_OK);
	}//end updateConsumer()

	/**
	 * Apply the known consumer fields of an applicatie body to a consumer.
	 *
	 * L2: Only apply setters for known consumer fields to prevent reflection-based
	 * mass-assignment from arbitrary body keys.
	 *
	 * @param object $consumer     The consumer entity being updated
	 * @param array  $consumerData The consumer data built from the body
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function applyConsumerFields(object $consumer, array $consumerData): void {
		foreach ($consumerData as $key => $value) {
			if (in_array($key, self::UPDATABLE_CONSUMER_FIELDS, true) === false) {
				continue;
			}

			$setter = 'set' . ucfirst($key);
			if (method_exists($consumer, $setter) === true) {
				$consumer->$setter($value);
			}
		}
	}//end applyConsumerFields()

	/**
	 * Partial update (PATCH) an applicatie by UUID.
	 *
	 * @param string $uuid The applicatie UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function patch(string $uuid): JSONResponse {
		return $this->update(uuid: $uuid);
	}//end patch()

	/**
	 * Delete an applicatie by UUID.
	 *
	 * @param string $uuid The applicatie UUID.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 *
	 * @NoCSRFRequired
	 * @PublicPage
	 * @CORS
	 */
	#[AnonRateLimit(limit: ZgwServiceInterface::RATE_LIMIT_WRITE, period: 60)]
	public function destroy(string $uuid): JSONResponse {
		// C2: Gate writes on the ac.verwijderen scope. The credential, the refusal and
		// the ZGW error body all live in AutorisatieHandler::requireScope().
		$refused = $this->guardScope(
			scope: 'ac.verwijderen',
			title: 'U heeft geen toestemming om autorisaties te verwijderen.'
		);
		if ($refused !== null) {
			return $refused;
		}

		try {
			$consumer = $this->findConsumerByUuid(uuid: $uuid);
			if ($consumer === null) {
				return $this->notFound();
			}

			$this->zgwService->callerAuth()->consumers()->delete(entity: $consumer);

			return new JSONResponse(data: [], statusCode: Http::STATUS_NO_CONTENT);
		} catch (\Throwable $e) {
			return $this->failedWrite(context: 'AC delete error: ', exception: $e);
		}
	}//end destroy()

	/**
	 * Refuse a call the caller may not make, or that cannot be served.
	 *
	 * The scope check runs first; only a caller holding the scope learns
	 * whether the consumer service is available.
	 *
	 * @param string $scope The ac.* scope this action requires
	 * @param string $title The ZGW error title for this action
	 *
	 * @return JSONResponse|null The refusal, or null when the write may proceed
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function guardScope(string $scope, string $title): ?JSONResponse {
		return ($this->handler()->requireScope(scope: $scope, title: $title) ?? $this->consumerServiceUnavailable());
	}//end guardScope()

	/**
	 * Answer 503 when OpenRegister's consumer mapper is not available.
	 *
	 * @return JSONResponse|null The 503 response, or null when the mapper is there
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function consumerServiceUnavailable(): ?JSONResponse {
		if ($this->zgwService->callerAuth()->consumers() !== null) {
			return null;
		}

		return new JSONResponse(
			data: ['detail' => 'Consumer service not available'],
			statusCode: Http::STATUS_SERVICE_UNAVAILABLE
		);
	}//end consumerServiceUnavailable()

	/**
	 * The 404 every lookup by UUID answers with.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(
			data: ['detail' => 'Not found'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFound()

	/**
	 * Log a failed write and answer 400 with its message.
	 *
	 * @param string     $context   The log message prefix
	 * @param \Throwable $exception The failure
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function failedWrite(string $context, \Throwable $exception): JSONResponse {
		$this->logger->error($context . $exception->getMessage(), ['exception' => $exception]);

		return new JSONResponse(
			data: ['detail' => $exception->getMessage()],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end failedWrite()

	/**
	 * The base URL applicatie URLs are built on.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function applicatieBaseUrl(): string {
		return $this->zgwService->requestParts()->baseUrl($this->request, 'autorisaties', 'applicaties');
	}//end applicatieBaseUrl()

	/**
	 * Answer with one consumer as a ZGW applicatie.
	 *
	 * @param object $consumer   The consumer entity
	 * @param int    $statusCode The HTTP status
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function applicatieResponse(object $consumer, int $statusCode): JSONResponse {
		$mapped = $this->representation()->toApplicatie(consumer: $consumer, baseUrl: $this->applicatieBaseUrl());

		return new JSONResponse(data: $mapped, statusCode: $statusCode);
	}//end applicatieResponse()

	/**
	 * The caller, scope and body checks and the creation behind the writes.
	 *
	 * @return AutorisatieHandler
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function handler(): AutorisatieHandler {
		return new AutorisatieHandler(zgwService: $this->zgwService, l10n: $this->l10n, request: $this->request);
	}//end handler()

	/**
	 * The consumer lookups the applicatie list reads.
	 *
	 * @return ApplicatieDirectory
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function directory(): ApplicatieDirectory {
		return new ApplicatieDirectory(consumerMapper: $this->zgwService->callerAuth()->consumers());
	}//end directory()

	/**
	 * The mapping between OpenRegister consumers and ZGW applicaties.
	 *
	 * @return ApplicatieRepresentation
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function representation(): ApplicatieRepresentation {
		return new ApplicatieRepresentation();
	}//end representation()

	/**
	 * Find a consumer entity by its UUID.
	 *
	 * @param string $uuid The consumer UUID.
	 *
	 * @return object|null The consumer entity, or null if not found.
	 *
	 * @spec openspec/specs/zgw-autorisaties-api/spec.md
	 */
	private function findConsumerByUuid(string $uuid): ?object {
		$consumers = $this->zgwService->callerAuth()->consumers()->findAll(filters: ['uuid' => $uuid]);
		if (count($consumers) === 0) {
			return null;
		}

		return $consumers[0];
	}//end findConsumerByUuid()

}//end class
