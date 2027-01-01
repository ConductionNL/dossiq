<?php

/**
 * Structural guard: dossiq holds no erasure, pseudonymisation or subject export engine.
 *
 * ADR-047 gives OpenRegister the data subject rights capability. Dossiq runs the
 * case around a request and calls the platform for the preview, the run and the
 * export. A class here that erased, pseudonymised or exported a person's data
 * would be a second engine whose results nobody on the case could tell apart
 * from the platform's.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/avg-processing-surface/spec.md#requirement-a-data-subject-request-is-a-case-and-the-platform-does-the-erasing-req-avg-dsr-01
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * No class under lib/ is a data subject engine, and the data subject code writes no object.
 *
 * @coversNothing
 */
class NoDataSubjectEngineInDossiqTest extends TestCase {
	/**
	 * The lib/ directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * A class name that would be an engine of its own.
	 *
	 * @var string
	 */
	private const ENGINE_NAME = '/\b(?:final\s+|abstract\s+)?class\s+\w*(?:Erasure|Eraser|Pseudonymi[sz]|SubjectExport)\w*/';

	/**
	 * A write or delete on an object, which the data subject code never makes itself.
	 *
	 * @var string
	 */
	private const OBJECT_WRITE = '/->(?:saveObject|deleteObject|delete|update|insert)\s*\(/';

	/**
	 * No class under lib/ is named as an erasure, pseudonymisation or subject export engine.
	 *
	 * @return void
	 */
	public function testNoClassIsAnEngineOfItsOwn(): void {
		$found = [];
		foreach ($this->phpFiles(dir: self::LIB) as $file) {
			if (preg_match(self::ENGINE_NAME, (string)file_get_contents($file), $match) === 1) {
				$found[] = substr($file, strlen(self::LIB) + 1) . ': ' . trim($match[0]);
			}
		}

		self::assertSame(expected: [], actual: $found);
	}//end testNoClassIsAnEngineOfItsOwn()

	/**
	 * The data subject code writes and deletes nothing: every act is a platform call.
	 *
	 * @return void
	 */
	public function testTheDataSubjectCodeWritesNoObject(): void {
		$files = $this->phpFiles(dir: self::LIB . '/Service/Gdpr');
		self::assertNotSame(expected: [], actual: $files);

		$found = [];
		foreach ($files as $file) {
			if (preg_match(self::OBJECT_WRITE, (string)file_get_contents($file), $match) === 1) {
				$found[] = basename($file) . ': ' . $match[0];
			}
		}

		self::assertSame(expected: [], actual: $found);
	}//end testTheDataSubjectCodeWritesNoObject()

	/**
	 * The erasure and the export are asked of OpenRegister's own services.
	 *
	 * @return void
	 */
	public function testTheActsAreOpenRegistersServices(): void {
		$source = (string)file_get_contents(self::LIB . '/Service/Gdpr/PlatformDataSubjectRights.php');

		self::assertStringContainsString(needle: 'OCA\OpenRegister\Service\Gdpr\Erasure\ErasureRunner', haystack: $source);
		self::assertStringContainsString(needle: 'OCA\OpenRegister\Service\Gdpr\Export\SubjectExportService', haystack: $source);
	}//end testTheActsAreOpenRegistersServices()

	/**
	 * The PHP files under a directory.
	 *
	 * @param string $dir The directory.
	 *
	 * @return array<int, string>
	 */
	private function phpFiles(string $dir): array {
		$files = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		sort($files);
		return $files;
	}//end phpFiles()
}//end class
