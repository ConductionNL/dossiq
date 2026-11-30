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
use OCP\App\IAppManager;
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
 * @spec openspec/changes/admin-settings-tabs/tasks.md
 */
class AdminSettingsReads {
	/**
	 * The path of dossiq's own settings read, whose `config.register` names the mapped register.
	 */
	public const SETTINGS_PATH = '/apps/dossiq/api/settings';

	/**
	 * OpenRegister's register list, read by the Configuration card's register mapping.
	 */
	public const REGISTERS_PATH = '/apps/openregister/api/registers';

	/**
	 * OpenRegister's controller that answers the register list and a register's schemas.
	 */
	private const OPENREGISTER_REGISTERS = 'OCA\OpenRegister\Controller\RegistersController';

	/**
	 * The reads the page sends at load: the path a section names as its url,
	 * and the action that answers its GET.
	 *
	 * @var array<string, array{0: class-string, 1: string}>
	 */
	public const READS = [
		self::SETTINGS_PATH => [SettingsController::class, 'index'],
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
	 * @param ContainerInterface $container  Builds an action's controller only when the form renders.
	 * @param IAppManager        $appManager Whether OpenRegister is there to answer its reads.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * The body of every read that answers 200, by path.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/admin-settings-tabs/tasks.md
	 */
	public function answers(): array {
		$answers = [];
		foreach (self::READS as $path => [$controller, $action]) {
			$body = $this->answerOf(controller: $controller, action: $action);
			if ($body !== null) {
				$answers[$path] = $body;
			}
		}

		return array_merge($answers, $this->registerMappingAnswers(settings: ($answers[self::SETTINGS_PATH] ?? null)));
	}//end answers()

	/**
	 * The two OpenRegister reads the Configuration card's register mapping sends
	 * at load: the register list and the mapped register's schemas.
	 *
	 * The card sits above the fold on `#system`, so its reads were left in the
	 * page's first burst after the other cards moved near view
	 * (admin-settings-tabs 2.3). OpenRegister's own actions answer them here, for
	 * the same user, under the paths the mapping requests
	 * (nextcloud-vue `CnRegisterMapping` reads them through the shared settings
	 * read). Without OpenRegister, or without a mapped register, the page reads
	 * them itself as before.
	 *
	 * @param mixed $settings The `/api/settings` answer, if the form had one.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/admin-settings-tabs/tasks.md
	 */
	private function registerMappingAnswers(mixed $settings): array {
		if ($this->appManager->isInstalled('openregister') === false) {
			return [];
		}

		$answers   = [];
		$registers = $this->answerOf(controller: self::OPENREGISTER_REGISTERS, action: 'index');
		if ($registers !== null) {
			$answers[self::REGISTERS_PATH] = $registers;
		}

		$register = $this->mappedRegister(settings: $settings);
		if ($register === null) {
			return $answers;
		}

		$schemas = $this->answerOf(controller: self::OPENREGISTER_REGISTERS, action: 'schemas', arguments: ['id' => $register]);
		if ($schemas !== null) {
			$answers[self::REGISTERS_PATH.'/'.rawurlencode($register).'/schemas'] = $schemas;
		}

		return $answers;
	}//end registerMappingAnswers()

	/**
	 * The register the settings map cases to, as the mapping asks for its schemas.
	 *
	 * @param mixed $settings The `/api/settings` answer.
	 *
	 * @return string|null The register id, or null when none is mapped.
	 *
	 * @spec openspec/changes/admin-settings-tabs/tasks.md
	 */
	private function mappedRegister(mixed $settings): ?string {
		$register = null;
		if (is_array($settings) === true && is_array($settings['config'] ?? null) === true) {
			$register = $settings['config']['register'] ?? null;
		}

		if ((is_string($register) === true || is_int($register) === true) && (string) $register !== '') {
			return (string) $register;
		}

		return null;
	}//end mappedRegister()

	/**
	 * The body one action answers, or null when it does not answer 200.
	 *
	 * @param string               $controller The controller's class name.
	 * @param string               $action     The action.
	 * @param array<string, mixed> $arguments  The action's arguments, by name.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/admin-settings-tabs/tasks.md
	 */
	private function answerOf(string $controller, string $action, array $arguments=[]): mixed {
		try {
			$response = $this->container->get($controller)->$action(...$arguments);
		} catch (Throwable) {
			return null;
		}

		if ($response instanceof JSONResponse === false || $response->getStatus() !== Http::STATUS_OK) {
			return null;
		}

		return $response->getData();
	}//end answerOf()
}//end class
