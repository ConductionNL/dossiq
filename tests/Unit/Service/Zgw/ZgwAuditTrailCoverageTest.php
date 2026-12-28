<?php

/**
 * ZgwTrailReader answer tests.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Zgw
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
 * @spec openspec/changes/archive/2026-12-06-zgw-service-split-by-concern/tasks.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwTrailReader;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * The list and entry answers name the audited object by the URL the request was made on.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Zgw\ZgwTrailReader::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwAuditedResource::class)]
#[UsesClass(\OCA\Dossiq\Service\Zgw\ZgwRequestParts::class)]
class ZgwAuditTrailCoverageTest extends TestCase {

	/**
	 * The object's URL on this server.
	 */
	private const URL = 'https://dossiq.test/index.php/apps/dossiq/api/zgw/zaken/v1/zaken/z-1';

	/**
	 * A request made over https to dossiq.test.
	 *
	 * @return IRequest The request.
	 */
	private function request(): IRequest {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getServerProtocol')->willReturn('https');
		$request->method('getServerHost')->willReturn('dossiq.test');

		return $request;
	}//end request()

	/**
	 * A trail over a store holding one log entry for z-1.
	 *
	 * @return ZgwTrailReader The trail.
	 */
	private function trail(): ZgwTrailReader {
		$store = new class {
			/**
			 * The logs of an object.
			 *
			 * @param mixed ...$arguments The arguments.
			 *
			 * @return array<int, array<string, string>> The logs.
			 */
			public function getLogs(...$arguments): array {
				return [['uuid' => 'log-1', 'action' => 'update', 'created' => '2026-12-01T10:00:00+01:00']];
			}
		};

		return new ZgwTrailReader(objectService: $store, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end trail()

	/**
	 * The list answer holds the stored entries, pointing at the object's URL.
	 *
	 * @return void
	 */
	public function testTheListAnswerPointsAtTheObject(): void {
		$data = $this->trail()->listAnswer(request: $this->request(), zgwApi: 'zaken', resource: 'zaken', uuid: 'z-1')->getData();

		self::assertCount(expectedCount: 1, haystack: $data);
		self::assertSame(expected: 'log-1', actual: $data[0]['uuid']);
		self::assertSame(expected: self::URL, actual: $data[0]['resourceUrl']);
		self::assertSame(expected: 'update', actual: $data[0]['action']);
	}//end testTheListAnswerPointsAtTheObject()

	/**
	 * The entry answer finds the entry by its uuid, or answers a synthetic one under that uuid.
	 *
	 * @return void
	 */
	public function testTheEntryAnswerFindsOrSynthesises(): void {
		$found = $this->trail()->entryAnswer(request: $this->request(), zgwApi: 'zaken', resource: 'zaken', uuid: 'z-1', auditUuid: 'log-1')->getData();
		$made  = $this->trail()->entryAnswer(request: $this->request(), zgwApi: 'zaken', resource: 'zaken', uuid: 'z-1', auditUuid: 'log-9')->getData();

		self::assertSame(expected: ['log-1', 'update', self::URL], actual: [$found['uuid'], $found['action'], $found['hoofdObject']]);
		self::assertSame(expected: ['log-9', 'create', self::URL], actual: [$made['uuid'], $made['action'], $made['hoofdObject']]);
	}//end testTheEntryAnswerFindsOrSynthesises()
}//end class
