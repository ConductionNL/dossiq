<?php

/**
 * Dossiq Terugvordering Service.
 *
 * Clawback (terugvordering) management for over-disbursed advances under
 * AWB 4:57. Owns clawback-case creation on vaststelling, betaaltermijn /
 * bezwaartermijn binding, payment recording, and invorderingsrente accrual
 * per AWB 4:97. The rente and termijn math are pure and fully unit-tested;
 * persistence delegates to OpenRegister via SettingsService.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Grant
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Grant;

use DateInterval;
use DateTimeImmutable;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Term\DayCount;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\Support\ObjectWrite;
use OCP\AppFramework\OCS\OCSBadRequestException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Clawback lifecycle and invorderingsrente service.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
 */
class TerugvorderingService {

	use SearchesObjects;

	/**
	 * Default bezwaartermijn (objection window) in weeks (AWB 6:7).
	 */
	public const BEZWAARTERMIJN_WEKEN = 6;

	/**
	 * Default betaaltermijn (payment window) in weeks.
	 */
	public const BETAALTERMIJN_WEKEN = 4;

	/**
	 * Statutory invorderingsrente, annual fraction (wettelijke rente,
	 * AWB 4:97). Expressed as a fraction (0.06 == 6 % p/a).
	 */
	public const WETTELIJKE_RENTE_FRACTIE = 0.06;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Schema/register bridge.
	 * @param LoggerInterface $logger Logger.
	 * @param TermTimerService|null $timerService The engine calendar bridge; a
	 *        statutory term end lands on a day the administered calendar works.
	 * @param DayCount $days Counts the days between two moments.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?TermTimerService $timerService = null,
		private readonly DayCount $days = new DayCount(),
	) {
	}//end __construct()

	/**
	 * Compute the bezwaartermijn end date from a publication date.
	 *
	 * @param DateTimeImmutable $publication The publication date.
	 *
	 * @return DateTimeImmutable The bezwaartermijn end, on a working day.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function computeBezwaartermijn(DateTimeImmutable $publication): DateTimeImmutable {
		$end = $publication->add(new DateInterval('P' . (self::BEZWAARTERMIJN_WEKEN * 7) . 'D'));

		return ($this->timerService?->rollTermEndFor(date: $end) ?? $end);
	}//end computeBezwaartermijn()

	/**
	 * Compute the betaaltermijn end date from a publication date.
	 *
	 * @param DateTimeImmutable $publication The publication date.
	 *
	 * @return DateTimeImmutable The betaaltermijn end, on a working day.
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	public function computeBetaaltermijn(DateTimeImmutable $publication): DateTimeImmutable {
		$end = $publication->add(new DateInterval('P' . (self::BETAALTERMIJN_WEKEN * 7) . 'D'));

		return ($this->timerService?->rollTermEndFor(date: $end) ?? $end);
	}//end computeBetaaltermijn()

	/**
	 * Compute the invorderingsrente accrued on an unpaid clawback amount
	 * between two dates (AWB 4:97). Returns 0.0 when the end date is on or
	 * before the start date. The result is rounded to whole eurocents.
	 *
	 * @param float $openstaandBedrag The outstanding amount.
	 * @param DateTimeImmutable $from Accrual start (original payment date).
	 * @param DateTimeImmutable $tot Accrual end.
	 * @param float|null $yearFaction Annual rate fraction; defaults to the wettelijke rente.
	 *
	 * @return float The accrued rente in EUR.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
	 */
	public function computeInvorderingsrente(
		float $openstaandBedrag,
		DateTimeImmutable $from,
		DateTimeImmutable $tot,
		?float $yearFaction = null,
	): float {
		if ($openstaandBedrag <= 0.0 || $tot <= $from) {
			return 0.0;
		}

		$yearFaction = ($yearFaction ?? self::WETTELIJKE_RENTE_FRACTIE);
		$days = $this->days->between(from: $from, to: $tot);
		$rente = ($openstaandBedrag * $yearFaction * ((float)$days / 365.0));

		return round($rente, 2);
	}//end computeInvorderingsrente()

	/**
	 * Determine the clawback status after a (partial) payment is recorded.
	 *
	 * @param float $amount The total amount owed.
	 * @param float $paid The cumulative amount paid.
	 *
	 * @return string The resulting status.
	 *
	 * @spec openspec/changes/archive/2026-06-13-subsidieverlening-keten/specs.md
	 */
	public function statusAfterPayment(float $amount, float $paid): string {
		if ($paid <= 0.0) {
			return 'opgelegd';
		}

		if (($amount - $paid) < 0.01) {
			return 'paid';
		}

		return 'gedeeltelijk_paid';
	}//end statusAfterPayment()

	/**
	 * Open a clawback case for an overpayment (REQ-SUB-005). The case is
	 * created in status "draft" and requires manager approval before it
	 * may be published — never auto-published.
	 *
	 * @param string $uitvoeringId The execution id.
	 * @param float $amount The overpayment to recover.
	 * @param DateTimeImmutable|null $publication Publication date (clock injection).
	 *
	 * @return array<string, mixed> The created clawback record.
	 *
	 * @throws OCSBadRequestException When the amount is non-positive or persistence fails.
	 *
	 * @spec openspec/specs/subsidieverlening-keten/spec.md#requirement-req-sub-005-vaststelling-with-optional-terugvordering
	 */
	public function createClawbackCase(string $uitvoeringId, float $amount, ?DateTimeImmutable $publication = null): array {
		if ($amount <= 0.0) {
			throw new OCSBadRequestException('Terugvorderingsbedrag moet positief zijn');
		}

		$store = $this->resolve();

		$record = ['subsidieuitvoering' => $uitvoeringId, 'amount' => round($amount, 2)];
		$record += $this->clawbackTerms(publication: ($publication ?? new DateTimeImmutable()));

		return $this->saveClawback(store: $store, record: $record);
	}//end createClawbackCase()

	/**
	 * Impose a recovery the settlement proposed: the manager approves the draft.
	 *
	 * The recovery becomes `opgelegd` with `managerGoedgekeurd` set, and its
	 * objection and payment terms run from the day it is imposed, because that
	 * is the day the decision reaches the grantee. Only a draft can be imposed.
	 *
	 * @param string                 $recoveryId The terugvordering id.
	 * @param DateTimeImmutable|null $imposedOn  The day it is imposed (clock injection).
	 *
	 * @return array<string, mixed> The imposed recovery.
	 *
	 * @throws OCSBadRequestException When the recovery is unknown, not a draft, or the save fails.
	 *
	 * @spec openspec/changes/archive/2026-12-03-grant-cases-from-application-to-settlement/tasks.md#1.2
	 */
	public function impose(string $recoveryId, ?DateTimeImmutable $imposedOn = null): array {
		$store = $this->resolve();
		[$objectService, $register, $schema] = $store;
		$current = $this->draftRecovery(store: $store, recoveryId: $recoveryId);
		$changes = $this->impositionChanges(day: ($imposedOn ?? new DateTimeImmutable()));

		try {
			$patched = $this->patchObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $recoveryId, changes: $changes);
			return ($patched ?? array_merge($current, $changes));
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: impose recovery failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Kon terugvordering niet opleggen');
		}
	}//end impose()

	/**
	 * The recovery, refused unless it is a draft.
	 *
	 * @param array{0: object, 1: string, 2: string} $store      The object service, register and schema.
	 * @param string                                 $recoveryId The terugvordering id.
	 *
	 * @return array<string, mixed> The draft recovery.
	 *
	 * @throws OCSBadRequestException When the recovery is unknown or not a draft.
	 */
	private function draftRecovery(array $store, string $recoveryId): array {
		$current = $this->findObjectAsArray(objectService: $store[0], register: $store[1], schema: $store[2], id: $recoveryId);
		if ($current === null) {
			throw new OCSBadRequestException('Terugvordering niet gevonden');
		}

		if ((string)($current['status'] ?? 'draft') !== 'draft') {
			throw new OCSBadRequestException('Alleen een concept-terugvordering kan worden opgelegd');
		}

		return $current;
	}//end draftRecovery()

	/**
	 * What imposing writes: approved, imposed, and the objection and payment terms from the day.
	 *
	 * @param DateTimeImmutable $day The day it is imposed.
	 *
	 * @return array<string, mixed> The changes.
	 */
	private function impositionChanges(DateTimeImmutable $day): array {
		return [
			'managerGoedgekeurd' => true,
			'status' => 'opgelegd',
			'objectionPeriodEnd' => $this->computeBezwaartermijn(publication: $day)->format('Y-m-d'),
			'paymentTermEnd' => $this->computeBetaaltermijn(publication: $day)->format('Y-m-d'),
		];
	}//end impositionChanges()

	/**
	 * The legal basis, terms and opening state of a clawback published on a date.
	 *
	 * @param DateTimeImmutable $publication Publication date.
	 *
	 * @return array<string, mixed> The clawback record's fields after the execution and the amount.
	 */
	private function clawbackTerms(DateTimeImmutable $publication): array {
		return [
			'legalBasis' => 'AWB 4:57',
			'objectionPeriodEnd' => $this->computeBezwaartermijn(publication: $publication)->format('Y-m-d'),
			'paymentTermEnd' => $this->computeBetaaltermijn(publication: $publication)->format('Y-m-d'),
			'paidAmount' => 0,
			'managerGoedgekeurd' => false,
			'status' => 'draft',
		];
	}//end clawbackTerms()

	/**
	 * Save the clawback record; a refused save is logged and answered as a bad request.
	 *
	 * @param array{0: object, 1: string, 2: string} $store  The object service, the register and the schema.
	 * @param array<string, mixed>                   $record The clawback record.
	 *
	 * @return array<string, mixed> The stored record.
	 *
	 * @throws OCSBadRequestException When the record cannot be saved.
	 */
	private function saveClawback(array $store, array $record): array {
		[$objectService, $register, $schema] = $store;
		try {
			return ($this->saveObjectAsArray(
				objectService: $objectService,
				write: new ObjectWrite(register: $register, schema: $schema, object: $record)
			) ?? $record);
		} catch (Throwable $e) {
			$this->logger->error('Dossiq subsidie: createClawbackCase failed: ' . $e->getMessage());
			throw new OCSBadRequestException('Kon terugvordering niet aanmaken');
		}
	}//end saveClawback()

	/**
	 * Resolve the ObjectService and register/schema ids.
	 *
	 * @return array{0: object, 1: string, 2: string} ObjectService, register, schema.
	 *
	 * @throws OCSBadRequestException When OpenRegister is unavailable or unconfigured.
	 */
	private function resolve(): array {
		$lookup = new GrantSchemaLookup(settingsService: $this->settingsService);
		return $lookup->resolve(schemaConfigKey: 'terugvordering_schema', unconfiguredMessage: 'Terugvordering-schema is niet geconfigureerd');
	}//end resolve()
}//end class
