<?php

/**
 * HouseStyleSource tests
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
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

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\HouseStyleSource;
use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The instance's house style as starting documents read it.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\HouseStyleSource::class)]
class HouseStyleSourceTest extends TestCase {

	private const PNG = "\x89PNG\r\n\x1a\nrest";

	/**
	 * Build the source over app values and a theming app-data root.
	 *
	 * @param array<string, string> $values  App values as "app.key" => value.
	 * @param IAppData|null         $root    The theming app data, null when get() throws.
	 *
	 * @return HouseStyleSource The source.
	 */
	private function source(array $values, ?IAppData $root = null): HouseStyleSource {
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $values[$app . '.' . $key] ?? $default
		);
		$factory = $this->createMock(IAppDataFactory::class);
		if ($root === null) {
			$factory->method('get')->willThrowException(new RuntimeException('no app data'));
		} else {
			$factory->method('get')->with('theming')->willReturn($root);
		}

		return new HouseStyleSource(config: $config, appDataFactory: $factory);
	}//end source()

	/**
	 * A folder holding a logo file with the given bytes.
	 *
	 * @param string $bytes The logo bytes.
	 *
	 * @return ISimpleFolder The folder.
	 */
	private function logoFolder(string $bytes): ISimpleFolder {
		$file = $this->createMock(ISimpleFile::class);
		$file->method('getContent')->willReturn($bytes);
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getFile')->with('logo')->willReturn($file);
		return $folder;
	}//end logoFolder()

	/**
	 * Switched off (or unset) there is no house style.
	 *
	 * @return void
	 */
	public function testOffMeansNoHouseStyle(): void {
		self::assertNull($this->source(values: [])->current());
		self::assertNull($this->source(values: ['dossiq.' . HouseStyleSource::CONFIG_KEY => 'no'])->current());
	}//end testOffMeansNoHouseStyle()

	/**
	 * Switched on: the name, the primary colour normalised, the PNG logo from Nextcloud 28's global/images.
	 *
	 * @return void
	 */
	public function testOnReadsNameColourAndLogo(): void {
		$global = $this->createMock(ISimpleFolder::class);
		$global->method('getFolder')->with('images')->willReturn($this->logoFolder(bytes: self::PNG));
		$root = $this->createMock(IAppData::class);
		$root->method('getFolder')->with('global')->willReturn($global);

		$style = $this->source(values: [
			'dossiq.' . HouseStyleSource::CONFIG_KEY => ' Yes ',
			'theming.name' => ' Gemeente Zuiddrecht ',
			'theming.primary_color' => '#00679e',
			'theming.logoMime' => 'image/png',
		], root: $root)->current();

		self::assertSame(['name' => 'Gemeente Zuiddrecht', 'primary' => '00679E', 'logo' => self::PNG], $style);
	}//end testOnReadsNameColourAndLogo()

	/**
	 * The older colour key is the fallback, an invalid colour is dropped, and a non-PNG logo is not read.
	 *
	 * @return void
	 */
	public function testColourFallbackAndNonPngLogo(): void {
		$global = $this->createMock(ISimpleFolder::class);
		$global->method('getFolder')->willReturn($this->logoFolder(bytes: self::PNG));
		$root = $this->createMock(IAppData::class);
		$root->method('getFolder')->willReturn($global);
		$source = $this->source(values: [
			'dossiq.' . HouseStyleSource::CONFIG_KEY => 'on',
			'theming.color' => '#abcdef',
			'theming.logoMime' => 'image/svg+xml',
		], root: $root);
		self::assertSame(['name' => '', 'primary' => 'ABCDEF', 'logo' => ''], $source->current());

		$bad = $this->source(values: ['dossiq.' . HouseStyleSource::CONFIG_KEY => '1', 'theming.primary_color' => 'blue']);
		self::assertSame('', $bad->current()['primary']);
	}//end testColourFallbackAndNonPngLogo()

	/**
	 * Before Nextcloud 28 the logo sits at the top; a file that is not a PNG is skipped.
	 *
	 * @return void
	 */
	public function testOlderLayoutAndNonPngBytes(): void {
		$values = ['dossiq.' . HouseStyleSource::CONFIG_KEY => 'true', 'theming.logoMime' => 'image/png'];

		$old = $this->createMock(IAppData::class);
		$old->method('getFolder')->willReturnCallback(
			fn (string $name): ISimpleFolder => ($name === 'images') ? $this->logoFolder(bytes: self::PNG) : throw new NotFoundException()
		);
		self::assertSame(self::PNG, $this->source(values: $values, root: $old)->current()['logo']);

		$fake = $this->createMock(IAppData::class);
		$fake->method('getFolder')->willReturnCallback(
			fn (string $name): ISimpleFolder => ($name === 'images') ? $this->logoFolder(bytes: 'GIF89a') : throw new NotFoundException()
		);
		self::assertSame('', $this->source(values: $values, root: $fake)->current()['logo']);
	}//end testOlderLayoutAndNonPngBytes()

	/**
	 * Unreadable theming data gives no logo rather than an error.
	 *
	 * @return void
	 */
	public function testUnreadableThemingGivesNoLogo(): void {
		$values = ['dossiq.' . HouseStyleSource::CONFIG_KEY => 'true', 'theming.logoMime' => 'image/png'];
		self::assertSame('', $this->source(values: $values)->current()['logo']);

		$broken = $this->createMock(ISimpleFolder::class);
		$broken->method('getFile')->willThrowException(new NotFoundException());
		$root2 = $this->createMock(IAppData::class);
		$root2->method('getFolder')->with('global')->willReturn($this->folderWithSub(sub: $broken));
		self::assertSame('', $this->source(values: $values, root: $root2)->current()['logo']);
	}//end testUnreadableThemingGivesNoLogo()

	/**
	 * A folder whose images subfolder is the given one.
	 *
	 * @param ISimpleFolder $sub The subfolder.
	 *
	 * @return ISimpleFolder The folder.
	 */
	private function folderWithSub(ISimpleFolder $sub): ISimpleFolder {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('getFolder')->willReturn($sub);
		return $folder;
	}//end folderWithSub()
}//end class
