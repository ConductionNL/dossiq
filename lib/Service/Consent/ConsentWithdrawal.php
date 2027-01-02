<?php

/**
 * Withdraw a consent recorded on a case.
 *
 * The board DqSocialDomain draws "Intrekken" on every valid row of the case's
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
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Consent;

use DateTimeImmutable;
use OCA\Dossiq\Service\Custody\DossierRegisters;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Ends a consent on a case today.
 *
 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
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
	 * @param LoggerInterface $logger Where a write that failed for another reason is noted.
	 * @param IUserSession|null $userSession The signed-in user, for withdrawForCurrentUser().
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * Withdraw one consent of one case for the user signed in to this request.
	 *
	 * Without a signed-in user the outcome is FORBIDDEN.
	 *
	 * @param string $caseId The case the consent must belong to.
	 * @param string $consentId The consent.
	 *
	 * @return array{outcome: string, consent: array<string, mixed>|null} The outcome and the consent as stored.
	 *
	 * @throws \RuntimeException When OpenRegister or the consent schema is not configured.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
	 */
	public function withdrawForCurrentUser(string $caseId, string $consentId): array {
		$userId = (string)$this->userSession?->getUser()?->getUID();

		return $this->withdraw(caseId: $caseId, consentId: $consentId, userId: $userId);
	}//end withdrawForCurrentUser()

	/**
	 * Withdraw one consent of one case, for the signed-in user.
	 *
	 * @param string $caseId The case the consent must belong to.
	 * @param string $consentId The consent.
	 * @param string $userId The signed-in user the consent is read and written for; empty is refused.
	 * @param DateTimeImmutable|null $today The day the withdrawal takes effect; today when null.
	 *
	 * @return array{outcome: string, consent: array<string, mixed>|null} The outcome and the consent as stored.
	 *
	 * @throws \RuntimeException When OpenRegister or the consent schema is not configured.
	 *
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
	 */
	public function withdraw(string $caseId, string $consentId, string $userId, ?DateTimeImmutable $today = null): array {
		$caseId    = trim($caseId);
		$consentId = trim($consentId);
		$refusal   = self::refusedInput(ids: [$caseId, $consentId], userId: $userId);
		if ($refusal !== null) {
			return $refusal;
		}

		$store = $this->storeFor(consentId: $consentId);
		$read  = $this->read(store: $store, caseId: $caseId);
		if ($read['outcome'] !== self::WITHDRAWN) {
			return $read;
		}

		$consent = $read['consent'];
		$changes = $this->changesFor(consent: $consent, today: self::dayOf(today: $today));
		if ($changes === null || $changes === []) {
			return self::unchanged(consent: $consent, changes: $changes);
		}

		return $this->write(store: $store, consent: $consent, changes: $changes, userId: $userId);
	}//end withdraw()

	/**
	 * Why a withdrawal is refused before anything is read: no signed-in user, or no case or consent id.
	 *
	 * @param array<int, string> $ids    The trimmed case and consent ids.
	 * @param string             $userId The signed-in user.
	 *
	 * @return array{outcome: string, consent: null}|null FORBIDDEN, NOT_FOUND, or null to go on.
	 */
	private static function refusedInput(array $ids, string $userId): ?array {
		if (trim($userId) === '') {
			return ['outcome' => self::FORBIDDEN, 'consent' => null];
		}

		if (in_array('', $ids, true) === true) {
			return ['outcome' => self::NOT_FOUND, 'consent' => null];
		}

		return null;
	}//end refusedInput()

	/**
	 * The object service, register, consent schema and consent id the read and the write use.
	 *
	 * @param string $consentId The consent.
	 *
	 * @return array{0: object, 1: string, 2: string, 3: string} The store.
	 *
	 * @throws \RuntimeException When OpenRegister or the consent schema is not configured.
	 */
	private function storeFor(string $consentId): array {
		$register = DossierRegisters::over(settingsService: $this->settingsService);
		[$objectService, $registerId] = $register->context();

		return [$objectService, $registerId, $register->schema(key: 'consent_schema'), $consentId];
	}//end storeFor()

	/**
	 * The day a withdrawal takes effect, `YYYY-MM-DD`.
	 *
	 * @param DateTimeImmutable|null $today The day; today when null.
	 *
	 * @return string The date.
	 */
	private static function dayOf(?DateTimeImmutable $today): string {
		return ($today ?? new DateTimeImmutable('today'))->format('Y-m-d');
	}//end dayOf()

	/**
	 * The outcome when nothing is written: already withdrawn, or not withdrawable.
	 *
	 * @param array<string, mixed>      $consent The consent as read.
	 * @param array<string, mixed>|null $changes [] when it already is withdrawn, null when it may not be.
	 *
	 * @return array{outcome: string, consent: array<string, mixed>} The outcome and the consent.
	 */
	private static function unchanged(array $consent, ?array $changes): array {
		if ($changes === null) {
			return ['outcome' => self::NOT_WITHDRAWABLE, 'consent' => $consent];
		}

		return ['outcome' => self::WITHDRAWN, 'consent' => $consent];
	}//end unchanged()

	/**
	 * Read the consent as the caller, when it is one of this case.
	 *
	 * @param array{0: object, 1: string, 2: string, 3: string} $store The object service, register, schema and consent id.
	 * @param string $caseId The case.
	 *
	 * @return array{outcome: string, consent: array<string, mixed>|null} WITHDRAWN (read, go on), NOT_FOUND or FORBIDDEN.
	 */
	private function read(array $store, string $caseId): array {
		[$objectService, $register, $schema, $consentId] = $store;
		try {
			$consent = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $consentId);
		} catch (Throwable $e) {
			if ($this->isRefusal(error: $e) === true) {
				return ['outcome' => self::FORBIDDEN, 'consent' => null];
			}

			$consent = null;
		}

		if ($consent === null || trim((string)($consent['caseId'] ?? '')) !== $caseId) {
			return ['outcome' => self::NOT_FOUND, 'consent' => null];
		}

		return ['outcome' => self::WITHDRAWN, 'consent' => $consent];
	}//end read()

	/**
	 * Write the withdrawal as the caller.
	 *
	 * @param array{0: object, 1: string, 2: string, 3: string} $store The object service, register, schema and consent id.
	 * @param array<string, mixed> $consent The consent as read.
	 * @param array<string, mixed> $changes The fields to write.
	 * @param string $userId The caller, for the log.
	 *
	 * @return array{outcome: string, consent: array<string, mixed>|null} WITHDRAWN or FORBIDDEN.
	 *
	 * @throws Throwable When OpenRegister fails for another reason than a refusal.
	 */
	private function write(array $store, array $consent, array $changes, string $userId): array {
		[$objectService, $register, $schema, $consentId] = $store;
		try {
			$stored = $this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $consentId, changes: $changes);
		} catch (Throwable $e) {
			if ($this->isRefusal(error: $e) === true) {
				return ['outcome' => self::FORBIDDEN, 'consent' => null];
			}

			$this->logger->error(
				'Dossiq: a consent could not be withdrawn',
				['consentId' => $consentId, 'userId' => $userId, 'exception' => $e->getMessage()]
			);
			throw $e;
		}

		return ['outcome' => self::WITHDRAWN, 'consent' => ($stored ?? array_replace($consent, $changes))];
	}//end write()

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
	 * @spec openspec/changes/archive/2026-12-03-social-domain-consent-and-safeguards/specs/dossiq-sociaal-domein-avg-consent/spec.md#requirement-consent-is-recorded-and-revoked-on-the-case-req-sdc-consent-01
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
