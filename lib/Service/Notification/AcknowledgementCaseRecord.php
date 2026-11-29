<?php

/**
 * Dossiq acknowledgement: the case it is read from and recorded on.
 *
 * Reads one case for the acknowledgement of receipt and writes the two fields
 * the acknowledgement owns on it (the duty and the outbound record). Moved out
 * of {@see \OCA\Dossiq\Service\AcknowledgementService} with its bodies
 * unchanged, so the service keeps the duty itself and this class keeps the
 * register, the case schema and the partial writer.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Notification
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
 * @spec openspec/specs/burger-notifications/spec.md
 * @spec openspec/changes/method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Notification;

use OCA\Dossiq\Exception\RefusedException;
use OCA\Dossiq\Service\CaseFieldWriter;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\RefusesWhenIndeterminate;
use OCA\Dossiq\Service\Support\SearchesObjects;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the case an acknowledgement is about and writes what it owns on it.
 *
 * @spec openspec/specs/burger-notifications/spec.md
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class AcknowledgementCaseRecord {

	use RefusesWhenIndeterminate;
	use SearchesObjects;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Bridge to OpenRegister and the configured schemas.
	 * @param CaseFieldWriter $writer          Partial writes to the stored case.
	 * @param LoggerInterface $logger          The logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseFieldWriter $writer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The case, read, or a refusal naming why it could not be.
	 *
	 * @param string $caseId   The case UUID.
	 * @param string $sentence What the refusal tells the person.
	 *
	 * @return array<string, mixed> The case.
	 *
	 * @throws RefusedException When the case cannot be read.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function readable(string $caseId, string $sentence): array {
		return $this->read(caseId: $caseId) ?? throw new RefusedException(
			rule: 'acknowledgement-register-not-configured',
			sentence: $sentence,
			status: RefusedException::STATUS_INDETERMINATE,
		);
	}//end readable()

	/**
	 * Read one case.
	 *
	 * @param string $caseId The case UUID.
	 *
	 * @return array<string, mixed>|null The case row, or null when the register is not configured.
	 *
	 * @throws RefusedException When the register is configured but the read fails.
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function read(string $caseId): ?array {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'case_schema');

		if ($objectService === null || $register === '' || $schema === '' || $caseId === '') {
			return null;
		}

		// 🔴 A READ THAT THREW IS NOT A CASE WITHOUT A DUTY. Answering null here
		// made "the register is down" and "this case owes no acknowledgement"
		// the same sentence, and the second one closes a statutory duty. The
		// refusal carries 503, which is neither yes nor no.
		return $this->readOrRefuse(
			read: fn (): ?array => $this->findObjectAsArray(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				id: $caseId,
			),
			what: 'case ' . $caseId . ' for its acknowledgement of receipt',
			rule: 'acknowledgement-case-unreadable',
			sentence: 'We could not read the case, so we cannot say whether receipt was confirmed.',
		);
	}//end read()

	/**
	 * Apply changes to the stored case.
	 *
	 * Through {@see CaseFieldWriter} and never a full save: the duty and the
	 * record are the acknowledgement's own two fields, and a full save from a
	 * stale read would erase whatever a handler wrote while the send was queued.
	 *
	 * @param string               $caseId  The case UUID.
	 * @param array<string, mixed> $changes The fields the acknowledgement owns.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/burger-notifications/spec.md
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	public function write(string $caseId, array $changes): void {
		$objectService = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue(key: 'register');
		$schema = $this->settingsService->getConfigValue(key: 'case_schema');

		if ($this->isConfigured(objectService: $objectService, register: $register, schema: $schema) === false) {
			$this->logger->error(
				'Dossiq acknowledgement: the register is not configured, so case {case} records nothing',
				['case' => $caseId],
			);

			return;
		}

		try {
			$this->writer->write(
				objectService: $objectService,
				register: $register,
				schema: $schema,
				case: ['id' => $caseId],
				changes: $changes,
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Dossiq acknowledgement: case {case} could not record the acknowledgement',
				['case' => $caseId, 'reason' => $e->getMessage()],
			);
		}
	}//end write()

	/**
	 * Whether the object service, register and case schema are all there to write to.
	 *
	 * @param object|null $objectService OpenRegister's object service.
	 * @param string      $register      The register id.
	 * @param string      $schema        The case schema id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md
	 */
	private function isConfigured(?object $objectService, string $register, string $schema): bool {
		return $objectService !== null && $register !== '' && $schema !== '';
	}//end isConfigured()
}//end class
