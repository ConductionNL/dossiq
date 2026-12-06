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
	 * Colour roles, as the share of white (positive) or black (negative) mixed into the primary colour.
	 */
	private const ROLES = [
		'primary' => 0.0,
		'primary-hover' => -0.2,
		'primary-light' => 0.9,
	];

	/**
	 * The package relationship of a saved preview image, dropped once the file changes.
	 */
	private const THUMBNAIL = 'http://schemas.openxmlformats.org/package/2006/relationships/metadata/thumbnail';

	/**
	 * The file with the house style applied, or the file as it is when nothing applies.
	 *
	 * @param string                                          $content The starting file's bytes.
	 * @param array<string, mixed>                            $style   The document type's startingFileStyle.
	 * @param array{name: string, primary: string, logo: string} $house The house style (HouseStyleSource::current).
	 *
	 * @return string
	 *
	 * @spec openspec/specs/case-management/spec.md#requirement-a-starting-document-can-follow-the-organisations-house-style
	 */
	public function apply(string $content, array $style, array $house): string {
		$texts = $this->textsOf(style: $style, house: $house);
		$colours = $this->coloursOf(style: $style, house: $house);
		$logoPart = trim((string)($style['logo'] ?? ''));
		if ($house['logo'] === '') {
			$logoPart = '';
		}

		if ($texts === [] && $colours === [] && $logoPart === '') {
			return $content;
		}

		$path = tempnam(sys_get_temp_dir(), 'dossiq-start-');
		if ($path === false) {
			return $content;
		}

		try {
			return $this->rewrite(path: $path, content: $content, texts: $texts, colours: $colours, logoPart: $logoPart, logo: $house['logo']);
		} finally {
			// The temporary copy always exists here: tempnam created it and rewrite wrote it.
			unlink($path);
		}
	}//end apply()

	/**
	 * The text replacements: the declared extra texts first, then the organisation's name.
	 *
	 * Only when the house style names an organisation other than the file's.
	 *
	 * @param array<string, mixed>                               $style The declaration.
	 * @param array{name: string, primary: string, logo: string} $house The house style.
	 *
	 * @return array<string, string> Escaped XML text, from => to.
	 */
	private function textsOf(array $style, array $house): array {
		$organisation = trim((string)($style['organisation'] ?? ''));
		if ($organisation === '' || $house['name'] === '' || strcasecmp($organisation, $house['name']) === 0) {
			return [];
		}

		$texts = [];
		foreach ((array)($style['texts'] ?? []) as $from => $to) {
			if (is_string($to) === true && (string)$from !== '') {
				$texts[$this->xml(text: (string)$from)] = $this->xml(text: $to);
			}
		}

		$texts[$this->xml(text: $organisation)] = $this->xml(text: $house['name']);

		return $texts;
	}//end textsOf()

	/**
	 * The colour replacements, from the file's hex value to the role's colour.
	 *
	 * @param array<string, mixed>                               $style The declaration.
	 * @param array{name: string, primary: string, logo: string} $house The house style.
	 *
	 * @return array<string, string> Upper-case six-digit hex, from => to.
	 */
	private function coloursOf(array $style, array $house): array {
		if ($house['primary'] === '') {
			return [];
		}

		$colours = [];
		foreach ((array)($style['colours'] ?? []) as $from => $role) {
			$from = strtoupper(ltrim((string)$from, '#'));
			if (preg_match('/^[0-9A-F]{6}$/', $from) !== 1 || isset(self::ROLES[$role]) === false) {
				continue;
			}

			$colours[$from] = $this->mix(hex: $house['primary'], share: self::ROLES[$role]);
		}

		return $colours;
	}//end coloursOf()

	/**
	 * Rewrite the file's parts in a temporary copy and return its bytes.
	 *
	 * @param string                $path     The temporary file.
	 * @param string                $content  The starting file's bytes.
	 * @param array<string, string> $texts    Text replacements.
	 * @param array<string, string> $colours  Colour replacements.
	 * @param string                $logoPart The part holding the logo, '' for none.
	 * @param string                $logo     The new logo's PNG bytes.
	 *
	 * @return string
	 */
	private function rewrite(string $path, string $content, array $texts, array $colours, string $logoPart, string $logo): string {
		file_put_contents($path, $content);
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			return $content;
		}

		$box = null;
		if ($logoPart !== '') {
			$box = $this->logoBox(zip: $zip, part: $logoPart, logo: $logo);
		}

		$parts = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name = (string)$zip->getNameIndex($index);
			if (str_ends_with($name, '.xml') === true || str_ends_with($name, '.rels') === true) {
				$parts[] = $name;
			}
		}

		foreach ($parts as $name) {
			$xml = (string)$zip->getFromName($name);
			$new = $this->rewritePart(xml: $xml, texts: $texts, colours: $colours, box: $box);
			if ($name === '_rels/.rels') {
				$new = $this->withoutThumbnail(zip: $zip, rels: $new);
			}

			if ($new !== $xml) {
				$zip->addFromString($name, $new);
			}
		}

		if ($box !== null) {
			$zip->addFromString($logoPart, $logo);
		}

		$zip->close();

		return (string)file_get_contents($path);
	}//end rewrite()

	/**
	 * One XML part with the texts, colours and logo box replaced.
	 *
	 * @param string                                     $xml     The part.
	 * @param array<string, string>                      $texts   Text replacements.
	 * @param array<string, string>                      $colours Colour replacements.
	 * @param array{0: float, 1: float}|null   $box     The old logo's aspect ratio and the new one's, or null.
	 *
	 * @return string
	 */
	private function rewritePart(string $xml, array $texts, array $colours, ?array $box): string {
		if ($texts !== []) {
			$xml = str_replace(array_keys($texts), array_values($texts), $xml);
		}

		foreach ($colours as $from => $to) {
			// Only whole attribute values: "3669A5", never part of a longer value.
			$xml = (string)preg_replace('/"' . $from . '"/i', '"' . $to . '"', $xml);
		}

		if ($box !== null) {
			$xml = $this->refit(xml: $xml, oldRatio: $box[0], newRatio: $box[1]);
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
				if ($height === 0 || abs(($width / $height) - $oldRatio) > ($oldRatio * 0.02)) {
					return $match[0];
				}

				// A wider logo keeps the box's width, a taller one its height.
				$fitted = [(int)round($height * $newRatio), $height];
				if ($newRatio >= $oldRatio) {
					$fitted = [$width, (int)round($width / $newRatio)];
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
	 * A colour mixed with white (positive share) or black (negative share).
	 *
	 * @param string $hex   Six hex digits.
	 * @param float  $share The share of white or black, -1 to 1.
	 *
	 * @return string Six upper-case hex digits.
	 */
	private function mix(string $hex, float $share): string {
		$target = 0;
		if ($share > 0) {
			$target = 255;
		}

		$weight = abs($share);
		$out = '';
		foreach (str_split($hex, 2) as $channel) {
			$value = hexdec($channel);
			$out .= sprintf('%02X', (int)round(($value * (1 - $weight)) + ($target * $weight)));
		}

		return $out;
	}//end mix()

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
