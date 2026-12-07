<?php

/**
 * The resident notice texts on the General tab (board DqSettingsGeneral, 'Tekst per melding').
 *
 * ADMIN-ONLY: the texts are instance-wide wording every resident receives.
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
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use InvalidArgumentException;
use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Notification\ResidentNoticeTexts;
use OCA\Dossiq\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

/**
 * Lists, saves, restores and previews the resident notice texts.
 *
 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
 */
class ResidentNoticeTextsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request The request.
	 * @param ResidentNoticeTexts $texts   The notice texts.
	 */
	public function __construct(
		IRequest $request,
		private readonly ResidentNoticeTexts $texts,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The four notices with their current and standard wording.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function index(): JSONResponse {
		return new JSONResponse(['notices' => $this->texts->list()]);
	}//end index()

	/**
	 * Save one notice's wording.
	 *
	 * @param string $key The notice.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function save(string $key): JSONResponse {
		return $this->answer(
			act: fn (): array => $this->texts->save(
				key: $key,
				subject: (string)$this->request->getParam('subject', ''),
				body: (string)$this->request->getParam('body', '')
			)
		);
	}//end save()

	/**
	 * Put one notice's standard wording back.
	 *
	 * @param string $key The notice.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function restore(string $key): JSONResponse {
		return $this->answer(act: fn (): array => $this->texts->restore(key: $key));
	}//end restore()

	/**
	 * The wording being edited, filled in for a case number.
	 *
	 * @param string $key The notice.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/instance-notice-texts/specs/admin-settings/spec.md#requirement-an-administrator-edits-the-text-of-each-resident-notice-req-ntx-001
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function preview(string $key): JSONResponse {
		return $this->answer(
			act: fn (): array => $this->texts->preview(
				key: $key,
				subject: (string)$this->request->getParam('subject', ''),
				body: (string)$this->request->getParam('body', ''),
				caseNumber: (string)$this->request->getParam('caseNumber', '')
			)
		);
	}//end preview()

	/**
	 * Run one act and answer its result, a refusal as 400, an unconfigured register as 503.
	 *
	 * @param callable(): array<string, mixed> $act The act.
	 *
	 * @return JSONResponse
	 */
	private function answer(callable $act): JSONResponse {
		try {
			return new JSONResponse($act());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_SERVICE_UNAVAILABLE);
		}
	}//end answer()
}//end class
