<?php

/**
 * Tests for NoticeTemplates.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\NoticeTemplates;
use OCA\Dossiq\Service\Term\TermLetters;
use PHPUnit\Framework\TestCase;

/**
 * The wording comes from rows: shipped, then the register's on top, by language with a Dutch fallback.
 */
final class NoticeTemplatesTest extends TestCase {

	/**
	 * Every row ships with a key, a language and a body, and no key/language pair twice.
	 *
	 * @return void
	 */
	public function testTheShippedRowsAreWellFormedAndUnique(): void {
		$seen = [];
		foreach (NoticeTemplates::shipped() as $row) {
			self::assertNotSame('', (string)($row['key'] ?? ''));
			self::assertContains($row['language'] ?? '', ['nl', 'en']);
			self::assertIsString($row['body'] ?? null);
			$pair = $row['key'] . '|' . $row['language'];
			self::assertArrayNotHasKey($pair, $seen, 'twice: ' . $pair);
			$seen[$pair] = true;
		}

		// The eight letters each have a Dutch row: every language falls back to it.
		foreach (['ontvangstbevestiging', 'extension', 'ingebrekestelling-receipt', 'hersteltermijn-request', 'hersteltermijn-reminder', 'doorzending', 'niet-ontvankelijk', 'dwangsom-payment'] as $key) {
			self::assertArrayHasKey($key . '|nl', $seen);
		}
	}//end testTheShippedRowsAreWellFormedAndUnique()

	/**
	 * A language without a row is written from the Dutch row; an unknown key has none.
	 *
	 * @return void
	 */
	public function testALanguageWithoutARowFallsBackToDutch(): void {
		$templates = new NoticeTemplates();

		self::assertSame(
			$templates->find(key: 'extension', language: 'nl'),
			$templates->find(key: 'extension', language: 'en')
		);
		self::assertStringStartsWith('Dear applicant', $templates->find(key: 'doorzending', language: 'en')['body']);
		self::assertStringStartsWith('Beste aanvrager', $templates->find(key: 'doorzending', language: 'de')['body']);
		self::assertNull($templates->find(key: 'no-such-notice', language: 'nl'));
	}//end testALanguageWithoutARowFallsBackToDutch()

	/**
	 * An administrator's row in the register wins over the shipped one, and the letter says it.
	 *
	 * @return void
	 */
	public function testARegisterRowWinsOverTheShippedOne(): void {
		$objectService = new class {
			/** @var array<int, mixed> */
			public array $calls = [];

			/**
			 * Answer the template rows.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$scope The scope flags.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				$this->calls[] = [$query, $scope];
				return [
					['key' => 'doorzending', 'language' => 'nl', 'subject' => 'Zaak {reference} verhuisd', 'body' => 'Naar {destination}.'],
					['key' => 'broken-row-without-body', 'language' => 'nl'],
				];
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnMap([
			['register', '', '7'],
			['notice_template_schema', '', '42'],
		]);

		$letter = (new TermLetters(templates: new NoticeTemplates(settings: $settings)))->render(
			type: 'doorzending',
			instance: [],
			context: ['case' => '2027-0042', 'destination' => 'de provincie Utrecht', 'locale' => 'nl']
		);

		self::assertSame('Zaak 2027-0042 verhuisd', $letter['subject']);
		self::assertSame('Naar de provincie Utrecht.', $letter['body']);
		// Read without the caller's scope: a background job has no session.
		self::assertSame(['_rbac' => false, '_multitenancy' => false], $objectService->calls[0][1]);
		// The English row is still the shipped one.
		self::assertNotNull((new NoticeTemplates(settings: $settings))->find(key: 'doorzending', language: 'en'));
	}//end testARegisterRowWinsOverTheShippedOne()

	/**
	 * A register that cannot be read leaves the shipped wording.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterLeavesTheShippedWording(): void {
		$objectService = new class {
			/**
			 * Fail.
			 *
			 * @param array<string, mixed> $query The query.
			 * @param mixed                ...$scope The scope flags.
			 *
			 * @return array<int, mixed>
			 */
			public function searchObjects(array $query, mixed ...$scope): array {
				throw new \RuntimeException('register down');
			}
		};
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturn('7');

		self::assertSame(
			(new NoticeTemplates())->find(key: 'niet-ontvankelijk', language: 'en'),
			(new NoticeTemplates(settings: $settings))->find(key: 'niet-ontvankelijk', language: 'en')
		);
	}//end testAnUnreadableRegisterLeavesTheShippedWording()

	/**
	 * A value is filled once: a placeholder inside a resident's own words stays as written.
	 *
	 * @return void
	 */
	public function testAValueIsNeverFilledTwice(): void {
		$letter = (new TermLetters())->render(
			type: 'niet-ontvankelijk',
			instance: [],
			context: ['case' => '2027-0042', 'reason' => 'U schreef {reference} zelf', 'locale' => 'nl']
		);

		self::assertStringContainsString("U schreef {reference} zelf\n", $letter['body']);
	}//end testAValueIsNeverFilledTwice()
	/**
	 * `shippedRows()` answers the shipped template rows, the same rows the static reader gives.
	 *
	 * @return void
	 */
	public function testShippedRowsAnswerTheShippedTemplates(): void {
		$rows = (new NoticeTemplates())->shippedRows();

		self::assertNotSame(expected: [], actual: $rows);
		self::assertSame(expected: NoticeTemplates::shipped(), actual: $rows);
	}//end testShippedRowsAnswerTheShippedTemplates()
}//end class
