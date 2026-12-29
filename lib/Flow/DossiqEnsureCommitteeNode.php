<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Flow
 * @package   OCA\Dossiq\Flow
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/dossiq
 */

declare(strict_types=1);

namespace OCA\Dossiq\Flow;

use OCA\Dossiq\Kernel\Contracts\CommitteeDelegationServiceInterface;
use OCA\Dossiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCP\IL10N;
use OCP\WorkflowEngine\IManager;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Make sure the objection's advisory committee exists as a governance body.
 *
 * COMMITTEES ARE THE DECISION APP'S. A bezwaaradviescommissie is a governance
 * body, and this node is how a running bezwaar gets one without dossiq keeping
 * a second register of who sits on what. It reads the local committee, asks the
 * decision app to hold it, and records the id it gets back on the local row so
 * the mapping is auditable and the next run is a no-op.
 *
 * 🔴 IT FAILS CLOSED. When the decision app is unavailable the step FAILS and
 * the run stops here. Carrying on would refer an objection to a committee that
 * exists in no shared register — the drift this whole migration exists to end,
 * and worse than stopping because nothing would report it.
 *
 * IT IS SAFE TO RE-RUN, and that is not this node's doing: the seam on the
 * other side resolves on (sourceApp, externalReference) BEFORE it writes, so a
 * second pass updates one body rather than minting another. This node still
 * short-circuits on a recorded id, because not dispatching at all is cheaper
 * than dispatching and being told nothing changed.
 *
 * STAYS IN DOSSIQ AS THE FALLBACK. Committees are the decision app's when it is
 * installed and stay local when it is not: decidiq is an optional dependency,
 * so the local committee schema is a permanent branch, not a migration window
 * (migrate-committees-to-decidiq REQ-MCD-003; Ruben, 8 Dec 2026). That is why
 * procedures-are-configuration-dossiq T10 records this C13 class as kept,
 * not moved.
 *
 * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
 */
class DossiqEnsureCommitteeNode implements ICallFlowNode {

    /**
     * Item property naming the committee when the config does not say.
     *
     * @var string
     */
    private const DEFAULT_COMMITTEE_FIELD = 'committee';

    /**
     * Item property the resolved body id is written to when the config
     * does not say.
     *
     * @var string
     */
    private const DEFAULT_OUTPUT_KEY = 'governanceBodyId';


    /**
     * Constructor.
     *
     * @param CommitteeDelegationServiceInterface $delegation Raises the body in the decision app.
     * @param SettingsServiceInterface            $settings   Resolves OpenRegister and the schema slugs.
     * @param IL10N                      $l10n       The localisation service.
     * @param LoggerInterface            $logger     The logger.
     *
     * @return void
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function __construct(
        private readonly CommitteeDelegationServiceInterface $delegation,
        private readonly SettingsServiceInterface $settings,
        private readonly IL10N $l10n,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()


    /**
     * This node's catalogue id.
     *
     * @return string The namespaced node id.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function getId(): string {
        return 'dossiq.ensureCommittee';

    }//end getId()


    /**
     * The node's display name.
     *
     * @return string The translated name.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function getDisplayName(): string {
        return $this->l10n->t('Register the advisory committee');

    }//end getDisplayName()


    /**
     * What the node does.
     *
     * @return string The translated description.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function getDescription(): string {
        return $this->l10n->t('Make sure the objection advisory committee is held as a governance body, and note its id on the objection.');

    }//end getDescription()


    /**
     * The node's icon.
     *
     * @return string The icon name.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function getIcon(): string {
        return 'account-group';

    }//end getIcon()


    /**
     * Where this node may be offered.
     *
     * @param integer $scope The Nextcloud workflow scope.
     *
     * @return boolean True when available in this scope.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function isAvailableForScope(int $scope): bool {
        return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);

    }//end isAvailableForScope()


    /**
     * Refuse a configuration that names no field to read the committee from.
     *
     * @param array $config The step configuration.
     *
     * @return void
     *
     * @throws UnexpectedValueException When the field name is blank.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     */
    public function validateConfig(array $config): void {
        if (array_key_exists('committeeField', $config) === false) {
            return;
        }

        if (trim((string) $config['committeeField']) === '') {
            throw new UnexpectedValueException(
                $this->l10n->t('Name the property that holds the committee, or leave it out to use the default.')
            );
        }

    }//end validateConfig()


    /**
     * Resolve each item's committee and stamp the governance-body id on it.
     *
     * @param FlowNodeCall $call The items, the step config and the run context.
     *
     * @return array The items, each carrying the resolved id.
     *
     * @throws RuntimeException When the committee cannot be resolved or raised.
     *
     * @spec openspec/specs/migrate-committees-to-decidiq/spec.md
     * @spec openspec/changes/archive/2026-12-05-method-decomposition/specs/method-decomposition/spec.md
     */
    public function execute(FlowNodeCall $call): array {
        $items = $call->items;
        $config = $call->config;
        $this->validateConfig(config: $config);

        $field     = $this->configString(config: $config, setting: ['committeeField' => self::DEFAULT_COMMITTEE_FIELD]);
        $outputKey = $this->configString(config: $config, setting: ['outputKey' => self::DEFAULT_OUTPUT_KEY]);

        $out = [];
        foreach ($items as $item) {
            $out[] = $this->withBodyId(item: $item, fields: [$field, $outputKey]);
        }//end foreach

        return $out;

    }//end execute()


    /**
     * The item with its committee's governance-body id under the output key.
     *
     * An item that is not an object, or names no committee, passes through
     * untouched, so a single flow can serve both objection routes.
     *
     * @param mixed         $item   The flow item.
     * @param array<string> $fields The committee field, then the output key.
     *
     * @return mixed The item, with the governance-body id when it names a committee.
     *
     * @throws RuntimeException When the committee cannot be resolved or raised.
     */
    private function withBodyId(mixed $item, array $fields): mixed {
        if (is_array($item) === false) {
            return $item;
        }

        $json        = (array) ($item['json'] ?? []);
        $committeeId = $this->referenceOf(value: ($json[$fields[0]] ?? null));
        if ($committeeId === '') {
            return $item;
        }

        // The committee READ and the mapping WRITE run under the flow run's
        // `runAs` identity: the engine's RegistryStepDispatcher executes every
        // contributed node inside `ObjectService::runAs()` (openregister#3332),
        // so no local wrap is needed.
        $json[$fields[1]] = $this->resolveBodyId(committeeId: $committeeId);
        $item['json']     = $json;

        return $item;
    }//end withBodyId()

    /**
     * The governance-body id for one local committee, raising it if needed.
     *
     * @param string $committeeId The local committee id.
     *
     * @return string The governance-body id.
     *
     * @throws RuntimeException When the committee is missing or cannot be raised.
     */
    private function resolveBodyId(string $committeeId): string {
        $committee = $this->loadCommittee(committeeId: $committeeId);

        $recorded = trim((string) ($committee['governanceBodyId'] ?? ''));
        if ($recorded !== '') {
            return $recorded;
        }

        $bodyId = $this->delegation->ensureGovernanceBody(committee: $committee);

        $this->recordMapping(committee: $committee, bodyId: $bodyId);

        return $bodyId;

    }//end resolveBodyId()


    /**
     * Read the local committee row.
     *
     * @param string $committeeId The committee id.
     *
     * @return array The committee row.
     *
     * @throws RuntimeException When it cannot be read.
     */
    private function loadCommittee(string $committeeId): array {
        $objectService = $this->settings->getObjectService();
        if ($objectService === null) {
            throw new RuntimeException('OpenRegister is not available');
        }

        $options = $this->committeeFindOptions();
        try {
            $committee = $objectService->find($committeeId, $options);
        } catch (Throwable $e) {
            throw new RuntimeException('Could not read committee ' . $committeeId . ': ' . $e->getMessage(), 0, $e);
        }

        return $this->committeeRow(committee: $committee, committeeId: $committeeId);

    }//end loadCommittee()


    /**
     * The committee as an array.
     *
     * @param mixed  $committee   What the object service found.
     * @param string $committeeId The local committee id.
     *
     * @return array The committee row.
     *
     * @throws RuntimeException When nothing usable was found.
     */
    private function committeeRow(mixed $committee, string $committeeId): array {
        if (is_object($committee) === true && method_exists($committee, 'jsonSerialize') === true) {
            $committee = $committee->jsonSerialize();
        }

        if (is_array($committee) === false) {
            throw new RuntimeException('Committee not found: ' . $committeeId);
        }

        return (array) $committee;
    }//end committeeRow()


    /**
     * The register and schema the committees live in.
     *
     * @return ObjectFindOptions The find options.
     *
     * @throws RuntimeException When the committee register or schema is not configured.
     */
    private function committeeFindOptions(): ObjectFindOptions {
        $register = $this->settings->getConfigValue(key: 'register');
        $schema   = $this->settings->getConfigValue(key: 'objection_advisory_committee_schema');
        if ($register === '' || $schema === '') {
            throw new RuntimeException('The committee register/schema is not configured');
        }

        return new ObjectFindOptions(register: $register, schema: $schema);
    }//end committeeFindOptions()


    /**
     * Note the governance-body id on the local committee row.
     *
     * A best-effort write. The id has already been resolved by the time this
     * runs, so a failure here costs one redundant dispatch on the next run —
     * which the other side answers idempotently — and must not fail a run whose
     * real work succeeded.
     *
     * @param array  $committee The committee row.
     * @param string $bodyId    The resolved governance-body id.
     *
     * @return void
     */
    private function recordMapping(array $committee, string $bodyId): void {
        $target = $this->committeeTarget(committee: $committee);
        if ($target === null) {
            return;
        }

        [$objectService, $register, $schema, $id] = $target;
        try {
            $object = array_merge($committee, ['governanceBodyId' => $bodyId]);
            $objectService->saveObject(object: $object, options: $this->saveOptions(target: $target));
        } catch (Throwable $e) {
            $this->logger->warning(
                'Dossiq ensureCommittee: could not record the governance-body id; the next run will re-resolve it',
                ['committee' => $id, 'governanceBodyId' => $bodyId, 'error' => $e->getMessage()]
            );
        }

    }//end recordMapping()


    /**
     * The save options for one committee row.
     *
     * @param array $target The object service, register, schema and id of the row.
     *
     * @return ObjectSaveOptions The options.
     */
    private function saveOptions(array $target): ObjectSaveOptions {
        [, $register, $schema, $id] = $target;

        return new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $id);
    }//end saveOptions()


    /**
     * The object service, register, schema and id to write a committee row to.
     *
     * @param array $committee The committee row.
     *
     * @return array{0: object, 1: string, 2: string, 3: string}|null Null when one is unavailable.
     */
    private function committeeTarget(array $committee): array|null {
        $objectService = $this->settings->getObjectService();
        if ($objectService === null) {
            return null;
        }

        $register = $this->settings->getConfigValue(key: 'register');
        $schema   = $this->settings->getConfigValue(key: 'objection_advisory_committee_schema');
        $id       = $this->referenceOf(value: ($committee['id'] ?? ($committee['@self']['id'] ?? null)));
        if ($register === '' || $schema === '' || $id === '') {
            return null;
        }

        return [$objectService, $register, $schema, $id];

    }//end committeeTarget()


    /**
     * Read a config value, falling back when absent or blank.
     *
     * @param array  $config   The step configuration.
     * @param array<string, string> $setting The key, and its fallback.
     *
     * @return string The value.
     */
    private function configString(array $config, array $setting): string {
        $key      = (string) array_key_first($setting);
        $fallback = $setting[$key];
        $value    = trim((string) ($config[$key] ?? ''));
        if ($value === '') {
            return $fallback;
        }

        return $value;

    }//end configString()


    /**
     * Reduce a relation value to the id it points at.
     *
     * OpenRegister hands a relation back as a bare uuid, or as the expanded
     * object when the read inlined it. Reading the raw value would turn an
     * expanded committee into an empty id and silently skip the item.
     *
     * @param mixed $value The relation value.
     *
     * @return string The id, or an empty string.
     */
    private function referenceOf(mixed $value): string {
        if (is_array($value) === true) {
            return trim((string) ($value['id'] ?? ($value['@self']['id'] ?? '')));
        }

        if (is_scalar($value) === true) {
            return trim((string) $value);
        }

        return '';

    }//end referenceOf()


}//end class
