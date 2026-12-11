<?php

/**
 * Dossiq Admin Settings Reads
 *
 * The settings reads the admin page sends at load, answered in the form's own
 * request so the page can hand them to its sections instead of asking again.
 *
 * @category Settings
 * @package  OCA\Dossiq\Settings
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Settings;

use OCA\Dossiq\Controller\AiSettingsController;
use OCA\Dossiq\Controller\BackgroundServiceAccountController;
use OCA\Dossiq\Controller\CaseEmailMatchController;
use OCA\Dossiq\Controller\EmailSettingsController;
use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Controller\StoreController;
use OCA\Dossiq\Controller\WidgetAudienceController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Answers the admin page's settings GETs in the form's request.
 *
 * Every read the page starts at load is a full Nextcloud bootstrap; about
 * eleven start at once and each then takes 200-570 ms instead of ~45 ms
 * (PERF-HANDOFF, admin-settings-tabs 2.3). The form has already bootstrapped,
 * so it runs the same controller actions here and the page seeds its
 * sections with the bodies (nextcloud-vue `seedSettingsReads`).
 *
 * Only an action that answers 200 is passed on: the action's own checks run
 * for the same user as its GET would, so a refused read (a delegated admin on
 * an admin-only action) is simply left for the page to send, and refused
 * again. An action that throws is left out the same way.
 *
 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
 */
class AdminSettingsReads {
	/**
	 * The reads the page sends at load: the path a section names as its url,
	 * and the action that answers its GET.
	 *
	 * @var array<string, array{0: class-string, 1: string}>
	 */
	public const READS = [
		'/apps/dossiq/api/settings' => [SettingsController::class, 'index'],
		'/apps/dossiq/api/settings/background-service-account' => [BackgroundServiceAccountController::class, 'show'],
		'/apps/dossiq/api/settings/widget-audience' => [WidgetAudienceController::class, 'show'],
		'/apps/dossiq/api/settings/email' => [EmailSettingsController::class, 'getSettings'],
		'/apps/dossiq/api/settings/email/mail-accounts' => [EmailSettingsController::class, 'mailAccounts'],
		'/apps/dossiq/api/settings/email-case-matching/instance' => [CaseEmailMatchController::class, 'getInstanceSettings'],
		'/apps/dossiq/api/ai/settings' => [AiSettingsController::class, 'getSettings'],
		'/apps/dossiq/api/store/settings' => [StoreController::class, 'getSettings'],
	];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Builds an action's controller only when the form renders.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The body of every read that answers 200, by path.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	public function answers(): array {
		$answers = [];
		foreach (self::READS as $path => [$controller, $action]) {
			$body = $this->answerOf(controller: $controller, action: $action);
			if ($body !== null) {
				$answers[$path] = $body;
			}
		}

		return $answers;
	}//end answers()

	/**
	 * The body one action answers, or null when it does not answer 200.
	 *
	 * @param class-string $controller The controller.
	 * @param string       $action     The action.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/archive/2026-12-04-admin-settings-tabs/tasks.md
	 */
	private function answerOf(string $controller, string $action): mixed {
		try {
			$response = $this->container->get($controller)->$action();
		} catch (Throwable) {
			return null;
		}

		if ($response instanceof JSONResponse === false || $response->getStatus() !== Http::STATUS_OK) {
			return null;
		}

		return $response->getData();
	}//end answerOf()
}//end class
