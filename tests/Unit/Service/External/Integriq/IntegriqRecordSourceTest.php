<?php

/**
 * Tests for IntegriqRecordSource.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\External\Integriq
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/outside-clients-to-integriq/specs/outside-clients-to-integriq/spec.md#requirement-registry-lookups-go-through-integriq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\External\Integriq;

use OCA\Dossiq\Service\External\Integriq\IntegriqRecordSource;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Dossiq reads registry records through integriq's property sources, by class
 * name at runtime; a missing or failing source is a reason, never an empty list.
 */
#[CoversClass(IntegriqRecordSource::class)]
#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
class IntegriqRecordSourceTest extends TestCase {
	private const SOURCE = 'PropertySource\\Provider\\BrkPropertySource';

	private const INTEGRIQ_CLASS = 'OCA\\Integriq\\PropertySource\\Provider\\BrkPropertySource';

	/**
	 * A record source over an instance with or without integriq and its source.
	 *
	 * @param bool        $installed Whether integriq is installed.
	 * @param object|null $provider  What the container holds under the source's class name.
	 *
	 * @return IntegriqRecordSource
	 */
	private function source(bool $installed, ?object $provider): IntegriqRecordSource {
		$apps = $this->createStub(type: IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => $installed === true && $id === 'integriq');

		$container = $this->createStub(type: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $class) use ($provider): object {
				if ($class !== self::INTEGRIQ_CLASS || $provider === null) {
					throw new RuntimeException('not registered');
				}

				return $provider;
			}
		);

		return new IntegriqRecordSource(container: $container, appManager: $apps);
	}//end source()

	/**
	 * A property source with integriq's suggest and resolve.
	 *
	 * @param array<int,array<string,string>>     $suggestions What suggest answers.
	 * @param array<string,array<string,mixed>>   $records     What resolve answers, by identifier.
	 * @param bool                                $fail        Whether every call throws.
	 *
	 * @return object
	 */
	private static function provider(array $suggestions, array $records, bool $fail = false): object {
		return new class($suggestions, $records, $fail) {
			/**
			 * The queries suggest was given.
			 *
			 * @var array<int,string>
			 */
			public array $queries = [];

			/**
			 * Constructor.
			 *
			 * @param array $suggestions What suggest answers.
			 * @param array $records     What resolve answers.
			 * @param bool  $fail        Whether every call throws.
			 */
			public function __construct(private readonly array $suggestions, private readonly array $records, private readonly bool $fail) {
			}//end __construct()

			/**
			 * Integriq's suggest.
			 *
			 * @param string $query  The query.
			 * @param array  $config The config.
			 *
			 * @return array
			 */
			public function suggest(string $query, array $config = []): array {
				$this->queries[] = $query;
				if ($this->fail === true) {
					throw new RuntimeException('registry down');
				}

				return $this->suggestions;
			}//end suggest()

			/**
			 * Integriq's resolve.
			 *
			 * @param string $identifier The identifier.
			 * @param array  $config     The config.
			 *
			 * @return array
			 */
			public function resolve(string $identifier, array $config = []): array {
				if ($this->fail === true || isset($this->records[$identifier]) === false) {
					throw new RuntimeException('no record');
				}

				return $this->records[$identifier];
			}//end resolve()
		};
	}//end provider()

	/**
	 * A search resolves every suggestion to its full record, in order.
	 *
	 * @return void
	 */
	public function testSearchResolvesEachSuggestion(): void {
		$provider = self::provider(
			suggestions: [['identifier' => 'a', 'label' => 'A'], ['identifier' => '', 'label' => 'skip'], ['identifier' => 'b', 'label' => 'B']],
			records: ['a' => ['identificatie' => 'a'], 'b' => ['identificatie' => 'b']]
		);

		$records = $this->source(installed: true, provider: $provider)->search(source: self::SOURCE, query: 'ASD04 K 1234');

		$this->assertSame(expected: [['identificatie' => 'a'], ['identificatie' => 'b']], actual: $records);
		$this->assertSame(expected: ['ASD04 K 1234'], actual: $provider->queries);
	}//end testSearchResolvesEachSuggestion()

	/**
	 * A search that finds nothing answers an empty list, not a reason.
	 *
	 * @return void
	 */
	public function testSearchWithoutSuggestionsIsAnEmptyList(): void {
		$records = $this->source(installed: true, provider: self::provider(suggestions: [], records: []))->search(source: self::SOURCE, query: 'x');

		$this->assertSame(expected: [], actual: $records);
	}//end testSearchWithoutSuggestionsIsAnEmptyList()

	/**
	 * A record is read by its identifier.
	 *
	 * @return void
	 */
	public function testRecordReadsByIdentifier(): void {
		$provider = self::provider(suggestions: [], records: ['p1' => ['identificatie' => 'p1', 'sectie' => 'K']]);

		$record = $this->source(installed: true, provider: $provider)->record(source: self::SOURCE, identifier: 'p1');

		$this->assertSame(expected: ['identificatie' => 'p1', 'sectie' => 'K'], actual: $record);
	}//end testRecordReadsByIdentifier()

	/**
	 * Without integriq, both reads name the reason.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqBothReadsSaySo(): void {
		$source = $this->source(installed: false, provider: self::provider(suggestions: [], records: []));

		$this->assertSame(expected: IntegriqRecordSource::REASON_NOT_INSTALLED, actual: $source->search(source: self::SOURCE, query: 'x'));
		$this->assertSame(expected: IntegriqRecordSource::REASON_NOT_INSTALLED, actual: $source->record(source: self::SOURCE, identifier: 'x'));
	}//end testWithoutIntegriqBothReadsSaySo()

	/**
	 * An integriq without the source, or with an object that is not one, names the missing source.
	 *
	 * @return void
	 */
	public function testAMissingSourceIsNamed(): void {
		$this->assertSame(
			expected: IntegriqRecordSource::REASON_NO_SOURCE,
			actual: $this->source(installed: true, provider: null)->search(source: self::SOURCE, query: 'x')
		);
		$this->assertSame(
			expected: IntegriqRecordSource::REASON_NO_SOURCE,
			actual: $this->source(installed: true, provider: new \stdClass())->record(source: self::SOURCE, identifier: 'x')
		);
	}//end testAMissingSourceIsNamed()

	/**
	 * A source that throws is unreachable, for a search and for a record.
	 *
	 * @return void
	 */
	public function testAFailingSourceIsUnreachable(): void {
		$source = $this->source(installed: true, provider: self::provider(suggestions: [], records: [], fail: true));

		$this->assertSame(expected: IntegriqRecordSource::REASON_UNREACHABLE, actual: $source->search(source: self::SOURCE, query: 'x'));
		$this->assertSame(expected: IntegriqRecordSource::REASON_UNREACHABLE, actual: $source->record(source: self::SOURCE, identifier: 'x'));
	}//end testAFailingSourceIsUnreachable()

	/**
	 * A suggestion that resolves to no record makes the search unanswered, not empty.
	 *
	 * @return void
	 */
	public function testASuggestionResolvingToNoRecordIsUnreachable(): void {
		$provider = new class {
			/**
			 * One suggestion.
			 *
			 * @param string $query The query.
			 *
			 * @return array
			 */
			public function suggest(string $query): array {
				return [['identifier' => 'a', 'label' => 'A']];
			}//end suggest()

			/**
			 * No record.
			 *
			 * @param string $identifier The identifier.
			 *
			 * @return mixed
			 */
			public function resolve(string $identifier): mixed {
				return null;
			}//end resolve()
		};

		$this->assertSame(
			expected: IntegriqRecordSource::REASON_UNREACHABLE,
			actual: $this->source(installed: true, provider: $provider)->search(source: self::SOURCE, query: 'x')
		);
	}//end testASuggestionResolvingToNoRecordIsUnreachable()
}//end class
