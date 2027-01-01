<?php

/**
 * An instance without integriq is unaffected by the channel intake listener.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Listener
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

namespace OCA\Dossiq\Tests\Unit\Listener;

use OCA\Dossiq\Kernel\Contracts\ChannelIntakeInterface;
use OCA\Dossiq\Listener\IntakeMessageRoutedListener;
use OCA\Dossiq\Service\ServiceAccount\BackgroundServiceAccount;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The listener needs nothing of integriq to exist and does nothing for an event that is not integriq's.
 *
 * @spec openspec/specs/intake-from-a-channel/spec.md
 */
#[CoversClass(IntakeMessageRoutedListener::class)]
class IntakeWithoutIntegriqTest extends TestCase
{


    /**
     * Scenario "An instance without integriq is unaffected": nothing the container needs to
     * build the listener, and nothing its handler accepts, is a class of integriq, so an
     * instance without integriq cannot fail on it.
     *
     * @return void
     *
     * @spec openspec/specs/intake-from-a-channel/spec.md
     */
    public function testTheListenerNamesNoIntegriqType(): void
    {
        foreach (['__construct', 'handle'] as $method) {
            foreach ((new ReflectionMethod(IntakeMessageRoutedListener::class, $method))->getParameters() as $parameter) {
                $type = $parameter->getType();
                self::assertInstanceOf(ReflectionNamedType::class, $type);
                self::assertStringStartsNotWith(
                    'OCA\\Integriq\\',
                    $type->getName(),
                    $method.'($'.$parameter->getName().') must not need an integriq class'
                );
            }
        }

        self::assertStringStartsWith('OCA\\Integriq\\', IntakeMessageRoutedListener::EVENT, 'the event is named by string');
    }//end testTheListenerNamesNoIntegriqType()


    /**
     * Scenario "An instance without integriq is unaffected": an event that is not integriq's
     * routing event reaches no intake and logs no error.
     *
     * @return void
     *
     * @spec openspec/specs/intake-from-a-channel/spec.md
     */
    public function testAnEventThatIsNotIntegriqsDoesNothingAndLogsNothing(): void
    {
        $intake = $this->createMock(ChannelIntakeInterface::class);
        $intake->expects(self::never())->method(self::anything());

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');
        $logger->expects(self::never())->method('warning');
        $logger->expects(self::never())->method('critical');

        $account = $this->createMock(BackgroundServiceAccount::class);
        $account->expects(self::once())->method('runAsWhenNobodyIsSignedIn')
            ->willReturnCallback(static fn (callable $operation): mixed => $operation());

        $listener = new IntakeMessageRoutedListener(intake: $intake, logger: $logger, serviceAccount: $account);
        $listener->handle(event: new Event());
    }//end testAnEventThatIsNotIntegriqsDoesNothingAndLogsNothing()
}//end class
