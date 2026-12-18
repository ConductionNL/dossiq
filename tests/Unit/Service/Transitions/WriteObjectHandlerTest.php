<?php

/**
 * Tests for WriteObjectHandler.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests\Unit\Service\Transitions
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Dossiq\Tests\Unit\Service\Transitions;

use OCA\Dossiq\Service\Transitions\WriteObjectHandler;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistry;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Dossiq\Tests\Support\FunctionShadow;

/**
 * A transition's `writeObject` action runs OpenRegister's object-write node on the case.
 *
 * @spec openspec/specs/automatic-actions/spec.md
 */
class WriteObjectHandlerTest extends TestCase {

    /**
     * The calls the fake object-write node received.
     *
     * @var array<int, FlowNodeCall>
     */
    private array $calls = [];


    /**
     * A handler over a catalogue holding a fake object-write node.
     *
     * @param \Throwable|null $throws What the node throws, if anything.
     *
     * @return WriteObjectHandler The handler.
     */
    private function handler(?\Throwable $throws=null): WriteObjectHandler {
        $node = $this->createMock(ICallFlowNode::class);
        $node->method('getId')->willReturn(WriteObjectHandler::NODE);
        $node->method('execute')->willReturnCallback(function (FlowNodeCall $call) use ($throws): array {
            $this->calls[] = $call;
            if ($throws !== null) {
                throw $throws;
            }

            return $call->items;
        });

        $registry = new FlowNodeRegistry(
            $this->createMock(IEventDispatcher::class),
            $this->createMock(LoggerInterface::class)
        );
        $registry->register($node);

        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn($registry);

        return new WriteObjectHandler($container, $this->createMock(LoggerInterface::class));

    }//end handler()


    /**
     * The case's answers reach the node by name, the config without its type, as the actor.
     *
     * @return void
     */
    public function testTheNodeGetsTheAnswersByNameAndRunsAsTheActor(): void {
        $config = [
            'type'      => 'writeObject',
            'register'  => 'dossiq',
            'schema'    => 'kvkCompany',
            'operation' => 'upsert',
            'match'     => ['kvkNumber' => '{{answers.kvkNummer}}'],
            'fields'    => ['tradeName' => '{{answers.handelsnaam}}'],
        ];
        $case = [
            'id'         => 'case-1',
            'properties' => [
                ['name' => 'kvkNummer', 'value' => '99000123'],
                ['name' => 'handelsnamen', 'value' => ['A', 'B']],
                'not an answer',
                ['value' => 'nameless'],
            ],
        ];

        $result = $this->handler()->handle($config, $case, ['userId' => 'sanne', 'toStatus' => 'done']);

        $this->assertTrue($result->succeeded);
        $this->assertCount(1, $this->calls);
        $call = $this->calls[0];
        $json = $call->items[0]['json'];
        $this->assertSame(['kvkNummer' => '99000123', 'handelsnamen' => ['A', 'B']], $json['answers']);
        $this->assertSame('case-1', $json['id']);
        $this->assertArrayNotHasKey('type', $call->config);
        $this->assertSame('upsert', $call->config['operation']);
        $this->assertSame('sanne', $call->context['runAs']);
        $this->assertSame('sanne', $call->context['triggeredBy']);
        $this->assertSame('done', $call->context['toStatus']);

    }//end testTheNodeGetsTheAnswersByNameAndRunsAsTheActor()


    /**
     * A multi-value answer stored as JSON text reaches the node as its list.
     *
     * @return void
     */
    public function testAMultiValueAnswerStoredAsJsonTextIsAList(): void {
        $config = [
            'type'     => 'writeObject',
            'register' => 'dossiq',
            'schema'   => 'kvkCompany',
            'fields'   => ['tradeNames' => '{{answers.handelsnamen}}'],
        ];
        $case = [
            'id'         => 'case-2',
            'properties' => [
                ['name' => 'handelsnamen', 'value' => '["Bakkerij De Gouden Korst","De Gouden Korst Banket"]'],
                ['name' => 'adres', 'value' => ' {"straat":"Broodmarkt","huisnummer":12} '],
                ['name' => 'kvkNummer', 'value' => '99000123'],
                ['name' => 'opmerking', 'value' => '[let op] geen JSON'],
                ['name' => 'leeg', 'value' => ''],
            ],
        ];

        $result = $this->handler()->handle($config, $case, ['userId' => 'sanne']);

        $this->assertTrue($result->succeeded);
        $answers = $this->calls[0]->items[0]['json']['answers'];
        $this->assertSame(['Bakkerij De Gouden Korst', 'De Gouden Korst Banket'], $answers['handelsnamen']);
        $this->assertSame(['straat' => 'Broodmarkt', 'huisnummer' => 12], $answers['adres']);
        $this->assertSame('99000123', $answers['kvkNummer']);
        $this->assertSame('[let op] geen JSON', $answers['opmerking']);
        $this->assertSame('', $answers['leeg']);

    }//end testAMultiValueAnswerStoredAsJsonTextIsAList()


    /**
     * Text that only looks like a number or a JSON scalar stays text.
     *
     * @return void
     */
    public function testScalarTextIsNotDecoded(): void {
        $this->assertSame('12', WriteObjectHandler::answerValue('12'));
        $this->assertSame('true', WriteObjectHandler::answerValue('true'));
        $this->assertSame('"x"', WriteObjectHandler::answerValue('"x"'));
        $this->assertSame(['a'], WriteObjectHandler::answerValue(['a']));
        $this->assertNull(WriteObjectHandler::answerValue(null));

    }//end testScalarTextIsNotDecoded()


    /**
     * A run-as already in the context is kept.
     *
     * @return void
     */
    public function testAnExplicitRunAsIsKept(): void {
        $context = WriteObjectHandler::runContext(['userId' => 'sanne', 'runAs' => 'service']);

        $this->assertSame('service', $context['runAs']);
        $this->assertSame('sanne', $context['triggeredBy']);

    }//end testAnExplicitRunAsIsKept()


    /**
     * A refused write is a failed result carrying the node's message.
     *
     * @return void
     */
    public function testARefusedWriteIsAFailedResult(): void {
        $result = $this->handler(new RuntimeException('The match resolved to 2 objects; it must resolve to exactly one.'))
            ->handle(['type' => 'writeObject', 'register' => 'r', 'schema' => 's', 'operation' => 'update'], [], ['userId' => 'sanne']);

        $this->assertFalse($result->succeeded);
        $this->assertSame('The match resolved to 2 objects; it must resolve to exactly one.', $result->error);

    }//end testARefusedWriteIsAFailedResult()


    /**
     * Without OpenRegister's catalogue the action fails by name.
     *
     * @return void
     */
    public function testWithoutOpenRegisterItFailsByName(): void {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willThrowException(new RuntimeException('absent'));
        $handler = new WriteObjectHandler($container, $this->createMock(LoggerInterface::class));

        $result = $handler->handle(['type' => 'writeObject'], [], []);

        $this->assertFalse($result->succeeded);
        $this->assertSame('write_object_needs_openregister', $result->error);

    }//end testWithoutOpenRegisterItFailsByName()


    /**
     * A write that fails without a message still fails by a name.
     *
     * @return void
     */
    public function testAFailureWithoutAMessageIsNamed(): void {
        $result = $this->handler(new RuntimeException(''))
            ->handle(['type' => 'writeObject', 'register' => 'r', 'schema' => 's'], ['id' => 'case-1'], ['userId' => 'sanne']);

        $this->assertFalse($result->succeeded);
        $this->assertSame('write_object_failed', $result->error);

    }//end testAFailureWithoutAMessageIsNamed()


    /**
     * A container that answers something other than the node catalogue is treated as no OpenRegister.
     *
     * @return void
     */
    public function testAnUnresolvedCatalogueFailsByName(): void {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn(new \stdClass());
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'WriteObjectHandler: OpenRegister node catalogue unavailable',
            ['error' => 'OpenRegister\'s node catalogue did not resolve']
        );

        $result = (new WriteObjectHandler($container, $logger))->handle(['type' => 'writeObject'], [], []);

        $this->assertFalse($result->succeeded);
        $this->assertSame('write_object_needs_openregister', $result->error);

    }//end testAnUnresolvedCatalogueFailsByName()

    /**
     * Without OpenRegister's node catalogue class the container is not asked and the action fails by name.
     *
     * @return void
     */
    public function testWithoutTheCatalogueClassItFailsByName(): void {
        FunctionShadow::override('class_exists', static fn (string $class, bool $autoload = true): bool => ($class === FlowNodeRegistry::class ? false : \class_exists($class, $autoload)));
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->never())->method('get');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'WriteObjectHandler: OpenRegister node catalogue unavailable',
            ['error' => 'OpenRegister is not installed']
        );

        $result = (new WriteObjectHandler($container, $logger))->handle(['type' => 'writeObject'], [], []);

        $this->assertFalse($result->succeeded);
        $this->assertSame('write_object_needs_openregister', $result->error);

    }//end testWithoutTheCatalogueClassItFailsByName()


    /**
     * Drop the function overrides a test put in place.
     *
     * @return void
     */
    protected function tearDown(): void {
        FunctionShadow::reset();
        parent::tearDown();

    }//end tearDown()
}//end class
