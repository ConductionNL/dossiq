<?php

/**
 * Dossiq PDOK Locatieserver Service
 *
 * Shared, server-side ingress for every Dossiq call against the PDOK
 * Locatieserver v3_1 API (suggest, free, lookup, reverse). Other code MUST
 * NOT instantiate its own HTTP client targeting `api.pdok.nl/bzk/locatieserver`
 * — case-location, case-map-overview, and the map component all consume this
 * service. Every call goes through an integriq source (`pdok-locatieserver`
 * unless the `pdok_locatieserver_source` IAppConfig key names another), so
 * dossiq holds no HTTP client for it.
 *
 * Cache strategy: 24 h for `lookup`/`reverse`, 5 min for `suggest`, keyed on
 * the full request signature (including `fq` filters so filtered suggests do
 * not collide with unfiltered ones).
 *
 * Outage handling: 3 consecutive 5xx responses within 60 s flip the service
 * into a 5 min "degraded" state; during that window `suggest` short-circuits
 * to an empty array so the calling address-resolution path can fall back to
 * free-text (REQ-CL-3 graceful degradation).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Pdok
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pdok-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Pdok;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Support\FleetAppId;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Single ingress for PDOK Locatieserver v3_1 calls.
 *
 * @spec openspec/specs/pdok-integration/spec.md
 */
class PdokLocatieserverService {

	/**
	 * The integriq source slug used when `pdok_locatieserver_source` is empty.
	 */
	private const DEFAULT_SOURCE = 'pdok-locatieserver';

	/**
	 * Cache TTL fallback in seconds for lookup/reverse responses (24 h).
	 */
	private const DEFAULT_LOOKUP_TTL = 86400;

	/**
	 * Cache TTL fallback in seconds for suggest responses (5 min).
	 */
	private const DEFAULT_SUGGEST_TTL = 300;

	/**
	 * Shared cache used for response caching AND outage tracking.
	 *
	 * @var ICache The distributed cache instance.
	 */
	private ICache $cache;

	/**
	 * Counts PDOK's 5xx answers and degrades the service when they pile up.
	 *
	 * @var OutageBreaker
	 */
	private readonly OutageBreaker $breaker;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory Cache factory.
	 * @param IAppConfig $appConfig App configuration accessor.
	 * @param ContainerInterface $container DI container for optional
	 *                                      OpenConnector resolution.
	 * @param LoggerInterface $logger PSR logger.
	 */
	public function __construct(
		ICacheFactory $cacheFactory,
		private IAppConfig $appConfig,
		private ContainerInterface $container,
		private LoggerInterface $logger,
	) {
		$this->cache = $cacheFactory->createDistributed('dossiq_pdok_locatieserver');
		$this->breaker = new OutageBreaker(cache: $this->cache, logger: $logger);
	}//end __construct()

	/**
	 * Autocomplete suggest call.
	 *
	 * Returns an empty array while the service is in a degraded state so the
	 * caller can fall back to free-text input.
	 *
	 * @param string $query Free-text address fragment.
	 * @param array $filterQueries Optional Solr-style filter queries (e.g.
	 *                             `['type:adres', 'gemeentenaam:Amsterdam']`).
	 * @param int $rows Maximum number of suggestions to return.
	 *
	 * @return array Decoded JSON response or `[]` while degraded.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function suggest(string $query, array $filterQueries = [], int $rows = 10): array {
		if ($this->breaker->isDegraded() === true) {
			return [];
		}

		$params = ['q' => $query, 'rows' => $rows];
		if (empty($filterQueries) === false) {
			$params['fq'] = $filterQueries;
		}

		return $this->call(method: 'suggest', params: $params);
	}//end suggest()

	/**
	 * Free-text geocoding call.
	 *
	 * @param string $query Free-text query.
	 * @param array $filterQueries Optional filter queries.
	 *
	 * @return array Decoded JSON response.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function free(string $query, array $filterQueries = []): array {
		$params = ['q' => $query];
		if (empty($filterQueries) === false) {
			$params['fq'] = $filterQueries;
		}

		return $this->call(method: 'free', params: $params);
	}//end free()

	/**
	 * Lookup a single suggest result by id.
	 *
	 * @param string $id Locatieserver result id (returned by suggest/free).
	 *
	 * @return array Decoded JSON response.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function lookup(string $id): array {
		return $this->call(method: 'lookup', params: ['id' => $id]);
	}//end lookup()

	/**
	 * Reverse geocode coordinates to nearest addresses.
	 *
	 * @param float $lat WGS84 latitude.
	 * @param float $lng WGS84 longitude.
	 *
	 * @return array Decoded JSON response.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function reverse(float $lat, float $lng): array {
		return $this->call(method: 'reverse', params: ['lat' => $lat, 'lon' => $lng]);
	}//end reverse()

	/**
	 * Current service health.
	 *
	 * @return string `ok` when healthy, `degraded` during the cool-down.
	 *
	 * @spec openspec/changes/archive/2026-05-31-retrofit-2026-05-24-case-management/tasks.md
	 */
	public function health(): string {
		if ($this->breaker->isDegraded() === true) {
			return 'degraded';
		}

		return 'ok';
	}//end health()

	/**
	 * Execute a Locatieserver call with caching + outage tracking.
	 *
	 * Goes through the integriq source `pdok_locatieserver_source`. Cache key includes the method and the
	 * normalised full query string so that filtered variants are distinct.
	 *
	 * @param string $method Endpoint suffix (`suggest`, `free`, `lookup`,
	 *                       `reverse`).
	 * @param array $params Query string parameters.
	 *
	 * @return array Decoded JSON body or `['response' => ['docs' => []]]`
	 *               when the call fails after exhausting retries.
	 */
	private function call(string $method, array $params): array {
		$read = $this->newCall(method: $method, params: $params);

		$cached = $this->cachedRead(read: $read);
		if ($cached !== null) {
			return $cached;
		}

		$read->started = microtime(as_float: true);
		$read->source = $this->sourceSlug();

		try {
			$body = $this->fetchBody(read: $read);
		} catch (RuntimeException $e) {
			return $this->failedRead(read: $read, exception: $e);
		}

		return $this->decodedAndCached(read: $read, body: $body);
	}//end call()

	/**
	 * The integriq source slug to read through: the configured one, or the default when unset or empty.
	 *
	 * @return string
	 */
	private function sourceSlug(): string {
		$source = $this->appConfig->getValueString(AppIdentity::APP_ID, 'pdok_locatieserver_source', self::DEFAULT_SOURCE);
		if ($source === '') {
			return self::DEFAULT_SOURCE;
		}

		return $source;
	}//end sourceSlug()

	/**
	 * Describe one Locatieserver read with its query string and cache key.
	 *
	 * @param string               $method Endpoint suffix.
	 * @param array<string, mixed> $params Query string parameters.
	 *
	 * @return LocatieserverCall
	 */
	private function newCall(string $method, array $params): LocatieserverCall {
		$read = new LocatieserverCall();
		$read->method = $method;
		$read->params = $params;
		$read->ttl = $this->ttlFor(method: $method);
		$read->queryString = http_build_query(data: $params);
		$read->cacheKey = $method . '_' . md5(string: $read->queryString);

		return $read;
	}//end newCall()

	/**
	 * The configured cache TTL of an endpoint: the suggest TTL for `suggest`, the lookup TTL otherwise.
	 *
	 * @param string $method Endpoint suffix.
	 *
	 * @return int Cache TTL in seconds.
	 */
	private function ttlFor(string $method): int {
		if ($method === 'suggest') {
			return (int)$this->appConfig->getValueString(
				AppIdentity::APP_ID,
				'pdok_cache_suggest_ttl_seconds',
				(string)self::DEFAULT_SUGGEST_TTL
			);
		}

		return (int)$this->appConfig->getValueString(
			AppIdentity::APP_ID,
			'pdok_cache_lookup_ttl_seconds',
			(string)self::DEFAULT_LOOKUP_TTL
		);
	}//end ttlFor()

	/**
	 * The cached answer for the read, logged as a cache hit, or null.
	 *
	 * @param LocatieserverCall $read The read.
	 *
	 * @return mixed The cached answer, or null on a miss.
	 */
	private function cachedRead(LocatieserverCall $read): mixed {
		$cached = $this->cache->get($read->cacheKey);
		if ($cached !== null) {
			$this->logger->debug(
				'Dossiq PDOK Locatieserver cache hit',
				['method' => $read->method, 'key' => $read->cacheKey]
			);
		}

		return $cached;
	}//end cachedRead()

	/**
	 * The raw body of the read, fetched through the integriq source.
	 *
	 * @param LocatieserverCall $read The read.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the read failed.
	 */
	private function fetchBody(LocatieserverCall $read): string {
		return $this->callViaIntegriq(read: $read);
	}//end fetchBody()

	/**
	 * Record a failed read towards the outage budget, log it, and answer no documents.
	 *
	 * @param LocatieserverCall $read      The read.
	 * @param RuntimeException  $exception Why it failed; its code is the HTTP status, or 0.
	 *
	 * @return array{response: array{docs: array}}
	 */
	private function failedRead(LocatieserverCall $read, RuntimeException $exception): array {
		$this->breaker->recordFailure(statusCode: $exception->getCode());
		$this->logger->warning(
			'Dossiq PDOK Locatieserver call failed',
			[
				'method' => $read->method,
				'error' => $exception->getMessage(),
				'status' => $exception->getCode(),
			]
		);
		return ['response' => ['docs' => []]];
	}//end failedRead()

	/**
	 * The decoded body, cached; a body that is no JSON object reads as no documents.
	 *
	 * @param LocatieserverCall $read The read.
	 * @param string            $body The raw body.
	 *
	 * @return array
	 */
	private function decodedAndCached(LocatieserverCall $read, string $body): array {
		$decoded = json_decode(json: $body, associative: true);
		if (is_array(value: $decoded) === false) {
			$decoded = ['response' => ['docs' => []]];
		}

		$this->cache->set($read->cacheKey, $decoded, $read->ttl);

		$elapsedMs = (int)((microtime(as_float: true) - $read->started) * 1000.0);
		$this->logger->info(
			'Dossiq PDOK Locatieserver call',
			[
				'method' => $read->method,
				'cache' => 'miss',
				'elapsedMs' => $elapsedMs,
				'source' => $read->source,
			]
		);

		return $decoded;
	}//end decodedAndCached()

	/**
	 * Dispatch through the integriq source of the read.
	 *
	 * The source owns the location and any credential, so dossiq stores none
	 * and holds no HTTP client. Without integriq the read fails as an upstream
	 * outage, and the caller falls back to free text.
	 *
	 * @param LocatieserverCall $read The read: its source slug, endpoint suffix and query parameters.
	 *
	 * @return string Raw response body.
	 *
	 * @throws \RuntimeException On upstream failure (code carries HTTP status).
	 */
	private function callViaIntegriq(LocatieserverCall $read): string {
		$callService = $this->integriqCallService(read: $read);

		// We intentionally call CallService dynamically; the signature has
		// varied across OpenConnector versions and we keep this loose to
		// avoid coupling Dossiq to a specific contract. The minimum
		// contract is `call(string $sourceSlug, string $endpoint, string
		// $method, array $config): array` returning a body string under
		// `['body']` or `['response']['body']`.
		try {
			$result = $callService->call(
				$read->source,
				$read->method,
				'GET',
				['query' => $read->params, 'headers' => ['Accept' => 'application/json']]
			);
		} catch (Throwable $e) {
			throw new RuntimeException('Integriq dispatch failed: ' . $e->getMessage(), $this->httpStatusOf(exception: $e));
		}

		return $this->gatewayBody(result: $result);
	}//end callViaIntegriq()

	/**
	 * Integriq's CallService; its absence is refused as an upstream outage.
	 *
	 * @param LocatieserverCall $read The read, for its source slug in the log line.
	 *
	 * @return object
	 *
	 * @throws RuntimeException When integriq is not available (503).
	 */
	private function integriqCallService(LocatieserverCall $read): object {
		$callService = FleetAppId::getService($this->container, 'integriq', 'Service\CallService');
		if ($callService === null) {
			$this->logger->warning(
				'Dossiq PDOK Locatieserver: integriq is not available',
				['sourceSlug' => $read->source]
			);
			throw new RuntimeException('Integriq CallService is not available under any known namespace.', 503);
		}

		return $callService;
	}//end integriqCallService()

	/**
	 * The HTTP status an exception carries, or 500 when its code is not one.
	 *
	 * @param Throwable $exception The failure the gateway raised.
	 *
	 * @return int
	 */
	private function httpStatusOf(Throwable $exception): int {
		$status = $exception->getCode();
		if (is_int($status) === false || $status < 100 || $status >= 600) {
			return 500;
		}

		return $status;
	}//end httpStatusOf()

	/**
	 * The body the gateway answered, as a string; an unknown shape is a refusal.
	 *
	 * The minimum contract is a body string under `['body']` or
	 * `['response']['body']`; an array body is encoded.
	 *
	 * @param mixed $result What the gateway answered.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the shape is not recognised (502).
	 */
	private function gatewayBody(mixed $result): string {
		if (is_array(value: $result) === true) {
			$body = ($result['body'] ?? ($result['response']['body'] ?? null));
			if (is_string(value: $body) === true) {
				$this->breaker->recordSuccess();
				return $body;
			}

			if (is_array(value: $body) === true) {
				$this->breaker->recordSuccess();
				return (string)json_encode(value: $body);
			}
		}

		throw new RuntimeException('Integriq returned an unrecognised response shape', 502);
	}//end gatewayBody()
}//end class
