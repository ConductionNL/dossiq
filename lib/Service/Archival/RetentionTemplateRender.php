<?php

/**
 * Dossiq RetentionTemplateRender
 *
 * Renders dossiq's retention report templates through OpenRegister's report
 * engine, in the json format, and reads the figures out of the render.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Archival;

use DateTimeImmutable;
use JsonSerializable;
use OCA\Dossiq\Kernel\Contracts\RetentionReportInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use Override;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Runs the `retention` and `retention-overdue` templates on the report engine.
 *
 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
 */
final class RetentionTemplateRender implements RetentionReportInterface {

	public const REGISTER = 'report-templates';

	public const SLUG = 'retention';

	public const OVERDUE_SLUG = 'retention-overdue';

	public const BY_YEAR_SLUG = 'retention-by-year';

	/**
	 * The per-year counts cover this many years before and after the shown year (the engine fills every year of a period).
	 */
	public const BY_YEAR_SPAN = [10, 30];

	private const OBJECT_SERVICE = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out OpenRegister's report engine and object service
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The retention report for one year: the year's counts and cases, the overdue count and the per-year totals.
	 *
	 * @param int               $year  The year
	 * @param DateTimeImmutable $today Today; it ends the overdue period, while the template itself compares with the engine's TODAY
	 *
	 * @return array<string, mixed> `year`, `toDestroy`, `toTransfer`, `overdue`, `byYear` and `cases`
	 *
	 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
	 */
	#[Override]
	public function forYear(int $year, DateTimeImmutable $today): array {
		$report = $this->year(year: $year);
		$report['overdue'] = $this->overdue(today: $today);
		$report['byYear'] = $this->byYear(year: $year);

		return $report;
	}//end forYear()

	/**
	 * The cases counted per year of their archive action date, in a window around the shown year.
	 *
	 * @param int $year The year the screen shows
	 *
	 * @return array<int, array{year: int, toDestroy: int, toTransfer: int, total: int}> The years with a case
	 *
	 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
	 */
	public function byYear(int $year): array {
		$period = new ReportPeriod(
			from: sprintf('%04d-01-01', max(1, ($year - self::BY_YEAR_SPAN[0]))),
			to: sprintf('%04d-12-31', ($year + self::BY_YEAR_SPAN[1]))
		);

		return (new RetentionTemplateFigures())->byYear(render: $this->renderTemplate(slug: self::BY_YEAR_SLUG, period: $period));
	}//end byYear()

	/**
	 * The figures of the cases whose archive action date falls in a year.
	 *
	 * @param int $year The year the screen shows
	 *
	 * @return array<string, mixed> The year, its two counts and its cases
	 *
	 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
	 */
	public function year(int $year): array {
		$render = $this->renderTemplate(slug: self::SLUG, period: new ReportPeriod(from: sprintf('%04d-01-01', $year), to: sprintf('%04d-12-31', $year)));

		return (new RetentionTemplateFigures())->year(render: $render, year: $year);
	}//end year()

	/**
	 * How many closed cases are overdue for their archive action on a day.
	 *
	 * @param DateTimeImmutable $today The day the overdue count is taken on
	 *
	 * @return int The overdue count
	 *
	 * @spec openspec/changes/retention-report-template/specs/retention-report/spec.md
	 */
	public function overdue(DateTimeImmutable $today): int {
		$render = $this->renderTemplate(slug: self::OVERDUE_SLUG, period: new ReportPeriod(from: $today->format('Y-01-01'), to: $today->format('Y-m-d')));

		return (new RetentionTemplateFigures())->overdue(render: $render);
	}//end overdue()

	/**
	 * Render one template over a period and decode the engine's json answer.
	 *
	 * @param string       $slug   The template's slug
	 * @param ReportPeriod $period The period to render over
	 *
	 * @return array<string, mixed> The rendered document
	 */
	private function renderTemplate(string $slug, ReportPeriod $period): array {
		$template = (new ReportParameters())->bind(template: $this->template(slug: $slug), values: []);
		$generator = $this->container->get(ReportTemplateGenerator::class);
		if (($generator instanceof ReportTemplateGenerator) === false) {
			throw new RuntimeException('OpenRegister\'s report engine is not available');
		}

		$rendered = $generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)($rendered['bytes'] ?? ''), true);
		if (is_array($document) === false) {
			throw new RuntimeException('The report engine answered no json for the template ' . $slug);
		}

		return $document;
	}//end renderTemplate()

	/**
	 * The installed template with a slug.
	 *
	 * @param string $slug The template's slug
	 *
	 * @return array<string, mixed> The template
	 */
	private function template(string $slug): array {
		foreach ($this->rows(slug: $slug) as $row) {
			$data = $this->toArray(row: $row);
			if (($data['slug'] ?? null) === $slug) {
				return $data;
			}
		}

		throw new RuntimeException('The report template ' . $slug . ' is not installed; reimport the dossiq register');
	}//end template()

	/**
	 * The stored template rows that match a slug.
	 *
	 * @param string $slug The template's slug
	 *
	 * @return array<int, mixed> The rows
	 */
	private function rows(string $slug): array {
		$rows = $this->container->get(self::OBJECT_SERVICE)
			->setRegister(self::REGISTER)
			->setSchema(self::REGISTER)
			->findAll(['filters' => ['slug' => $slug], 'limit' => 1]);

		if (is_array($rows) === true) {
			return $rows;
		}

		return [];
	}//end rows()

	/**
	 * A stored row as a plain array.
	 *
	 * @param mixed $row An entity, a serialisable row or an array
	 *
	 * @return array<string, mixed> The row's data
	 */
	private function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		} else if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end toArray()
}//end class
