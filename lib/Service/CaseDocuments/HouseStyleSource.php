<?php

/**
 * Dossiq house style source
 *
 * What a starting document takes from the organisation's house style:
 * Nextcloud theming's name, primary colour and logo. Off unless the
 * administrator switches it on (`starting_documents_follow_house_style`),
 * so an instance that never sets it files its starting documents unchanged.
 *
 * @category Service
 * @package  OCA\Dossiq\Service\CaseDocuments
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
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\Dossiq\Service\CaseDocuments;

use OCA\Dossiq\Kernel\AppIdentity;
use OCP\Files\AppData\IAppDataFactory;
use OCP\IConfig;
use Throwable;

/**
 * Reads the house style a starting document follows, from Nextcloud theming.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 */
class HouseStyleSource {

	/**
	 * The app config key that switches it on.
	 */
	public const CONFIG_KEY = 'starting_documents_follow_house_style';

	/**
	 * Values of the switch that mean on.
	 */
	private const ON = ['1', 'true', 'yes', 'on'];

	/**
	 * Constructor.
	 *
	 * @param IConfig         $config         Theming's values and the switch.
	 * @param IAppDataFactory $appDataFactory Theming's uploaded logo.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IAppDataFactory $appDataFactory,
	) {
	}//end __construct()

	/**
	 * The house style to follow, or null when the switch is off.
	 *
	 * Only what the administrator set counts: an unset name, colour or logo
	 * is absent, so Nextcloud's own defaults never land in a document.
	 *
	 * @return array{name: string, primary: string, logo: string}|null Name, primary colour as six hex digits, PNG logo bytes; '' when unset.
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
	 */
	public function current(): ?array {
		$switch = strtolower(trim($this->config->getAppValue(AppIdentity::APP_ID, self::CONFIG_KEY, '')));
		if (in_array($switch, self::ON, true) === false) {
			return null;
		}

		$name = trim($this->config->getAppValue('theming', 'name', ''));

		return ['name' => $name, 'primary' => $this->primary(), 'logo' => $this->logo()];
	}//end current()

	/**
	 * The theming primary colour as six upper-case hex digits, '' when it is unset or not a colour.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
	 */
	private function primary(): string {
		$colour = $this->config->getAppValue('theming', 'primary_color', '');
		if ($colour === '') {
			$colour = $this->config->getAppValue('theming', 'color', '');
		}

		$primary = strtoupper(ltrim(trim($colour), '#'));
		if (preg_match('/^[0-9A-F]{6}$/', $primary) !== 1) {
			return '';
		}

		return $primary;
	}//end primary()

	/**
	 * The uploaded theming logo when it is a PNG, else ''.
	 *
	 * @return string
	 */
	private function logo(): string {
		if ($this->config->getAppValue('theming', 'logoMime', '') !== 'image/png') {
			return '';
		}

		try {
			return self::pngLogoIn(root: $this->appDataFactory->get('theming'));
		} catch (Throwable) {
			return '';
		}
	}//end logo()

	/**
	 * The logo file's bytes from the first images folder that has one, when it is a PNG, else ''.
	 *
	 * Nextcloud 28 and later keep the images under global/; earlier ones at the top.
	 *
	 * @param object $root The theming app data folder.
	 *
	 * @return string
	 */
	private static function pngLogoIn(object $root): string {
		foreach ([['global', 'images'], ['images']] as $path) {
			try {
				$folder = self::folderAt(root: $root, path: $path);
			} catch (Throwable) {
				continue;
			}

			$bytes = $folder->getFile('logo')->getContent();
			if (str_starts_with($bytes, "\x89PNG") === true) {
				return $bytes;
			}
		}

		return '';
	}//end pngLogoIn()

	/**
	 * The folder at a path of one or two names under the root.
	 *
	 * @param object             $root The theming app data folder.
	 * @param array<int, string> $path The folder names.
	 *
	 * @return object The folder.
	 *
	 * @throws Throwable When a folder on the path is missing.
	 */
	private static function folderAt(object $root, array $path): object {
		$folder = $root->getFolder($path[0]);
		if (isset($path[1]) === true) {
			$folder = $folder->getFolder($path[1]);
		}

		return $folder;
	}//end folderAt()
}//end class
