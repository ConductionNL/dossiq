<?php

/**
 * Dossiq registry object write.
 *
 * Saves a mandate registry object from the request body the way the mandate
 * controllers answer it: without the route and identity keys, 201 for a
 * create, 200 for an update, 422 for a save the registry refuses and a
 * logged 500 for anything else.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller\Support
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
 * @spec openspec/specs/mandaat-matrix/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Kernel\Contracts\MandaatRegistryServiceInterface;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Creates and updates mandate registry objects from a request body.
 *
 * @spec openspec/specs/mandaat-matrix/spec.md
 */
final class RegistryObjectWrite {

	/**
	 * The registry service.
	 *
	 * @var MandaatRegistryServiceInterface
	 */
	public MandaatRegistryServiceInterface $registry;

	/**
	 * The request whose body is saved.
	 *
	 * @var IRequest
	 */
	public IRequest $request;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	public LoggerInterface $logger;

	/**
	 * Create a registry object; 201 on success.
	 *
	 * @param string $schemaConfigKey Config key naming the schema.
	 *
	 * @return JSONResponse The saved object, or an error.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md
	 */
	public function create(string $schemaConfigKey): JSONResponse {
		return $this->persist(schemaConfigKey: $schemaConfigKey, id: null);
	}//end create()

	/**
	 * Update a registry object; 200 on success.
	 *
	 * @param string $schemaConfigKey Config key naming the schema.
	 * @param string $id              The existing id.
	 *
	 * @return JSONResponse The saved object, or an error.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md
	 */
	public function update(string $schemaConfigKey, string $id): JSONResponse {
		// The save is PUT-semantic and upserts: a partial body nulled the fields it left out
		// (and failed on a required one), a made-up id created a row under that id.
		$stored = $this->stored(schemaConfigKey: $schemaConfigKey, id: $id);
		if ($stored === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->persist(schemaConfigKey: $schemaConfigKey, id: $id, base: $stored);
	}//end update()

	/**
	 * Whether a registry object with this id exists.
	 *
	 * @param string $schemaConfigKey Config key naming the schema.
	 * @param string $id              The id to look for.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md
	 */
	public function exists(string $schemaConfigKey, string $id): bool {
		return $this->stored(schemaConfigKey: $schemaConfigKey, id: $id) !== null;
	}//end exists()

	/**
	 * The stored fields of a registry object, without its identity keys, or null.
	 *
	 * @param string $schemaConfigKey Config key naming the schema.
	 * @param string $id              The id to look for.
	 *
	 * @return array<string, mixed>|null
	 */
	private function stored(string $schemaConfigKey, string $id): ?array {
		foreach ($this->registry->list(schemaConfigKey: $schemaConfigKey) as $row) {
			$rowId = (string)($row['@self']['id'] ?? $row['id'] ?? '');
			if ($rowId === $id) {
				unset($row['@self'], $row['id'], $row['uuid']);
				return $row;
			}
		}

		return null;
	}//end stored()

	/**
	 * Save a registry object from the request body.
	 *
	 * @param string      $schemaConfigKey Config key naming the schema.
	 * @param string|null $id              Existing id, or null to create.
	 * @param array       $base            The stored fields the body is laid over (update).
	 *
	 * @return JSONResponse The saved object, or an error.
	 *
	 * @spec openspec/specs/mandaat-matrix/spec.md
	 */
	private function persist(string $schemaConfigKey, ?string $id, array $base=[]): JSONResponse {
		$data = $this->request->getParams();
		unset($data['_route'], $data['id'], $data['uuid'], $data['@self']);
		$data = array_merge($base, $data);

		try {
			$saved = $this->registry->save(schemaConfigKey: $schemaConfigKey, data: $data, id: $id);
			return new JSONResponse(data: $saved, statusCode: $this->successStatus(id: $id));
		} catch (RuntimeException $e) {
			return new JSONResponse(
				['message' => $e->getMessage()],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		} catch (ValidationException | CustomValidationException $e) {
			// A body the schema refuses is the caller's mistake, not a server failure.
			return new JSONResponse(
				['message' => $e->getMessage()],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Failed to save mandate registry object (' . $schemaConfigKey . '): ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID]
			);
			return new JSONResponse(
				['message' => 'Failed to save: ' . $e->getMessage()],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end persist()

	/**
	 * The status a successful save answers: 201 for a create, 200 for an update.
	 *
	 * @param string|null $id Existing id, or null for a create.
	 *
	 * @return int
	 */
	private function successStatus(?string $id): int {
		if ($id === null) {
			return Http::STATUS_CREATED;
		}

		return Http::STATUS_OK;
	}//end successStatus()
}//end class
