<?php

/**
 * Dossiq starting document styler
 *
 * Puts a house style on an Office Open XML starting document (.docx, .xlsx,
 * .pptx). The document type declares what its file carries
 * (`documentType.startingFileStyle`): the organisation's name, its palette as
 * colour roles, and the part that holds its logo. The styler swaps each for
 * the house style's own: the name in every XML part, each declared colour
 * for the role's colour derived from the primary colour, and the logo image,
 * fitted into the box the old one took. What the house style leaves unset
 * stays as the file has it.
 *
 * Generic: no code names an organisation, a colour or a document.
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

use ZipArchive;

/**
 * Applies a house style to the bytes of an OOXML file.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
 */
class StartingDocumentStyler {

	/**
	 * The document type field declaring what the starting file carries.
	 */
	public const FIELD = 'startingFileStyle';

	/**
	 * The package relationship of a saved preview image, dropped once the file changes.
	 */
	private const THUMBNAIL = 'http://schemas.openxmlformats.org/package/2006/relationships/metadata/thumbnail';

	/**
	 * A styler for one house style.
	 *
	 * @param array{name: string, primary: string, logo: string} $house The house style (HouseStyleSource::current).
	 */
	public function __construct(
		private readonly array $house
	) {
	}//end __construct()

	/**
	 * The file with the house style applied, or the file as it is when nothing applies.
	 *
	 * @param string               $content The starting file's bytes.
	 * @param array<string, mixed> $style   The document type's startingFileStyle.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
	 */
	public function apply(string $content, array $style): string {
		$plan = $this->planFor(style: $style);
		if ($plan === null) {
			return $content;
		}

		$path = $this->temporaryCopy(content: $content);
		if ($path === false) {
			return $content;
		}

		try {
			return $this->rewrite(path: $path, plan: $plan);
		} finally {
			// The temporary copy always exists here: tempnam created it.
			unlink($path);
		}
	}//end apply()

	/**
	 * A temporary file holding the bytes, or false when none could be made.
	 *
	 * @param string $content The starting file's bytes.
	 *
	 * @return string|false
	 */
	private function temporaryCopy(string $content): string|false {
		$path = tempnam(sys_get_temp_dir(), 'dossiq-start-');
		if ($path !== false) {
			file_put_contents($path, $content);
		}

		return $path;
	}//end temporaryCopy()

	/**
	 * What to replace in the file, or null when the house style changes nothing.
	 *
	 * @param array<string, mixed> $style The document type's startingFileStyle.
	 *
	 * @return array{texts: array<string, string>, colours: array<string, string>, logoPart: string}|null
	 */
	private function planFor(array $style): ?array {
		$plan = [
			'texts' => $this->textsOf(style: $style),
			'colours' => (new HouseStyleColours())->replacements(style: $style, house: $this->house),
			'logoPart' => trim((string)($style['logo'] ?? '')),
		];
		if ($this->house['logo'] === '') {
			$plan['logoPart'] = '';
		}

		if ($plan === ['texts' => [], 'colours' => [], 'logoPart' => '']) {
			return null;
		}

		return $plan;
	}//end planFor()

	/**
	 * The text replacements: the declared extra texts first, then the organisation's name.
	 *
	 * Only when the house style names an organisation other than the file's.
	 *
	 * @param array<string, mixed> $style The declaration.
	 *
	 * @return array<string, string> Escaped XML text, from => to.
	 */
	private function textsOf(array $style): array {
		$organisation = trim((string)($style['organisation'] ?? ''));
		$name         = $this->house['name'];
		if ($organisation === '' || $name === '' || strcasecmp($organisation, $name) === 0) {
			return [];
		}

		$texts = $this->declaredTexts(style: $style);
		$texts[$this->xml(text: $organisation)] = $this->xml(text: $name);

		return $texts;
	}//end textsOf()

	/**
	 * The declared extra text replacements.
	 *
	 * @param array<string, mixed> $style The declaration.
	 *
	 * @return array<string, string> Escaped XML text, from => to.
	 */
	private function declaredTexts(array $style): array {
		$texts = [];
		foreach ((array)($style['texts'] ?? []) as $from => $to) {
			if (is_string($to) === true && (string)$from !== '') {
				$texts[$this->xml(text: (string)$from)] = $this->xml(text: $to);
			}
		}

		return $texts;
	}//end declaredTexts()

	/**
	 * Rewrite the file's parts in its temporary copy and return the copy's bytes.
	 *
	 * @param string                                                                                  $path The temporary copy of the file.
	 * @param array{texts: array<string, string>, colours: array<string, string>, logoPart: string} $plan What to replace.
	 *
	 * @return string
	 */
	private function rewrite(string $path, array $plan): string {
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			return (string)file_get_contents($path);
		}

		$plan['box'] = $this->boxFor(zip: $zip, logoPart: $plan['logoPart']);
		$this->rewriteParts(zip: $zip, plan: $plan);
		if ($plan['box'] !== null) {
			$zip->addFromString($plan['logoPart'], $this->house['logo']);
		}

		$zip->close();

		return (string)file_get_contents($path);
	}//end rewrite()

	/**
	 * The old and new logo aspect ratios, or null when no logo is swapped.
	 *
	 * @param ZipArchive $zip      The file.
	 * @param string     $logoPart The part holding the logo, '' for none.
	 *
	 * @return array{0: float, 1: float}|null
	 */
	private function boxFor(ZipArchive $zip, string $logoPart): ?array {
		if ($logoPart === '') {
			return null;
		}

		return $this->logoBox(zip: $zip, part: $logoPart, logo: $this->house['logo']);
	}//end boxFor()

	/**
	 * Replace the texts, colours and logo box in every XML part, and drop the saved preview image.
	 *
	 * @param ZipArchive                                                                                                       $zip  The file.
	 * @param array{texts: array<string, string>, colours: array<string, string>, box: array{0: float, 1: float}|null} $plan What to replace.
	 *
	 * @return void
	 */
	private function rewriteParts(ZipArchive $zip, array $plan): void {
		foreach ($this->xmlParts(zip: $zip) as $name) {
			$xml = (string)$zip->getFromName($name);
			$new = $this->rewritePart(xml: $xml, plan: $plan);
			if ($name === '_rels/.rels') {
				$new = $this->withoutThumbnail(zip: $zip, rels: $new);
			}

			if ($new !== $xml) {
				$zip->addFromString($name, $new);
			}
		}
	}//end rewriteParts()

	/**
	 * The names of the file's XML and relationship parts.
	 *
	 * @param ZipArchive $zip The file.
	 *
	 * @return list<string>
	 */
	private function xmlParts(ZipArchive $zip): array {
		$parts = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name = (string)$zip->getNameIndex($index);
			if (str_ends_with($name, '.xml') === true || str_ends_with($name, '.rels') === true) {
				$parts[] = $name;
			}
		}

		return $parts;
	}//end xmlParts()

	/**
	 * One XML part with the texts, colours and logo box replaced.
	 *
	 * @param string                                                                                                       $xml  The part.
	 * @param array{texts: array<string, string>, colours: array<string, string>, box: array{0: float, 1: float}|null} $plan What to replace.
	 *
	 * @return string
	 */
	private function rewritePart(string $xml, array $plan): string {
		if ($plan['texts'] !== []) {
			$xml = str_replace(array_keys($plan['texts']), array_values($plan['texts']), $xml);
		}

		foreach ($plan['colours'] as $from => $to) {
			// Only whole attribute values: "3669A5", never part of a longer value.
			$xml = (string)preg_replace('/"' . $from . '"/i', '"' . $to . '"', $xml);
		}

		if ($plan['box'] !== null) {
			$xml = $this->refit(xml: $xml, oldRatio: $plan['box'][0], newRatio: $plan['box'][1]);
		}

		return $xml;
	}//end rewritePart()

	/**
	 * The old and new logo aspect ratios (width / height), or null when either is no PNG.
	 *
	 * @param ZipArchive $zip  The file.
	 * @param string     $part The part holding the logo.
	 * @param string     $logo The new logo's bytes.
	 *
	 * @return array{0: float, 1: float}|null
	 */
	private function logoBox(ZipArchive $zip, string $part, string $logo): ?array {
		$old = $zip->getFromName($part);
		if (is_string($old) === false || str_ends_with(strtolower($part), '.png') === false) {
			return null;
		}

		$oldRatio = $this->pngRatio(bytes: $old);
		$newRatio = $this->pngRatio(bytes: $logo);
		if ($oldRatio === null || $newRatio === null) {
			return null;
		}

		return [$oldRatio, $newRatio];
	}//end logoBox()

	/**
	 * A PNG's width / height, read from its header, or null when the bytes are no PNG or have no height.
	 *
	 * @param string $bytes The image bytes.
	 *
	 * @return float|null
	 */
	private function pngRatio(string $bytes): ?float {
		// Signature, IHDR length, 'IHDR', then width and a non-zero height as big-endian 32-bit integers.
		if (preg_match('/^\x89PNG\r\n\x1a\n.{4}IHDR(.{4})(?!\x00{4})(.{4})/s', $bytes, $header) !== 1) {
			return null;
		}

		return unpack('N', $header[1])[1] / unpack('N', $header[2])[1];
	}//end pngRatio()

	/**
	 * Fit the new logo into each drawing box that has the old logo's aspect ratio.
	 *
	 * A box keeps its height when the new logo is wider and its width when it
	 * is taller, so the logo never takes more room than the old one did.
	 *
	 * @param string $xml      The part.
	 * @param float  $oldRatio The old logo's width / height.
	 * @param float  $newRatio The new logo's width / height.
	 *
	 * @return string
	 */
	private function refit(string $xml, float $oldRatio, float $newRatio): string {
		return (string)preg_replace_callback(
			'/<(wp:extent|a:ext)\s+cx="(\d+)"\s+cy="(\d+)"/',
			static function (array $match) use ($oldRatio, $newRatio): string {
				$width = (int)$match[2];
				$height = (int)$match[3];
				if ($height === 0 || abs(((float)$width / (float)$height) - $oldRatio) > ($oldRatio * 0.02)) {
					return $match[0];
				}

				// A wider logo keeps the box's width, a taller one its height.
				$fitted = [(int)round((float)$height * $newRatio), $height];
				if ($newRatio >= $oldRatio) {
					$fitted = [$width, (int)round((float)$width / $newRatio)];
				}

				[$width, $height] = $fitted;

				return '<' . $match[1] . ' cx="' . $width . '" cy="' . $height . '"';
			},
			$xml
		);
	}//end refit()

	/**
	 * The package relationships without the saved preview image, which still shows the old style.
	 *
	 * @param ZipArchive $zip  The file.
	 * @param string     $rels The package's _rels/.rels.
	 *
	 * @return string
	 */
	private function withoutThumbnail(ZipArchive $zip, string $rels): string {
		if (preg_match('/<Relationship\b[^>]*Type="' . preg_quote(self::THUMBNAIL, '/') . '"[^>]*\/>/', $rels, $match) !== 1) {
			return $rels;
		}

		if (preg_match('/Target="\/?([^"]+)"/', $match[0], $target) === 1) {
			$zip->deleteName($target[1]);
		}

		return str_replace($match[0], '', $rels);
	}//end withoutThumbnail()

	/**
	 * Text as it stands in XML.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function xml(string $text): string {
		return htmlspecialchars($text, ENT_XML1 | ENT_NOQUOTES, 'UTF-8');
	}//end xml()
}//end class
