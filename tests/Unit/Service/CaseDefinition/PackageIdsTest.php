<?php

/**
 * PackageIds unit tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\CaseDefinition
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-types/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\CaseDefinition;

use OCA\Dossiq\Service\CaseDefinition\PackageIds;
use PHPUnit\Framework\TestCase;
use ZipArchive;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The ids a package's component and workflow files carry.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\CaseDefinition\PackageIds::class)]
final class PackageIdsTest extends TestCase {

	/**
	 * The archive path to remove.
	 *
	 * @var string
	 */
	private string $path = '';

	/**
	 * Remove the archive.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->path !== '' && is_file($this->path) === true) {
			unlink($this->path);
		}
	}//end tearDown()

	/**
	 * Components and workflows give their nested ids once each; missing or non-JSON components give none.
	 *
	 * @return void
	 */
	public function testIdsComeFromComponentsAndWorkflowsOnly(): void {
		$this->path = (string)tempnam(sys_get_temp_dir(), 'pids_');
		$zip = new ZipArchive();
		$zip->open($this->path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		$zip->addFromString('statuses.json', json_encode([['id' => ' st-1 ', 'children' => [['uuid' => 'st-2']]], ['id' => '']]));
		$zip->addFromString('roles.json', '{not json');
		$zip->addFromString('workflows/main.json', json_encode(['id' => 'wf-1', 'nodes' => [['id' => 'st-1']]]));
		$zip->addFromString('other.json', json_encode(['id' => 'ignored']));
		$zip->close();
		$zip->open($this->path, ZipArchive::RDONLY);

		$ids = (new PackageIds())->idsCarriedBy(zip: $zip, components: ['statuses', 'roles', 'absent']);
		$zip->close();

		$this->assertSame(['st-1', 'st-2', 'wf-1'], $ids);
	}//end testIdsComeFromComponentsAndWorkflowsOnly()
}//end class
