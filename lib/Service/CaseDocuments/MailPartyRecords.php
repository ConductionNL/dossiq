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
	 * Store the parties of one mail on a case, unless they are stored already.
	 *
	 * @param string               $caseId     The case uuid.
	 * @param string               $documentId The document record uuid of the mail.
	 * @param array<string, mixed> $mail       The mail headers: from, to, cc, date, or unreadable.
	 *
	 * @return int How many party objects were written; 0 when they were there already or nothing could be written.
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	public function record(string $caseId, string $documentId, array $mail): int {
		$objectService = $this->settingsService->getObjectService();
		$schema = $this->settingsService->getConfigValue(self::SCHEMA_KEY);
		$register = $this->settingsService->getConfigValue('register');
		if ($objectService === null || $schema === '' || $register === '' || $caseId === '' || $documentId === '') {
			return 0;
		}

		$rows = self::rowsOf(caseId: $caseId, documentId: $documentId, mail: $mail);
		if ($rows === []) {
			return 0;
		}

		try {
			$existing = $this->searchObjectsAsArrays(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				filters: ['case' => $caseId, 'document' => $documentId, '_limit' => 1],
			);
			if ($existing !== []) {
				return 0;
			}

			$target = new ObjectFindTarget(register: $register, schema: $schema);
			foreach ($rows as $row) {
				$objectService->saveObject(object: $row, options: new ObjectSaveOptions(target: $target));
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the parties of a mail could not be written to the register',
				['app' => AppIdentity::APP_ID, 'case' => $caseId, 'document' => $documentId, 'exception' => $e->getMessage()]
			);
			return 0;
		}//end try

		return count($rows);
	}//end record()

	/**
	 * The party objects of one mail: the sender, each recipient and each copied
	 * address once, or a single unreadable mark.
	 *
	 * @param string               $caseId     The case uuid.
	 * @param string               $documentId The document record uuid.
	 * @param array<string, mixed> $mail       The mail headers.
	 *
	 * @return list<array<string, string>> The objects to store; [] when the mail names nobody.
	 *
	 * @spec openspec/changes/mail-parties-in-register/specs/woo-review-reports/spec.md#requirement-the-parties-of-collected-mail-are-register-objects-req-wrr-005
	 */
	public static function rowsOf(string $caseId, string $documentId, array $mail): array {
		$base = ['case' => $caseId, 'document' => $documentId, 'sentAt' => self::text(value: ($mail['date'] ?? ''))];
		if (($mail['unreadable'] ?? false) === true) {
			return [$base + ['role' => 'unreadable', 'address' => '', 'domain' => '']];
		}

		$rows = [];
		$recipients = self::addresses(value: ($mail['to'] ?? []));
		// An address both addressed and copied is one recipient of this mail, so it is stored once.
		$copied = array_values(array_diff(self::addresses(value: ($mail['cc'] ?? [])), $recipients));
		$roles = ['sender' => self::addresses(value: ($mail['from'] ?? '')), 'recipient' => $recipients, 'copied' => $copied];
		foreach ($roles as $role => $addresses) {
			foreach ($addresses as $address) {
				$rows[] = $base + ['role' => $role, 'address' => $address, 'domain' => self::domainOf(address: $address)];
			}
		}

		return $rows;
	}//end rowsOf()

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
