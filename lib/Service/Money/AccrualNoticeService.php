<?php

/**
 * Dossiq AccrualNoticeService.
 *
 * Registers a notice that a term lapsed and, when it is valid, opens the
 * accruing amount over it. For Awb 4:17 that is the ingebrekestelling: validates the notice
 * against the lapsed TermijnInstance, sets gevalideerd + geldigheidStatus,
 * and (on first valid notice) auto-creates a DwangsomBerekening with
 * startDatum = ontvangstDatum + 14 days grace.
 *
 * One-dwangsom guard: when TermijnInstance.relevantIngbrekes is already
 * set, subsequent notices are recorded but do NOT spawn a second
 * berekening (REQ-TERM-005).
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Money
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
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-05-ingebrekestelling/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Money;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\AccrualNoticeServiceInterface;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\ConfiguredSchemaWriter;
use OCA\Dossiq\Service\Support\SearchesObjects;
use OCA\Dossiq\Service\TermService;
use OCA\Dossiq\Service\TermTimerService;
use OCA\Dossiq\Service\TermKind;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Override;

/**
 * AWB 4:17 ingebrekestelling registration + DwangsomBerekening creation.
 *
 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-05-ingebrekestelling/tasks.md
 */
class AccrualNoticeService implements AccrualNoticeServiceInterface {
	use SearchesObjects;

	public const TARIFF_AWB_PLAFOND = 144200;
	public const TARIFF_AWB_GRACE = 14;

	/**
	 * The Awb 4:17 regime, for a term whose definition declares no deviating one.
	 *
	 * @var array{plafond: int, grace: int, custom: false}
	 */
	private const AWB_DEFAULT_REGIME = ['plafond' => self::TARIFF_AWB_PLAFOND, 'grace' => self::TARIFF_AWB_GRACE, 'custom' => false];

	/**
	 * The Awb 4:17 first-band daily rate in cents, the fallback of a deviating regime without one.
	 */
	public const TARIFF_AWB_FIRST_BAND = 2300;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service.
	 * @param TermService $termService TermService.
	 * @param LoggerInterface $logger Logger.
	 * @param TermTimerService|null $timerService The engine calendar bridge; the
	 *        grace period lands on a day the administered calendar works.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly TermService $termService,
		private readonly LoggerInterface $logger,
		private readonly ?TermTimerService $timerService = null,
	) {
	}//end __construct()

	/**
	 * The term instance a notice would be registered against.
	 *
	 * @param string $termInstanceId The TermijnInstance id.
	 *
	 * @return array<string, mixed>|null The instance, or null when it does not exist.
	 *
	 * @spec openspec/changes/archive/2026-11-25-notice-of-default-from-the-case/specs/ingebrekestelling/spec.md#requirement-a-handler-registers-a-notice-of-default-on-the-case-req-ing-case-01
	 */
	#[Override]
	public function termInstance(string $termInstanceId): ?array {
		return $this->termService->getTermijnInstance($termInstanceId);
	}//end termInstance()

	/**
	 * The statutory decision term of a case, the one a notice of default is given on.
	 *
	 * A case carries several clocks (statutory, planned, internal, phase); only
	 * the statutory term is owed to the applicant, so only it can be late in
	 * the sense of Awb 4:17. The newest statutory instance wins.
	 *
	 * @param string $caseId The case id.
	 *
	 * @return array<string, mixed>|null The instance, or null when the case has none.
	 *
	 * @spec openspec/changes/archive/2026-11-25-notice-of-default-from-the-case/specs/ingebrekestelling/spec.md#requirement-a-handler-registers-a-notice-of-default-on-the-case-req-ing-case-01
	 */
	#[Override]
	public function statutoryTermOf(string $caseId): ?array {
		foreach ($this->termService->instancesForCase($caseId) as $instance) {
			// A kind outside the vocabulary reads as statutory, as TermKind::ofInstance() does.
			$kind = (string)($instance['kind'] ?? '');
			if ($kind === TermKind::STATUTORY || in_array($kind, TermKind::ALL, true) === false) {
				return $instance;
			}
		}

		return null;
	}//end statutoryTermOf()

	/**
	 * Why a notice received on this day would be premature, or '' when the term has passed.
	 *
	 * @param array<string, mixed> $instance    The term instance.
	 * @param DateTimeImmutable    $receiptDate The day the notice was received.
	 *
	 * @return string The reason, in the handler's terms, or '' when the notice may be registered.
	 *
	 * @spec openspec/changes/archive/2026-11-25-notice-of-default-from-the-case/specs/ingebrekestelling/spec.md#requirement-a-handler-registers-a-notice-of-default-on-the-case-req-ing-case-01
	 */
	#[Override]
	public function prematureReason(array $instance, DateTimeImmutable $receiptDate): string {
		if ($this->termHasPassed(instance: $instance, receiptDate: $receiptDate) === true) {
			return '';
		}

		$deadline = (string)($instance['endDateCurrent'] ?? '');
		if ($deadline === '') {
			return 'The decision term has no end date yet, so a notice of default cannot count.';
		}

		return 'The decision term runs until '.$deadline.'. A notice of default only counts once the term has passed (Awb 4:17).';
	}//end prematureReason()

	/**
	 * Whether the term was exceeded before the notice came in.
	 *
	 * @param array<string, mixed> $instance    The term instance.
	 * @param DateTimeImmutable    $receiptDate The day the notice was received.
	 *
	 * @return bool True when the notice is in time to count.
	 */
	private function termHasPassed(array $instance, DateTimeImmutable $receiptDate): bool {
		$status = (string)($instance['status'] ?? '');
		$deadline = (string)($instance['endDateCurrent'] ?? '');

		return ($status === 'exceeded' && $deadline !== '' && $deadline < $receiptDate->format('Y-m-d'));
	}//end termHasPassed()

	/**
	 * Register an ingebrekestelling against a TermijnInstance.
	 *
	 * @param string $termInstanceId TermijnInstance id.
	 * @param DateTimeImmutable $receiptDate Receipt date.
	 * @param string $channel Receipt channel.
	 * @param string $documentLink Document link.
	 * @param string $sender Who sent the notice; empty when not recorded.
	 *
	 * @return array<string, mixed> The ingebrekestelling row (with possibly null/created berekening).
	 *
	 * @throws RuntimeException When the instance is missing.
	 *
	 * @spec openspec/changes/archive/2026-06-13-termijnbewaking-dwangsom-engine-05-ingebrekestelling/tasks.md
	 * @spec openspec/changes/archive/2026-11-25-notice-of-default-from-the-case/specs/ingebrekestelling/spec.md#requirement-a-handler-registers-a-notice-of-default-on-the-case-req-ing-case-01
	 */
	#[Override]
	public function registerNotice(
		string $termInstanceId,
		DateTimeImmutable $receiptDate,
		string $channel,
		string $documentLink = '',
		string $sender = '',
	): array {
		$notice = new NoticeRegistration();
		$notice->termInstanceId = $termInstanceId;
		$notice->receiptDate = $receiptDate;
		$notice->channel = $channel;
		$notice->documentLink = $documentLink;
		$notice->sender = $sender;

		return $this->storeOnInstance(notice: $notice);
	}//end registerNotice()

	/**
	 * Store the notice on its term instance, refused when the instance is not found.
	 *
	 * @param NoticeRegistration $notice The notice, without its instance yet.
	 *
	 * @return array<string, mixed> What storeNotice() answers.
	 *
	 * @throws RuntimeException When the instance is not found.
	 */
	private function storeOnInstance(NoticeRegistration $notice): array {
		$instance = $this->termService->getTermijnInstance($notice->termInstanceId);
		if ($instance === null) {
			throw new RuntimeException('TermijnInstance not found: ' . $notice->termInstanceId);
		}

		$notice->instance = $instance;

		return $this->storeNotice(notice: $notice);
	}//end storeOnInstance()

	/**
	 * Store the notice, and start the penalty payment the first valid one starts.
	 *
	 * @param NoticeRegistration $notice The notice, its term instance and how it came in.
	 *
	 * @return array<string, mixed> The stored notice row.
	 */
	private function storeNotice(NoticeRegistration $notice): array {
		$row = $this->noticeRow(notice: $notice);
		$saved = $this->saveSchema(schemaConfigKey: MoneyConfigKeys::NOTICE_OF_DEFAULT_SCHEMA, object: $row);
		$row['id'] = (string)($saved['id'] ?? '');

		if ($this->startsPenaltyPayment(notice: $notice, row: $row) === false) {
			return $row;
		}

		// First valid notice: link it and start a DwangsomBerekening.
		$row['penaltyPaymentCalculation'] = $this->startPenaltyPaymentCalculation(notice: $notice, noticeId: (string)$row['id']);

		return $row;
	}//end storeNotice()

	/**
	 * The stored notice: valid when the term had passed on receipt, premature otherwise.
	 *
	 * @param NoticeRegistration $notice The notice.
	 *
	 * @return array<string, mixed>
	 */
	private function noticeRow(NoticeRegistration $notice): array {
		$isValid = $this->termHasPassed(instance: $notice->instance, receiptDate: $notice->receiptDate);

		$row = [
			'deadlineInstance' => $notice->termInstanceId,
			'receiptDate' => $notice->receiptDate->format('Y-m-d'),
			'notificationChannel' => $notice->channel,
			'gevalideerd' => $isValid,
			'documentLink' => $notice->documentLink,
		];
		if ($notice->sender !== '') {
			$row['sender'] = $notice->sender;
		}

		$row['validityStatus'] = 'premaat';
		if ($isValid === true) {
			$row['validityStatus'] = 'valid';
		}

		return $row;
	}//end noticeRow()

	/**
	 * Whether this notice starts the dwangsom: valid, and the first valid one on the term.
	 *
	 * One-dwangsom guard: if an earlier valid notice already exists, the receipt
	 * is recorded but no second berekening is spawned.
	 *
	 * @param NoticeRegistration   $notice The notice.
	 * @param array<string, mixed> $row    The stored notice.
	 *
	 * @return bool
	 */
	private function startsPenaltyPayment(NoticeRegistration $notice, array $row): bool {
		if ($row['gevalideerd'] === false) {
			$this->logger->info(
				'Premature ingebrekestelling rejected',
				['deadlineInstance' => $notice->termInstanceId, 'receiptDate' => $row['receiptDate']]
			);
			return false;
		}

		$existing = (string)($notice->instance['relevantIngbrekes'] ?? '');
		if ($existing !== '') {
			$this->logger->info(
				'Additional ingebrekestelling recorded; first remains the dwangsom basis',
				['deadlineInstance' => $notice->termInstanceId, 'firstNotice' => $existing]
			);
			return false;
		}

		return true;
	}//end startsPenaltyPayment()

	/**
	 * Link the first valid notice to the term and start the dwangsom calculation.
	 *
	 * @param NoticeRegistration $notice   The first valid notice.
	 * @param string             $noticeId The stored notice's id.
	 *
	 * @return array<string, mixed> The stored calculation.
	 */
	private function startPenaltyPaymentCalculation(NoticeRegistration $notice, string $noticeId): array {
		$this->termService->updateTermijnInstance(
			$notice->termInstanceId,
			['relevantIngbrekes' => $noticeId]
		);

		$regime = $this->resolveRegime(instance: $notice->instance);

		$regimeLabel = 'awb-default';
		if ($regime['custom'] === true) {
			$regimeLabel = 'afwijkend';
		}

		$calculation = $this->saveSchema(
			schemaConfigKey: MoneyConfigKeys::ACCRUING_AMOUNT_SCHEMA,
			object: [
				'noticeOfDefault' => $noticeId,
				'deadlineInstance' => $notice->termInstanceId,
				'startDate' => $this->penaltyStartDay(receiptDate: $notice->receiptDate, regime: $regime),
				'plafondCalculated' => (int)$regime['plafond'],
				'status' => 'lopend',
				'regime' => $regimeLabel,
				// The day count, rate, amount and ceiling flag are stored calculations over rateBands; empty bands are the
				// Awb 4:17 bands, a deviating regime pays one flat daily rate.
				'rateBands' => $this->rateBands(regime: $regime),
			]
		);

		$this->recordNoticeEvents(notice: $notice);

		return $calculation;
	}//end startPenaltyPaymentCalculation()

	/**
	 * The day the dwangsom starts running: the end of the grace period on the administered calendar.
	 *
	 * Awb 4:17: the grace period is a statutory term, so its end goes through
	 * the calendar the organisation administers before it becomes the day the
	 * dwangsom starts running. The regime's validity rules are untouched: only
	 * the day this date lands on moves.
	 *
	 * @param DateTimeImmutable    $receiptDate When the notice arrived.
	 * @param array<string, mixed> $regime      The resolved regime.
	 *
	 * @return string The start day (Y-m-d).
	 */
	private function penaltyStartDay(DateTimeImmutable $receiptDate, array $regime): string {
		$graceEnd = $receiptDate->modify('+' . ((int)$regime['grace']) . ' days');

		return ($this->timerService?->rollTermEndFor(date: $graceEnd) ?? $graceEnd)->format('Y-m-d');
	}//end penaltyStartDay()

	/**
	 * Record the received notice and the started calculation on the term.
	 *
	 * @param NoticeRegistration $notice The first valid notice.
	 *
	 * @return void
	 */
	private function recordNoticeEvents(NoticeRegistration $notice): void {
		$received = ['type' => 'ingebrekestelling-received', 'rationale' => 'Ingebrekestelling ontvangen via ' . $notice->channel];
		$this->termService->recordEvent(
			event: $this->noticeEvent(notice: $notice, what: $received) + ['documentLink' => $notice->documentLink]
		);

		$started = ['type' => 'penaltypayment-gestart', 'rationale' => 'Dwangsom-berekening gestart na grace period'];
		$this->termService->recordEvent(event: $this->noticeEvent(notice: $notice, what: $started));
	}//end recordNoticeEvents()

	/**
	 * One AWB 4:17 term event of a notice, without day impact.
	 *
	 * @param NoticeRegistration                      $notice The first valid notice.
	 * @param array{type: string, rationale: string} $what   The event type and its rationale.
	 *
	 * @return array<string, mixed> The event.
	 */
	private function noticeEvent(NoticeRegistration $notice, array $what): array {
		return [
			'termInstanceId' => $notice->termInstanceId,
			'type' => $what['type'],
			'basis' => 'AWB 4:17',
			'rationale' => $what['rationale'],
			'daysImpact' => 0,
			'moment' => $notice->receiptDate,
		];
	}//end noticeEvent()

	/**
	 * The rate bands a regime accrues over: none for the Awb default, one
	 * flat band for a deviating regime (the Awb first-band rate when it names none).
	 *
	 * @param array<string, mixed> $regime The resolved regime.
	 *
	 * @return list<array{rate: int}> The bands.
	 */
	private function rateBands(array $regime): array {
		if ($regime['custom'] !== true) {
			return [];
		}

		$rate = (int)($regime['dailyTariff'] ?? 0);
		if ($rate <= 0) {
			$rate = self::TARIFF_AWB_FIRST_BAND;
		}

		return [['rate' => $rate]];
	}//end rateBands()

	/**
	 * Resolve the dwangsom regime (AWB-default or custom from definition).
	 *
	 * @param array<string, mixed> $instance TermijnInstance row.
	 *
	 * @return array{plafond:int,grace:int,custom:bool,dailyTariff?:int}
	 */
	private function resolveRegime(array $instance): array {
		$defId = (string)($instance['deadlineDefinition'] ?? '');
		if ($defId === '') {
			return self::AWB_DEFAULT_REGIME;
		}

		$store = $this->definitionStore();
		if ($store === null) {
			return self::AWB_DEFAULT_REGIME;
		}

		[$objectService, $register, $schema] = $store;

		try {
			$def = $this->findObjectAsArray(objectService: $objectService, register: $register, schema: $schema, id: $defId);
		} catch (\Throwable $e) {
			return self::AWB_DEFAULT_REGIME;
		}

		if ($def === null) {
			return self::AWB_DEFAULT_REGIME;
		}

		return $this->regimeOf(definition: $def);
	}//end resolveRegime()

	/**
	 * The object service, register and deadline-definition schema, or null when any is missing.
	 *
	 * @return array{0: object, 1: string, 2: string}|null The store.
	 */
	private function definitionStore(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = (string)$this->settingsService->getConfigValue('register');
		$schema = (string)$this->settingsService->getConfigValue('termijn_definitie_schema');
		if ($objectService === null || $register === '' || $schema === '') {
			return null;
		}

		return [$objectService, $register, $schema];
	}//end definitionStore()

	/**
	 * The definition's deviating regime, or the AWB default when it declares none.
	 *
	 * @param array<string, mixed> $definition The deadline definition.
	 *
	 * @return array{plafond:int,grace:int,custom:bool,dailyTariff?:int}
	 */
	private function regimeOf(array $definition): array {
		$regime = $definition['deviatingPenaltyPaymentRegime'] ?? null;
		if (is_array($regime) === false) {
			return self::AWB_DEFAULT_REGIME;
		}

		return [
			'plafond' => (int)($regime['plafond'] ?? self::TARIFF_AWB_PLAFOND),
			'grace' => (int)($regime['grace'] ?? self::TARIFF_AWB_GRACE),
			'dailyTariff' => (int)($regime['dailyTariff'] ?? 0),
			'custom' => true,
		];
	}//end regimeOf()

	/**
	 * Save to a configured schema.
	 *
	 * @param string $schemaConfigKey Config key.
	 * @param array<string, mixed> $object Payload.
	 *
	 * @return array<string, mixed>
	 */
	private function saveSchema(string $schemaConfigKey, array $object): array {
		$writer = new ConfiguredSchemaWriter(
			settingsService: $this->settingsService,
			onFailure: function (\Throwable $e) use ($schemaConfigKey): void {
				$this->logger->error('AccrualNoticeService persist failed', ['schemaConfigKey' => $schemaConfigKey, 'error' => $e->getMessage()]);
			}
		);

		return $writer->save(schemaConfigKey: $schemaConfigKey, object: $object);
	}//end saveSchema()
}//end class
