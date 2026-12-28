<?php

/**
 * DossierCompiler refusal and ordering edge tests.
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/bezwaar-beroep-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\DossierCompiler;
use OCA\Dossiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A missing case or configuration refuses; the listing's shapes and ties are handled.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\DossierCompiler::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferencedUuid::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocumentSource::class)]
class DossierCompilerCoverageTest extends TestCase {

	/**
	 * A compiler over an object service and configuration.
	 *
	 * @param object                $objectService The object service.
	 * @param array<string, string> $config        The config values.
	 *
	 * @return DossierCompiler The compiler.
	 */
	private function compiler(
		object $objectService,
		array $config = ['register' => '1', 'case_schema' => '10', 'case_document_schema' => '11'],
	): DossierCompiler {
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(static fn (string $key): string => ($config[$key] ?? ''));

		return new DossierCompiler(settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end compiler()

	/**
	 * An object service holding one case and answering the document listing per case.
	 *
	 * @param array<string, mixed>|null $case     The case, or null when it is not there.
	 * @param array<string, mixed>      $listings Case uuid => what findAll answers.
	 *
	 * @return object The object service.
	 */
	private static function objects(?array $case, array $listings = []): object {
		return new class ($case, $listings) {
			/**
			 * The cases listed, in order.
			 *
			 * @var array<int, string>
			 */
			public array $listed = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed>|null $case     The case.
			 * @param array<string, mixed>      $listings The listings.
			 */
			public function __construct(private ?array $case, private array $listings) {
			}

			/**
			 * The case.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return array<string, mixed>|null The case.
			 */
			public function find(mixed ...$args): ?array {
				return $this->case;
			}

			/**
			 * The documents of one case.
			 *
			 * @param array<string, mixed> $query The query.
			 *
			 * @return mixed The listing.
			 */
			public function findAll(array $query): mixed {
				$case = (string)$query['filters']['case'];
				$this->listed[] = $case;

				return ($this->listings[$case] ?? []);
			}
		};
	}//end objects()

	/**
	 * A case that is not there refuses.
	 *
	 * @return void
	 */
	public function testAMissingCaseRefuses(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Case not found');

		$this->compiler(objectService: self::objects(case: null))->compile(caseId: 'bezwaar-1');
	}//end testAMissingCaseRefuses()

	/**
	 * Without the document schema configured the compile refuses.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSchemaRefuses(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Case or document schema is not configured');

		$this->compiler(objectService: self::objects(case: []), config: ['register' => '1', 'case_schema' => '10'])->compile(caseId: 'bezwaar-1');
	}//end testAnUnconfiguredSchemaRefuses()

	/**
	 * A related case named twice is listed once; wrapped, odd and non-array listings are read; ties keep their order.
	 *
	 * @return void
	 */
	public function testListingShapesDuplicatesAndTies(): void {
		$objects = self::objects(
			case: ['relatedCases' => ['primair-1', 'primair-1', 'primair-2']],
			listings: [
				'primair-1' => ['results' => [['title' => 'Bijlage B'], 'not a row', ['title' => 'Bijlage A'], ['title' => 'Advice of the committee']]],
				'primair-2' => 'unexpected',
				'bezwaar-1' => [['title' => 'Bijlage C']],
			]
		);

		$result = $this->compiler(objectService: $objects)->compile(caseId: 'bezwaar-1');

		self::assertSame(expected: ['primair-1', 'primair-2', 'bezwaar-1'], actual: $objects->listed);
		self::assertSame(
			expected: ['Advice of the committee', 'Bijlage B', 'Bijlage A', 'Bijlage C'],
			actual: array_column($result, 'title'),
			message: 'ranked documents first, unranked ones in the order they were found'
		);
		self::assertSame(expected: ['primair-1', 'primair-1', 'primair-1', 'bezwaar-1'], actual: array_column($result, '_sourceCase'));
	}//end testListingShapesDuplicatesAndTies()
}//end class
