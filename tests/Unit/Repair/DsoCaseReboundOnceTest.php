<?php

/**
 * An open DSO case from before the one-term change is re-bound once.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Repair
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
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Repair;

use DateTimeImmutable;
use OCA\Dossiq\Kernel\Contracts\CaseTypeSlugResolverInterface;
use OCA\Dossiq\Kernel\Contracts\IntakeTermStartInterface;
use OCA\Dossiq\Kernel\Contracts\TermResolutionInterface;
use OCA\Dossiq\Kernel\Contracts\TermServiceInterface;
use OCA\Dossiq\Repair\MoveOwnDeadlineClocksOntoTerms;
use OCA\Dossiq\Service\SettingsService;
use OCA\Dossiq\Service\Support\FlowTimerEngine;
use OCA\Dossiq\Service\TermKind;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The repair binds the statutory term, cancels the case's `<case>:dso` timer, records the moved
 * date as a rebound event, and on a second run binds and records nothing more.
 *
 * @spec openspec/specs/termijn-binding/spec.md
 */
#[CoversClass(MoveOwnDeadlineClocksOntoTerms::class)]
#[CoversClass(\OCA\Dossiq\Repair\Support\CaseClockRebind::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\CaseTimerSweep::class)]
#[UsesClass(\OCA\Dossiq\Repair\Support\CaseTimerSweeper::class)]
#[UsesClass(FlowTimerEngine::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ReferencedUuid::class)]
#[UsesClass(TermKind::class)]
#[UsesClass(\OCA\Dossiq\Service\Support\ObjectSearch::class)]
class DsoCaseReboundOnceTest extends TestCase
{


    /**
     * Scenario "An open DSO case from before is re-bound once".
     *
     * @return void
     *
     * @spec openspec/specs/termijn-binding/spec.md
     */
    public function testAnOpenDsoCaseIsReboundOnceAndItsDsoTimerCancelled(): void
    {
        $objects = new class () {


            /**
             * The one open DSO case, with its own working-day deadline.
             *
             * @param string               $register The register.
             * @param string               $schema   The schema.
             * @param array<string, mixed> $filters  The filters.
             *
             * @return array<int, array<string, mixed>>
             */
            public function searchObjectsBySlug(string $register, string $schema, array $filters = []): array
            {
                return [['id' => 'case-1', 'identifier' => '2027-0001', 'caseType' => 'ct', 'deadlineDate' => '2027-04-01']];
            }//end searchObjectsBySlug()
        };

        $engine = new class () {

            /**
             * The subjects whose timers were cancelled, in order.
             *
             * @var array<int, string>
             */
            public array $cancelled = [];


            /**
             * Record a cancel.
             *
             * @param object $subject The timer subject.
             * @param object $change  Why.
             *
             * @return void
             */
            public function cancelForSubject(object $subject, object $change): void
            {
                $this->cancelled[] = $subject->uuid;
            }//end cancelForSubject()
        };

        $settings = $this->createMock(SettingsService::class);
        $settings->method('isOpenRegisterAvailable')->willReturn(true);
        $settings->method('getObjectService')->willReturn($objects);
        $settings->method('getOpenRegisterClass')->willReturnCallback(
            static fn (string $class): ?object => $class === FlowTimerEngine::ENGINE_CLASS ? $engine : null
        );
        $settings->method('getConfigValue')->willReturnCallback(
            static fn (string $key): string => ['register' => 'dossiq', 'case_schema' => 'case'][$key] ?? ''
        );

        // The term store keeps what was created, so the second run sees the bound term.
        $instances = [];
        $terms     = $this->createMock(TermServiceInterface::class);
        $terms->method('instancesForCase')->willReturnCallback(
            static function (string $caseId) use (&$instances): array {
                return ($instances[$caseId] ?? []);
            }
        );
        $terms->expects(self::once())->method('createTermijnInstance')->willReturnCallback(
            static function (string $caseId) use (&$instances): array {
                $instance             = ['id' => 'inst-1', 'kind' => TermKind::STATUTORY, 'endDateCurrent' => '2027-04-27'];
                $instances[$caseId][] = $instance;
                return $instance;
            }
        );
        $events = [];
        $terms->method('recordEvent')->willReturnCallback(
            static function (array $event) use (&$events): array {
                $events[] = $event;
                return $event;
            }
        );

        $slugs = $this->createMock(CaseTypeSlugResolverInterface::class);
        $slugs->method('toSlug')->willReturn('omgevingsvergunning');
        $intake = $this->createMock(IntakeTermStartInterface::class);
        $intake->method('termStartFor')->willReturn(new DateTimeImmutable('2027-03-02'));
        $appConfig = $this->createMock(IAppConfig::class);
        $appConfig->method('getValueString')->willReturnCallback(
            static fn (string $app, string $key, string $default): string => $default
        );

        $step = new MoveOwnDeadlineClocksOntoTerms(
            settingsService: $settings,
            terms: $terms,
            resolution: $this->createMock(TermResolutionInterface::class),
            slugs: $slugs,
            intake: $intake,
            appConfig: $appConfig,
            logger: $this->createMock(LoggerInterface::class),
        );

        $step->run(output: $this->createMock(IOutput::class));

        self::assertSame(['inst-1'], array_column($instances['case-1'], 'id'), 'the case has its statutory term');
        self::assertSame(['case-1:dso'], $engine->cancelled, 'the DSO timer is cancelled');
        self::assertCount(1, $events);
        $event = json_encode($events[0]);
        self::assertStringContainsString('rebound', $event);
        self::assertStringContainsString('2027-04-01', $event, 'the old date is recorded');
        self::assertStringContainsString('2027-04-27', $event, 'the new date is recorded');

        $step->run(output: $this->createMock(IOutput::class));

        self::assertCount(1, $instances['case-1'], 'a second run binds no second term');
        self::assertCount(1, $events, 'a second run records no second move');
    }//end testAnOpenDsoCaseIsReboundOnceAndItsDsoTimerCancelled()
}//end class
