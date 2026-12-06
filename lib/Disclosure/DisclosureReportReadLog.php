<?php

/**
 * Dossiq Woo review reports: every read of the throughput report is recorded.
 *
 * @category Woo
 * @package  OCA\Dossiq\Disclosure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Disclosure;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Kernel\Contracts\DisclosureReportReadLogInterface;
use OCA\Dossiq\Service\Support\ObjectAuditEvents;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;
use Override;

/**
 * Writes one entry on OpenRegister's audit trail of each Woo case a throughput read covered.
 *
 * The throughput report is a per-person figure, so a read of it is a read of
 * personal data and is recorded where dossiq records its other acts on a
 * case: OpenRegister's hash-chained audit trail, anchored to the case. The
 * entry holds the reader, the time and the scope (one case, or a period).
 *
 * It fails closed. When an entry cannot be written, the read is refused:
 * an unrecorded read of these numbers is exactly what the report may not do.
 * A read that covered no case answered no one's numbers, so there is nothing
 * to anchor and nothing to refuse. A case that is gone (destroyed after its
 * retention, or removed) has nothing left to protect: it gets no entry and is
 * named back as gone, so the report leaves its rows out (decision of
 * 30 Nov 2026, REQ-WRR-002 option a). Any other failure still refuses.
 *
 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
 */
class DisclosureReportReadLog implements DisclosureReportReadLogInterface {

	/**
	 * The audit action of a throughput read.
	 */
	public const ACTION_THROUGHPUT = 'dossiq.woo.report.throughput-read';

	/**
	 * OpenRegister's audit trail mapper.
	 */
	private const AUDIT_MAPPER = 'OCA\\OpenRegister\\Db\\AuditTrailMapper';

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService The settings and OpenRegister access.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record a throughput read on every case it covered that still exists.
	 *
	 * @param string $readerId The user who read.
	 * @param array<string, string> $scope What was read: `case`, or `from` and `to`.
	 * @param list<string> $caseIds The Woo cases whose assessments the answer counted.
	 *
	 * @return array{written: int, gone: list<string>} The entries written, and the cases that are gone.
	 *
	 * @throws RefusedException When an entry cannot be written.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 */
	#[Override]
	public function recordThroughputRead(string $readerId, array $scope, array $caseIds): array {
		$caseIds = array_values(array_unique(array_filter($caseIds, static fn (string $id): bool => $id !== '')));
		if ($caseIds === []) {
			return ['written' => 0, 'gone' => []];
		}

		$target = $this->auditTarget();

		$context = [
			'reader' => $readerId,
			'at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'scope' => $scope,
		];
		$written = 0;
		$gone = [];
		foreach ($caseIds as $caseId) {
			if ($this->recordOn(target: $target, read: ['caseId' => $caseId, 'context' => $context]) === false) {
				$gone[] = $caseId;
				continue;
			}

			$written++;
		}

		return ['written' => $written, 'gone' => $gone];
	}//end recordThroughputRead()

	/**
	 * The object service, audit mapper, register and case schema a read is recorded with.
	 *
	 * @return array{0: object, 1: object, 2: string, 3: string} The audit target.
	 *
	 * @throws RefusedException When any of them is missing.
	 */
	private function auditTarget(): array {
		$objectService = $this->settingsService->getObjectService();
		$mapper = $this->settingsService->getOpenRegisterClass(class: self::AUDIT_MAPPER);
		$register = $this->settingsService->getConfigValue('register');
		$schema = $this->settingsService->getConfigValue('case_schema');
		if ($objectService === null || $mapper === null || $register === '' || $schema === '') {
			throw $this->notRecorded(previous: null);
		}

		return [$objectService, $mapper, $register, $schema];
	}//end auditTarget()

	/**
	 * Record the throughput read on one case, unless the case is gone.
	 *
	 * @param array{0: object, 1: object, 2: string, 3: string}       $target The audit target.
	 * @param array{caseId: string, context: array<string, mixed>} $read   The case read, and the reader, the moment
	 *                                                                    and the scope.
	 *
	 * @return bool True when the entry was written, false when the case is gone.
	 *
	 * @throws RefusedException When the entry cannot be written.
	 *
	 * @spec openspec/specs/woo-review-reports/spec.md#requirement-throughput-per-reviewer-per-day-read-by-the-named-group-only-req-wrr-002
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	private function recordOn(array $target, array $read): bool {
		[$objectService, $mapper, $register, $schema] = $target;
		['caseId' => $caseId, 'context' => $context] = $read;
		$readerId = $context['reader'];
		try {
			$case = $objectService->find($caseId, new ObjectFindOptions(register: $register, schema: $schema));
			if ($case === null) {
				return false;
			}

			$mapper->recordObjectEvent(event: (new ObjectAuditEvents())->eventFor(
				object: $case,
				action: self::ACTION_THROUGHPUT,
				context: $context,
				actor: ['id' => $readerId, 'name' => $readerId],
			));
		} catch (DoesNotExistException) {
			return false;
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq: a Woo throughput read could not be recorded, so it is refused',
				['app' => AppIdentity::APP_ID, 'case' => $caseId, 'exception' => $e->getMessage()]
			);
			throw $this->notRecorded(previous: $e);
		}

		return true;
	}//end recordOn()

	/**
	 * The refusal when a read cannot be recorded.
	 *
	 * @param Throwable|null $previous The cause.
	 *
	 * @return RefusedException The refusal.
	 */
	private function notRecorded(?Throwable $previous): RefusedException {
		return new RefusedException(
			rule: 'woo-throughput-not-recorded',
			sentence: 'This read cannot be recorded, so the report is not shown.',
			status: RefusedException::STATUS_INDETERMINATE,
			previous: $previous,
		);
	}//end notRecorded()
}//end class
