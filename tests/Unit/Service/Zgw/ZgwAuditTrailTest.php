<?php

/**
 * ZGW audit trail test.
 *
 * The audit trail of one object as a ZGW client reads it, built straight on
 * the reader rather than through ZgwService (ZgwAuditTrailGoldenTest covers
 * that path): the action mapping, the frozen source identifiers, the
 * synthetic entry and what a failing read keeps.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwAuditedResource;
use OCA\Dossiq\Service\Zgw\ZgwTrailReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwTrailReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwAuditedResource::class)]
class ZgwAuditTrailTest extends TestCase {

	private const URL = 'https://zgw.test/zaken/api/v1/zaken/z-1';

	/**
	 * The warnings logged.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = [];

	/**
	 * Every getLogs() call, as its arguments.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	public array $asked = [];

	/**
	 * The reader over a store answering these logs, or failing with them.
	 *
	 * @param array<int, mixed>|\Throwable|null $logs The logs, a failure, or null for no OpenRegister.
	 *
	 * @return ZgwTrailReader
	 */
	private function trail(array|\Throwable|null $logs): ZgwTrailReader {
		$store = null;
		if ($logs !== null) {
			$store = new class ($logs, $this) {
				/**
				 * Constructor.
				 *
				 * @param array<int, mixed>|\Throwable $logs The logs, or the failure.
				 * @param ZgwAuditTrailTest            $test The test, to record the calls.
				 */
				public function __construct(private array|\Throwable $logs, private ZgwAuditTrailTest $test) {
				}

				/**
				 * The logs of an object.
				 *
				 * @param mixed ...$arguments The arguments.
				 *
				 * @return array<int, mixed>
				 */
				public function getLogs(...$arguments): array {
					$this->test->asked[] = $arguments;
					if ($this->logs instanceof \Throwable) {
						throw $this->logs;
					}

					return $this->logs;
				}
			};
		}

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});

		return new ZgwTrailReader(objectService: $store, logger: $logger);
	}//end trail()

	/**
	 * The object z-1 of the zaken resource.
	 *
	 * @return ZgwAuditedResource
	 */
	private static function audited(): ZgwAuditedResource {
		return new ZgwAuditedResource(resource: 'zaken', uuid: 'z-1', url: self::URL);
	}//end audited()

	/**
	 * Each OpenRegister action maps to its ZGW actie and label; an unknown one passes through, capitalised.
	 *
	 * @return void
	 */
	public function testEveryActionMapsToItsZgwActie(): void {
		$cases = [
			'save' => ['create', 'Object aangemaakt'],
			'update' => ['update', 'Object bijgewerkt'],
			'patch' => ['partial_update', 'Object deels bijgewerkt'],
			'delete' => ['destroy', 'Object verwijderd'],
			'lock' => ['create', 'Object aangemaakt'],
			'unlock' => ['destroy', 'Object verwijderd'],
			'publish' => ['update', 'Object bijgewerkt'],
			'depublish' => ['update', 'Object bijgewerkt'],
			'referential_integrity.cascade_delete' => ['destroy', 'Object verwijderd'],
			'retrieve' => ['retrieve', 'Object opgevraagd'],
			'archive' => ['archive', 'Archive'],
		];
		$logs = [];
		foreach (array_keys($cases) as $index => $action) {
			$logs[] = ['uuid' => 'a-' . $index, 'action' => $action, 'created' => 'c'];
		}

		$entries = $this->trail(logs: $logs)->entries(audited: self::audited());

		$this->assertSame(
			expected: array_values($cases),
			actual: array_map(static fn (array $entry): array => [$entry['action'], $entry['actieWeergave']], $entries)
		);
		$this->assertSame(expected: [['z-1', [], false, false]], actual: $this->asked);
	}//end testEveryActionMapsToItsZgwActie()

	/**
	 * An entry carries the frozen source, the user when OpenRegister names one, and the resource fields.
	 *
	 * @return void
	 */
	public function testAnEntryCarriesTheSourceTheUserAndTheResource(): void {
		$logObject = new class () implements \JsonSerializable {
			/**
			 * The log.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'a-2', 'action' => 'update', 'user' => 'u2', 'userName' => 'Bo', 'created' => '2026-02-02T10:00:00+00:00'];
			}
		};

		$entries = $this->trail(logs: [['uuid' => 'a-1', 'created' => 'c1'], $logObject])->entries(audited: self::audited());

		$this->assertSame(
			expected: [
				'uuid' => 'a-1', 'bron' => 'procest', 'applicatieId' => 'procest', 'applicatieWeergave' => 'Dossiq',
				'action' => 'create', 'actieWeergave' => 'Object aangemaakt', 'result' => 200,
				'hoofdObject' => self::URL, 'resource' => 'zaken', 'resourceUrl' => self::URL, 'resourceWeergave' => 'zaken',
				'aanmaakdatum' => 'c1',
			],
			actual: $entries[0]
		);
		$this->assertSame(
			expected: ['u2', 'Bo', '2026-02-02T10:00:00+00:00'],
			actual: [$entries[1]['applicatieId'], $entries[1]['applicatieWeergave'], $entries[1]['aanmaakdatum']]
		);
		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testAnEntryCarriesTheSourceTheUserAndTheResource()

	/**
	 * No logs and no OpenRegister give the one synthetic creation entry, without a warning.
	 *
	 * @return void
	 */
	public function testNoEntriesGiveTheSyntheticCreationEntry(): void {
		foreach ([[], null] as $logs) {
			$entries = $this->trail(logs: $logs)->entries(audited: self::audited());

			$this->assertCount(expectedCount: 1, haystack: $entries);
			$this->assertSame(expected: ['z-1-audit-1', 'create'], actual: [$entries[0]['uuid'], $entries[0]['action']]);
			$this->assertMatchesRegularExpression(pattern: '/^\d{4}-\d\d-\d\dT/', string: $entries[0]['aanmaakdatum']);
		}

		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testNoEntriesGiveTheSyntheticCreationEntry()

	/**
	 * A failing read keeps the entries read before it, and logs the object; none read gives the synthetic one.
	 *
	 * @return void
	 */
	public function testAFailingReadKeepsWhatWasRead(): void {
		$broken = new class () implements \JsonSerializable {
			/**
			 * A log that cannot be read.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				throw new RuntimeException('broken log');
			}
		};

		$this->assertSame(
			expected: ['a-1'],
			actual: array_column($this->trail(logs: [['uuid' => 'a-1'], $broken])->entries(audited: self::audited()), 'uuid')
		);
		$this->assertSame(
			expected: ['z-1-audit-1'],
			actual: array_column($this->trail(logs: new RuntimeException('down'))->entries(audited: self::audited()), 'uuid')
		);
		$this->assertSame(
			expected: ['Failed to fetch audit trail for z-1: broken log', 'Failed to fetch audit trail for z-1: down'],
			actual: $this->warnings
		);
	}//end testAFailingReadKeepsWhatWasRead()

	/**
	 * One entry is found by its uuid; a missing one, no OpenRegister and a failing read answer a synthetic entry under that uuid.
	 *
	 * @return void
	 */
	public function testOneEntryIsFoundByItsUuidOrSynthetic(): void {
		$logs = [['uuid' => 'a-1', 'action' => 'update', 'created' => 'c1'], ['uuid' => 'a-2', 'action' => 'delete', 'created' => 'c2']];

		$found = $this->trail(logs: $logs)->entry(audited: self::audited(), auditUuid: 'a-2');
		$this->assertSame(expected: ['a-2', 'destroy', 'c2'], actual: [$found['uuid'], $found['action'], $found['aanmaakdatum']]);

		foreach ([$logs, null, new RuntimeException('down')] as $answer) {
			$synthetic = $this->trail(logs: $answer)->entry(audited: self::audited(), auditUuid: 'a-9');
			$this->assertSame(expected: ['a-9', 'create', 'procest'], actual: [$synthetic['uuid'], $synthetic['action'], $synthetic['applicatieId']]);
		}

		$this->assertSame(expected: ['Failed to fetch audit trail entry a-9: down'], actual: $this->warnings);
	}//end testOneEntryIsFoundByItsUuidOrSynthetic()
}//end class
