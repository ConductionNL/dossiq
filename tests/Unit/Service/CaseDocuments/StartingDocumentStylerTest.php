<?php

/**
 * Starting Document Styler Test
 *
 * A starting file takes the house style its document type declares it
 * carries: the organisation's name and extra texts, the colours by role, the
 * logo fitted into the old logo's box, and no stale preview image. What the
 * house style leaves unset, or names the same, stays as the file has it.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDocuments
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDocuments;

use OCA\Dossiq\Service\CaseDocuments\StartingDocumentStyler;
use PHPUnit\Framework\TestCase;
use ZipArchive;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\Dossiq\Service\CaseDocuments\StartingDocumentStyler::class)]
#[UsesClass(\OCA\Dossiq\Service\CaseDocuments\HouseStyleColours::class)]
class StartingDocumentStylerTest extends TestCase {

	private const SHIPPED = __DIR__ . '/../../../../lib/Settings/packages/besluitvorming/documents/Collegeadvies.docx';

	/**
	 * The College advice's declaration, as the besluitvorming package ships it.
	 *
	 * @return array<string, mixed>
	 */
	private static function declared(): array {
		$package = json_decode((string)file_get_contents(__DIR__ . '/../../../../lib/Settings/packages/besluitvorming/case-type.json'), true);
		foreach ((array)($package['documentTypes'] ?? []) as $type) {
			if (isset($type['startingFileStyle']) === true) {
				return $type['startingFileStyle'];
			}
		}

		self::fail('the besluitvorming package declares no startingFileStyle');
	}//end declared()

	/**
	 * A PNG of this size.
	 *
	 * @param int $width  Pixels.
	 * @param int $height Pixels.
	 *
	 * @return string
	 */
	private static function png(int $width, int $height): string {
		$image = imagecreatetruecolor($width, $height);
		ob_start();
		imagepng($image);
		return (string)ob_get_clean();
	}//end png()

	/**
	 * The parts of a file, by name.
	 *
	 * @param string $content The file's bytes.
	 *
	 * @return array<string, string>
	 */
	private static function parts(string $content): array {
		$path = (string)tempnam(sys_get_temp_dir(), 'styler-test-');
		file_put_contents($path, $content);
		$zip = new ZipArchive();
		$zip->open($path);
		$parts = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name = (string)$zip->getNameIndex($index);
			$parts[$name] = (string)$zip->getFromName($name);
		}

		$zip->close();
		unlink($path);

		return $parts;
	}//end parts()

	public function testTheFileTakesTheHouseStylesNameColoursAndLogo(): void {
		$logo = self::png(600, 143);
		$styled = (new StartingDocumentStyler(house: ['name' => 'Gemeente Baarn', 'primary' => '1A7ABF', 'logo' => $logo]))->apply(
			content: (string)file_get_contents(self::SHIPPED),
			style: self::declared()
		);
		$parts = self::parts($styled);
		$all = implode("\n", array_filter($parts, static fn (string $name): bool => str_ends_with($name, '.xml'), ARRAY_FILTER_USE_KEY));

		self::assertStringNotContainsString('Zuiddrecht', $all);
		self::assertStringContainsString('Gemeente Baarn  ·  Collegeadvies', $parts['word/footer1.xml']);
		self::assertStringContainsString('Alle personen, zaken en stukken in dit stuk zijn verzonnen.', $parts['word/footer1.xml']);
		self::assertStringContainsString('Gemeente Baarn', $parts['docProps/core.xml']);

		foreach (['3669A5', '234A78', 'EAF0F7', 'CC0000'] as $old) {
			self::assertStringNotContainsStringIgnoringCase('"' . $old . '"', $all);
		}

		self::assertStringContainsString('w:fill="1A7ABF"', $parts['word/document.xml']);
		// The light step: 90 % white over the primary, Baarn's own --nldesign-color-primary-light.
		self::assertStringContainsString('"E8F2F9"', $parts['word/document.xml']);

		self::assertSame($logo, $parts['word/media/image1.png']);
		// The old box was 1764000 x 376740; the new logo is narrower, so it keeps the height.
		self::assertStringContainsString('<wp:extent cx="' . (int)round(376740 * 600 / 143) . '" cy="376740"', $parts['word/header1.xml']);

		self::assertArrayNotHasKey('docProps/thumbnail.jpeg', $parts);
		self::assertStringNotContainsString('thumbnail', $parts['_rels/.rels']);
	}//end testTheFileTakesTheHouseStylesNameColoursAndLogo()

	public function testAWiderLogoKeepsTheOldWidth(): void {
		$styled = (new StartingDocumentStyler(house: ['name' => '', 'primary' => '', 'logo' => self::png(1000, 100)]))->apply(
			content: (string)file_get_contents(self::SHIPPED),
			style: self::declared()
		);

		self::assertStringContainsString('<wp:extent cx="1764000" cy="176400"', self::parts($styled)['word/header1.xml']);
	}//end testAWiderLogoKeepsTheOldWidth()

	public function testALogoThatIsNoPngLeavesTheOldLogoAndItsBox(): void {
		$shipped = self::parts((string)file_get_contents(self::SHIPPED));
		$styled = (new StartingDocumentStyler(house: ['name' => '', 'primary' => '', 'logo' => "GIF89a\x01\x00\x01\x00 not a png"]))->apply(
			content: (string)file_get_contents(self::SHIPPED),
			style: self::declared()
		);
		$parts = self::parts($styled);

		self::assertSame($shipped['word/media/image1.png'], $parts['word/media/image1.png']);
		self::assertStringContainsString('<wp:extent cx="1764000" cy="376740"', $parts['word/header1.xml']);
	}//end testALogoThatIsNoPngLeavesTheOldLogoAndItsBox()

	public function testTheSameOrganisationOrAnUnsetStyleLeavesTheFileAsItIs(): void {
		$shipped = (string)file_get_contents(self::SHIPPED);
		$styled = static fn (array $style, array $house): string => (new StartingDocumentStyler(house: $house))->apply(content: $shipped, style: $style);

		self::assertSame($shipped, $styled(self::declared(), ['name' => '', 'primary' => '', 'logo' => '']));
		self::assertSame($shipped, $styled(self::declared(), ['name' => 'gemeente zuiddrecht', 'primary' => '', 'logo' => '']));
		self::assertSame($shipped, $styled([], ['name' => 'Gemeente Baarn', 'primary' => '1A7ABF', 'logo' => self::png(10, 10)]));
	}//end testTheSameOrganisationOrAnUnsetStyleLeavesTheFileAsItIs()

	public function testOnlyTheColoursChangeWhenOnlyTheColourIsSet(): void {
		$parts = self::parts((new StartingDocumentStyler(house: ['name' => '', 'primary' => '1A7ABF', 'logo' => '']))->apply(
			content: (string)file_get_contents(self::SHIPPED),
			style: self::declared()
		));

		self::assertStringContainsString('Gemeente Zuiddrecht  ·  Collegeadvies', $parts['word/footer1.xml']);
		self::assertStringContainsString('w:fill="1A7ABF"', $parts['word/document.xml']);
		self::assertSame(self::parts((string)file_get_contents(self::SHIPPED))['word/media/image1.png'], $parts['word/media/image1.png']);
	}//end testOnlyTheColoursChangeWhenOnlyTheColourIsSet()
	/**
	 * A small package of the given parts.
	 *
	 * @param array<string, string> $parts The parts, by name.
	 *
	 * @return string The package's bytes.
	 */
	private static function package(array $parts): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'styler-test-');
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::OVERWRITE);
		foreach ($parts as $name => $content) {
			$zip->addFromString($name, $content);
		}

		$zip->close();
		$bytes = (string)file_get_contents($path);
		unlink($path);

		return $bytes;
	}//end package()

	public function testAFileThatIsNoPackageIsReturnedAsItIs(): void {
		$styled = (new StartingDocumentStyler(house: ['name' => 'Gemeente Baarn', 'primary' => '1A7ABF', 'logo' => '']))->apply(
			content: 'plain text, not a package',
			style: self::declared()
		);

		self::assertSame('plain text, not a package', $styled);
	}//end testAFileThatIsNoPackageIsReturnedAsItIs()

	public function testOnlyBoxesOfTheOldLogosShapeAreRefitted(): void {
		$header = '<w:hdr><wp:extent cx="2000" cy="1000"/><a:ext cx="500" cy="0"/><wp:extent cx="3000" cy="3000"/></w:hdr>';
		$rels = '<Relationships><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>';
		$logo = self::png(400, 100);
		$parts = self::parts((new StartingDocumentStyler(house: ['name' => '', 'primary' => '', 'logo' => $logo]))->apply(
			content: self::package(['_rels/.rels' => $rels, 'word/header1.xml' => $header, 'word/media/image1.png' => self::png(200, 100)]),
			style: ['logo' => 'word/media/image1.png']
		));

		// The 2:1 box keeps its width and halves its height; the empty and the square box are someone else's.
		self::assertSame('<w:hdr><wp:extent cx="2000" cy="500"/><a:ext cx="500" cy="0"/><wp:extent cx="3000" cy="3000"/></w:hdr>', $parts['word/header1.xml']);
		self::assertSame($logo, $parts['word/media/image1.png']);
		// No thumbnail relationship: the package relationships are left as they were.
		self::assertSame($rels, $parts['_rels/.rels']);
	}//end testOnlyBoxesOfTheOldLogosShapeAreRefitted()

	public function testALogoPartTheFileDoesNotHoldIsNotAdded(): void {
		$header = '<w:hdr><wp:extent cx="2000" cy="1000"/></w:hdr>';
		$parts = self::parts((new StartingDocumentStyler(house: ['name' => '', 'primary' => '', 'logo' => self::png(400, 100)]))->apply(
			content: self::package(['word/header1.xml' => $header]),
			style: ['logo' => 'word/media/image9.png']
		));

		self::assertSame(['word/header1.xml' => $header], $parts);
	}//end testALogoPartTheFileDoesNotHoldIsNotAdded()

	/**
	 * Drop the function overrides a test put in place.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * A declared text replacement whose value is no string is skipped, the organisation's name still changes.
	 *
	 * @return void
	 */
	public function testADeclaredTextThatIsNoStringIsSkipped(): void {
		$style = self::declared();
		$style['texts'] = ['Zuiddrecht' => 42];
		$parts = self::parts((new StartingDocumentStyler(house: ['name' => 'Gemeente Baarn', 'primary' => '', 'logo' => '']))->apply(
			content: (string)file_get_contents(self::SHIPPED),
			style: $style
		));
		$all = implode("\n", $parts);

		self::assertStringContainsString('Gemeente Baarn', $all);
		self::assertStringNotContainsString('42 ', $all);
	}//end testADeclaredTextThatIsNoStringIsSkipped()

	/**
	 * Without a temp file to restyle in, the shipped file is handed back as it is.
	 *
	 * @return void
	 */
	public function testNoTempFileLeavesTheFileAsItIs(): void {
		$shipped = (string)file_get_contents(self::SHIPPED);
		$asked = [];
		FunctionShadow::override('tempnam', static function (string $dir, string $prefix) use (&$asked): bool {
			$asked[] = $prefix;
			return false;
		});

		$styled = (new StartingDocumentStyler(house: ['name' => 'Gemeente Baarn', 'primary' => '1A7ABF', 'logo' => '']))->apply(content: $shipped, style: self::declared());

		self::assertSame($shipped, $styled);
		self::assertSame(['dossiq-start-'], $asked);
	}//end testNoTempFileLeavesTheFileAsItIs()
}//end class
