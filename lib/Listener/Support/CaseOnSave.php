<?php

/**
 * The case a pre-save event is about to write, and the case type it names.
 *
 * The listeners that stamp a field of the case type onto the case all read the
 * same two things before they compare: the case as it will be saved (the
 * stored fields with the save's changes on top, nothing for any other object)
 * and the effective case type, where a failed read is logged and leaves the
 * case as it was. This reads both once.
 *
 * @category Listener
 * @package  OCA\Dossiq\Listener\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
 */

declare(strict_types=1);

namespace OCA\Dossiq\Listener\Support;

use OCA\Dossiq\Kernel\Contracts\CaseTypeResolverInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the case of a save and its effective case type.
 *
 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
 */
final class CaseOnSave {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface  $settingsService The case schema.
	 * @param CaseTypeResolverInterface $resolver        The effective case type.
	 * @param LoggerInterface           $logger          Says why a payload or a case type could not be read.
	 * @param string                    $check           The listener's check, named in a log line.
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly CaseTypeResolverInterface $resolver,
		private readonly LoggerInterface $logger,
		private readonly string $check,
	) {
	}//end __construct()

	/**
	 * The case as it will be saved, or null when the object is not a case.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The pre-persist event.
	 * @param ObjectEntity                            $entity The object being written.
	 *
	 * @return array<string, mixed>|null The stored case with the save's changes on top.
	 *
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
	 */
	public function caseOf(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $entity): array|null {
		$payload = (new PreSaveCheck(logger: $this->logger))->read(entity: $entity, check: $this->check);
		$isCase  = (new SchemaMembership())->belongsTo(
			object: ($payload ?? []),
			expected: (string)$this->settingsService->getConfigValue('case_schema')
		);
		if ($payload === null || $isCase === false) {
			return null;
		}

		return array_merge($payload, $event->getModifiedData());
	}//end caseOf()

	/**
	 * The effective case type, or null when it cannot be read; a failed read is logged.
	 *
	 * The save goes on with what the case carried; the next save puts it right.
	 *
	 * @param string $caseTypeId The case type.
	 * @param string $field      What the case keeps when the read fails, named in the log line.
	 *
	 * @return array<string, mixed>|null The case type.
	 *
	 * @spec openspec/specs/flow-nodes-to-their-owners/spec.md#requirement-req-fno-006-a-decision-a-flow-raises-about-a-case-names-the-body-its-case-type-declares
	 */
	public function caseTypeOf(string $caseTypeId, string $field): array|null {
		try {
			return $this->resolver->effectiveCaseType(caseTypeId: $caseTypeId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Dossiq: the case type of a case could not be read, so its '.$field.' was left as it was',
				['caseType' => $caseTypeId, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end caseTypeOf()
}//end class
