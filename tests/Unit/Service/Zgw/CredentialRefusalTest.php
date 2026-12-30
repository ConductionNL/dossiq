<?php

/**
 * Credential Refusal Test
 *
 * The text a refused ZGW credential answers with: the kind of credential that
 * failed and why, an expired token said as such, and every other token refusal
 * said only as not valid, so the answer never tells which issuers exist.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\CredentialRefusal;
use OCA\Dossiq\Service\ZgwAuthValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(\OCA\Dossiq\Service\Zgw\CredentialRefusal::class)]
class CredentialRefusalTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'expired token' => ['The token has expired', 'The token has expired.'],
			'expired, in OpenRegister\'s words' => ['Token expired at 12:00', 'The token has expired.'],
			'bad signature' => ['The token does not match the shared secret', 'The token is not valid.'],
			'unknown issuer' => ['Unknown issuer', 'The token is not valid.'],
			'no issuer' => ['No issuer mentioned', 'The token is not valid.'],
			'unknown key' => ['Unknown API key', 'The API key is not known.'],
			'untrusted proxy' => ['Untrusted certificate header', 'The certificate header does not come from a trusted proxy.'],
			'unknown certificate' => ['Unknown certificate', 'The certificate is not known.'],
			'other scheme' => ['Unsupported authorization scheme', 'The authorization scheme is not supported.'],
			'no consumers' => ['Authorization service is unavailable', 'The authorization service is unavailable.'],
		];
	}

	/**
	 * A refusal names the kind of credential and never which issuers exist.
	 *
	 * @param string $raised   The message the resolver or validator raised.
	 * @param string $answered The text the caller is answered with.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testARefusalNamesTheCredentialKindAndNeverWhichIssuersExist(string $raised, string $answered): void {
		$failure = new ZgwAuthValidationException(message: $raised);
		$this->assertSame(expected: $answered, actual: (new CredentialRefusal())->messageFor(failure: $failure));
	}

	/**
	 * Any throwable is read by its message, an empty one as a token not valid.
	 *
	 * @return void
	 */
	public function testAnyThrowableIsReadByItsMessage(): void {
		$refusal = new CredentialRefusal();
		$this->assertSame(expected: 'The API key is not known.', actual: $refusal->messageFor(failure: new RuntimeException(message: 'Unknown API key')));
		$this->assertSame(expected: 'The token is not valid.', actual: $refusal->messageFor(failure: new RuntimeException(message: '')));
	}
}
