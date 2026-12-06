<?php

/**
 * A dashboard widget that opens the app's dashboard page.
 *
 * @category Dashboard
 * @package  OCA\Dossiq\Dashboard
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
 * @spec openspec/specs/dashboard/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Dashboard;

use OCA\Dossiq\Kernel\AppIdentity;
use OCA\Dossiq\Service\Dashboard\WidgetAudience;
use OCA\Dossiq\Service\Support\PageAssets;
use OCP\Dashboard\IConditionalWidget;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Override;

/**
 * The icon, link and scripts every dashboard page widget shares; a widget
 * names only its id, title and order.
 *
 * @spec openspec/specs/dashboard/spec.md
 */
abstract class DashboardPageWidget implements IConditionalWidget {
	/**
	 * Constructor.
	 *
	 * @param IL10N          $l10n        L10N service
	 * @param IURLGenerator  $url         URL generator
	 * @param WidgetAudience $audience    The groups that may see the widget
	 * @param IUserSession   $userSession The signed-in user
	 */
	public function __construct(
		protected readonly IL10N $l10n,
		private readonly IURLGenerator $url,
		private readonly WidgetAudience $audience,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * Whether the signed-in user is in the widget's audience; outside it the dashboard never lists the widget.
	 *
	 * @return bool True when the widget is offered to this user.
	 *
	 * @spec openspec/specs/dashboard-widget-visibility/spec.md#requirement-req-dwv-002-a-user-outside-the-audience-never-sees-the-widget
	 */
	#[Override]
	public function isEnabled(): bool {
		return $this->audience->admits(widgetId: $this->getId(), userId: $this->userSession->getUser()?->getUID());
	}//end isEnabled()

	/**
	 * Get the CSS icon class for this widget.
	 *
	 * @inheritDoc
	 * @return string The icon CSS class
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getIconClass(): string {
		return 'icon-dossiq-widget';
	}//end getIconClass()

	/**
	 * Get the URL for the widget's full view.
	 *
	 * @inheritDoc
	 * @return string|null The widget URL or null
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 */
	#[Override]
	public function getUrl(): ?string {
		return $this->url->linkToRouteAbsolute(AppIdentity::APP_ID . '.dashboard.page');
	}//end getUrl()

	/**
	 * Load the widget scripts and styles.
	 *
	 * @inheritDoc
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md
	 * @spec openspec/specs/dashboard-widgets-on-demand/spec.md
	 * @spec openspec/changes/dashboard-widgets-translations-on-demand/specs/dashboard-widgets-on-demand/spec.md
	 */
	#[Override]
	public function load(): void {
		// Only the registrar: Nextcloud runs load() for every enabled widget on every
		// Dashboard, shown or not. The widgets, the shared nextcloud-vue chunk and its
		// stylesheet load on the first dossiq widget the Dashboard draws
		// (src/dashboardWidgets.js). The "l10n" in its file name keeps core from adding
		// dossiq's whole catalogue (Util::addScript skips a file named so); the
		// registrar loads it with the widgets.
		$assets = new PageAssets();
		$assets->addScript(application: AppIdentity::APP_ID, file: AppIdentity::APP_ID . '-dashboardWidgets-l10nOnDemand');
		$assets->addStyle(application: AppIdentity::APP_ID, file: 'dashboardWidgets');
	}//end load()
}//end class
