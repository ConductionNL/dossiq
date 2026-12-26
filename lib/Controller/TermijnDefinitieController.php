<?php

/**
 * Dossiq Termijn Definitie Controller
 *
 * The admin settings surface for statutory term definitions (AWB 4:13/4:14).
 *
 * Closes the `/api/termijn/definities` half of procest#794 (now `/api/deadlines/definitions`). `DeadlineDefinitionsTab.vue`
 * has always called this collection; `appinfo/routes.php` declared
 * `/api/termijn/instances*` and nothing else, so every request was answered by
 * Nextcloud's own HTML page under HTTP 200. The tab uses the correct
 * `Array.isArray(x) ? x : (x?.results || [])` guard, which discarded the HTML
 * and left an empty table with no error — the guard is right, the route was
 * missing.
 *
 * Versioning is the caller's contract, per REQ-TERM-ADMIN-001: editing a
 * definition closes the prior version (`validUntil = today`) and creates a new
 * one (`validFrom = today + 1`), so cases in flight keep the definition they
 * started under. This controller persists what it is given and does not
 * re-derive those dates; `TermService::getTermijnDefinitie()` is what reads
 * them back, and it already selects the version active on a given day.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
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
 * @spec openspec/specs/termijn-verification-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Kernel\Contracts\CaseDateNormaliserInterface;
use OCA\Dossiq\Kernel\Contracts\ConfiguredRegistryServiceInterface;
use OCA\Dossiq\Kernel\Contracts\TermEndRollInterface;
use OCA\Dossiq\Settings\AdminSettings;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\ValidationException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Admin CRUD for TermijnDefinities.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/termijn-verification-admin/spec.md
 */
class TermijnDefinitieController extends Controller {

	/**
	 * Config key naming the TermijnDefinitie schema.
	 *
	 * @var string
	 */
	private const SCHEMA_DEFINITIE = 'termijn_definitie_schema';

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request.
	 * @param ConfiguredRegistryServiceInterface $registry Generic configured-schema registry CRUD.
	 * @param LoggerInterface $logger Logger.
	 * @param CaseDateNormaliserInterface $dates The one date path, which knows the zone.
	 * @param TermEndRollInterface $ends The Algemene termijnenwet roll, which knows whether a calendar answers.
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ConfiguredRegistryServiceInterface $registry,
		private readonly LoggerInterface $logger,
		private readonly CaseDateNormaliserInterface $dates,
		private readonly TermEndRollInterface $ends,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * List every TermijnDefinitie, all versions.
	 *
	 * The admin tab shows the full version history and decides for itself which
	 * rows are currently in force, so this deliberately does not filter by
	 * validity — unlike `TermService::getTermijnDefinitie()`, which resolves
	 * the one version active on a given day.
	 *
	 * @return JSONResponse The definitions as a JSON array.
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(
			data: $this->registry->list(schemaConfigKey: self::SCHEMA_DEFINITIE),
			statusCode: Http::STATUS_OK
		);
	}//end index()

	/**
	 * What the terms on this instance are counted against.
	 *
	 * WHY THE ADMIN PAGE ASKS AT ALL. Two facts decide every statutory date
	 * on this instance and neither of them is visible from the definitions
	 * themselves: which zone a day is counted in, and whether an organisation
	 * calendar is answering. A term whose roll was asked for and could not be
	 * made looks exactly like a term that did not need one, so the page says
	 * which of the two it is instead of leaving an administrator to infer it
	 * from dates that are all plausible.
	 *
	 * @return JSONResponse The zone and whether the calendar answers.
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function calendar(): JSONResponse {
		return new JSONResponse(
			data: [
				'timezone' => $this->dates->timeZone()->getName(),
				'rollAvailable' => $this->ends->calendarAnswers(),
			],
			statusCode: Http::STATUS_OK
		);
	}//end calendar()

	/**
	 * Create a TermijnDefinitie version.
	 *
	 * @return JSONResponse The created definition.
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function create(): JSONResponse {
		return $this->persist(id: null, statusCode: Http::STATUS_CREATED);
	}//end create()

	/**
	 * Update a TermijnDefinitie — in practice, closing a prior version.
	 *
	 * @param string $id The definition id.
	 *
	 * @return JSONResponse The updated definition.
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function update(string $id): JSONResponse {
		// The save is PUT-semantic and upserts: a partial body nulled the fields it
		// left out (and failed on a required one as a 500), a made-up id created a
		// row under that id. Lay the body over the stored row; an unknown id is 404.
		$stored = $this->stored(id: $id);
		if ($stored === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return $this->persist(id: $id, statusCode: Http::STATUS_OK, base: $stored);
	}//end update()

	/**
	 * The stored definition with this id, without its metadata, or null.
	 *
	 * @param string $id The definition's uuid.
	 *
	 * @return array<string, mixed>|null The stored row, or null when there is none.
	 */
	private function stored(string $id): ?array {
		foreach ($this->registry->list(schemaConfigKey: self::SCHEMA_DEFINITIE) as $row) {
			if ((string)($row['@self']['id'] ?? $row['id'] ?? '') === $id) {
				unset($row['@self'], $row['id'], $row['uuid']);
				return $row;
			}
		}

		return null;
	}//end stored()

	/**
	 * Save a definition from the request body.
	 *
	 * @param string|null $id Existing id, or null to create.
	 * @param int $statusCode Status to return on success.
	 * @param array<string, mixed> $base The stored row the body is laid over, empty for a new one.
	 *
	 * @return JSONResponse The saved definition, or an error.
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	private function persist(?string $id, int $statusCode, array $base = []): JSONResponse {
		$data = $this->request->getParams();
		unset($data['_route'], $data['id'], $data['uuid'], $data['@self']);
		$data = array_merge($base, $data);

		try {
			$saved = $this->registry->save(
				schemaConfigKey: self::SCHEMA_DEFINITIE,
				data: $data,
				id: $id
			);
			return new JSONResponse(data: $saved, statusCode: $statusCode);
		} catch (Throwable $e) {
			return $this->saveFailure(error: $e);
		}
	}//end persist()

	/**
	 * The response for a save that failed.
	 *
	 * @param Throwable $error What went wrong.
	 *
	 * @return JSONResponse A 422 for a body the schema refuses, a 500 otherwise (logged).
	 */
	private function saveFailure(Throwable $error): JSONResponse {
		// A body the schema refuses is the caller's mistake, not a server failure.
		if ($this->isRefusedBody(error: $error) === true) {
			return new JSONResponse(['message' => $error->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$this->logger->error(
			'Failed to save TermijnDefinitie: ' . $error->getMessage(),
			['app' => $this->appName]
		);
		return new JSONResponse(
			['message' => 'Failed to save term definition: ' . $error->getMessage()],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end saveFailure()

	/**
	 * Whether a save failed because the schema refused the body.
	 *
	 * @param Throwable $error What went wrong.
	 *
	 * @return bool True for a refused body.
	 */
	private function isRefusedBody(Throwable $error): bool {
		return $error instanceof RuntimeException
			|| $error instanceof ValidationException
			|| $error instanceof CustomValidationException;
	}//end isRefusedBody()

	/**
	 * index() on its old address.
	 *
	 * Deprecated alias of GET /api/deadlines/definitions; remove after the next major.
	 *
	 * @return JSONResponse
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function indexLegacyPath(): JSONResponse {
		return $this->index();
	}//end indexLegacyPath()

	/**
	 * calendar() on its old address.
	 *
	 * Deprecated alias of /api/deadlines/calendar; remove after the next major.
	 *
	 * @return JSONResponse
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijnbewaking-schemas/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function calendarLegacyPath(): JSONResponse {
		return $this->calendar();
	}//end calendarLegacyPath()

	/**
	 * create() on its old address.
	 *
	 * Deprecated alias of POST /api/deadlines/definitions; remove after the next major.
	 *
	 * @return JSONResponse
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function createLegacyPath(): JSONResponse {
		return $this->create();
	}//end createLegacyPath()

	/**
	 * update() on its old address.
	 *
	 * Deprecated alias of PATCH /api/deadlines/definitions/{id}; remove after the next major.
	 *
	 * @param string $id The definition id.
	 *
	 * @return JSONResponse
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Dossiq\Settings\AdminSettings::class)
	 *
	 * @spec openspec/specs/termijn-verification-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function updateLegacyPath(string $id): JSONResponse {
		return $this->update(id: $id);
	}//end updateLegacyPath()
}//end class
