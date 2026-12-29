<?php

/**
 * Dossiq mail header reader
 *
 * Reads the header fields of a collected e-mail into the shape
 * `provenance.mail` stores (REQ-WRR-003): sender, recipients, cc, date and
 * message id, addresses lower-cased. It works for a document collected onto
 * any case type; nothing in it knows which procedure the case follows.
 *
 * The parse itself is OpenRegister's (`TextExtractionService::parseEmlStructured`,
 * which owns the MIME parser). This class only decides what is a mail, turns
 * the parsed headers into bare addresses, and marks a mail whose headers
 * cannot be read as `unreadable` so a report counts it instead of leaving it out.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use DateTimeInterface;
use OCA\Dossiq\Kernel\AppIdentity;
use OCP\Files\File;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns a collected mail file into its `provenance.mail` fields.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
 */
class MailHeaderReader {

	/**
	 * OpenRegister's text extraction service, which parses an `.eml`.
	 */
	private const EXTRACTION = 'OCA\OpenRegister\Files\Service\TextExtractionService';

	/**
	 * File extensions that are a mail, lower-case.
	 */
	private const MAIL_EXTENSIONS = ['eml', 'msg'];

	/**
	 * MIME types that are a mail.
	 */
	private const MAIL_TYPES = ['message/rfc822', 'application/vnd.ms-outlook'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's extraction service by name.
	 * @param LoggerInterface    $logger    Logs a parse failure, without header content.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a file is an e-mail, by its extension or MIME type.
	 *
	 * @param string $fileName The file name.
	 * @param string $mimeType The MIME type, '' when unknown.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
	 */
	public function isMail(string $fileName, string $mimeType = ''): bool {
		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		if (in_array($extension, self::MAIL_EXTENSIONS, true) === true) {
			return true;
		}

		return in_array(strtolower(trim($mimeType)), self::MAIL_TYPES, true);
	}//end isMail()

	/**
	 * The header fields of a mail file, as `provenance.mail` stores them.
	 *
	 * An `.msg` is Outlook's binary format, which the parser does not read, so
	 * it answers unreadable, as does a mail whose headers name no sender.
	 *
	 * @param File $file The mail file.
	 *
	 * @return array<string, mixed> `{from, to, cc, date?, messageId}`, or `{unreadable: true}`.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
	 */
	public function read(File $file): array {
		$unreadable = ['unreadable' => true];
		if (strtolower(pathinfo($file->getName(), PATHINFO_EXTENSION)) === 'msg') {
			return $unreadable;
		}

		try {
			$headers = $this->parsedHeaders(file: $file);
		} catch (Throwable $e) {
			// A mail the parser refuses is still collected, marked unreadable (REQ-WRR-003).
			// The parser's message can carry header fragments; log only its class.
			$this->logUnreadable(file: $file, error: $e);
			return $unreadable;
		}

		return $this->mailOf(headers: $headers);
	}//end read()

	/**
	 * Log that a collected mail's headers could not be read.
	 *
	 * @param File $file The mail file.
	 * @param Throwable $error Why the parser refused it.
	 *
	 * @return void
	 */
	private function logUnreadable(File $file, Throwable $error): void {
		$this->logger->info(
			'Dossiq: the headers of a collected mail could not be read, so it is marked unreadable',
			['app' => AppIdentity::APP_ID, 'fileId' => $file->getId(), 'error' => get_class($error)]
		);
	}//end logUnreadable()

	/**
	 * The header fields as `provenance.mail` stores them, or unreadable when they name no sender.
	 *
	 * @param array<string, mixed> $headers The parsed headers.
	 *
	 * @return array<string, mixed> `{from, to, cc, date?, messageId}`, or `{unreadable: true}`.
	 */
	private function mailOf(array $headers): array {
		$from = $this->addresses(value: ($headers['from'] ?? null));
		if ($from === []) {
			return ['unreadable' => true];
		}

		$mail = [
			'from' => $from[0],
			'to' => $this->addresses(value: ($headers['to'] ?? null)),
			'cc' => $this->addresses(value: ($headers['cc'] ?? null)),
			'messageId' => trim((string)($headers['messageId'] ?? ''), " \t<>"),
		];

		return $this->withDate(mail: $mail, headers: $headers);
	}//end mailOf()

	/**
	 * The mail with its date added when the headers carry one.
	 *
	 * @param array<string, mixed> $mail The header fields read so far.
	 * @param array<string, mixed> $headers The parsed headers.
	 *
	 * @return array<string, mixed> The header fields.
	 */
	private function withDate(array $mail, array $headers): array {
		$date = ($headers['date'] ?? null);
		if ($date instanceof DateTimeInterface) {
			$mail['date'] = $date->format(DateTimeInterface::ATOM);
		}

		return $mail;
	}//end withDate()

	/**
	 * The headers OpenRegister parsed from the file; empty when OpenRegister offers no parser.
	 *
	 * @param File $file The mail file.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Throwable When the parser cannot read the file.
	 */
	private function parsedHeaders(File $file): array {
		if ($this->container->has(self::EXTRACTION) === false) {
			return [];
		}

		$extraction = $this->container->get(self::EXTRACTION);
		if (is_object($extraction) === false || method_exists($extraction, 'parseEmlStructured') === false) {
			return [];
		}

		$headers = ($extraction->parseEmlStructured($file)->headers ?? null);
		if (is_array($headers) === false) {
			return [];
		}

		return $headers;
	}//end parsedHeaders()

	/**
	 * Bare, lower-cased addresses from a header value or a list of them.
	 *
	 * `"Jansen, A." <A.Jansen@Gemeente.nl>` becomes `a.jansen@gemeente.nl`; a
	 * token holding no address is left out.
	 *
	 * @param mixed $value One header value or a list of address tokens.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
	 */
	private function addresses(mixed $value): array {
		$addresses = [];
		foreach ($this->tokensOf(value: $value) as $token) {
			$address = $this->bareAddress(token: $token);
			if ($address !== '') {
				$addresses[] = $address;
			}
		}

		return array_values(array_unique($addresses));
	}//end addresses()

	/**
	 * The string tokens of a header value or a list of them.
	 *
	 * @param mixed $value One header value or a list of address tokens.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
	 */
	private function tokensOf(mixed $value): array {
		if (is_string($value) === true) {
			return [$value];
		}

		if (is_array($value) === false) {
			return [];
		}

		return array_values(array_filter($value, 'is_string'));
	}//end tokensOf()

	/**
	 * The bare, lower-cased address in one token, or '' when it holds none.
	 *
	 * @param string $token An address token, `"Name" <address>` or a bare address.
	 *
	 * @return string The address, or ''.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-collected-mail-keeps-its-header-fields-req-wrr-003
	 */
	private function bareAddress(string $token): string {
		$address = $token;
		if (preg_match('/<([^<>]+)>/', $token, $match) === 1) {
			$address = $match[1];
		}

		$address = strtolower(trim($address));
		if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
			return '';
		}

		return $address;
	}//end bareAddress()
}//end class
