<?php

/**
 * PublicStatusController unit tests: a token of a merged case finds the surviving case, and everything else is one 404.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Controller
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
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-old-number-still-finds-the-case-req-cm-38
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Controller;

use OCA\Dossiq\Controller\PublicStatusController;
use OCA\Dossiq\Controller\Support\PublicCaseTokenReader;
use OCA\Dossiq\Controller\Support\PublicStatusAnswer;
use OCA\Dossiq\Kernel\Contracts\CaseMergeServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Cases\PublicSurvivorView;
use OCA\Dossiq\Tests\Support\LegacyObjectArgs;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The public status endpoint against doubles of the link, token and object services.
 *
 * @spec openspec/specs/case-management/spec.md#requirement-the-public-status-page-opens-without-a-session-req-cm-84
 */
#[UsesClass(\OCA\Dossiq\Service\Cases\PublicSurvivorView::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
#[UsesClass(PublicStatusController::class)]
#[CoversClass(PublicStatusAnswer::class)]
#[CoversClass(PublicCaseTokenReader::class)]
class PublicStatusControllerTest extends TestCase {
	private const TOKENS = 'OCA\\OpenRegister\\Service\\CaseTokenService';
	private const LINKS  = 'OCA\\OpenRegister\\Service\\Sharing\\AccessLinkService';
	private const READER = 'OCA\\OpenRegister\\Files\\Service\\Sharing\\AccessLinkReader';

	/**
	 * The merge service double.
	 *
	 * @var CaseMergeServiceInterface&MockObject
	 */
	private CaseMergeServiceInterface $merges;

	/**
	 * The settings double.
	 *
	 * @var SettingsServiceInterface&MockObject
	 */
	private SettingsServiceInterface $settings;

	/**
	 * Fresh doubles; the register and case schema are configured.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->merges   = $this->createMock(type: CaseMergeServiceInterface::class);
		$this->settings = $this->createMock(type: SettingsServiceInterface::class);
		$this->settings->method('getConfigValue')->willReturnMap([['register', '', '5'], ['case_schema', '', '12']]);
	}//end setUp()

	/**
	 * Build the controller.
	 *
	 * @return PublicStatusController
	 */
	private function controller(): PublicStatusController {
		$logger = $this->createMock(type: LoggerInterface::class);

		return new PublicStatusController(
			appName: 'dossiq',
			request: $this->createMock(type: IRequest::class),
			answers: new PublicStatusAnswer(
				mergeService: $this->merges,
				view: new PublicSurvivorView(settingsService: $this->settings, logger: $logger),
				tokens: new PublicCaseTokenReader(settingsService: $this->settings, logger: $logger),
			),
		);
	}//end controller()

	/**
	 * A service whose resolve() answers from a callback.
	 *
	 * @param callable $resolve The resolve body.
	 *
	 * @return object
	 */
	private function resolver(callable $resolve): object {
		return new class($resolve) {
			/**
			 * @param callable $resolve The resolve body.
			 */
			public function __construct(private $resolve) {
			}

			/**
			 * @param string $key The token or anchor.
			 *
			 * @return mixed
			 */
			public function resolve(string $key): mixed {
				return ($this->resolve)($key);
			}
		};
	}//end resolver()

	/**
	 * An object link on case old-1 without a password.
	 *
	 * @return object
	 */
	private function link(): object {
		return new class {
			/**
			 * @return string
			 */
			public function getSubjectType(): string {
				return 'object';
			}

			/**
			 * @return string
			 */
			public function getSubjectId(): string {
				return 'old-1';
			}

			/**
			 * @return bool
			 */
			public function hasPassword(): bool {
				return false;
			}
		};
	}//end link()

	/**
	 * A link reader that answers the projected case, the link label and a timeline.
	 *
	 * @return object
	 */
	private function reader(): object {
		return new class {
			/**
			 * @param object $link   The link.
			 * @param mixed  $entity The case.
			 *
			 * @return array<string, mixed>
			 */
			public function read(object $link, mixed $entity): array {
				return ['subject' => ['id' => $entity->id], 'link' => ['label' => 'Your request'], 'timeline' => [['at' => 'x']]];
			}
		};
	}//end reader()

	/**
	 * An object store that finds a case and renders it.
	 *
	 * @param mixed $rendered What renderEntity() answers.
	 *
	 * @return object
	 */
	private function store(mixed $rendered=null): object {
		return new class($rendered) {
			/**
			 * @param mixed $rendered What renderEntity() answers.
			 */
			public function __construct(private readonly mixed $rendered) {
			}

			/**
			 * @param mixed ...$args Named arguments.
			 *
			 * @return mixed
			 */
			public function find(mixed ...$args): mixed {
				$entity = new \stdClass();
				$entity->id = LegacyObjectArgs::flatten(args: $args)['id'] ?? null;
				return $entity;
			}

			/**
			 * @param mixed ...$args Named arguments.
			 *
			 * @return mixed
			 */
			public function renderEntity(mixed ...$args): mixed {
				return $this->rendered;
			}
		};
	}//end store()

	/**
	 * Wire the services: the anchor resolves to $link and the token to $tokenBody.
	 *
	 * @param object|null                   $link      What the link service resolves, or null.
	 * @param array<string, mixed>|null     $tokenBody What the case token service resolves, or null.
	 * @param mixed                         $rendered  What the object store renders.
	 *
	 * @return void
	 */
	private function wire(?object $link, ?array $tokenBody, mixed $rendered=null): void {
		$this->settings->method('getOpenRegisterClass')->willReturnCallback(
			fn (string $class) => match ($class) {
				self::TOKENS => $this->resolver(resolve: fn (string $token) => $tokenBody),
				self::LINKS => $this->resolver(resolve: fn (string $anchor) => $link),
				self::READER => $this->reader(),
				default => null,
			}
		);
		$this->settings->method('getObjectService')->willReturn($this->store(rendered: $rendered));
	}//end wire()

	/**
	 * An access link answers the case, its label and timeline, with source link.
	 *
	 * @return void
	 */
	public function testAnAccessLinkAnswersTheCase(): void {
		$this->wire(link: $this->link(), tokenBody: null);
		$this->merges->method('resolveSurvivor')->willReturn('old-1');

		$response = $this->controller()->show(token: 'Anchor123');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['object' => ['id' => 'old-1'], 'label' => 'Your request', 'timeline' => [['at' => 'x']], 'source' => 'link'],
			actual: $response->getData()
		);
	}//end testAnAccessLinkAnswersTheCase()

	/**
	 * A merged case behind an access link answers the survivor and names the merged case.
	 *
	 * @return void
	 */
	public function testAMergedAccessLinkAnswersTheSurvivor(): void {
		$this->wire(link: $this->link(), tokenBody: null);
		$this->merges->method('resolveSurvivor')->with('old-1')->willReturn('new-1');

		$data = $this->controller()->show(token: 'Anchor123')->getData();

		$this->assertSame(expected: 'link', actual: $data['source']);
		$this->assertSame(expected: 'old-1', actual: $data['mergedFrom']);
		$this->assertSame(expected: ['id' => 'new-1'], actual: $data['object']);
	}//end testAMergedAccessLinkAnswersTheSurvivor()

	/**
	 * A case token older than access links answers with source case-token.
	 *
	 * @return void
	 */
	public function testACaseTokenAnswersTheCase(): void {
		$this->wire(
			link: null,
			tokenBody: ['object' => ['id' => 'case-2'], 'label' => 'Old link', 'timeline' => []]
		);
		$this->merges->method('resolveSurvivor')->with('case-2')->willReturn('case-2');

		$response = $this->controller()->show(token: 'tok-with-dash');

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(
			expected: ['object' => ['id' => 'case-2'], 'label' => 'Old link', 'timeline' => [], 'source' => 'case-token'],
			actual: $response->getData()
		);
	}//end testACaseTokenAnswersTheCase()

	/**
	 * A merged case behind a case token answers the survivor read under the public group.
	 *
	 * @return void
	 */
	public function testAMergedCaseTokenAnswersTheSurvivor(): void {
		$this->wire(
			link: null,
			tokenBody: ['object' => ['id' => 'old-1'], 'label' => 'Old link'],
			rendered: ['id' => 'new-1', 'title' => 'Survivor']
		);
		$this->merges->method('resolveSurvivor')->with('old-1')->willReturn('new-1');

		$data = $this->controller()->show(token: 'tok-1')->getData();

		$this->assertSame(expected: ['id' => 'new-1', 'title' => 'Survivor'], actual: $data['object']);
		$this->assertSame(expected: 'old-1', actual: $data['mergedFrom']);
		$this->assertSame(expected: 'case-token', actual: $data['source']);
	}//end testAMergedCaseTokenAnswersTheSurvivor()

	/**
	 * A merged case whose survivor the public may not read is the uniform 404.
	 *
	 * @return void
	 */
	public function testAnUnreadableSurvivorIsNotFound(): void {
		$this->wire(link: null, tokenBody: ['object' => ['id' => 'old-1']], rendered: null);
		$this->merges->method('resolveSurvivor')->willReturn('new-1');

		$response = $this->controller()->show(token: 'tok-1');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Not Found'], actual: $response->getData());
	}//end testAnUnreadableSurvivorIsNotFound()

	/**
	 * An unknown, revoked or expired token gets the uniform 404.
	 *
	 * @return void
	 */
	public function testAnUnknownTokenIsNotFound(): void {
		$this->wire(link: null, tokenBody: null);
		$this->merges->expects($this->never())->method('resolveSurvivor');

		$response = $this->controller()->show(token: 'nope');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Not Found'], actual: $response->getData());
	}//end testAnUnknownTokenIsNotFound()

	/**
	 * A link whose case the reader cannot project is the uniform 404, not a fall-through answer.
	 *
	 * @return void
	 */
	public function testALinkWhoseCaseCannotBeReadIsNotFound(): void {
		$this->wire(link: $this->link(), tokenBody: null);
		$this->settings = $this->createMock(type: SettingsServiceInterface::class);
		$this->settings->method('getConfigValue')->willReturnMap([['register', '', '5'], ['case_schema', '', '12']]);
		$this->settings->method('getOpenRegisterClass')->willReturnCallback(
			fn (string $class) => match ($class) {
				self::LINKS => $this->resolver(resolve: fn (string $anchor) => $this->link()),
				default => null,
			}
		);
		$this->merges->method('resolveSurvivor')->willReturn('old-1');

		$response = $this->controller()->show(token: 'Anchor123');

		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
	}//end testALinkWhoseCaseCannotBeReadIsNotFound()
}//end class
