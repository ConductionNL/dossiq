<?php

/**
 * Unit tests for PublicSurvivorView: the survivor of a merged case behind its public link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Cases
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Cases;

use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Dossiq\Service\Cases\PublicSurvivorView;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Which access links are followed, and what the survivor shows through a link or publicly.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Cases\PublicSurvivorView::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\SerialisedResult::class)]
class PublicSurvivorViewTest extends TestCase {

	/**
	 * Calls made on the fake object service.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $finds = [];

	/**
	 * A link double with the three methods the view checks.
	 *
	 * @param string $type     The subject type.
	 * @param string $id       The subject id.
	 * @param bool   $password Whether the link has a password.
	 *
	 * @return object
	 */
	private function link(string $type='object', string $id='case-1', bool $password=false): object {
		return new class($type, $id, $password) {
			public function __construct(private string $type, private string $id, private bool $password) {
			}
			public function getSubjectType(): string {
				return $this->type;
			}
			public function getSubjectId(): string {
				return $this->id;
			}
			public function hasPassword(): bool {
				return $this->password;
			}
		};
	}//end link()

	/**
	 * A settings double answering the given classes, object service and config.
	 *
	 * @param array<string, ?object> $classes       OpenRegister classes by name.
	 * @param ?object                $objectService The object service.
	 * @param array<string, string>  $config        Config values.
	 *
	 * @return SettingsServiceInterface
	 */
	private function settings(array $classes=[], ?object $objectService=null, array $config=['register' => 'r1', 'case_schema' => 's1']): SettingsServiceInterface {
		$settings = $this->createMock(SettingsServiceInterface::class);
		$settings->method('getOpenRegisterClass')->willReturnCallback(fn (string $class) => ($classes[$class] ?? null));
		$settings->method('getObjectService')->willReturn($objectService);
		$settings->method('getConfigValue')->willReturnCallback(fn (string $key) => ($config[$key] ?? ''));
		return $settings;
	}//end settings()

	/**
	 * An object service double recording finds and answering with the entity (or throwing it).
	 *
	 * @param mixed $entity   What find answers, or a Throwable to throw.
	 * @param mixed $rendered What renderEntity answers, or a Throwable to throw.
	 *
	 * @return object
	 */
	private function objectService(mixed $entity, mixed $rendered=null): object {
		$test = $this;
		return new class($test, $entity, $rendered) {
			public function __construct(private PublicSurvivorViewTest $test, private mixed $entity, private mixed $rendered) {
			}
			public function find(string $id, object $options, bool $_rbac=true, bool $_multitenancy=true): mixed {
				$this->test->recordFind(['id' => $id, 'register' => $options->register, 'schema' => $options->schema, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy]);
				if ($this->entity instanceof \Throwable) {
					throw $this->entity;
				}
				return $this->entity;
			}
			public function renderEntity(mixed $entity, bool $_rbac, bool $_multitenancy): mixed {
				$this->test->recordFind(['render' => $entity, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy]);
				if ($this->rendered instanceof \Throwable) {
					throw $this->rendered;
				}
				return $this->rendered;
			}
		};
	}//end objectService()

	/**
	 * Record a call on the fake object service.
	 *
	 * @param array<string, mixed> $call The call.
	 *
	 * @return void
	 */
	public function recordFind(array $call): void {
		$this->finds[] = $call;
	}//end recordFind()

	/**
	 * A resolver double answering the given link (or throwing it).
	 *
	 * @param mixed $answer The resolved link or a Throwable.
	 *
	 * @return object
	 */
	private function resolver(mixed $answer): object {
		return new class($answer) {
			public ?string $asked = null;
			public function __construct(private mixed $answer) {
			}
			public function resolve(string $anchor): mixed {
				$this->asked = $anchor;
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}
				return $this->answer;
			}
		};
	}//end resolver()

	/**
	 * The view over the given settings, with a silent logger.
	 *
	 * @param SettingsServiceInterface $settings The settings.
	 * @param ?LoggerInterface         $logger   The logger.
	 *
	 * @return PublicSurvivorView
	 */
	private function view(SettingsServiceInterface $settings, ?LoggerInterface $logger=null): PublicSurvivorView {
		return new PublicSurvivorView($settings, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end view()

	/**
	 * A live, password-free link to an object is followed and returned as resolved.
	 *
	 * @return void
	 */
	public function testAPasswordFreeLinkToAnObjectIsFollowed(): void {
		$link = $this->link();
		$resolver = $this->resolver($link);
		$view = $this->view($this->settings(['OCA\\OpenRegister\\Service\\Sharing\\AccessLinkService' => $resolver]));

		$this->assertSame($link, $view->linkTo('anchor-1'));
		$this->assertSame('anchor-1', $resolver->asked);
	}//end testAPasswordFreeLinkToAnObjectIsFollowed()

	/**
	 * A protected link, a link to something else, a link without subject id, a non-object
	 * and a resolve that throws are all not followed.
	 *
	 * @return void
	 */
	public function testOnlyAPasswordFreeLinkToAnObjectIsFollowed(): void {
		$service = 'OCA\\OpenRegister\\Service\\Sharing\\AccessLinkService';
		foreach ([
			'protected' => $this->link(password: true),
			'file'      => $this->link(type: 'file'),
			'no id'     => $this->link(id: ''),
			'array'     => ['subjectType' => 'object'],
			'bare'      => new \stdClass(),
			'throws'    => new RuntimeException('gone'),
		] as $case => $answer) {
			$view = $this->view($this->settings([$service => $this->resolver($answer)]));
			$this->assertNull($view->linkTo('a'), $case);
		}
	}//end testOnlyAPasswordFreeLinkToAnObjectIsFollowed()

	/**
	 * Without OpenRegister's link service, or one without resolve(), no link is followed.
	 *
	 * @return void
	 */
	public function testNoLinkWithoutTheLinkService(): void {
		$this->assertNull($this->view($this->settings())->linkTo('a'));
		$this->assertNull($this->view($this->settings(['OCA\\OpenRegister\\Service\\Sharing\\AccessLinkService' => new \stdClass()]))->linkTo('a'));
	}//end testNoLinkWithoutTheLinkService()

	/**
	 * Through a link the survivor is found as a system read and handed to the link reader; its subject is returned.
	 *
	 * @return void
	 */
	public function testTheSurvivorThroughALinkIsTheReadersSubject(): void {
		$entity = new \stdClass();
		$link = $this->link();
		$reader = new class {
			public array $got = [];
			public function read(object $link, mixed $entity): mixed {
				$this->got = [$link, $entity];
				return ['subject' => ['status' => 'Afgehandeld'], 'other' => 1];
			}
		};
		$view = $this->view($this->settings(['OCA\\OpenRegister\\Files\\Service\\Sharing\\AccessLinkReader' => $reader], $this->objectService($entity)));

		$this->assertSame(['status' => 'Afgehandeld'], $view->survivorSeenThrough($link, 'case-9'));
		$this->assertSame([$link, $entity], $reader->got);
		$this->assertSame([['id' => 'case-9', 'register' => 'r1', 'schema' => 's1', 'rbac' => false, 'multitenancy' => false]], $this->finds);
	}//end testTheSurvivorThroughALinkIsTheReadersSubject()

	/**
	 * Through a link: no reader, no store, no entity, a body without subject or a throwing read is null.
	 *
	 * @return void
	 */
	public function testTheSurvivorThroughALinkIsNullWhenAnythingIsMissing(): void {
		$readerClass = 'OCA\\OpenRegister\\Files\\Service\\Sharing\\AccessLinkReader';
		$reader = fn (mixed $body) => new class($body) {
			public function __construct(private mixed $body) {
			}
			public function read(object $link, mixed $entity): mixed {
				if ($this->body instanceof \Throwable) {
					throw $this->body;
				}
				return $this->body;
			}
		};
		$link = $this->link();
		$entity = new \stdClass();

		$this->assertNull($this->view($this->settings([], $this->objectService($entity)))->survivorSeenThrough($link, 'c'), 'no reader');
		$this->assertNull($this->view($this->settings([$readerClass => new \stdClass()], $this->objectService($entity)))->survivorSeenThrough($link, 'c'), 'reader without read');
		$this->assertNull($this->view($this->settings([$readerClass => $reader(['subject' => []])]))->survivorSeenThrough($link, 'c'), 'no object service');
		$this->assertNull($this->view($this->settings([$readerClass => $reader(['subject' => []])], $this->objectService($entity), ['register' => 'r1']))->survivorSeenThrough($link, 'c'), 'no case schema');
		$this->assertNull($this->view($this->settings([$readerClass => $reader(['subject' => []])], $this->objectService(null)))->survivorSeenThrough($link, 'c'), 'no entity');
		$this->assertNull($this->view($this->settings([$readerClass => $reader('x')], $this->objectService($entity)))->survivorSeenThrough($link, 'c'), 'body not an array');
		$this->assertNull($this->view($this->settings([$readerClass => $reader(['subject' => 'x'])], $this->objectService($entity)))->survivorSeenThrough($link, 'c'), 'subject not an array');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('could not be read through its link: denied'));
		$this->assertNull($this->view($this->settings([$readerClass => $reader(new RuntimeException('denied'))], $this->objectService($entity)), $logger)->survivorSeenThrough($link, 'c'), 'read throws');
	}//end testTheSurvivorThroughALinkIsNullWhenAnythingIsMissing()

	/**
	 * Publicly the survivor is found with RBAC on and rendered with RBAC and multitenancy on.
	 *
	 * @return void
	 */
	public function testTheSurvivorPubliclyIsRenderedWithRbac(): void {
		$entity = new \stdClass();
		$view = $this->view($this->settings([], $this->objectService($entity, ['id' => 'case-9', 'status' => 'Open'])));

		$this->assertSame(['id' => 'case-9', 'status' => 'Open'], $view->survivorSeenPublicly('case-9'));
		$this->assertSame(
			[
				['id' => 'case-9', 'register' => 'r1', 'schema' => 's1', 'rbac' => true, 'multitenancy' => true],
				['render' => $entity, 'rbac' => true, 'multitenancy' => true],
			],
			$this->finds
		);
	}//end testTheSurvivorPubliclyIsRenderedWithRbac()

	/**
	 * Publicly: no store, no entity, a denied find or render, or a render that is no row, is null.
	 *
	 * @return void
	 */
	public function testTheSurvivorPubliclyIsNullWhenItCannotBeRead(): void {
		$entity = new \stdClass();
		$this->assertNull($this->view($this->settings())->survivorSeenPublicly('c'), 'no object service');
		$this->assertNull($this->view($this->settings([], $this->objectService($entity), ['case_schema' => 's1']))->survivorSeenPublicly('c'), 'no register');
		$this->assertNull($this->view($this->settings([], $this->objectService(null)))->survivorSeenPublicly('c'), 'not found');
		$this->assertNull($this->view($this->settings([], $this->objectService($entity, 'not a row')))->survivorSeenPublicly('c'), 'render is no row');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('debug')->with($this->stringContains('could not be read publicly'));
		$this->assertNull($this->view($this->settings([], $this->objectService(new RuntimeException('denied'))), $logger)->survivorSeenPublicly('c'), 'find denied');
		$this->assertNull($this->view($this->settings([], $this->objectService($entity, new RuntimeException('denied'))), $logger)->survivorSeenPublicly('c'), 'render denied');
	}//end testTheSurvivorPubliclyIsNullWhenItCannotBeRead()
}//end class
