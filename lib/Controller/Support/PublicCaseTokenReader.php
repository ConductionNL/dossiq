<?php

/**
 * Dossiq Public Case Token Reader.
 *
 * Resolves a public case token through OpenRegister, or answers nothing.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the case a public token names, through OpenRegister's token service.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */
class PublicCaseTokenReader {
	/**
	 * OpenRegister's public token reader.
	 */
	private const TOKEN_SERVICE_CLASS = 'OCA\\OpenRegister\\Service\\CaseTokenService';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Register ids and OpenRegister's services.
	 * @param LoggerInterface          $logger          Logger.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the token through OpenRegister, or answer nothing.
	 *
	 * @param string $token The token.
	 *
	 * @return array<string, mixed> The resolved payload, empty when it did not resolve.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
	 */
	public function resolve(string $token): array {
		$tokens = $this->settingsService->getOpenRegisterClass(class: self::TOKEN_SERVICE_CLASS);
		if ($tokens === null || method_exists($tokens, 'resolve') === false) {
			return [];
		}

		return $this->read(tokens: $tokens, token: $token);
	}//end resolve()

	/**
	 * Ask the token service, answering nothing when it throws or answers something else than a payload.
	 *
	 * @param object $tokens OpenRegister's token service.
	 * @param string $token  The token.
	 *
	 * @return array<string, mixed> The payload, empty when it did not resolve.
	 */
	private function read(object $tokens, string $token): array {
		try {
			$resolved = $tokens->resolve($token);
		} catch (Throwable $e) {
			$this->logger->debug('Dossiq: a public token did not resolve: ' . $e->getMessage());
			return [];
		}

		if (is_array($resolved) === false) {
			return [];
		}

		return $resolved;
	}//end read()
}//end class
