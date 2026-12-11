<?php

/**
 * Dossiq LocationBagCheckController.
 *
 * GET /api/locations/bag-check tells the Add location dialog whether a saved
 * location is checked against the BAG: `on` (integriq is asked on save),
 * `off` (the location is saved and marked not checked) or `unavailable` (the
 * check is on, but integriq is missing or too old to read the BAG, so a BAG
 * address cannot be saved until an administrator fixes that). The dialog
 * shows it before the reader saves, as board DqCaseLocation draws it.
 *
 * @category Controller
 * @package  OCA\Dossiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller;

use OCA\Dossiq\Controller\Support\SignedIn;
use OCA\Dossiq\Kernel\Contracts\BagObjectReaderInterface;
use OCA\Dossiq\Kernel\Contracts\IntegrationModeInterface;
use OCA\Dossiq\Kernel\Contracts\LocationBagValidationListenerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Says whether the BAG check runs when a location is saved.
 *
 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
 *
 * @psalm-suppress UnusedClass
 */
class LocationBagCheckController extends Controller {

	/**
	 * The check runs on save.
	 */
	public const STATE_ON = 'on';

	/**
	 * The check is switched off: a location is saved as not checked.
	 */
	public const STATE_OFF = 'off';

	/**
	 * The check is on but cannot run, so a BAG address is refused on save.
	 */
	public const STATE_UNAVAILABLE = 'unavailable';

	/**
	 * Constructor.
	 *
	 * @param string                    $appName         App name.
	 * @param IRequest                  $request         Request.
	 * @param IntegrationModeInterface  $integrationMode Reads `integration.bag.check`.
	 * @param BagObjectReaderInterface  $bagReader       Says whether integriq can read the BAG.
	 * @param IUserSession              $userSession     User session.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IntegrationModeInterface $integrationMode,
		private readonly BagObjectReaderInterface $bagReader,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The BAG check state: `{ state: on|off|unavailable, reason }`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/bag-location-save-validation/spec.md#requirement-the-location-dialog-shows-the-bag-check-state
	 */
	#[NoAdminRequired]
	public function state(): JSONResponse {
		$refusal = (new SignedIn())->refusal(session: $this->userSession);
		if ($refusal !== null) {
			return $refusal;
		}

		$switch = $this->integrationMode->setting(integration: 'bag', key: 'check');
		if ($switch !== LocationBagValidationListenerInterface::CHECK_ON) {
			return new JSONResponse(['state' => self::STATE_OFF, 'reason' => '']);
		}

		$reason = $this->bagReader->readiness();
		if ($reason !== '') {
			return new JSONResponse(['state' => self::STATE_UNAVAILABLE, 'reason' => $reason]);
		}

		return new JSONResponse(['state' => self::STATE_ON, 'reason' => '']);
	}//end state()
}//end class
