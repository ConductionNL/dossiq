<?php

/**
 * RelatedCaseStarter
 *
 * Starts a case of another case type from a case, as its follow-up (an escalation).
 *
 * @category  Service
 * @package   OCA\Dossiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/dossiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service;

use OCA\Dossiq\Kernel\Contracts\CaseRelationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\RelatedCaseStarterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Override;

/**
 * Starts a case of another case type from a case and links the two.
 *
 * Unlike a copy it carries nothing of the source but its description: the new
 * case belongs to another case type, whose fields the source's do not fit. The
 * link is written on both cases as a follow-up (`vervolg`), and the source case
 * goes on as it was: a complaint escalated to an internal investigation is still
 * answered. A refused link leaves the new case standing and says so.
 *
 * @category Service
 * @package  OCA\Dossiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/specs/complaint-management/spec.md
 */
class RelatedCaseStarter implements RelatedCaseStarterInterface {

	/**
	 * Constructor.
	 *
	 * @param SettingsService              $settingsService Reaches OpenRegister and the configured schemas.
	 * @param CaseRelationServiceInterface $relations       Links the two cases on both sides.
	 * @param LoggerInterface              $logger          The logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly CaseRelationServiceInterface $relations,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Start a case of another case type from a case and link it as its follow-up.
	 *
	 * @param string $caseId   The case it starts from.
	 * @param string $caseType The new case's case type.
	 * @param string $title    The new case's title; empty takes the source's title.
	 *
	 * @return array<string, mixed> The new case, with `linked`.
	 *
	 * @throws RuntimeException On a refusal, named by its code.
	 *
	 * @spec openspec/specs/complaint-management/spec.md
	 */
	#[Override]
	public function start(string $caseId, string $caseType, string $title = ''): array {
		$caseType = trim($caseType);
		if ($caseType === '') {
			throw new RuntimeException('case_type_required');
		}

		[$objects, $register] = $this->storage();

		$sourceWant = ['register' => $register, 'key' => 'case_schema', 'id' => $caseId, 'missing' => 'case_not_found'];
		$source     = $this->required(objects: $objects, want: $sourceWant);
		$typeWant = ['register' => $register, 'key' => 'case_type_schema', 'id' => $caseType, 'missing' => 'case_type_not_found'];
		$type     = $this->required(objects: $objects, want: $typeWant);

		$created = $this->save(objects: $objects, register: $register, payload: $this->payload(source: $source, type: $type, title: $title));
		$created['linked'] = $this->link(caseId: $caseId, startedId: (string)$created['id']);

		return $created;
	}//end start()

	/**
	 * The object service and the register the cases live in.
	 *
	 * @return array{0: object, 1: string} The object service and the register.
	 *
	 * @throws RuntimeException `storage_unavailable` when either is missing.
	 */
	private function storage(): array {
		$objects  = $this->settingsService->getObjectService();
		$register = $this->settingsService->getConfigValue('register');
		if ($objects === null || $register === '') {
			throw new RuntimeException('storage_unavailable');
		}

		return [$objects, $register];
	}//end storage()

	/**
	 * The new case: its type at the type's initial status, a title, today, and the source's description.
	 *
	 * @param array<string, mixed> $source The case it starts from.
	 * @param array<string, mixed> $type   The new case's case type.
	 * @param string               $title  The given title, or empty.
	 *
	 * @return array<string, mixed> The object to write.
	 */
	private function payload(array $source, array $type, string $title): array {
		$title = trim($title);
		if ($title === '') {
			$title = (string)($source['title'] ?? '');
		}

		$payload = [
			'caseType' => (string)$type['id'],
			'title' => $title,
			'startDate' => date('Y-m-d'),
		];

		if (empty($source['description']) === false) {
			$payload['description'] = $source['description'];
		}

		// A create names no status by itself: the type's prefill fills a form, not a write.
		if (empty($type['initialStatus']) === false) {
			$payload['status'] = (string)$type['initialStatus'];
		}

		return $payload;
	}//end payload()

	/**
	 * Link the started case to the one it came from, on both cases.
	 *
	 * @param string $caseId    The case it started from.
	 * @param string $startedId The new case.
	 *
	 * @return boolean Whether the link was written.
	 */
	private function link(string $caseId, string $startedId): bool {
		$result = $this->relations->addRelation(caseId: $startedId, targetId: $caseId, natureRelationship: 'vervolg');
		if (($result['ok'] ?? false) === true) {
			return true;
		}

		$this->logger->warning(
			'RelatedCaseStarter: the started case could not be linked',
			['caseId' => $caseId, 'started' => $startedId, 'reason' => ($result['reason'] ?? '')]
		);

		return false;
	}//end link()

	/**
	 * Read one object of a configured schema, or refuse with the given code when it does not resolve.
	 *
	 * @param object               $objects OpenRegister's object service.
	 * @param array<string, mixed> $want    The register, config key naming the schema, object id and refusal code when it does not resolve.
	 *
	 * @return array<string, mixed> The object.
	 *
	 * @throws RuntimeException `$missing` when the schema is unconfigured, or the object absent or unreadable.
	 */
	private function required(object $objects, array $want): array {
		$missing = (string)$want['missing'];
		$id      = (string)$want['id'];
		$schema  = $this->settingsService->getConfigValue((string)$want['key']);
		if ($schema === '' || $id === '') {
			throw new RuntimeException($missing);
		}

		try {
			$found = $this->toArray(value: $objects->find($id, new ObjectFindOptions(register: (string)$want['register'], schema: $schema)));
		} catch (Throwable $e) {
			throw new RuntimeException($missing, 0, $e);
		}

		return $found ?? throw new RuntimeException($missing);
	}//end required()

	/**
	 * Write the new case.
	 *
	 * @param object               $objects  OpenRegister's object service.
	 * @param string               $register The register.
	 * @param array<string, mixed> $payload  The new case.
	 *
	 * @return array<string, mixed> The written case.
	 *
	 * @throws RuntimeException `start_failed` when the write is refused or answers no id.
	 */
	private function save(object $objects, string $register, array $payload): array {
		$schema = $this->settingsService->getConfigValue('case_schema');
		try {
			$created = $this->toArray(
				value: $objects->saveObject(
					object: $payload,
					options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
				)
			);
		} catch (Throwable $e) {
			$this->logger->error('RelatedCaseStarter: could not write the case', ['exception' => $e->getMessage()]);

			throw new RuntimeException('start_failed');
		}

		if ($created === null || (string)($created['id'] ?? '') === '') {
			throw new RuntimeException('start_failed');
		}

		return $created;
	}//end save()

	/**
	 * An object as an array, or null for nothing.
	 *
	 * @param mixed $value An array, a serialisable entity, or null.
	 *
	 * @return array<string, mixed>|null The array.
	 */
	private function toArray(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$serialised = $value->jsonSerialize();
			if (is_array($serialised) === true) {
				return $serialised;
			}
		}

		return null;
	}//end toArray()
}//end class
