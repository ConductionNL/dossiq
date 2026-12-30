<?php

/**
 * Where advice requests are read from and deleted in OpenRegister.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Consultation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Consultation;

use OCA\Dossiq\Service\Advice\ConsultationTaskListing;
use OCA\Dossiq\Service\Advice\ConsultationTaskReader;
use OCA\Dossiq\Service\Consultation\ConsultationRepository;
use OCA\Dossiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;

/**
 * Each query, its scope, and the answers without OpenRegister or configuration.
 *
 */
#[CoversClass(\OCA\Dossiq\Service\Consultation\ConsultationRepository::class)]
#[UsesTrait(\OCA\Dossiq\Service\Support\SearchesObjects::class)]
#[UsesClass(\OCA\Dossiq\Service\SettingsService::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\OpenRegisterBridge::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\ConfigurationImport::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SchemaAnnotationReconciler::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SchemaKeyReconciler::class)]
#[UsesClass(\OCA\Dossiq\Service\Settings\SchemaSlugResolver::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ConfiguredSchemaRows::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class ConsultationRepositoryTest extends TestCase {

	/**
	 * The app config of the repository last built.
	 *
	 * @var IAppConfig|null
	 */
	private ?IAppConfig $appConfig = null;

	/**
	 * A repository over the given stand-in, or over no OpenRegister at all.
	 *
	 * @param array<string, string> $config App config values.
	 */
	private function repository(?FakeConsultationStore $objects, array $config = ['register' => '5', 'consultation_schema' => '7'], ?LoggerInterface $logger = null, ?ConsultationTaskReader $taskReader = null, ?ConsultationTaskListing $taskListing = null): ConsultationRepository {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturn($objects !== null);
		$apps->method('isEnabledForUser')->willReturn($objects !== null);

		$appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig = $appConfig;
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$appConfig->method('hasKey')->willReturn(true);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		$logger ??= $this->createMock(LoggerInterface::class);

		return new ConsultationRepository(new SettingsService($appConfig, $apps, $container, $logger), $logger, $taskReader, null, $taskListing);
	}

	public function testTheConsultationsOfACaseAreSearchedInTheConfiguredScope(): void {
		$objects = new FakeConsultationStore([['id' => 'a', 'parentCase' => 'c-1'], ['id' => 'b', 'parentCase' => 'c-2']]);

		$this->assertSame([['id' => 'a', 'parentCase' => 'c-1']], $this->repository($objects)->getConsultationsForCase('c-1'));
		$this->assertSame([['searchObjects', ['parentCase' => 'c-1', '_limit' => 100, '@self' => ['register' => 5, 'schema' => 7]]]], $objects->calls);
	}

	public function testOneConsultationIsFoundOrIsNull(): void {
		$serialisable = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'b'];
			}
		};
		$repository = $this->repository(new FakeConsultationStore(byId: ['a' => ['id' => 'a'], 'b' => $serialisable]));

		$this->assertSame(['id' => 'a'], $repository->getConsultation('a'));
		$this->assertSame(['id' => 'b'], $repository->getConsultation('b'));
		$this->assertNull($repository->getConsultation('gone'));
	}

	public function testAConsultationWithoutARowIsReadFromItsTask(): void {
		$reader = $this->createMock(ConsultationTaskReader::class);
		$reader->expects($this->once())->method('consultationById')->with('t-1')->willReturn(['id' => 't-1', 'status' => 'open']);
		$objects = new FakeConsultationStore(byId: []);

		$this->assertSame(['id' => 't-1', 'status' => 'open'], $this->repository($objects, taskReader: $reader)->getConsultation('t-1'));
	}

	public function testARowAnswersBeforeItsTask(): void {
		$reader = $this->createMock(ConsultationTaskReader::class);
		$reader->expects($this->never())->method('consultationById');
		$objects = new FakeConsultationStore(byId: ['a' => ['id' => 'a']]);

		$this->assertSame(['id' => 'a'], $this->repository($objects, taskReader: $reader)->getConsultation('a'));
	}

	public function testOneConsultationIsReadPastTheCallersReadRules(): void {
		// Every caller is behind ConsultationAccessGuard; the assignee is often outside the row's organisation.
		$objects = new FakeConsultationStore(byId: ['a' => ['id' => 'a', 'assignee' => 'u2']]);

		$this->assertSame(['id' => 'a', 'assignee' => 'u2'], $this->repository($objects)->getConsultation('a'));
		$this->assertSame([['_rbac' => false, '_multitenancy' => false]], $objects->findScopes);
	}

	public function testWithoutOpenRegisterOrConfigurationReadsAreEmpty(): void {
		foreach ([$this->repository(null), $this->repository(new FakeConsultationStore([['status' => 'open']]), ['register' => '5'])] as $repository) {
			$this->assertSame([], $repository->getConsultationsForCase('c-1'));
			$this->assertNull($repository->getConsultation('a'));
			$this->assertSame([], $repository->getOverdueConsultations());
			$this->assertSame([], $repository->getWaitingConsultations());
			$this->assertSame([], $repository->getRecentConsultations(30));
		}
	}

	public function testADeleteIsSentAndLogged(): void {
		$objects = new FakeConsultationStore();
		$logger  = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Consultation deleted: a', ['app' => 'dossiq']);

		$this->assertTrue($this->repository($objects, logger: $logger)->deleteConsultation('a'));
		$this->assertSame([['deleteObject', 'a', '5', '7']], $objects->calls);
	}

	public function testADeleteWithoutOpenRegisterOrSchemaThrows(): void {
		try {
			$this->repository(null)->deleteConsultation('a');
			$this->fail('expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertSame('OpenRegister is not available', $e->getMessage());
		}

		$this->expectExceptionObject(new RuntimeException('Consultation schema not configured'));
		$this->repository(new FakeConsultationStore(), ['register' => '5'])->deleteConsultation('a');
	}

	/**
	 * A refused consultation is deleted again; a delete that fails is logged and reported, never thrown.
	 *
	 * @spec openspec/changes/advice-onto-task/specs/advice-management/spec.md#scenario-a-refused-consultation-writes-nothing
	 */
	public function testARefusedConsultationIsWithdrawnOrReportedKept(): void {
		$objects = new FakeConsultationStore();
		$this->assertTrue($this->repository($objects)->withdrawRefused('a'));
		$this->assertSame([['deleteObject', 'a', '5', '7']], $objects->calls);

		$this->assertTrue($this->repository(new FakeConsultationStore())->withdrawRefused(''), 'no id, no row to leave behind');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with($this->stringContains('could not delete the refused consultation a: OpenRegister is not available'));
		$this->assertFalse($this->repository(null, logger: $logger)->withdrawRefused('a'));
	}

	public function testWaitingMeansOpenReceivedOrInHandling(): void {
		$objects = new FakeConsultationStore(
			[['id' => 'o', 'status' => 'open'], ['id' => 'r', 'status' => 'received'], ['id' => 'h', 'status' => 'in_handling'], ['id' => 'c', 'status' => 'closed']]
		);

		$this->assertSame(['o', 'r', 'h'], array_column($this->repository($objects)->getWaitingConsultations(), 'id'));
		$this->assertSame(['open', 'received', 'in_handling'], array_map(static fn (array $call): string => $call[1]['status'], $objects->calls));
	}

	public function testOverdueIsAWaitingRequestPastItsDeadline(): void {
		$objects = new FakeConsultationStore(
			[
				['id' => 'late', 'status' => 'open', 'latestResponseDate' => date('Y-m-d', strtotime('-2 days'))],
				['id' => 'due', 'status' => 'open', 'latestResponseDate' => date('Y-m-d')],
				['id' => 'none', 'status' => 'received'],
				['id' => 'closed', 'status' => 'closed', 'latestResponseDate' => '2000-01-01'],
			]
		);

		$this->assertSame(['late'], array_column($this->repository($objects)->getOverdueConsultations(), 'id'));
	}

	public function testOverdueIsReadFromTheTasksWhenTheTaskStoreAnswers(): void {
		$listing = $this->createMock(ConsultationTaskListing::class);
		$listing->method('waiting')->willReturn(
			[
				['id' => 'late-task', 'status' => 'open', 'latestResponseDate' => date('Y-m-d', strtotime('-3 days')) . 'T09:00:00+00:00'],
				['id' => 'due-today', 'status' => 'in_handling', 'latestResponseDate' => date('Y-m-d') . 'T23:59:00+00:00'],
				['id' => 'no-deadline', 'status' => 'open', 'latestResponseDate' => null],
			]
		);
		$objects = new FakeConsultationStore([['id' => 'late-row', 'status' => 'open', 'latestResponseDate' => '2000-01-01']]);

		$overdue = $this->repository($objects, taskListing: $listing)->getOverdueConsultations();

		$this->assertSame(['late-task'], array_column($overdue, 'id'));
		$this->assertSame([], $objects->calls, 'Under the task store no consultation row is read.');
	}

	public function testOverdueFallsBackToTheRowsWhenTheTaskStoreDoesNotAnswer(): void {
		$listing = $this->createMock(ConsultationTaskListing::class);
		$listing->method('waiting')->willReturn(null);
		$objects = new FakeConsultationStore([['id' => 'late-row', 'status' => 'open', 'latestResponseDate' => '2000-01-01']]);

		$this->assertSame(['late-row'], array_column($this->repository($objects, taskListing: $listing)->getOverdueConsultations(), 'id'));
	}

	public function testRecentKeepsTheRequestsCreatedWithinTheWindow(): void {
		$objects = new FakeConsultationStore(
			[
				['id' => 'new', 'createdAt' => date('Y-m-d', strtotime('-1 day')).'T09:00:00+00:00'],
				['id' => 'old', 'createdAt' => date('Y-m-d', strtotime('-40 days')).'T09:00:00+00:00'],
				['id' => 'undated'],
			]
		);

		$this->assertSame(['new'], array_column($this->repository($objects)->getRecentConsultations(30), 'id'));
		$this->assertSame(['_order' => ['createdAt' => 'DESC'], '_limit' => 1000, '@self' => ['register' => 5, 'schema' => 7]], $objects->calls[0][1]);
	}

	public function testTheNextNumberFollowsThisYearsHighest(): void {
		$prefix  = 'ADV-'.date('Y').'-';
		$objects = new FakeConsultationStore(
			[
				['consultationNumber' => $prefix.'0007'],
				['consultationNumber' => $prefix.'0041'],
				['consultationNumber' => 'ADV-1999-0900'],
				['consultationNumber' => $prefix.'x12'],
				[],
			]
		);

		$this->assertSame($prefix.'0042', $this->repository($objects)->nextConsultationNumber($objects, '5', '7'));
		// No literal `ADV-2026-%` filter (OpenRegister matches it as text), read past RBAC within the organisation.
		$this->assertSame(['_limit' => 10000, '@self' => ['register' => 5, 'schema' => 7]], $objects->calls[0][1]);
		$this->assertSame(['_rbac' => false], $objects->scopes[0]);
		$this->assertSame($prefix.'0001', $this->repository($objects)->nextConsultationNumber(new FakeConsultationStore(), '5', '7'));
	}

	public function testTheNumberKeepsCountingWhenNoRowCarriesIt(): void {
		// A consultation filed only as a task leaves no row: the kept counter holds the last number given out.
		$year = date('Y');
		$objects = new FakeConsultationStore([['consultationNumber' => 'ADV-' . $year . '-0003']]);
		$repository = $this->repository($objects, ['register' => '5', 'consultation_schema' => '7', 'consultation_sequence_' . $year => '12']);
		$this->appConfig->expects($this->once())->method('setValueString')->with('dossiq', 'consultation_sequence_' . $year, '13');

		$this->assertSame('ADV-' . $year . '-0013', $repository->nextConsultationNumber($objects, '5', '7'));
	}
}
