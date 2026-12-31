<?php

/**
 * Test stub for OpenRegister LeafDescriptor.
 *
 * Stands in for OCA\OpenRegister\Service\Integration\LeafDescriptor when
 * OpenRegister is not installed (standalone CI). Mirrors the real value object's
 * constants, constructor signature and FULL public method surface, so a
 * descriptor that would be rejected by the real class is rejected here too. The
 * real class ships with OpenRegister
 * (lib/Service/Integration/LeafDescriptor.php, ADR-066).
 *
 * Checked against openregister `development` when written: same 8 constants, same
 * 10 parameters in the same order with the same defaults, same 11 public methods.
 * A stub that has drifted from the class it doubles reports on code that does not
 * exist — verify it against the real file before trusting a green run here.
 *
 * @category Test
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * Minimal LeafDescriptor stub for standalone unit runs.
 */
final class LeafDescriptor {

	public const KIND_RENDER_SURFACE = 'render-surface';

	public const KIND_DATA_PROVIDER = 'data-provider';

	public const KIND_AGENT_RUNNER = 'agent-runner';

	public const VALID_KINDS = [
		self::KIND_RENDER_SURFACE,
		self::KIND_DATA_PROVIDER,
		self::KIND_AGENT_RUNNER,
	];

	public const VALID_SURFACES = [
		'user-dashboard',
		'app-dashboard',
		'detail-page',
		'single-entity',
	];

	/**
	 * Load strategies, mirroring openregister#3956.
	 */
	public const LOADS_VIA_SHARED_ENTRY = 'shared-entry';

	public const LOADS_VIA_OWN_SCRIPT = 'own-script';

	public const LOADS_ALREADY_PRESENT = 'already-present';

	public const RENDER_MODE_COMPONENT = 'component';

	public const FLAT_FORM = [
		'id'                 => null,
		'label'              => null,
		'icon'               => null,
		'requiredApp'        => null,
		'group'              => null,
		'surfaces'           => [],
		'referenceType'      => null,
		'requiresPermission' => null,
		'renderMode'         => self::RENDER_MODE_COMPONENT,
		'loadStrategy'       => null,
	];

	public const RENDER_MODE_MOUNT = 'mount';

	public const VALID_LOAD_STRATEGIES = [
		self::LOADS_VIA_SHARED_ENTRY,
		self::LOADS_VIA_OWN_SCRIPT,
		self::LOADS_ALREADY_PRESENT,
	];

	public const VALID_RENDER_MODES = [
		self::RENDER_MODE_COMPONENT,
		self::RENDER_MODE_MOUNT,
	];

	private string $id;

	private string $label;

	private string $icon;

	private ?string $requiredApp;

	private ?string $group;

	private array $surfaces;

	private ?string $referenceType;

	private ?string $requiresPermission;

	private string $renderMode;

	private ?string $loadStrategy;

	/**
	 * Constructor: the value objects, or the flat named arguments of FLAT_FORM,
	 * as the real descriptor takes them. A value object wins over the flat fields of its face.
	 *
	 * @param LeafIdentity|null     $identity     The id, label, icon and group of the leaf.
	 * @param array<int,string>     $kinds        Non-empty subset of VALID_KINDS.
	 * @param LeafAvailability|null $availability The app and permission the leaf depends on.
	 * @param LeafRendering|null    $rendering    Surfaces, reference type, render mode and load strategy.
	 * @param mixed                 ...$released  The flat form (see FLAT_FORM).
	 *
	 * @throws \InvalidArgumentException When neither an identity nor an id, label and icon are given.
	 * @throws \Error                    When a flat argument is named that the flat form does not have.
	 */
	public function __construct(
		LeafIdentity|null $identity = null,
		private array $kinds = [],
		LeafAvailability|null $availability = null,
		LeafRendering|null $rendering = null,
		mixed ...$released,
	) {
		$unknown = array_diff_key($released, self::FLAT_FORM);
		if ($unknown !== []) {
			throw new \Error('Unknown named parameter $' . (string)array_key_first($unknown));
		}

		$flat = array_merge(self::FLAT_FORM, $released);
		if ($identity === null && in_array(null, [$flat['id'], $flat['label'], $flat['icon']], true) === true) {
			throw new \InvalidArgumentException('A leaf descriptor needs an identity, or an id, a label and an icon.');
		}

		$identity     = $identity ?? new LeafIdentity(id: (string)$flat['id'], label: (string)$flat['label'], icon: (string)$flat['icon'], group: $flat['group']);
		$availability = $availability ?? new LeafAvailability(requiredApp: $flat['requiredApp'], requiresPermission: $flat['requiresPermission']);
		$rendering    = $rendering ?? new LeafRendering(surfaces: $flat['surfaces'], referenceType: $flat['referenceType'], renderMode: $flat['renderMode'], loadStrategy: $flat['loadStrategy']);

		$this->id = $identity->id;
		$this->label = $identity->label;
		$this->icon = $identity->icon;
		$this->requiredApp = $availability->requiredApp;
		$this->group = $identity->group;
		$this->surfaces = $rendering->surfaces;
		$this->referenceType = $rendering->referenceType;
		$this->requiresPermission = $availability->requiresPermission;
		$this->renderMode = $rendering->renderMode;
		$this->loadStrategy = $rendering->loadStrategy;
	}//end __construct()

	/**
	 * Whether this leaf claims the shared entry as its load strategy.
	 *
	 * @return bool Whether it declares the shared entry.
	 */
	public function claimsSharedEntry(): bool {
		return ($this->loadStrategy === self::LOADS_VIA_SHARED_ENTRY);
	}//end claimsSharedEntry()

	/**
	 * How this leaf's render bundle reaches the page, if it has said.
	 *
	 * @return string|null The declared strategy, or null.
	 */
	public function getLoadStrategy(): ?string {
		return $this->loadStrategy;
	}//end getLoadStrategy()

	/**
	 * Stable kebab-case identifier, equal to the JS registration id.
	 *
	 * @return string The leaf id.
	 */
	public function getId(): string {
		return $this->id;
	}//end getId()

	/**
	 * Human-readable label.
	 *
	 * @return string The label.
	 */
	public function getLabel(): string {
		return $this->label;
	}//end getLabel()

	/**
	 * Material Design Icons name.
	 *
	 * @return string The icon name.
	 */
	public function getIcon(): string {
		return $this->icon;
	}//end getIcon()

	/**
	 * The kinds this leaf declares.
	 *
	 * @return array<int,string> A non-empty subset of VALID_KINDS.
	 */
	public function getKinds(): array {
		return $this->kinds;
	}//end getKinds()

	/**
	 * Whether this leaf declares the given kind.
	 *
	 * @param string $kind One of the KIND_* constants.
	 *
	 * @return bool True when declared.
	 */
	public function hasKind(string $kind): bool {
		return in_array($kind, $this->kinds, true);
	}//end hasKind()

	/**
	 * NC app id that must be installed/enabled for this leaf to be usable.
	 *
	 * @return string|null The app id, or null when always available.
	 */
	public function getRequiredApp(): ?string {
		return $this->requiredApp;
	}//end getRequiredApp()

	/**
	 * Optional admin-UI grouping.
	 *
	 * @return string|null The group.
	 */
	public function getGroup(): ?string {
		return $this->group;
	}//end getGroup()

	/**
	 * Render surfaces the leaf targets.
	 *
	 * @return array<int,string> A subset of VALID_SURFACES.
	 */
	public function getSurfaces(): array {
		return $this->surfaces;
	}//end getSurfaces()

	/**
	 * Optional single-entity reference marker (ADR-019 AD-18).
	 *
	 * @return string|null The reference type.
	 */
	public function getReferenceType(): ?string {
		return $this->referenceType;
	}//end getReferenceType()

	/**
	 * Optional permission string gating visibility.
	 *
	 * @return string|null The permission.
	 */
	public function requiresPermission(): ?string {
		return $this->requiresPermission;
	}//end requiresPermission()

	/**
	 * The capability row for this leaf.
	 *
	 * Mirrors the real class EXACTLY, including the fact that `referenceType` and
	 * `requiresPermission` are NOT in it — see
	 * `LeafRegistry::describeForCapabilities()`, which is this array plus a
	 * `usable` flag. A stub that helpfully added them would make a test assert a
	 * capability payload that OpenRegister never emits.
	 *
	 * @return array<string,mixed> The descriptor as the capability exposes it.
	 */
	public function toArray(): array {
		return [
			'id' => $this->id,
			'label' => $this->label,
			'icon' => $this->icon,
			'requiredApp' => $this->requiredApp,
			'group' => $this->group,
			'surfaces' => $this->surfaces,
			'kinds' => $this->kinds,
			'renderMode' => $this->renderMode,
		];
	}//end toArray()

	/**
	 * How a render-surface leaf renders.
	 *
	 * @return string One of VALID_RENDER_MODES.
	 */
	public function getRenderMode(): string {
		return $this->renderMode;
	}//end getRenderMode()
}//end class
