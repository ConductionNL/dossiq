<?php

/**
 * Dossiq map Content-Security-Policy registrar (boot-time subscription).
 *
 * Allowlists the map hosts dossiq's location widget needs. Split out of
 * Application so the tile-host list sits in one small, obviously-reviewable
 * class next to the reason it exists.
 *
 * @category AppInfo
 * @package  OCA\Dossiq\AppInfo\Registrar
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
 * @spec openspec/specs/beschikking-generatie/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\AppInfo\Registrar;

use OCA\Dossiq\Service\Map\MapLayerHosts;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Security\CSP\AddContentSecurityPolicyEvent;

/**
 * Allowlists the base-map tile hosts and the geocoder.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/beschikking-generatie/spec.md
 */
class MapCspRegistrar {
	/**
	 * Allowlist the map hosts: base-map tiles (img-src) and the address-search
	 * geocoder (connect-src).
	 *
	 * Leaflet loads tiles as plain `<img>` elements, so Nextcloud's default
	 * Content-Security-Policy (`img-src 'self' data: blob:`) blocks every
	 * third-party tile server. The tile hosts here mirror `mapConfig.basemaps` in
	 * `src/manifest.json` and the base maps offered by the location widget — keep
	 * them in step, or a base map the user can pick from the switcher will
	 * silently render blank (CSP blocks the request outright, so nothing even
	 * shows up in the network log — look in the console).
	 *
	 * Dossiq declares these itself rather than relying on another app: the OSM
	 * host happened to be allowed only because the (optional) Nextcloud `maps` app
	 * pushes a default policy, so the map broke on any instance without it.
	 *
	 * NC merges policies additively and never narrows, so this is idempotent and
	 * cannot loosen anything another app already set.
	 *
	 * The policy is added when Nextcloud builds a page's Content-Security-Policy
	 * (`AddContentSecurityPolicyEvent`), not at boot: boot runs on every request
	 * of every app, and an API or WebDAV request never builds a policy, so it
	 * used to pay for the container lookups and the layer-host read for nothing.
	 * Subscribing a closure costs no lookup.
	 *
	 * @param IEventDispatcher $dispatcher The live event dispatcher.
	 * @param mixed            $server     Server container (passed in from boot()).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function register(IEventDispatcher $dispatcher, $server): void {
		$dispatcher->addListener(
			AddContentSecurityPolicyEvent::class,
			function (Event $event) use ($server): void {
				if ($event instanceof AddContentSecurityPolicyEvent === false) {
					return;
				}

				try {
					$event->addPolicy($this->policy(server: $server));
				} catch (\Throwable $e) {
					// Degrade to "no base map" rather than failing the page.
					unset($e);
				}
			}
		);
	}//end register()

	/**
	 * The map policy: base-map tiles (img-src), the geocoder (connect-src) and
	 * the configured layer hosts.
	 *
	 * @param mixed $server Server container.
	 *
	 * @return ContentSecurityPolicy
	 *
	 * @spec openspec/specs/beschikking-generatie/spec.md
	 */
	public function policy($server): ContentSecurityPolicy {
		$policy = new ContentSecurityPolicy();
		// Base-map tiles.
		$policy->addAllowedImageDomain('https://*.tile.openstreetmap.org');
		$policy->addAllowedImageDomain('https://*.tile.openstreetmap.fr');
		$policy->addAllowedImageDomain('https://*.tile.opentopomap.org');
		// PDOK WMS map layers (aerial photo, land-use plans): one image per tile.
		$policy->addAllowedImageDomain('https://service.pdok.nl');
		// Address search (forward geocoding) in the location widget.
		$policy->addAllowedConnectDomain('https://nominatim.openstreetmap.org');
		// The hosts of the map layers an administrator configured (WMS, WFS,
		// ArcGIS): each is an image per tile, and a host left out draws blank.
		foreach ($this->layerHosts(server: $server) as $host) {
			$policy->addAllowedImageDomain($host);
		}

		return $policy;
	}//end policy()

	/**
	 * The configured map layer hosts, or none when they cannot be read.
	 *
	 * @param mixed $server Server container.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/gis-integration/spec.md#requirement-the-map-can-show-layers-from-an-arcgis-service-req-crs-41
	 */
	private function layerHosts($server): array {
		try {
			$hosts = $server->get(MapLayerHosts::class);
		} catch (\Throwable) {
			return [];
		}

		if ($hosts instanceof MapLayerHosts === false) {
			return [];
		}

		return $hosts->hosts();
	}//end layerHosts()
}//end class
