<?php

/**
 * Withdraw a consent recorded on a case.
 *
 * The board DqSociaalDomein draws "Intrekken" on every valid row of the case's
 * consents and on the side card. A withdrawal ends the consent today: it sets
 * `withdrawn` and moves `validTo` to today when it ran later or not at all, so
 * the row reads "ingetrokken op <date>" and CaseTransferConsentGate refuses the
 * next share with that party. Nothing else on the consent changes.
 *
 * The consent is read and written as the signed-in user, so OpenRegister's
 * RBAC decides who may withdraw: a read or write it refuses is FORBIDDEN. A
 * consent of another case answers as not found, the same as one that does
 * not exist.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Consent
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
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consent;

use DateTimeImmutable;
use OCA\Dossiq\Service\Custody\DossierRegister;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Throwable;

/**
 * Ends a consent on a case today.
 *
 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */
class ConsentWithdrawal {
	use SearchesObjects;

	/**
	 * The consent was withdrawn (or already was).
	 */
	public const WITHDRAWN = 'withdrawn';

	/**
	 * No consent with this id on this case, for this user.
	 */
	public const NOT_FOUND = 'not-found';

	/**
	 * The consent says it cannot be withdrawn (`withdrawalPossible: false`).
	 */
	public const NOT_WITHDRAWABLE = 'not-withdrawable';

	/**
	 * OpenRegister refused this user the read or the write of the consent.
	 */
	public const FORBIDDEN = 'forbidden';

	/**
	 * The exception OpenRegister refuses a read or a write with.
	 */
	private const NOT_AUTHORIZED = 'OCA\\OpenRegister\\Exception\\NotAuthorizedException';

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
	}//end __construct()

	/**
	 * Withdraw one consent of one case.
	 *
	 * @param string $caseId The case the consent must belong to.
	 * @param string $consentId The consent.
	 * @param DateTimeImmutable|null $today The day the withdrawal takes effect; today when null.
	 *
	 * @return array{outcome: string, consent: array<string, mixed>|null} The outcome and the consent as stored.
	 *
	 * @throws \RuntimeException When OpenRegister or the consent schema is not configured.
	 *
	 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
	 */
	public function withdraw(string $caseId, string $consentId, ?DateTimeImmutable $today = null): array {
		$caseId = trim($caseId);
		$consentId = trim($consentId);
		if ($caseId === '' || $consentId === '') {
			return ['outcome' => self::NOT_FOUND, 'consent' => null];
		}

		$register = new DossierRegister(settingsService: $this->settingsService);
		[$objectService, $registerId] = $register->context();
		$schema = $register->schema(key: 'consent_schema');

		try {
			$consent = $this->findObjectAsArray(objectService: $objectService, register: $registerId, schema: $schema, id: $consentId);
		} catch (Throwable $e) {
			if ($this->isRefusal(error: $e) === true) {
				return ['outcome' => self::FORBIDDEN, 'consent' => null];
			}

			$consent = null;
		}

		if ($consent === null || trim((string)($consent['caseId'] ?? '')) !== $caseId) {
			return ['outcome' => self::NOT_FOUND, 'consent' => null];
		}

		$changes = $this->changesFor(consent: $consent, today: ($today ?? new DateTimeImmutable('today'))->format('Y-m-d'));
		if ($changes === null) {
			return ['outcome' => self::NOT_WITHDRAWABLE, 'consent' => $consent];
		}

		if ($changes === []) {
			return ['outcome' => self::WITHDRAWN, 'consent' => $consent];
		}

		try {
			$stored = $this->patchObjectAsArray(objectService: $objectService, register: $registerId, schema: $schema, id: $consentId, changes: $changes);
		} catch (Throwable $e) {
			if ($this->isRefusal(error: $e) === true) {
				return ['outcome' => self::FORBIDDEN, 'consent' => null];
			}

			throw $e;
		}

		return ['outcome' => self::WITHDRAWN, 'consent' => ($stored ?? array_replace($consent, $changes))];
	}//end withdraw()

	/**
	 * Whether OpenRegister refused this user: its NotAuthorizedException, or a failure carrying 403.
	 *
	 * @param Throwable $error The failure.
	 *
	 * @return bool
	 */
	private function isRefusal(Throwable $error): bool {
		return is_a($error, self::NOT_AUTHORIZED) === true || $error->getCode() === 403;
	}//end isRefusal()

	/**
	 * The fields a withdrawal writes: none when it already is, null when it may not be.
	 *
	 * @param array<string, mixed> $consent The stored consent.
	 * @param string $today Today, `YYYY-MM-DD`.
	 *
	 * @return array<string, mixed>|null The changes.
	 *
	 * @spec openspec/changes/social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
	 */
	public function changesFor(array $consent, string $today): ?array {
		if (($consent['withdrawn'] ?? false) === true) {
			return [];
		}

		if (($consent['withdrawalPossible'] ?? true) === false) {
			return null;
		}

		$changes = ['withdrawn' => true];
		$until = substr(trim((string)($consent['validTo'] ?? '')), 0, 10);
		if ($until === '' || $until > $today) {
			$changes['validTo'] = $today;
		}

		return $changes;
	}//end changesFor()
}//end class
