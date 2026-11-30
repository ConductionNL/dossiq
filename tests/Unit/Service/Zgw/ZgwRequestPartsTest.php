<?php

/**
 * Tests for ZgwRequestParts: the body, path uuid and base url of a ZGW request.
 *
 * @category  Tests
 * @package   OCA\Dossiq\Tests\Unit\Service\Zgw
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Zgw;

use OCA\Dossiq\Service\Zgw\ZgwRequestParts;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Serves `php://input` from a string.
 */
final class ZgwRequestPartsInput {

	/**
	 * What php://input holds.
	 *
	 * @var string
	 */
	public static string $input = '';

	/**
	 * The stream context, set by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * How much has been read.
	 *
	 * @var int
	 */
	private int $offset = 0;

	/**
	 * Open the stream.
	 *
	 * @param string $path The url.
	 *
	 * @return bool Whether it is php://input.
	 */
	public function stream_open(string $path): bool {
		$this->offset = 0;
		return $path === 'php://input';
	}

	/**
	 * Read from it.
	 *
	 * @param int $count How much.
	 *
	 * @return string The bytes.
	 */
	public function stream_read(int $count): string {
		$chunk = substr(self::$input, $this->offset, $count);
		$this->offset += strlen($chunk);
		return $chunk;
	}

	/**
	 * Whether it is all read.
	 *
	 * @return bool At the end.
	 */
	public function stream_eof(): bool {
		return $this->offset >= strlen(self::$input);
	}

	/**
	 * Its stat.
	 *
	 * @return array<int|string, int> Nothing worth knowing.
	 */
	public function stream_stat(): array {
		return [];
	}
}//end class

/**
 * JSON first with the route keys merged back, the parameters otherwise, read
 * once; a field replaced only once read; the path uuid; the base url.
 *
 * @covers \OCA\Dossiq\Service\Zgw\ZgwRequestParts
 *
 * @spec openspec/changes/method-decomposition/tasks.md
 */
final class ZgwRequestPartsTest extends TestCase {

	/**
	 * Serve php://input from the stub.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		ZgwRequestPartsInput::$input = '';
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', ZgwRequestPartsInput::class);
	}//end setUp()

	/**
	 * Put the real php:// streams back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		stream_wrapper_restore('php');
	}//end tearDown()

	/**
	 * A request answering the given parameters.
	 *
	 * @param array<string, mixed> $params What getParams() answers.
	 *
	 * @return IRequest
	 */
	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		return $request;
	}//end request()

	/**
	 * The JSON body keeps its own fields; of the parameters only the route keys come back, over the body's.
	 *
	 * @return void
	 */
	public function testTheJsonBodyTakesOnlyTheRouteKeysFromTheParameters(): void {
		ZgwRequestPartsInput::$input = '{"uuid":"body","rollen":["r-1"]}';

		$body = (new ZgwRequestParts())->body($this->request(['uuid' => 'route', 'resource' => 'zaken', 'rollen' => []]));

		$this->assertSame(['uuid' => 'route', 'rollen' => ['r-1'], 'resource' => 'zaken'], $body);
	}//end testTheJsonBodyTakesOnlyTheRouteKeysFromTheParameters()

	/**
	 * Without JSON the parameters are the body, and the first answer is kept.
	 *
	 * @return void
	 */
	public function testWithoutJsonTheParametersAreTheBodyAndAreKept(): void {
		ZgwRequestPartsInput::$input = 'titel=x';
		$parts = new ZgwRequestParts();

		$this->assertSame(['titel' => 'x'], $parts->body($this->request(['titel' => 'x'])));
		ZgwRequestPartsInput::$input = '{"titel":"y"}';
		$this->assertSame(['titel' => 'x'], $parts->body($this->request(['titel' => 'z'])));
	}//end testWithoutJsonTheParametersAreTheBodyAndAreKept()

	/**
	 * A field is replaced in a body that was read, and ignored before.
	 *
	 * @return void
	 */
	public function testAFieldIsReplacedOnceTheBodyIsRead(): void {
		ZgwRequestPartsInput::$input = '{"a":1}';
		$parts = new ZgwRequestParts();

		$parts->replaceField(key: 'a', value: 9);
		$this->assertSame(['a' => 1], $parts->body($this->request([])));
		$parts->replaceField(key: 'a', value: 9);
		$this->assertSame(['a' => 9], $parts->body($this->request([])));
	}//end testAFieldIsReplacedOnceTheBodyIsRead()

	/**
	 * The path's first uuid, else the injected one; and the base url of the resource.
	 *
	 * @return void
	 */
	public function testThePathUuidAndTheBaseUrl(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getRequestUri')->willReturn('/api/zgw/zaken/v1/rollen/0f0e0d0c-1111-2222-3333-444455556666');
		$request->method('getServerProtocol')->willReturn('http');
		$request->method('getServerHost')->willReturn('localhost:8080');
		$parts = new ZgwRequestParts();

		$this->assertSame('0f0e0d0c-1111-2222-3333-444455556666', $parts->pathUuid(request: $request, uuid: 'injected'));
		$this->assertSame('http://localhost:8080/index.php/apps/dossiq/api/zgw/zaken/v1/rollen', $parts->baseUrl(request: $request, zgwApi: 'zaken', resource: 'rollen'));
	}//end testThePathUuidAndTheBaseUrl()
}//end class
