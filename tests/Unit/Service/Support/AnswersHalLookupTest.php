<?php

/**
 * AnswersHalLookup unit tests.
 *
 * Covers the outcome a HAL register adapter answers a lookup with: a search answer,
 * a single-object answer and a failed HTTP status, each as status, entity and extras.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec exclude unit test of a shared private step; each using adapter carries its own spec
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Support;

use OCA\Dossiq\Service\Support\AnswersHalLookup;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Dossiq\Service\Support\AnswersHalLookup
 */
class AnswersHalLookupTest extends TestCase {

	/**
	 * The warnings the logger was given.
	 *
	 * @var array<int, array{string, array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * A user of the trait with a fixed tier, a mapper that upper-cases ids and a recording logger.
	 *
	 * @return object The user.
	 */
	private function adapter(): object {
		$warnings = &$this->warnings;
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []) use (&$warnings): void {
				$warnings[] = [$message, $context];
			}
		);

		return new class($logger) {
			use AnswersHalLookup;

			public object $mode;

			public object $mapper;

			/**
			 * @param LoggerInterface $logger The logger.
			 */
			public function __construct(public LoggerInterface $logger) {
				$this->mode   = new class {
					/**
					 * @param string            $integration The integration.
					 * @param array<int,string> $allowed     The allowed tiers.
					 *
					 * @return string
					 */
					public function resolve(string $integration, array $allowed): string {
						return 'test';
					}
				};
				$this->mapper = new class {
					/**
					 * @param array<string, mixed> $raw One raw object.
					 *
					 * @return array<string, mixed>
					 */
					public function map(array $raw): array {
						return ['id' => strtoupper((string)($raw['id'] ?? ''))];
					}

					/**
					 * @param array<int, array<string, mixed>> $rawList The raw objects.
					 *
					 * @return array<int, array<string, mixed>>
					 */
					public function mapMany(array $rawList): array {
						return array_map(fn (array $raw): array => $this->map($raw), $rawList);
					}
				};
			}

			/**
			 * @param IResponse            $response The answer.
			 * @param array<string, mixed> $context  The context.
			 *
			 * @return array<string, mixed>
			 */
			public function search(IResponse $response, array $context = []): array {
				return $this->halSearchOutcome(response: $response, integration: 'brk', listKey: 'items', context: $context);
			}

			/**
			 * @param IResponse            $response The answer.
			 * @param array<string, mixed> $context  The context.
			 *
			 * @return array<string, mixed>
			 */
			public function object(IResponse $response, array $context = []): array {
				return $this->halObjectOutcome(response: $response, integration: 'woz', objectKey: 'thing', context: $context);
			}
		};
	}//end adapter()

	/**
	 * A fake answer.
	 *
	 * @param int                  $status The HTTP status.
	 * @param array<string, mixed> $body   The JSON body.
	 *
	 * @return IResponse
	 */
	private function response(int $status, array $body = []): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn(json_encode($body));

		return $response;
	}//end response()

	/**
	 * A search with matches is FOUND with the first match, the count, all matches and the tier.
	 *
	 * @return void
	 */
	public function testASearchWithMatchesIsFound(): void {
		$outcome = $this->adapter()->search(
			$this->response(200, ['_embedded' => ['items' => [['id' => 'a'], ['id' => 'b']]]])
		);

		$this->assertSame('FOUND', $outcome['lookupStatus']);
		$this->assertSame(['id' => 'A'], $outcome['entity']);
		$this->assertSame(
			['tier' => 'test', 'count' => 2, 'matches' => [['id' => 'A'], ['id' => 'B']]],
			$outcome['extras']
		);
	}//end testASearchWithMatchesIsFound()

	/**
	 * A search without matches is NOT_FOUND with nothing else.
	 *
	 * @return void
	 */
	public function testASearchWithoutMatchesIsNotFound(): void {
		$outcome = $this->adapter()->search($this->response(200, ['_embedded' => ['items' => []]]));

		$this->assertSame(['lookupStatus' => 'NOT_FOUND', 'entity' => [], 'extras' => []], $outcome);
	}//end testASearchWithoutMatchesIsNotFound()

	/**
	 * A failed search status is a LOOKUP_ERROR carrying the status, and it is logged with the context.
	 *
	 * @return void
	 */
	public function testAFailedSearchStatusIsALookupErrorAndLogged(): void {
		$outcome = $this->adapter()->search($this->response(503), ['id' => 'x']);

		$this->assertSame('LOOKUP_ERROR', $outcome['lookupStatus']);
		$this->assertSame(['reason' => 'http-503'], $outcome['extras']);
		$this->assertSame([], $outcome['entity']);
		$this->assertSame(
			[['Dossiq BRK lookup returned a non-success status', ['status' => 503, 'context' => ['id' => 'x']]]],
			$this->warnings
		);
	}//end testAFailedSearchStatusIsALookupErrorAndLogged()

	/**
	 * An object answer is FOUND with the mapped object and the tier.
	 *
	 * @return void
	 */
	public function testAnObjectAnswerIsFoundWithItsTier(): void {
		$outcome = $this->adapter()->object($this->response(200, ['thing' => ['id' => 'k']]));

		$this->assertSame(
			['lookupStatus' => 'FOUND', 'entity' => ['id' => 'K'], 'extras' => ['tier' => 'test']],
			$outcome
		);
	}//end testAnObjectAnswerIsFoundWithItsTier()

	/**
	 * A 404 is NOT_FOUND and is not logged.
	 *
	 * @return void
	 */
	public function testAnObjectAnswerOf404IsNotFoundWithoutALog(): void {
		$outcome = $this->adapter()->object($this->response(404));

		$this->assertSame(['lookupStatus' => 'NOT_FOUND', 'entity' => [], 'extras' => []], $outcome);
		$this->assertSame([], $this->warnings);
	}//end testAnObjectAnswerOf404IsNotFoundWithoutALog()

	/**
	 * Any other failed object status is a LOOKUP_ERROR, logged under the integration's name.
	 *
	 * @return void
	 */
	public function testAFailedObjectStatusIsALookupErrorLoggedUnderTheIntegration(): void {
		$outcome = $this->adapter()->object($this->response(500));

		$this->assertSame(['lookupStatus' => 'LOOKUP_ERROR', 'entity' => [], 'extras' => ['reason' => 'http-500']], $outcome);
		$this->assertSame('Dossiq WOZ lookup returned a non-success status', $this->warnings[0][0]);
	}//end testAFailedObjectStatusIsALookupErrorLoggedUnderTheIntegration()
}//end class
