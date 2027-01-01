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

namespace OCA\Dossiq\Tests\Unit\Settings;

use OCA\Dossiq\Service\CaseDocuments\CaseDocumentProvenance;
use OCA\Dossiq\Service\CaseDocuments\MailPartiesReport;
use OCA\Dossiq\Service\CaseDocuments\MailPartyRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The template `mail-parties` gives the figures the old mail parties report code gives.
 *
 * The sections of the shipped template are read with a small interpreter of the few engine rules
 * they use (total, grouped, count, count_distinct, a role condition), over the objects the
 * collector stores for the fixture mails.
 *
 * @spec openspec/changes/mail-parties-report-engine/specs/woo-review-reports/spec.md#requirement-the-mail-parties-report-is-a-report-engine-template-req-wrr-006
 */
#[CoversClass(MailPartiesReport::class)]
#[CoversClass(MailPartyRecords::class)]
class MailPartiesReportTemplateParityTest extends TestCase {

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
	 * The old report's figures for the fixture.
	 *
	 * @return array<string, mixed>
	 */
	private function oldFigures(): array {
		$provenance = $this->createStub(CaseDocumentProvenance::class);
		$provenance->method('mailForCase')->willReturn(self::mails());

		return (new MailPartiesReport(provenance: $provenance))->forCase(caseId: self::CASE);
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
		$file = dirname(__DIR__, 3) . '/lib/Settings/register.d/99-mail-parties-report-template.json';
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
	 * Rows of the old report as a map of name to count.
	 *
	 * @param array  $rows The old rows.
	 * @param string $key  The name column.
	 *
	 * @return array<string, int>
	 */
	private static function asMap(array $rows, string $key): array {
		$map = [];
		foreach ($rows as $row) {
			$map[$row[$key]] = $row['count'];
		}

		return $map;
	}

	/**
	 * Every figure of the template equals the old one on the fixture.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheFiguresOfTheOldReport(): void {
		$old = $this->oldFigures();

		// Mails collected counts the readable and the unreadable documents.
		$this->assertSame($old['mails'], self::figure(key: 'mails'));
		$this->assertSame($old['unreadable'], self::figure(key: 'unreadable'));
		$this->assertEquals(self::asMap(rows: $old['senders'], key: 'address'), self::figure(key: 'senders'));
		$this->assertEquals(self::asMap(rows: $old['domains'], key: 'domain'), self::figure(key: 'domains'));
	}

	/**
	 * A recipient addressed on one mail and copied on it is counted once, as the old report did.
	 *
	 * @return void
	 */
	public function testARecipientOfOneMailIsCountedOncePerMail(): void {
		$old = self::asMap(rows: $this->oldFigures()['recipients'], key: 'address');

		$this->assertEquals($old, self::figure(key: 'recipients'));
		$this->assertSame(2, self::figure(key: 'recipients')['bob@b.nl']);
	}

	/**
	 * The template is scoped to one case through its parameter.
	 *
	 * @return void
	 */
	public function testTheTemplateTakesTheCaseAsItsParameter(): void {
		$file     = dirname(__DIR__, 3) . '/lib/Settings/register.d/99-mail-parties-report-template.json';
		$template = json_decode((string)file_get_contents($file), true)['components']['objects'][0];

		$this->assertSame('mailParty', $template['dataSource']['schema']);
		$this->assertSame(['$param' => 'case'], $template['dataSource']['filters']['case']);
		$this->assertSame('case', $template['parameters'][0]['name']);
	}
}
