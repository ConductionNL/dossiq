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

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the parties of a collected mail into the register, one `mailParty` object per party and role.
 *
 * Only the header addresses, their domain and the Date header are copied: the
 * body, the attachments and every other header stay where they are, so no
 * secret a mail might carry reaches these objects. A mail whose parties are
 * already in the register is left alone, which makes every write idempotent.
 *
 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
 */
class MailPartyRecords {

	use SearchesObjects;

	/**
	 * Configuration key of the mailParty schema.
	 */
	public const SCHEMA_KEY = 'mail_party_schema';

	/**
	 * Stored parties read per page when checking which of a mail's parties exist.
	 */
	private const PAGE_SIZE = 200;

	/**
	 * Most pages read for one mail, so a store that ignores the offset cannot loop for ever.
	 */
	private const MAX_PAGES = 50;

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService OpenRegister access and the configured register and schema.
	 * @param LoggerInterface          $logger          Where a failed write is reported.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Store the parties of one mail on a case that are not stored yet.
	 *
	 * A party already stored (same role and address) is skipped, so a write that
	 * failed part-way is completed by the next call and nothing is stored twice.
	 *
	 * @param array{0: string, 1: string} $document The case uuid and the document record uuid of the mail.
	 * @param array<string, mixed>        $mail     The mail headers: from, to, cc, date, or unreadable.
	 *
	 * @return int How many party objects were written; 0 when all were there already or nothing could be written.
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	public function record(array $document, array $mail): int {
		try {
			return $this->recordOrThrow(document: $document, mail: $mail);
		} catch (Throwable $e) {
			return $this->failed(document: $document, error: $e);
		}
	}//end record()

	/**
	 * Store the parties of one mail like record(), but let a failed write surface.
	 *
	 * For a caller that must know a write failed, such as the repair step that
	 * leaves its done key unset so the next run carries what is missing.
	 *
	 * @param array{0: string, 1: string} $document The case uuid and the document record uuid of the mail.
	 * @param array<string, mixed>        $mail     The mail headers: from, to, cc, date, or unreadable.
	 *
	 * @return int How many party objects were written; 0 when all were there already or nothing can be written.
	 *
	 * @throws Throwable When the search or a save fails.
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	public function recordOrThrow(array $document, array $mail): int {
		$rows = self::rowsOf(document: $document, mail: $mail);
		if ($rows === [] || in_array('', $document, true) === true) {
			return 0;
		}

		$store = $this->store();
		if ($store === null) {
			return 0;
		}

		return $this->saveMissing(store: $store, rows: $rows);
	}//end recordOrThrow()

	/**
	 * Report a write that failed; nothing was completed.
	 *
	 * @param array{0: string, 1: string} $document The case uuid and the document record uuid.
	 * @param Throwable                   $error    What went wrong.
	 *
	 * @return int Always 0.
	 */
	private function failed(array $document, Throwable $error): int {
		$this->logger->warning(
			'Dossiq: the parties of a mail could not be written to the register',
			['app' => AppIdentity::APP_ID, 'case' => $document[0], 'document' => $document[1], 'exception' => $error->getMessage()]
		);

		return 0;
	}//end failed()

	/**
	 * Where the parties live, or null when OpenRegister or the schema is not configured.
	 *
	 * @return array{objectService: object, register: string, schema: string}|null
	 */
	private function store(): ?array {
		$store = [
			'objectService' => $this->settingsService->getObjectService(),
			'register' => $this->settingsService->getConfigValue('register'),
			'schema' => $this->settingsService->getConfigValue(self::SCHEMA_KEY),
		];
		if ($store['objectService'] === null || $store['register'] === '' || $store['schema'] === '') {
			return null;
		}

		return $store;
	}//end store()

	/**
	 * Save the rows whose role and address are not stored for this mail yet.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store Where the parties live.
	 * @param list<array<string, string>>                                     $rows  The parties of one mail.
	 *
	 * @return int How many rows were saved.
	 */
	private function saveMissing(array $store, array $rows): int {
		$stored = $this->storedKeys(store: $store, case: $rows[0]['case'], document: $rows[0]['document']);
		$target = new ObjectFindTarget(register: $store['register'], schema: $store['schema']);
		$saved = 0;
		foreach ($rows as $row) {
			if (in_array(self::keyOf(row: $row), $stored, true) === false) {
				$store['objectService']->saveObject(object: $row, options: new ObjectSaveOptions(target: $target));
				$saved++;
			}
		}

		return $saved;
	}//end saveMissing()

	/**
	 * The role and address keys of the parties already stored for one mail, read page by page.
	 *
	 * @param array{objectService: object, register: string, schema: string} $store    Where the parties live.
	 * @param string                                                          $case     The case uuid.
	 * @param string                                                          $document The document record uuid.
	 *
	 * @return list<string> The keys.
	 */
	private function storedKeys(array $store, string $case, string $document): array {
		$keys = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			$filters = ['case' => $case, 'document' => $document, '_limit' => self::PAGE_SIZE, '_offset' => ($page * self::PAGE_SIZE)];
			$found = $this->searchStoreAsArrays(store: $store, filters: $filters);
			$keys = array_merge($keys, array_map(self::keyOf(...), $found));
			if (count($found) < self::PAGE_SIZE) {
				break;
			}
		}

		return $keys;
	}//end storedKeys()

	/**
	 * What makes a party unique within one mail: its role and address.
	 *
	 * @param array<string, mixed> $row A party object.
	 *
	 * @return string The key.
	 */
	private static function keyOf(array $row): string {
		return self::text(value: ($row['role'] ?? '')) . '|' . self::text(value: ($row['address'] ?? ''));
	}//end keyOf()

	/**
	 * The party objects of one mail: the sender, each recipient and each copied
	 * address once (an address both addressed and copied counts as a recipient), or a single unreadable mark.
	 *
	 * @param array{0: string, 1: string} $document The case uuid and the document record uuid.
	 * @param array<string, mixed>        $mail     The mail headers.
	 *
	 * @return list<array<string, string>> The objects to store; [] when the mail names nobody.
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	public static function rowsOf(array $document, array $mail): array {
		$base = ['case' => $document[0], 'document' => $document[1], 'sentAt' => self::text(value: ($mail['date'] ?? ''))];
		$rows = [];
		foreach (self::partiesOf(mail: $mail) as [$role, $address]) {
			$rows[] = $base + ['role' => $role, 'address' => $address, 'domain' => self::domainOf(address: $address)];
		}

		return $rows;
	}//end rowsOf()

	/**
	 * The role and address of each party of a mail.
	 *
	 * @param array<string, mixed> $mail The mail headers.
	 *
	 * @return list<array{0: string, 1: string}> Role and address pairs.
	 */
	private static function partiesOf(array $mail): array {
		if (($mail['unreadable'] ?? false) === true) {
			return [['unreadable', '']];
		}

		$recipients = self::addresses(value: ($mail['to'] ?? []));
		// An address both addressed and copied is one recipient of this mail, so it is stored once.
		$copied = array_values(array_diff(self::addresses(value: ($mail['cc'] ?? [])), $recipients));
		$parties = [];
		foreach (['sender' => self::addresses(value: ($mail['from'] ?? '')), 'recipient' => $recipients, 'copied' => $copied] as $role => $addresses) {
			foreach ($addresses as $address) {
				$parties[] = [$role, $address];
			}
		}

		return $parties;
	}//end partiesOf()

	/**
	 * The distinct non-empty addresses of a header value, in lower case.
	 *
	 * @param mixed $value One address or a list of them.
	 *
	 * @return list<string> The addresses.
	 */
	private static function addresses(mixed $value): array {
		$list = [];
		foreach ((array)$value as $address) {
			$address = strtolower(self::text(value: $address));
			if ($address !== '' && in_array($address, $list, true) === false) {
				$list[] = $address;
			}
		}

		return $list;
	}//end addresses()

	/**
	 * The domain of an address, after its last @; '' when it has none.
	 *
	 * @param string $address The address.
	 *
	 * @return string The domain.
	 */
	private static function domainOf(string $address): string {
		$atSign = strrpos($address, '@');
		if ($atSign === false) {
			return '';
		}

		return substr($address, ($atSign + 1));
	}//end domainOf()

	/**
	 * A scalar as trimmed text; anything else as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The text.
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === true) {
			return trim((string)$value);
		}

		return '';
	}//end text()
}//end class
