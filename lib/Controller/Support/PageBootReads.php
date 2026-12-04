<?php

/**
 * Dossiq page boot reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\Dossiq\Controller\Support
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/dossiq
 *
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */

declare(strict_types=1);

namespace OCA\Dossiq\Controller\Support;

use OCA\Dossiq\Controller\ManifestController;
use OCA\Dossiq\Controller\MyTeamController;
use OCA\Dossiq\Controller\PreferencesController;
use OCA\Dossiq\Controller\SettingsController;
use OCA\Dossiq\Controller\SetupController;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Services\IInitialState;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers, while the SPA page renders, the GETs every dossiq page sends at boot.
 *
 * The shell asks the same reads on every page before anything else: the
 * per-user manifest, the settings, the reader's teams, the saved-view menu
 * preference and (for an administrator) the setup status. Sent as their own
 * requests they share the boot burst with the page's data reads, each paying
 * Nextcloud's per-request bootstrap. Here they are answered in-process
 * through the same controller actions, for the signed-in user, and carried
 * in the page: `boot_reads` (a list of `{path, data}`, served once each by
 * `src/services/bootReads.js`) and nextcloud-vue's `setup_status`.
 *
 * A read that does not answer 200, or fails, is left out, so the browser asks
 * it as before. The setup status is carried only for an administrator (the
 * endpoint is an admin setting); everyone else still asks it.
 *
 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
 */
final class PageBootReads {

	/**
	 * The initial-state key the client reads the carried GETs from.
	 *
	 * @var string
	 */
	public const STATE_KEY = 'boot_reads';

	/**
	 * The preference every page's saved-view menu reads at boot.
	 *
	 * @var string
	 */
	public const SAVED_VIEW_MENU = 'cn_saved_view_menu';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   Resolves the controllers lazily, so a page that carries nothing builds none.
	 * @param AdminCaller        $adminCaller Whether the reader is an administrator.
	 * @param LoggerInterface    $logger      A failing read never breaks the page.
	 *
	 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly AdminCaller $adminCaller,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Provide `boot_reads` and, for an administrator, `setup_status` to the page.
	 *
	 * @param IInitialState $state The page's initial state.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
	 */
	public function provideTo(IInitialState $state): void {
		if ($this->adminCaller->getUser() === null) {
			return;
		}

		$state->provideInitialState(self::STATE_KEY, $this->reads());

		if ($this->adminCaller->isAdmin() === true) {
			$setup = $this->answer(read: fn (): mixed => $this->container->get(SetupController::class)->status());
			if ($setup !== null) {
				$state->provideInitialState('setup_status', $setup);
			}
		}
	}//end provideTo()

	/**
	 * The carried GETs: `{path, data}` for each read that answered 200.
	 *
	 * @return list<array{path: string, data: mixed}> The reads.
	 *
	 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
	 */
	public function reads(): array {
		$reads = [
			'/api/manifest'                               => fn (): mixed => $this->container->get(ManifestController::class)->manifest(),
			'/api/settings'                               => fn (): mixed => $this->container->get(SettingsController::class)->index(),
			'/api/me/team'                                => fn (): mixed => $this->container->get(MyTeamController::class)->show(),
			'/api/preferences/'.self::SAVED_VIEW_MENU     => fn (): mixed => $this->container->get(PreferencesController::class)
				->getPreference(key: self::SAVED_VIEW_MENU),
		];

		$carried = [];
		foreach ($reads as $path => $read) {
			$data = $this->answer(read: $read);
			if ($data !== null) {
				$carried[] = ['path' => $path, 'data' => $data];
			}
		}

		return $carried;
	}//end reads()

	/**
	 * Run one read and return its data when it answered 200.
	 *
	 * @param callable $read Returns the controller's response.
	 *
	 * @return mixed The response data, or null when the read is left to the browser.
	 *
	 * @spec openspec/changes/page-carries-its-boot-reads/specs/page-boot-reads/spec.md#requirement-every-dossiq-page-carries-the-reads-its-shell-asks-at-boot
	 */
	private function answer(callable $read): mixed {
		try {
			$response = $read();
		} catch (Throwable $e) {
			$this->logger->debug('dossiq: a boot read was left to the browser: {message}', ['message' => $e->getMessage()]);
			return null;
		}

		// JSONResponse and DataResponse both carry getData().
		if ($response instanceof Response === false || method_exists($response, 'getData') === false
			|| $response->getStatus() !== Http::STATUS_OK
		) {
			return null;
		}

		return $response->getData();
	}//end answer()
}//end class
