<?php

/**
 * Unit tests for RetentionTemplateRender.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Archival;

use DateTimeImmutable;
use OCA\Dossiq\Service\Archival\RetentionTemplateRender;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The retention templates render over the right period and their json becomes the figures.
 */
#[CoversClass(RetentionTemplateRender::class)]
#[UsesClass(\OCA\Dossiq\Service\Archival\RetentionTemplateFigures::class)]
class RetentionTemplateRenderTest extends TestCase {

	/**
	 * What the engine was last asked.
	 *
	 * @var array<string, mixed>
	 */
	private array $asked = [];

	/**
	 * A renderer over a fake container holding the given template rows and the engine's json answer.
	 *
	 * @param array  $rows The rows the object service finds
	 * @param string $json The json the engine answers
	 *
	 * @return RetentionTemplateRender
	 */
	private function render(array $rows, string $json): RetentionTemplateRender {
		$store = new class($rows) {

			/**
			 * Constructor.
			 *
			 * @param array $rows The rows to find
			 */
			public function __construct(private readonly array $rows) {
			}

			/**
			 * Stay on the register.
			 *
			 * @param string $register The register
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * Stay on the schema.
			 *
			 * @param string $schema The schema
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * The rows.
			 *
			 * @param array $query The query
			 *
			 * @return array The rows
			 */
			public function findAll(array $query): array {
				return $this->rows;
			}
		};

		$generator = $this->createMock(originalClassName: ReportTemplateGenerator::class);
		$generator->method('generate')->willReturnCallback(
			function (array $template, ReportPeriod $period, string $format) use ($json): array {
				$this->asked = ['slug' => $template['slug'], 'from' => $period->from, 'to' => $period->to, 'format' => $format];
				return ['mime' => 'application/json', 'filename' => 'retention.json', 'bytes' => $json];
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($generator, $store): object {
				if ($id === ReportTemplateGenerator::class) {
					return $generator;
				}

				return $store;
			}
		);

		return new RetentionTemplateRender(container: $container);
	}//end render()

	/**
	 * The year's counts and cases come from the retention template rendered over that year.
	 *
	 * @return void
	 */
	public function testTheYearRendersTheRetentionTemplateOverTheYear(): void {
		$json = (string)json_encode(['version' => 1, 'sections' => [
			['key' => 'toDestroy', 'groups' => [['key' => 'count', 'value' => 4.0]]],
			['key' => 'toTransfer', 'groups' => [['key' => 'count', 'value' => 2.0]]],
			['key' => 'cases', 'table' => ['columns' => ['id', 'archiveActionDate'], 'rows' => [['c-1', '2026-03-01T00:00:00+00:00']]]],
		]]);

		$figures = $this->render(rows: [['slug' => 'retention']], json: $json)->year(year: 2026);

		self::assertSame(expected: 4, actual: $figures['toDestroy']);
		self::assertSame(expected: 2, actual: $figures['toTransfer']);
		self::assertSame(expected: '2026-03-01', actual: $figures['cases'][0]['archiveActionDate']);
		self::assertSame(
			expected: ['retention', '2026-01-01', '2026-12-31', 'json'],
			actual: [$this->asked['slug'], $this->asked['from'], $this->asked['to'], $this->asked['format']]
		);
	}//end testTheYearRendersTheRetentionTemplateOverTheYear()

	/**
	 * The overdue count comes from the overdue template rendered up to the day.
	 *
	 * @return void
	 */
	public function testTheOverdueCountRendersTheOverdueTemplateUpToTheDay(): void {
		$json = (string)json_encode(['version' => 1, 'sections' => [['key' => 'overdue', 'groups' => [['key' => 'count', 'value' => 3.0]]]]]);

		$count = $this->render(rows: [['slug' => 'retention-overdue']], json: $json)->overdue(today: new DateTimeImmutable('2026-12-30'));

		self::assertSame(expected: 3, actual: $count);
		self::assertSame(expected: ['retention-overdue', '2026-12-30'], actual: [$this->asked['slug'], $this->asked['to']]);
	}//end testTheOverdueCountRendersTheOverdueTemplateUpToTheDay()

	/**
	 * A template that is not installed is refused by name.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'retention is not installed');

		$this->render(rows: [], json: '{}')->year(year: 2026);
	}//end testAMissingTemplateIsRefused()

	/**
	 * An answer that is not json is refused.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNotJsonIsRefused(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'no json');

		$this->render(rows: [['slug' => 'retention']], json: 'not json')->year(year: 2026);
	}//end testAnAnswerThatIsNotJsonIsRefused()

	/**
	 * The report for a year holds the year's figures, the overdue count and the per-year window around the year.
	 *
	 * @return void
	 */
	public function testTheReportForAYearRendersAllThreeTemplates(): void {
		$json = (string)json_encode(['sections' => [
			['key' => 'toDestroy', 'groups' => [['label' => '2026', 'value' => 3.0]]],
			['key' => 'toTransfer', 'groups' => [['label' => '2026', 'value' => 1.0]]],
			['key' => 'total', 'groups' => [['label' => '2026', 'value' => 4.0], ['label' => '2027', 'value' => 0.0]]],
			['key' => 'overdue', 'groups' => [['key' => 'Total', 'value' => 5.0]]],
		]]);

		$report = $this->render(rows: [['slug' => 'retention'], ['slug' => 'retention-overdue'], ['slug' => 'retention-by-year']], json: $json)
			->forYear(year: 2026, today: new \DateTimeImmutable('2026-12-30'));

		self::assertSame(expected: 5, actual: $report['overdue']);
		self::assertSame(expected: [['year' => 2026, 'toDestroy' => 3, 'toTransfer' => 1, 'total' => 4]], actual: $report['byYear']);
		self::assertSame(
			expected: ['retention-by-year', '2016-01-01', '2056-12-31'],
			actual: [$this->asked['slug'], $this->asked['from'], $this->asked['to']]
		);
	}//end testTheReportForAYearRendersAllThreeTemplates()

	/**
	 * The overdue template counts cases of every year: it has no date window, because the engine
	 * would otherwise narrow on the creation date and drop overdue cases created in earlier years.
	 *
	 * @return void
	 */
	public function testTheOverdueTemplateHasNoDateWindow(): void {
		$fragment  = json_decode(json: (string)file_get_contents(filename: dirname(path: __DIR__, levels: 4) . '/lib/Settings/register.d/40-retention-report-templates.json'), associative: true);
		$templates = array_column(array: $fragment['components']['objects'], column_key: null, index_key: 'slug');

		self::assertSame(expected: 'none', actual: $templates['retention-overdue']['dateField']);
		self::assertSame(expected: 'archiveActionDate', actual: $templates['retention']['dateField']);
		self::assertSame(expected: 'archiveActionDate', actual: $templates['retention-by-year']['dateField']);
	}//end testTheOverdueTemplateHasNoDateWindow()
}//end class
