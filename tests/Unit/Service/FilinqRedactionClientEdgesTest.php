<?php

/**
 * FilinqRedactionClient edge-case unit tests
 *
 * Filinq failing detection, the review mark or the anonymiser for a reason
 * that is not an outcome; a review refusal without a reason; and the detection
 * backend read from OpenRegister when filinq's result carries no detection
 * report.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/document-redaction/spec.md#requirement-a-redacted-copy-is-written-only-after-a-named-officer-checked-the-entities-req-drd-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\FilinqRedactionClient;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A review refusal from a filinq that does not say why: not recognised as an outcome.
 */
class RedactionNotReviewedException extends RuntimeException {
}

/**
 * Edge cases of FilinqRedactionClient.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\FilinqRedactionClient::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class FilinqRedactionClientEdgesTest extends TestCase {

	/**
	 * Filinq's anonymisation service key.
	 */
	private const ANONYMIZER = 'OCA\Filinq\Service\AnonymizationService';

	/**
	 * Filinq's review gate key.
	 */
	private const GUARD = 'OCA\Filinq\Service\Redaction\RedactionOutputGuard';

	/**
	 * OpenRegister's anonymisation backend state service key.
	 */
	private const BACKEND = 'OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService';

	/**
	 * Two entities.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ENTITIES = [
		['type' => 'PERSON', 'value' => 'Sanne de Vries'],
		['type' => 'PHONE', 'value' => '06 1234 5678'],
	];

	/**
	 * Log records as "level: message context".
	 *
	 * @var array<int, string>
	 */
	private array $logged = [];

	/**
	 * The client over a container answering the given services (a Throwable value is thrown by get()).
	 *
	 * @param array<string, mixed> $services The services by class name.
	 *
	 * @return FilinqRedactionClient
	 */
	private function client(array $services): FilinqRedactionClient {
		$container = new class($services) implements ContainerInterface {
			/**
			 * @param array<string, mixed> $services The services.
			 */
			public function __construct(private array $services) {
			}

			/**
			 * @param string $id The class name.
			 *
			 * @return mixed
			 */
			public function get(string $id): mixed {
				if (array_key_exists($id, $this->services) === false) {
					throw new class('not registered: ' . $id) extends \Exception implements NotFoundExceptionInterface {
					};
				}

				if ($this->services[$id] instanceof \Throwable) {
					throw $this->services[$id];
				}

				return $this->services[$id];
			}

			/**
			 * @param string $id The class name.
			 *
			 * @return bool
			 */
			public function has(string $id): bool {
				return array_key_exists($id, $this->services);
			}
		};

		$logged = &$this->logged;
		$logger = new class($logged) extends AbstractLogger {
			/**
			 * @param array<int, string> $logged The shared record.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * @param mixed                $level   The level.
			 * @param string|\Stringable   $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->logged[] = $level . ': ' . $message . ' ' . json_encode($context);
			}
		};

		return new FilinqRedactionClient(container: $container, logger: $logger);
	}//end client()

	/**
	 * An anonymiser answering, or throwing, the given value for every call.
	 *
	 * @param mixed $answer The answer, or a Throwable.
	 *
	 * @return object
	 */
	private static function anonymizer(mixed $answer): object {
		return new class($answer) {
			/**
			 * The arguments of the last anonymise call.
			 *
			 * @var array<int, mixed>
			 */
			public array $args = [];

			/**
			 * @param mixed $answer The answer.
			 */
			public function __construct(private mixed $answer) {
			}

			/**
			 * @param int $fileId The file.
			 *
			 * @return mixed
			 */
			public function extractAndDetectEntities(int $fileId): mixed {
				return $this->answer();
			}

			/**
			 * @param mixed ...$args The arguments.
			 *
			 * @return mixed
			 */
			public function anonymizeDocument(mixed ...$args): mixed {
				$this->args = $args;
				return $this->answer();
			}

			/**
			 * @return mixed
			 */
			private function answer(): mixed {
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};
	}//end anonymizer()

	/**
	 * A failing detection is reported as filinq's detection failure; a non-array entity is dropped.
	 *
	 * @return void
	 */
	public function testDetectionFailureAndNonArrayEntities(): void {
		self::assertSame(
			[self::ENTITIES[0]],
			$this->client([self::ANONYMIZER => self::anonymizer(['entities' => [self::ENTITIES[0], 'stray', 3]])])->detect(fileId: 42)
		);
		self::assertSame([], $this->client([self::ANONYMIZER => self::anonymizer([])])->detect(fileId: 42));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('filinq_detection_failed: ocr down');
		$this->client([self::ANONYMIZER => self::anonymizer(new RuntimeException('ocr down'))])->detect(fileId: 42);
	}//end testDetectionFailureAndNonArrayEntities()

	/**
	 * A mark filinq cannot write is reported as such, with the cause kept.
	 *
	 * @return void
	 */
	public function testAMarkFilinqCannotWriteIsReported(): void {
		$guard = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function markChecked(): array {
				throw new RuntimeException('database locked');
			}
		};

		try {
			$this->client([self::GUARD => $guard])->markChecked(fileId: 42, entities: self::ENTITIES, checkedBy: 'lars');
			self::fail('the mark must fail');
		} catch (RuntimeException $e) {
			self::assertSame('filinq_mark_failed: database locked', $e->getMessage());
			self::assertSame('database locked', $e->getPrevious()?->getMessage());
		}
	}//end testAMarkFilinqCannotWriteIsReported()

	/**
	 * Filinq failing an anonymisation for another reason is logged and thrown, not called an outcome.
	 *
	 * @return void
	 */
	public function testAnAnonymiserFailureIsLoggedAndThrown(): void {
		$client = $this->client([self::ANONYMIZER => self::anonymizer(new RuntimeException('disk full'))]);

		try {
			$client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'lars', wooCase: true);
			self::fail('the anonymisation must fail');
		} catch (RuntimeException $e) {
			self::assertSame('filinq_redaction_failed: disk full', $e->getMessage());
		}

		self::assertSame(['warning: Filinq failed a redaction {"app":"dossiq","fileId":42,"exception":"disk full"}'], $this->logged);
	}//end testAnAnonymiserFailureIsLoggedAndThrown()

	/**
	 * A review refusal without getReason() is not an outcome filinq can be read for: it fails.
	 *
	 * @return void
	 */
	public function testAReviewRefusalWithoutAReasonFails(): void {
		$client = $this->client([self::ANONYMIZER => self::anonymizer(new RedactionNotReviewedException('not reviewed'))]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('filinq_redaction_failed: not reviewed');
		$client->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'lars', wooCase: false);
	}//end testAReviewRefusalWithoutAReasonFails()

	/**
	 * Without filinq's detection report, the backend is OpenRegister's effective method, as object or array.
	 *
	 * @return void
	 */
	public function testWithoutADetectionReportTheBackendComesFromOpenRegister(): void {
		$state = static fn (mixed $value): object => new class($value) {
			/**
			 * @param mixed $value The state.
			 */
			public function __construct(private mixed $value) {
			}

			/**
			 * @return mixed
			 */
			public function getState(): mixed {
				return $this->value;
			}
		};
		$result = ['anonymizedFileId' => 9001, 'detection' => 'not a report'];

		$asObject = $this->client([self::ANONYMIZER => self::anonymizer($result), self::BACKEND => $state((object)['effectiveMethod' => 'presidio'])])
			->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'lars', wooCase: false);
		self::assertSame(
			[
				'status' => 'redacted',
				'sourceFileId' => 42,
				'entityCount' => 2,
				'anonymizedFileId' => 9001,
				'detectionBackend' => 'presidio',
				'detectionOutcome' => null,
				'warning' => null,
			],
			$asObject
		);

		$asArray = $this->client([self::ANONYMIZER => self::anonymizer($result), self::BACKEND => $state(['effectiveMethod' => 'regex'])])
			->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'lars', wooCase: false);
		self::assertSame('regex', $asArray['detectionBackend']);

		foreach ([['effectiveMethod' => ''], ['effectiveMethod' => 5], 'unknown', null] as $value) {
			$none = $this->client([self::ANONYMIZER => self::anonymizer($result), self::BACKEND => $state($value)])
				->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'lars', wooCase: false);
			self::assertNull($none['detectionBackend'], json_encode($value));
		}

		self::assertSame([], $this->logged);
	}//end testWithoutADetectionReportTheBackendComesFromOpenRegister()

	/**
	 * When OpenRegister cannot be asked, the backend is unknown and that is logged at debug.
	 *
	 * @return void
	 */
	public function testAnUnreadableBackendIsUnknown(): void {
		$result = $this->client([self::ANONYMIZER => self::anonymizer(['fileId' => 77]), self::BACKEND => new RuntimeException('no openregister')])
			->anonymize(fileId: 42, entities: self::ENTITIES, userId: 'lars', wooCase: false);

		self::assertSame(77, $result['anonymizedFileId']);
		self::assertNull($result['detectionBackend']);
		self::assertSame(
			['debug: The anonymisation backend state could not be read from OpenRegister {"app":"dossiq","exception":"no openregister"}'],
			$this->logged
		);
	}//end testAnUnreadableBackendIsUnknown()
}//end class
