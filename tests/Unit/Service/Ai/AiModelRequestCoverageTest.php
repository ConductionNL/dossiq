<?php

/**
 * AiModelRequest round trip against a local HTTP server.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Ai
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
 * @spec openspec/specs/ai-assistance/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Ai;

use OCA\Dossiq\Service\Ai\AiEndpointGuard;
use OCA\Dossiq\Service\Ai\AiModelRequest;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use OCA\Dossiq\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A cloud model gets the stored API key as a bearer token, and a 2xx answer comes back as its body.
 *
 * The request goes to PHP's built-in server on the loopback interface, which echoes the
 * Authorization header it received.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Ai\AiModelRequest::class)]
class AiModelRequestCoverageTest extends TestCase {

	/**
	 * The built-in server process.
	 *
	 * @var resource|null
	 */
	private static $server = null;

	/**
	 * The directory the server serves from.
	 *
	 * @var string
	 */
	private static string $root = '';

	/**
	 * The port the server listens on.
	 *
	 * @var integer
	 */
	private static int $port = 0;

	/**
	 * Start an echo server on a free loopback port.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		$probe = stream_socket_server('tcp://127.0.0.1:0');
		if ($probe === false) {
			return;
		}

		$name = (string)stream_socket_get_name($probe, false);
		fclose($probe);
		self::$port = (int)substr($name, (int)strrpos($name, ':') + 1);

		self::$root = sys_get_temp_dir().'/dossiq-ai-echo-'.bin2hex(random_bytes(4));
		mkdir(self::$root);
		file_put_contents(
			self::$root.'/index.php',
			'<?php header("Content-Type: application/json"); '
			.'echo json_encode(["auth" => $_SERVER["HTTP_AUTHORIZATION"] ?? "", "body" => file_get_contents("php://input")]);'
		);

		$command = [PHP_BINARY, '-S', '127.0.0.1:'.self::$port, '-t', self::$root];
		$process = proc_open($command, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
		if ($process === false) {
			return;
		}

		self::$server = $process;
		for ($i = 0; $i < 50; $i++) {
			$socket = @fsockopen('127.0.0.1', self::$port);
			if ($socket !== false) {
				fclose($socket);
				return;
			}

			usleep(100000);
		}
	}//end setUpBeforeClass()

	/**
	 * Stop the echo server and remove its files.
	 *
	 * @return void
	 */
	public static function tearDownAfterClass(): void {
		if (self::$server !== null) {
			proc_terminate(self::$server);
			proc_close(self::$server);
			self::$server = null;
		}

		if (self::$root !== '' && is_dir(self::$root) === true) {
			unlink(self::$root.'/index.php');
			rmdir(self::$root);
		}
	}//end tearDownAfterClass()

	/**
	 * Send one generate request through the model request and return the decoded echo.
	 *
	 * @param string $modelType `local` or `cloud`.
	 * @param string $apiKey    The stored API key.
	 *
	 * @return array<string, string> The echo.
	 */
	private function roundTrip(string $modelType, string $apiKey): array {
		if (self::$server === null) {
			self::markTestSkipped(message: 'the built-in PHP server could not be started');
		}

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturnMap([['dossiq', 'ai_api_key', '', $apiKey]]);
		$request = new AiModelRequest(appConfig: $config, endpointGuard: $this->createMock(originalClassName: AiEndpointGuard::class));

		$handle = $request->openGenerateRequest(endpoint: 'http://127.0.0.1:'.self::$port.'/index.php', payload: '{"prompt":"hi"}');
		$request->sendCloudApiKey(ch: $handle, modelType: $modelType);

		return json_decode($request->modelAnswer(ch: $handle), true);
	}//end roundTrip()

	/**
	 * A cloud model sends the stored key as a bearer token, and the 2xx body is returned.
	 *
	 * @return void
	 */
	public function testACloudModelSendsItsKeyAndGetsTheBody(): void {
		self::assertSame(
			expected: ['auth' => 'Bearer sk-test', 'body' => '{"prompt":"hi"}'],
			actual: $this->roundTrip(modelType: 'cloud', apiKey: 'sk-test')
		);
	}//end testACloudModelSendsItsKeyAndGetsTheBody()

	/**
	 * A cloud model without a stored key, or a local model with one, sends no Authorization header.
	 *
	 * @return void
	 */
	public function testNoKeyNoHeader(): void {
		self::assertSame(expected: '', actual: $this->roundTrip(modelType: 'cloud', apiKey: '')['auth']);
		self::assertSame(expected: '', actual: $this->roundTrip(modelType: 'local', apiKey: 'sk-test')['auth']);
	}//end testNoKeyNoHeader()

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
	 * A request handle curl cannot open is refused with a RuntimeException.
	 *
	 * @return void
	 */
	public function testAnUnopenableEndpointThrows(): void {
		FunctionShadow::override('curl_init', static fn (): bool => false);
		$request = new AiModelRequest(appConfig: $this->createMock(originalClassName: IAppConfig::class), endpointGuard: $this->createMock(originalClassName: AiEndpointGuard::class));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Could not open a request to the AI model endpoint.');

		$request->openGenerateRequest(endpoint: 'http://127.0.0.1/', payload: '{}');
	}//end testAnUnopenableEndpointThrows()
}//end class
