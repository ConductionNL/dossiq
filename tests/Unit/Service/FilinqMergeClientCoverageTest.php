<?php

/**
 * FilinqMergeClient resolution and hand-off tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service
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
 * @spec openspec/specs/documents-merge-pdf/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service;

use OCA\Dossiq\Service\FilinqMergeClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[UsesClass(\OCA\Dossiq\Support\FleetAppId::class)]
#[CoversClass(\OCA\Dossiq\Service\FilinqMergeClient::class)]
class FilinqMergeClientCoverageTest extends TestCase {

	/**
	 * A stand-in for filinq's merge service that records its call.
	 *
	 * @return object The recorder.
	 */
	private function recorder(): object {
		return new class {
			/**
			 * The recorded arguments.
			 *
			 * @var array<int, mixed>
			 */
			public array $args = [];

			/**
			 * Records the call and answers a finished job.
			 *
			 * @param array<int, array<string, mixed>> $inputs  The inputs.
			 * @param array<string, string>            $options The options.
			 * @param array<string, string>            $origin  The origin.
			 *
			 * @return array<string, mixed> The job.
			 */
			public function merge(array $inputs, array $options, array $origin): array {
				$this->args = [$inputs, $options, $origin];
				return ['status' => 'done', 'resultFileId' => 99];
			}//end merge()
		};
	}//end recorder()

	/**
	 * A container that answers the given service for filinq's merge service name.
	 *
	 * @param object $service The service.
	 *
	 * @return ContainerInterface The container.
	 */
	private function containerWith(object $service): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($service): object {
				if ($id === 'OCA\Filinq\Service\DocumentMergeService') {
					return $service;
				}

				throw new RuntimeException('not registered');
			}
		);
		return $container;
	}//end containerWith()

	/**
	 * Without filinq the merge is refused with filinq_unavailable.
	 *
	 * @return void
	 */
	public function testAbsentFilinqIsRefused(): void {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('missing'));

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'filinq_unavailable: Service\DocumentMergeService did not resolve');
		(new FilinqMergeClient(container: $container))->merge(fileIds: [1], name: 'x', caseId: 'c');
	}//end testAbsentFilinqIsRefused()

	/**
	 * The files go in order with empty labels, the name as option, and the case as origin.
	 *
	 * @return void
	 */
	public function testMergeHandsFilesNameAndOrigin(): void {
		$service = $this->recorder();
		$result  = (new FilinqMergeClient(container: $this->containerWith(service: $service)))
			->merge(fileIds: [5, 3], name: 'Dossier.pdf', caseId: 'case-7');

		$this->assertSame(expected: ['status' => 'done', 'resultFileId' => 99], actual: $result);
		$this->assertSame(
			expected: [
				[['fileId' => 5, 'label' => ''], ['fileId' => 3, 'label' => '']],
				['name' => 'Dossier.pdf'],
				['register' => 'dossiq', 'schema' => 'case', 'id' => 'case-7'],
			],
			actual: $service->args
		);
	}//end testMergeHandsFilesNameAndOrigin()

	/**
	 * A blank name leaves filinq to choose its own.
	 *
	 * @return void
	 */
	public function testBlankNameSendsNoNameOption(): void {
		$service = $this->recorder();
		(new FilinqMergeClient(container: $this->containerWith(service: $service)))
			->merge(fileIds: [1], name: '   ', caseId: 'c');

		$this->assertSame(expected: [], actual: $service->args[1]);
	}//end testBlankNameSendsNoNameOption()
}//end class
