<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use InvalidArgumentException;
use OCA\Dossiq\Service\CaseDocuments\MailPartiesEngineReport;
use OCA\Dossiq\Service\CaseDocuments\MailPartyRecords;
use OCA\Dossiq\Service\SettingsService;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The mail parties report reads its figures and exports from the engine template `mail-parties`.
 *
 * The engine is a stand-in that evaluates the shipped template's sections with a small
 * interpreter of the rules they use (total, grouped, count, count_distinct, a role condition)
 * over the objects the collector stores for the fixture mails, and answers the engine's JSON
 * document. The expected figures are those the retired app code gave for the same fixture.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-the-mail-parties-screen-and-exports-read-the-engine-req-wrr-007
 */
#[CoversClass(MailPartiesEngineReport::class)]
#[CoversClass(MailPartyRecords::class)]
class MailPartiesEngineReportTest extends TestCase {

	private const CASE = 'case-1';

	/**
	 * The fixture: a plain mail, a mail that copies one of its recipients, an unreadable mail and a
	 * second mail from the same sender.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mails(): array {
		return [
			['from' => 'ann@a.nl', 'to' => ['bob@b.nl', 'cy@a.nl'], 'cc' => ['dee@c.nl'], 'date' => 'Mon, 1 Jan 2027', 'unreadable' => false],
			['from' => 'ann@a.nl', 'to' => ['bob@b.nl'], 'cc' => ['bob@b.nl', 'eve@b.nl'], 'date' => 'Tue, 2 Jan 2027', 'unreadable' => false],
			['from' => '', 'to' => [], 'cc' => [], 'date' => '', 'unreadable' => true],
			['from' => 'bob@b.nl', 'to' => ['ann@a.nl'], 'cc' => [], 'date' => 'Wed, 3 Jan 2027', 'unreadable' => false],
		];
	}

	/**
	 * The parties the collector stores for the fixture, as the engine would read them.
	 *
	 * @return list<array<string, string>>
	 */
	private static function stored(): array {
		$rows = [];
		foreach (self::mails() as $index => $mail) {
			$rows = array_merge($rows, MailPartyRecords::rowsOf(document: [self::CASE, 'doc-' . $index], mail: $mail));
		}

		return $rows;
	}

	/**
	 * The template section with the given key.
	 *
	 * @param string $key The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(string $key): array {
		$file = dirname(__DIR__, 4) . '/lib/Settings/register.d/99-mail-parties-report-template.json';
		$template = json_decode((string)file_get_contents($file), true)['components']['objects'][0];
		foreach ($template['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail('The template has no section ' . $key);
	}

	/**
	 * The roles a section's condition allows, and whether it drops empty domains.
	 *
	 * @param string $condition The condition text.
	 * @param array  $row       The stored row.
	 *
	 * @return bool Whether the row passes.
	 */
	private static function passes(string $condition, array $row): bool {
		if ($condition === '') {
			return true;
		}

		$roles = [];
		preg_match_all("/role = '(\w+)'/", $condition, $equal);
		$roles = $equal[1];
		if ($roles !== [] && in_array($row['role'], $roles, true) === false) {
			return false;
		}

		if (str_contains($condition, "role != 'unreadable'") === true && $row['role'] === 'unreadable') {
			return false;
		}

		return (str_contains($condition, "domain != ''") === false || $row['domain'] !== '');
	}

	/**
	 * Run a section over the stored rows: a number for a total, a map of group to figure.
	 *
	 * @param string $key The section key.
	 *
	 * @return int|array<string, int>
	 */
	private static function figure(string $key): int|array {
		$section = self::section($key);
		$rows    = array_values(array_filter(self::stored(), static fn (array $row): bool => self::passes(condition: ($section['condition'] ?? ''), row: $row)));
		$groups  = [];
		foreach ($rows as $row) {
			$group = ($section['type'] === 'total') ? '' : $row[$section['groupBy']];
			$value = ($section['metric'] === 'count_distinct') ? $row[$section['field']] : 1;
			$groups[$group][] = $value;
		}

		$figures = array_map(static fn (array $values): int => count(($section['metric'] === 'count_distinct') ? array_unique($values) : $values), $groups);
		if ($section['type'] === 'total') {
			return ($figures[''] ?? 0);
		}

		return $figures;
	}

	/**
	 * The formats and templates the stand-in engine was asked for.
	 *
	 * @var list<array{format: string, template: array<string, mixed>}>
	 */
	private array $calls = [];

	/**
	 * The report over a stand-in engine, with the shipped template installed or not.
	 *
	 * @param bool $installed Whether the template is installed.
	 *
	 * @return MailPartiesEngineReport
	 */
	private function report(bool $installed = true): MailPartiesEngineReport {
		$file     = dirname(__DIR__, 4) . '/lib/Settings/register.d/99-mail-parties-report-template.json';
		$template = json_decode((string)file_get_contents($file), true)['components']['objects'][0];
		$object   = new class ($template) {
			/**
			 * @param array<string, mixed> $data The template.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
		$store = new class ($installed ? [$object] : []) {
			/**
			 * @param list<object> $found What findAll answers.
			 */
			public function __construct(private array $found) {
			}

			public function setRegister(string $register): self {
				return $this;
			}

			public function setSchema(string $schema): self {
				return $this;
			}

			/**
			 * @return list<object>
			 */
			public function findAll(array $config, bool $_rbac, bool $_multitenancy): array {
				return ($config['filters']['slug'] === 'mail-parties') ? $this->found : [];
			}
		};
		$settings = $this->createStub(SettingsService::class);
		$settings->method('getObjectService')->willReturn($store);

		$calls     = &$this->calls;
		$generator = new class ($calls) extends ReportTemplateGenerator {
			/**
			 * @param list<array<string, mixed>> $calls Where each call is recorded.
			 */
			public function __construct(private array &$calls) {
			}

			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->calls[] = ['format' => $format, 'template' => $template];
				if ($format !== 'json') {
					return ['mime' => 'text/' . $format, 'filename' => 'mail-parties.' . $format, 'bytes' => 'engine ' . $format];
				}

				return ['mime' => 'application/json', 'filename' => 'mail-parties.json', 'bytes' => MailPartiesEngineReportTest::document(template: $template)];
			}
		};
		$services  = [ReportTemplateGenerator::class => $generator, ReportParameters::class => new ReportParameters()];
		$container = $this->createStub(ContainerInterface::class);
		$container->method('has')->willReturnCallback(static fn (string $id): bool => isset($services[$id]));
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		return new MailPartiesEngineReport(settings: $settings, container: $container, logger: $this->createStub(LoggerInterface::class));
	}

	/**
	 * The engine's JSON document for the bound template over the fixture.
	 *
	 * @param array<string, mixed> $template The bound template.
	 *
	 * @return string
	 */
	public static function document(array $template): string {
		self::assertSame(self::CASE, $template['dataSource']['filters']['case'], 'the case is bound into the template');
		$sections = [];
		foreach ($template['sections'] as $section) {
			$figure = self::figure(key: $section['key']);
			$groups = is_int($figure) ? [['key' => '', 'value' => $figure]] : array_map(
				static fn (string|int $key, int $value): array => ['key' => (string)$key, 'value' => $value],
				array_keys($figure),
				array_values($figure)
			);
			$sections[] = ['key' => $section['key'], 'title' => $section['title'], 'type' => $section['type'], 'groups' => $groups];
		}

		return (string)json_encode(['version' => 1, 'sections' => $sections]);
	}

	/**
	 * The screen gets the figures the retired app code gave for the fixture, each list sorted by count, then name.
	 *
	 * @return void
	 */
	public function testTheScreenGetsTheFiguresOfTheEngine(): void {
		$report = $this->report()->forCase(caseId: self::CASE);

		$this->assertSame(4, $report['mails']);
		$this->assertSame(1, $report['unreadable']);
		$this->assertSame([['address' => 'ann@a.nl', 'count' => 2], ['address' => 'bob@b.nl', 'count' => 1]], $report['senders']);
		$this->assertSame(
			[
				['address' => 'bob@b.nl', 'count' => 2],
				['address' => 'ann@a.nl', 'count' => 1],
				['address' => 'cy@a.nl', 'count' => 1],
				['address' => 'dee@c.nl', 'count' => 1],
				['address' => 'eve@b.nl', 'count' => 1],
			],
			$report['recipients']
		);
		$this->assertSame([['domain' => 'a.nl', 'count' => 3], ['domain' => 'b.nl', 'count' => 3], ['domain' => 'c.nl', 'count' => 1]], $report['domains']);
		$this->assertSame('json', $this->calls[0]['format']);
	}

	/**
	 * An export is the engine's own file, in the format asked for; a format it does not offer is refused.
	 *
	 * @return void
	 */
	public function testAnExportIsTheEnginesFile(): void {
		$file = $this->report()->export(caseId: self::CASE, format: 'xlsx');

		$this->assertSame(['mime' => 'text/xlsx', 'filename' => 'mail-parties.xlsx', 'bytes' => 'engine xlsx'], $file);
		$this->assertSame(self::CASE, $this->calls[0]['template']['dataSource']['filters']['case']);

		$this->expectException(InvalidArgumentException::class);
		$this->report()->export(caseId: self::CASE, format: 'docx');
	}

	/**
	 * Without the template installed the report says so instead of counting anything itself.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsAnError(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('mail-parties report template is not installed');

		$this->report(installed: false)->forCase(caseId: self::CASE);
	}

	/**
	 * A recipient addressed and copied on one mail is counted once for that mail.
	 *
	 * @return void
	 */
	public function testARecipientOfOneMailIsCountedOncePerMail(): void {
		$this->assertSame(2, self::figure(key: 'recipients')['bob@b.nl']);
	}

	/**
	 * The template is scoped to one case through its parameter and counts without a date window,
	 * so a mail whose date could not be read still counts.
	 *
	 * @return void
	 */
	public function testTheTemplateTakesTheCaseAndHasNoDateWindow(): void {
		$file     = dirname(__DIR__, 4) . '/lib/Settings/register.d/99-mail-parties-report-template.json';
		$template = json_decode((string)file_get_contents($file), true)['components']['objects'][0];

		$this->assertSame('mailParty', $template['dataSource']['schema']);
		$this->assertSame(['$param' => 'case'], $template['dataSource']['filters']['case']);
		$this->assertSame('case', $template['parameters'][0]['name']);
		$this->assertSame('none', $template['dateField']);
	}
}
