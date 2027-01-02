<?php

/**
 * The instance-wide text of each resident notice, as an administrator edits it.
 *
 * Board DqSettingsGeneral, card 'Tekst per melding'. The wording lives where
 * the letters already read it: the `noticeTemplate` rows (one-term-capability
 * D5), shipped in `register.d/67-term-notices.json` and overridden by a row in
 * the register. This reads the four notices the card lists, writes the Dutch
 * row an administrator saves, and writes the shipped wording back on restore
 * (never a delete, so no register row disappears unasked).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use InvalidArgumentException;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCA\Dossiq\Service\Term\NoticeTemplates;
use RuntimeException;

/**
 * Lists, saves, restores and previews the resident notice texts.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
class ResidentNoticeTexts {

	use SearchesObjects;

	/**
	 * The language the card edits: the instance's own wording (the board's).
	 */
	public const LANGUAGE = 'nl';

	/**
	 * The notices the card lists, in the board's order, with the channels the send path tries.
	 *
	 * @var array<string, array<int, string>>
	 */
	public const NOTICES = [
		'ontvangstbevestiging' => ['portal', 'email', 'digital-post'],
		'status-changed' => ['portal', 'email', 'digital-post'],
		'hersteltermijn-reminder' => ['portal', 'email', 'digital-post'],
		'decision-made' => ['portal', 'email', 'digital-post'],
	];

	/**
	 * Example values a preview fills in beside the case number.
	 *
	 * @var array<string, string>
	 */
	private const EXAMPLES = [
		'subjectPhrase' => ' over een dakkapel aan de Lindelaan 4',
		'status' => 'In behandeling',
		'termStartLines' => '',
		'termLine' => "Wij nemen uiterlijk op 27 april 2027 een besluit op uw aanvraag.\n",
		'contactLine' => "Met vragen kunt u terecht bij het team Vergunningen, 14 0123.\n",
		'chaseLine' => 'Wij missen nog de bouwtekening.',
		'due' => '30 maart 2027',
	];

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settings  Where the register lives.
	 * @param NoticeTemplates $templates The wording the letters read now (register over shipped).
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly NoticeTemplates $templates,
	) {
	}//end __construct()

	/**
	 * The four notices with their current and standard wording.
	 *
	 * @return array<int, array<string, mixed>> One entry per notice: key, subject, body, standardSubject,
	 *                                          standardBody, customised, placeholders, channels.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	public function list(): array {
		$shipped = $this->shippedRows();
		$notices = [];
		foreach (self::NOTICES as $key => $channels) {
			$standard = ($shipped[$key] ?? ['subject' => '', 'body' => '', 'placeholders' => []]);
			$current = ($this->templates->find(key: $key, language: self::LANGUAGE) ?? $standard);
			$notices[] = [
				'key' => $key,
				'subject' => $current['subject'],
				'body' => $current['body'],
				'standardSubject' => $standard['subject'],
				'standardBody' => $standard['body'],
				'customised' => ($current['subject'] !== $standard['subject'] || $current['body'] !== $standard['body']),
				'placeholders' => $standard['placeholders'],
				'channels' => $channels,
			];
		}

		return $notices;
	}//end list()

	/**
	 * Store the instance-wide wording of one notice.
	 *
	 * @param string $key     The notice.
	 * @param string $subject The subject line.
	 * @param string $body    The text.
	 *
	 * @return array<string, mixed> The notice as list() gives it after the save.
	 *
	 * @throws InvalidArgumentException When the notice is unknown, the text is empty, or it uses a key the notice does not fill.
	 * @throws RuntimeException         When the register is not configured.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	public function save(string $key, string $subject, string $body): array {
		$standard = $this->standardOf(key: $key);
		if (trim($subject) === '' || trim($body) === '') {
			throw new InvalidArgumentException('A notice needs a subject and a text.');
		}

		$unknown = $this->unknownKeys(texts: [$subject, $body], allowed: $standard['placeholders']);
		if ($unknown !== []) {
			throw new InvalidArgumentException('This notice does not fill: {' . implode('}, {', $unknown) . '}');
		}

		$this->write(key: $key, content: ['subject' => $subject, 'body' => $body, 'placeholders' => $standard['placeholders']]);

		return $this->entry(key: $key, subject: $subject, body: $body);
	}//end save()

	/**
	 * Put the standard wording of one notice back.
	 *
	 * @param string $key The notice.
	 *
	 * @return array<string, mixed> The notice as list() gives it after the restore.
	 *
	 * @throws InvalidArgumentException When the notice is unknown.
	 * @throws RuntimeException         When the register is not configured.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	public function restore(string $key): array {
		$standard = $this->standardOf(key: $key);
		$this->write(key: $key, content: ['subject' => $standard['subject'], 'body' => $standard['body'], 'placeholders' => $standard['placeholders']]);

		return $this->entry(key: $key, subject: $standard['subject'], body: $standard['body']);
	}//end restore()

	/**
	 * The wording filled in for a case number, with example values for the rest.
	 *
	 * @param string $key        The notice.
	 * @param string $subject    The subject line being edited.
	 * @param string $body       The text being edited.
	 * @param string $caseNumber The case number to show.
	 *
	 * @return array{subject: string, body: string} The preview.
	 *
	 * @throws InvalidArgumentException When the notice is unknown.
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	public function preview(string $key, string $subject, string $body, string $caseNumber): array {
		$this->standardOf(key: $key);
		$reference = trim($caseNumber);
		if ($reference === '') {
			$reference = '2026-0110';
		}

		$fill = ['{reference}' => $reference];
		foreach (self::EXAMPLES as $name => $value) {
			$fill['{' . $name . '}'] = $value;
		}

		return ['subject' => strtr($subject, $fill), 'body' => strtr($body, $fill)];
	}//end preview()

	/**
	 * The shipped Dutch row of a notice the card lists.
	 *
	 * @param string $key The notice.
	 *
	 * @return array{subject: string, body: string, placeholders: array<int, string>} The row.
	 *
	 * @throws InvalidArgumentException When the card does not list the notice.
	 */
	private function standardOf(string $key): array {
		$shipped = $this->shippedRows();
		if (isset(self::NOTICES[$key]) === false || isset($shipped[$key]) === false) {
			throw new InvalidArgumentException('Unknown notice: ' . $key);
		}

		return $shipped[$key];
	}//end standardOf()

	/**
	 * The shipped Dutch rows of the listed notices, by key.
	 *
	 * @return array<string, array{subject: string, body: string, placeholders: array<int, string>}> The rows.
	 */
	private function shippedRows(): array {
		$rows = [];
		foreach ($this->templates->shippedRows() as $row) {
			$key = (string)($row['key'] ?? '');
			if (isset(self::NOTICES[$key]) === false || ($row['language'] ?? '') !== self::LANGUAGE) {
				continue;
			}

			$rows[$key] = [
				'subject' => (string)($row['subject'] ?? ''),
				'body' => (string)($row['body'] ?? ''),
				'placeholders' => array_values(array_map('strval', (array)($row['placeholders'] ?? []))),
			];
		}

		return $rows;
	}//end shippedRows()

	/**
	 * The keys in braces the texts use that the notice does not fill.
	 *
	 * @param array<int, string> $texts   The subject and the body.
	 * @param array<int, string> $allowed The notice's keys.
	 *
	 * @return array<int, string> The unknown keys, each once.
	 */
	private function unknownKeys(array $texts, array $allowed): array {
		$used = [];
		foreach ($texts as $text) {
			preg_match_all('/\{([A-Za-z][A-Za-z0-9_-]*)\}/', $text, $matches);
			$used = array_merge($used, $matches[1]);
		}

		return array_values(array_diff(array_unique($used), $allowed));
	}//end unknownKeys()

	/**
	 * Write the Dutch row of a notice: update the register's row, or create it.
	 *
	 * @param string                                                                 $key     The notice.
	 * @param array{subject: string, body: string, placeholders: array<int, string>} $content The subject line, the text and the notice's keys.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the register is not configured.
	 */
	private function write(string $key, array $content): void {
		$store = $this->noticeStore();
		$uuid = $this->rowIdFor(rows: $this->noticeRows(store: $store, key: $key), key: $key);

		$this->saveObjectAsArrayUnscoped(
			objectService: $store['objectService'],
			write: new ObjectWrite(
				register: $store['register'],
				schema: $store['schema'],
				object: (['key' => $key, 'language' => self::LANGUAGE] + $content),
				uuid: $this->uuidOrNull(uuid: $uuid)
			)
		);
	}//end write()

	/**
	 * The object service and the register and schema the notice rows live in.
	 *
	 * @return array{objectService: object, register: string, schema: string}
	 *
	 * @throws RuntimeException When the register is not configured.
	 */
	private function noticeStore(): array {
		$objectService = $this->settings->getObjectService();
		$register = $this->settings->getConfigValue('register');
		$schema = $this->settings->getConfigValue('notice_template_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			throw new RuntimeException('The notice templates are not configured in the register.');
		}

		return ['objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end noticeStore()

	/**
	 * The stored rows of this notice's Dutch wording.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store The store.
	 * @param string                                                         $key   The notice.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function noticeRows(array $store, string $key): array {
		return $this->searchObjectsAsArraysUnscoped(
			objectService: $store['objectService'],
			register: $store['register'],
			schema: $store['schema'],
			filters: ['key' => $key, 'language' => self::LANGUAGE, '_limit' => 10]
		);
	}//end noticeRows()

	/**
	 * The id of the stored row that is this notice in Dutch, or null when there is none.
	 *
	 * @param array<int, array<string, mixed>> $rows The candidate rows.
	 * @param string                           $key  The notice.
	 *
	 * @return string|null The id ('' when the row carries none), or null.
	 */
	private function rowIdFor(array $rows, string $key): ?string {
		foreach ($rows as $row) {
			if (($row['key'] ?? '') === $key && ($row['language'] ?? '') === self::LANGUAGE) {
				return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
			}
		}

		return null;
	}//end rowIdFor()

	/**
	 * The row to update, or null to create one.
	 *
	 * @param string|null $uuid The stored row's id, '' or null when there is none.
	 *
	 * @return string|null The id, or null.
	 */
	private function uuidOrNull(?string $uuid): ?string {
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return $uuid;
	}//end uuidOrNull()

	/**
	 * One notice as list() gives it, with this wording as the current one.
	 *
	 * @param string $key     The notice.
	 * @param string $subject The current subject.
	 * @param string $body    The current text.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function entry(string $key, string $subject, string $body): array {
		$standard = $this->standardOf(key: $key);

		return [
			'key' => $key,
			'subject' => $subject,
			'body' => $body,
			'standardSubject' => $standard['subject'],
			'standardBody' => $standard['body'],
			'customised' => ($subject !== $standard['subject'] || $body !== $standard['body']),
			'placeholders' => $standard['placeholders'],
			'channels' => self::NOTICES[$key],
		];
	}//end entry()
}//end class
