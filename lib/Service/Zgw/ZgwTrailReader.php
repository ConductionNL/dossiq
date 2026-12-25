<?php

/**
 * The ZGW audit trail of one object, read from OpenRegister.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\Zgw;

use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Reads an object's audit trail from OpenRegister and answers it in the ZGW audittrail shape.
 *
 * An object without entries, an absent OpenRegister and a failing read all
 * answer one synthetic creation entry, so a ZGW client always gets a trail.
 *
 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
 */
class ZgwTrailReader {

	/**
	 * OpenRegister audit trail actions by the ZGW actie they map to.
	 *
	 * @var array<string, string>
	 */
	private const AUDIT_ACTIONS = [
		'save' => 'create',
		'create' => 'create',
		'update' => 'update',
		'patch' => 'partial_update',
		'delete' => 'destroy',
		'lock' => 'create',
		'unlock' => 'destroy',
		'publish' => 'update',
		'depublish' => 'update',
		'referential_integrity.cascade_delete' => 'destroy',
	];

	/**
	 * How each ZGW actie is shown.
	 *
	 * @var array<string, string>
	 */
	private const AUDIT_ACTION_DISPLAY = [
		'create' => 'Object aangemaakt',
		'update' => 'Object bijgewerkt',
		'partial_update' => 'Object deels bijgewerkt',
		'destroy' => 'Object verwijderd',
		'list' => 'Objecten opgevraagd',
		'retrieve' => 'Object opgevraagd',
	];

	/**
	 * Constructor.
	 *
	 * @param object|null     $objectService OpenRegister's ObjectService, null when OpenRegister is absent.
	 * @param LoggerInterface $logger        The logger.
	 */
	public function __construct(
		private readonly ?object $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The answer to a list of an object's audit trail: every entry, or one synthetic creation entry.
	 *
	 * @param IRequest $request  The request object
	 * @param string   $zgwApi   The ZGW API group
	 * @param string   $resource The ZGW resource name
	 * @param string   $uuid     The object UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function listAnswer(IRequest $request, string $zgwApi, string $resource, string $uuid): JSONResponse {
		return new JSONResponse(data: $this->entries(audited: $this->audited(request: $request, zgwApi: $zgwApi, resource: $resource, uuid: $uuid)));
	}//end listAnswer()

	/**
	 * The answer to one entry of an object's audit trail, or a synthetic one under the asked uuid.
	 *
	 * @param IRequest $request   The request object
	 * @param string   $zgwApi    The ZGW API group
	 * @param string   $resource  The ZGW resource name
	 * @param string   $uuid      The object UUID
	 * @param string   $auditUuid The audit trail entry UUID
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	public function entryAnswer(IRequest $request, string $zgwApi, string $resource, string $uuid, string $auditUuid): JSONResponse {
		$audited = $this->audited(request: $request, zgwApi: $zgwApi, resource: $resource, uuid: $uuid);

		return new JSONResponse(data: $this->entry(audited: $audited, auditUuid: $auditUuid));
	}//end entryAnswer()

	/**
	 * The audited object: its resource, uuid and ZGW url.
	 *
	 * @param IRequest $request  The request object
	 * @param string   $zgwApi   The ZGW API group
	 * @param string   $resource The ZGW resource name
	 * @param string   $uuid     The object UUID
	 *
	 * @return ZgwAuditedResource
	 *
	 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
	 */
	private function audited(IRequest $request, string $zgwApi, string $resource, string $uuid): ZgwAuditedResource {
		$url = (new ZgwRequestParts())->baseUrl(request: $request, zgwApi: $zgwApi, resource: $resource) . '/' . $uuid;

		return new ZgwAuditedResource(resource: $resource, uuid: $uuid, url: $url);
	}//end audited()

	/**
	 * Every entry of the object's audit trail, or one synthetic creation entry when it has none.
	 *
	 * @param ZgwAuditedResource $audited The object.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function entries(ZgwAuditedResource $audited): array {
		$entries = $this->storedEntries(audited: $audited);
		if (empty($entries) === true) {
			$entries[] = $this->mapped(log: ['uuid' => $audited->uuid . '-audit-1'], audited: $audited);
		}

		return $entries;
	}//end entries()

	/**
	 * One entry of the object's audit trail, or a synthetic one under the asked uuid when it is not found.
	 *
	 * @param ZgwAuditedResource $audited   The object.
	 * @param string             $auditUuid The audit trail entry UUID.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @spec openspec/changes/archive/2026-12-05-method-decomposition/tasks.md
	 */
	public function entry(ZgwAuditedResource $audited, string $auditUuid): array {
		return $this->storedEntry(audited: $audited, auditUuid: $auditUuid) ?? $this->mapped(log: ['uuid' => $auditUuid], audited: $audited);
	}//end entry()

	/**
	 * Every entry of the object's audit trail in OpenRegister, mapped; on a failure, those read before it.
	 *
	 * @param ZgwAuditedResource $audited The object.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 */
	private function storedEntries(ZgwAuditedResource $audited): array {
		$entries = [];
		try {
			foreach ($this->logs(audited: $audited) as $log) {
				$entries[] = $this->mapped(log: $log, audited: $audited);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Failed to fetch audit trail for ' . $audited->uuid . ': ' . $e->getMessage()
			);
		}

		return $entries;
	}//end storedEntries()

	/**
	 * The entry of the object's audit trail in OpenRegister with this uuid, mapped.
	 *
	 * @param ZgwAuditedResource $audited   The object.
	 * @param string             $auditUuid The audit trail entry UUID.
	 *
	 * @return array<string, mixed>|null The entry, or null when there is none or it cannot be read.
	 */
	private function storedEntry(ZgwAuditedResource $audited, string $auditUuid): ?array {
		try {
			foreach ($this->logs(audited: $audited) as $log) {
				if (($this->logData(log: $log)['uuid'] ?? '') === $auditUuid) {
					return $this->mapped(log: $log, audited: $audited);
				}
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				'Failed to fetch audit trail entry ' . $auditUuid . ': ' . $e->getMessage()
			);
		}

		return null;
	}//end storedEntry()

	/**
	 * The object's audit trail entries in OpenRegister, none when OpenRegister is absent.
	 *
	 * @param ZgwAuditedResource $audited The object.
	 *
	 * @return iterable<object|array> The entries, as OpenRegister answers them.
	 */
	private function logs(ZgwAuditedResource $audited): iterable {
		if ($this->objectService === null) {
			return [];
		}

		return $this->objectService->getLogs($audited->uuid, [], false, false);
	}//end logs()

	/**
	 * An OpenRegister audit trail entry as an array.
	 *
	 * @param object|array $log The entry.
	 *
	 * @return array<string, mixed>
	 */
	private function logData(object|array $log): array {
		if (is_array($log) === true) {
			return $log;
		}

		return $log->jsonSerialize();
	}//end logData()

	/**
	 * Map an OpenRegister AuditTrail entry to ZGW audittrail format.
	 *
	 * A log that carries only a uuid maps to the synthetic creation entry.
	 *
	 * @param object|array       $log     The OpenRegister audit trail entry
	 * @param ZgwAuditedResource $audited The object the entry is about
	 *
	 * @return array<string, mixed> ZGW-formatted audit trail entry
	 */
	private function mapped(object|array $log, ZgwAuditedResource $audited): array {
		$logData = $this->logData(log: $log);

		return [
			'uuid' => $logData['uuid'] ?? '',
			// `bron` and `applicatieId` are FROZEN at `procest`. They are the
			// ZGW audit-trail SOURCE identifiers this app writes into the
			// external zaaksysteem's audit trail; every entry already written
			// carries them and consumers filter on them, so renaming would
			// split one system's history into two. `applicatieWeergave` is a
			// display label and does follow the brand.
			'bron' => 'procest',
			'applicatieId' => $logData['user'] ?? 'procest',
			'applicatieWeergave' => $logData['userName'] ?? 'Dossiq',
			...$this->action(logData: $logData),
			'result' => 200,
			...$audited->zgwFields(),
			'aanmaakdatum' => $logData['created'] ?? date('c'),
		];
	}//end mapped()

	/**
	 * The ZGW actie of an OpenRegister audit trail entry, and how it is shown.
	 *
	 * @param array<string, mixed> $logData The entry.
	 *
	 * @return array{action: string, actieWeergave: string}
	 */
	private function action(array $logData): array {
		$orAction = $logData['action'] ?? 'create';
		$zgwAction = self::AUDIT_ACTIONS[$orAction] ?? $orAction;

		return ['action' => $zgwAction, 'actieWeergave' => self::AUDIT_ACTION_DISPLAY[$zgwAction] ?? ucfirst($orAction)];
	}//end action()
}//end class
