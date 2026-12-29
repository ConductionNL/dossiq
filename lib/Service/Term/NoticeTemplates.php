<?php

/**
 * Dossiq notice templates.
 *
 * The wording of the notices dossiq writes to a resident, as `noticeTemplate`
 * rows: one per key and language, a whole letter (subject and body) or a part a
 * letter includes when it applies. The rows ship in
 * `lib/Settings/register.d/67-term-notices.json`; an administrator edits them in
 * the register, and an edited row wins over the shipped one.
 *
 * 🔴 READ WITHOUT THE CALLER'S SCOPE. Notices are written by background jobs with
 * no user session, and OpenRegister fail-closes an anonymous scoped read: the
 * administrator's edit would be silently skipped exactly where it is used.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Term
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Term;

use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;

/**
 * Finds the wording of a notice by key and language.
 *
 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
 */
final class NoticeTemplates {

	use SearchesObjects;

	/**
	 * The fragment that ships the rows.
	 */
	public const SHIPPED = __DIR__ . '/../../Settings/register.d/67-term-notices.json';

	/**
	 * The language a notice falls back to when its own has no row.
	 */
	public const FALLBACK_LANGUAGE = 'nl';

	/**
	 * The rows by key and language, read once.
	 *
	 * @var array<string, array<string, array{subject: string, body: string}>>|null
	 */
	private ?array $rows = null;

	/**
	 * Constructor.
	 *
	 * @param SettingsService|null $settings Where the register lives; null reads the shipped rows only.
	 */
	public function __construct(
		private readonly ?SettingsService $settings = null,
	) {
	}//end __construct()

	/**
	 * The wording for a key in a language, else in Dutch, else null.
	 *
	 * @param string $key      The notice or part, e.g. `ontvangstbevestiging.term`.
	 * @param string $language The declared language.
	 *
	 * @return array{subject: string, body: string}|null The wording.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
	 */
	public function find(string $key, string $language): ?array {
		$rows = $this->rows();

		return ($rows[$key][$language] ?? ($rows[$key][self::FALLBACK_LANGUAGE] ?? null));
	}//end find()

	/**
	 * The shipped rows with the register's rows on top.
	 *
	 * @return array<string, array<string, array{subject: string, body: string}>> The rows.
	 */
	private function rows(): array {
		if ($this->rows === null) {
			$rows = self::index(rows: self::shipped());
			try {
				$stored = $this->stored();
			} catch (\Throwable) {
				// A register that cannot be read leaves the shipped wording, never no letter.
				$stored = [];
			}

			$this->rows = self::overlay(rows: $rows, stored: self::index(rows: $stored));
		}

		return $this->rows;
	}//end rows()

	/**
	 * The indexed rows with the stored rows written over them, per key and language.
	 *
	 * @param array<string, array<string, array{subject: string, body: string}>> $rows   The shipped rows.
	 * @param array<string, array<string, array{subject: string, body: string}>> $stored The register's rows.
	 *
	 * @return array<string, array<string, array{subject: string, body: string}>>
	 */
	private static function overlay(array $rows, array $stored): array {
		foreach ($stored as $key => $byLanguage) {
			foreach ($byLanguage as $language => $row) {
				$rows[$key][$language] = $row;
			}
		}

		return $rows;
	}//end overlay()

	/**
	 * The rows the fragment ships.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/changes/archive/2026-12-07-one-term-capability/tasks.md#5-term-notices-as-templates-d5
	 */
	public static function shipped(): array {
		$fragment = json_decode((string)file_get_contents(self::SHIPPED), true);

		return array_values((array)($fragment['components']['objects'] ?? []));
	}//end shipped()

	/**
	 * The shipped rows, for a caller that holds an instance (the admin card's standard wording).
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	public function shippedRows(): array {
		return self::shipped();
	}//end shippedRows()

	/**
	 * The rows in the register, or none when it is not configured.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @throws \Throwable When the register cannot be read; rows() falls back to the shipped wording.
	 */
	private function stored(): array {
		$objectService = $this->settings?->getObjectService();
		$register = (string)($this->settings?->getConfigValue('register') ?? '');
		$schema = (string)($this->settings?->getConfigValue('notice_template_schema') ?? '');
		if ($objectService === null || $register === '' || $schema === '') {
			return [];
		}

		return $this->searchObjectsAsArraysUnscoped(
			objectService: $objectService,
			register: $register,
			schema: $schema,
			filters: ['_limit' => 1000]
		);
	}//end stored()

	/**
	 * Rows indexed by key and language; a row without either is skipped.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, array{subject: string, body: string}>> The index.
	 */
	private static function index(array $rows): array {
		$index = [];
		foreach ($rows as $row) {
			$key = (string)($row['key'] ?? '');
			$language = (string)($row['language'] ?? '');
			if ($key === '' || $language === '' || is_string($row['body'] ?? null) === false) {
				continue;
			}

			$index[$key][$language] = ['subject' => (string)($row['subject'] ?? ''), 'body' => $row['body']];
		}//end foreach

		return $index;
	}//end index()
}//end class
