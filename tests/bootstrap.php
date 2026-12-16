<?php

/**
 * PHPUnit Bootstrap
 *
 * Bootstrap file for PHPUnit tests in the Dossiq app.
 *
 * @category Tests
 * @package  OCA\Dossiq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

define('PHPUNIT_RUN', 1);

require_once __DIR__ . '/../vendor/autoload.php';

// Guard against a dangling vendor/nextcloud/ocp/OCP symlink. The nextcloud/ocp
// composer package normally vendors real OCP\ source files, but when its
// post-install step runs inside a live Nextcloud dev container (bind-mounted
// at /var/www/html), it instead symlinks OCP/ -> /var/www/html/lib/public as
// an optimisation. That symlink is only valid *inside that specific live
// container*. If vendor/ is later copied (e.g. rsync'd) into a bare CI/test
// container that has no /var/www/html, the symlink dangles and every OCP\
// class fails to resolve — surfacing 100+ lines deep as a misleading
// "Class ... not found" error from an unrelated stub include (see the
// 2026-07-14 dev-test-failures investigation, where this dangling symlink
// was mistaken for a code regression across PRs #202-#211 before being
// traced here). Fail fast with an actionable message instead.
$ocpVendorDir = __DIR__ . '/../vendor/nextcloud/ocp/OCP';
if (is_link($ocpVendorDir) === true && file_exists($ocpVendorDir) === false) {
	fwrite(
		STDERR,
		"\nFATAL: vendor/nextcloud/ocp/OCP is a dangling symlink to "
		. (readlink($ocpVendorDir) ?: '(unknown target)') . "\n"
		. 'This happens when vendor/ is copied from a checkout that was '
		. 'composer-installed inside a live Nextcloud dev container (which '
		. "symlinks OCP/ to that container's /var/www/html/lib/public) into "
		. "an environment without that path — e.g. rsync'ing vendor/ into a "
		. "bare php:8.3-cli test container.\n"
		. 'Fix: rm -rf vendor && composer install --no-interaction '
		. '--ignore-platform-reqs (do NOT rsync vendor/ from a live-NC-mounted '
		. "checkout).\n\n"
	);
	exit(1);
}//end if

unset($ocpVendorDir);

// NOTE: there used to be an easter_date() polyfill here, defining the function
// when ext-calendar was absent. It is gone on purpose. lib/ crashed in
// production on any ordinary weekday because two services called
// easter_date() and no Nextcloud image we run ships ext-calendar — and the
// test suite could never see it, because this bootstrap handed the tests a
// function production did not have. It also papered over a second bug: the
// real easter_date() returns a fixed CEST-midnight timestamp, so
// date('Y-m-d', easter_date($y)) reads one day early under date.timezone=UTC,
// while the polyfill's gmmktime() read correctly. Nothing in lib/ calls it
// now; WorkingDayCalculator owns the computus, and
// Unit/Service/WorkingDayCalculatorTest::testLibDoesNotDependOnExtCalendar
// fails if that changes. Do not reinstate this.

// Load the OC-internal and Doctrine stubs FIRST — before the OCP pre-load and
// before any OCP autoloader is registered.
//
// These used to be required at the BOTTOM of this file, which made them useless
// to the two consumers that actually need them:
//
//   1. The multi-pass OCP classmap pre-load below filters the Nextcloud
//      classmap down to `OCP\` / `NCU\` entries only, so it never loads
//      `OC\Hooks\Emitter`. `OCP\Files\IRootFolder extends Folder, Emitter`, so
//      IRootFolder failed to declare on every one of the 10 passes and ended up
//      cached nowhere — producing "Class or interface OCP\Files\IRootFolder
//      does not exist" for every test that mocks it.
//   2. `OCP\DB\QueryBuilder\IQueryBuilder` evaluates class constants that
//      reference `Doctrine\DBAL\ParameterType` at parse time, so the Doctrine
//      placeholders must likewise already be in the class table.
//
// Every declaration in both files is class_exists()/interface_exists()-guarded,
// so loading them this early is a no-op when a real Nextcloud runtime later
// supplies the genuine classes.
require_once __DIR__ . '/Unit/Stubs/DoctrineStubs.php';
require_once __DIR__ . '/Unit/Stubs/OcInternalStubs.php';

// Pass-through shadows of a few built-ins, so a test can stand in for a shipped
// file that cannot be read. They must exist before any lib code calls the
// built-in: PHP caches an unqualified call's resolution on its first call.
require_once __DIR__ . '/Support/FunctionShadow.php';
require_once __DIR__ . '/Support/FunctionShadows.php';
require_once __DIR__ . '/Support/function-shadows.php';

// Pre-load ALL OCP\ / NCU\ classes from the real Nextcloud lib/public tree
// BEFORE lib/base.php runs. This ensures every OCP interface/class is already
// in PHP's class cache before any installed-app vendor autoloader (e.g.
// openregister, which loads its old nextcloud/ocp v31 stub from inside
// Application::register()) can supply a stale version.
//
// Background: NC 34 uses #[\Override] in OC\Settings\Manager, OC\URLGenerator,
// OC\Activity\Manager, OC\Notification\Manager, etc. These reference interface
// methods added in NC 33 (getAdminDelegatedSettings, bulkPublish,
// linkToRemote, …). Some Conduction apps ship nextcloud/ocp v31 stubs (missing
// those methods) and load their own vendor autoloader with $loader->register(true)
// during Application::register(), placing the old classmap at the FRONT of the
// SPL queue. PHP 8.4 validates #[\Override] at class-compile time and throws a
// fatal error when the interface resolved is the stale stub.
//
// The files are loaded in multiple passes (up to 10) so that inter-interface
// dependencies are resolved automatically: if pass N fails to load a file
// because its dependency is not yet loaded, pass N+1 retries after the
// dependency has been loaded by an earlier successful entry. The try/catch
// swallows only genuine non-fixable errors; once a class is cached the pass
// exits early.
// NC ships Psr\Http\Client\ClientInterface (and other PSR packages) via its
// 3rdparty/ directory, registered through 3rdparty/autoload.php. Some OCP
// interfaces extend PSR interfaces (e.g. OCP\Http\Client\IClient extends
// Psr\Http\Client\ClientInterface). Without 3rdparty registered first, those
// OCP interfaces cannot be included in the multi-pass pre-load below, which
// leaves them uncached and lets openregister's stale classmap loader supply an
// older stub version that omits recently-added methods.
if (file_exists(__DIR__ . '/../../../3rdparty/autoload.php') === true) {
	require_once __DIR__ . '/../../../3rdparty/autoload.php';
}

$ncLibPublicDir = realpath(__DIR__ . '/../../../lib/public');
if ($ncLibPublicDir !== false && is_dir($ncLibPublicDir) === true) {
	$ncClassmapFile = __DIR__ . '/../../../lib/composer/composer/autoload_classmap.php';
	if (file_exists($ncClassmapFile) === true) {
		/** @var array<string,string> $ncFullClassmap */
		$ncFullClassmap = require $ncClassmapFile;

		// Filter to OCP\ and NCU\ entries only.
		$ocpClassmap = array_filter(
			$ncFullClassmap,
			static function (string $class): bool {
				return strncmp($class, 'OCP\\', 4) === 0 || strncmp($class, 'NCU\\', 4) === 0;
			},
			ARRAY_FILTER_USE_KEY
		);

		// Multi-pass load: retry on dependency errors until stable.
		$pending = $ocpClassmap;
		for ($pass = 0; $pass < 10 && count($pending) > 0; $pass++) {
			$stillPending = [];
			foreach ($pending as $class => $file) {
				if (class_exists($class, false) === true
					|| interface_exists($class, false) === true
					|| trait_exists($class, false) === true
					|| (function_exists('enum_exists') === true && enum_exists($class, false) === true)
				) {
					// Already cached by an earlier pass or autoloader.
					continue;
				}

				if (file_exists($file) === false) {
					continue;
				}

				// Use plain `include` (not `include_once`) so that if the
				// first pass fails mid-file (because a dependency was not yet
				// loaded), a subsequent pass can retry the same file. PHP's
				// `include_once` marks the file as "included" even after a
				// partial-failure, preventing any later retry.
				try {
					@include $file;
				} catch (\Throwable $e) {
					// Dependency not yet loaded — defer to next pass.
					$stillPending[$class] = $file;
				}
			}//end foreach

			$pending = $stillPending;
		}//end for

		unset($ocpClassmap, $ncFullClassmap, $pending, $stillPending);
	}//end if
}//end if

/**
 * Tell whether a Nextcloud root is an INSTALLED instance, not just a source tree.
 *
 * `lib/base.php` from a source tree that was never installed still declares
 * `OC` and builds `\OC::$server` before it throws "Not installed". That server
 * cannot be undone (`OC::$server` is a typed static), so from then on every
 * `\OC::$server->get()` in the code under test hits a container that knows
 * none of this app's registrations and autowires from scratch; constructor
 * cycles then recurse until memory runs out (19 GB and 6 GB of swap in one
 * openregister run on 2026-09-08). So the decision has to be made BEFORE
 * base.php is loaded, and the only cheap signal is the `installed` flag in
 * config/config.php.
 *
 * @param string $ncRoot Candidate Nextcloud root.
 *
 * @return bool True when config/config.php declares `installed => true`.
 */
function dossiq_nc_root_is_installed(string $ncRoot): bool {
	$configFile = $ncRoot . '/config/config.php';
	if (is_file($configFile) === false || filesize($configFile) === 0) {
		return false;
	}

	// The config file is a plain `$CONFIG = [...]` script; including it in a
	// closure keeps `$CONFIG` out of the global scope.
	$config = (static function () use ($configFile): array {
		$CONFIG = [];
		try {
			include $configFile;
		} catch (\Throwable) {
			return [];
		}

		if (is_array($CONFIG) === false) {
			return [];
		}

		return $CONFIG;
	})();

	return ($config['installed'] ?? false) === true;
}//end dossiq_nc_root_is_installed()

// Load a real Nextcloud server when one is present (CI/dev container). This
// must happen BEFORE the stub OCP PSR-4 registration below so that NC's
// classmap autoloader takes priority for any remaining OCP classes.
//
// Only an INSTALLED root is booted. A bare source tree (the workspace checkout
// above apps-extra/ has a 0-byte config/config.php) would declare `OC`, build
// `\OC::$server` and then throw "Not installed", and there is no way back to
// pure-unit mode from that state: see dossiq_nc_root_is_installed(). NC's
// tests/autoload.php requires lib/base.php itself, so it sits behind the same
// guard.
if (defined('OC_CONSOLE') === false) {
	$dossiqNcRoot = realpath(__DIR__ . '/../../..');
	if ($dossiqNcRoot !== false && file_exists($dossiqNcRoot . '/lib/base.php') === true) {
		if (dossiq_nc_root_is_installed($dossiqNcRoot) === true) {
			try {
				include_once $dossiqNcRoot . '/lib/base.php';

				if (file_exists($dossiqNcRoot . '/tests/autoload.php') === true) {
					include_once $dossiqNcRoot . '/tests/autoload.php';
				}
			} catch (\Throwable $e) {
				// The tree IS installed, so the dangerous case this guard exists for
				// (loading a bare source tree) did not happen. base.php still failed
				// part-way.
				//
				// This does NOT abort. `OC::$server` is a typed static, so a half-built
				// container cannot be unset, and aborting was tried: it turned all six
				// PHPUnit legs red on a suite that passes (humaniq, 2026-09-08). The
				// runaway this guard exists for needs an autowiring lookup to reach the
				// poisoned container, this app has none in lib, and phpunit.xml's 2G cap
				// bounds one anyway.
				//
				// So: say plainly that the container is unreliable, and let the pure unit
				// tests run. A container-bound test failing loudly is the intended outcome.
				fwrite(
					STDERR,
					sprintf(
						"[dossiq/tests/bootstrap] Nextcloud at %s could not finish booting (%s).\n"
						. "  \\OC::\$server now holds a HALF-BUILT container and cannot be unset. Pure unit tests\n"
						. "  continue; anything resolving a service from that container is UNVERIFIED by this run.\n",
						$dossiqNcRoot,
						$e->getMessage()
					)
				);
			}
		} else {
			fwrite(
				STDERR,
				sprintf(
					"[dossiq/tests/bootstrap] Nextcloud root at %s is not an installed instance (config/config.php lacks installed => true); "
					. "skipping lib/base.php and running with composer autoload only (pure-unit mode).\n",
					$dossiqNcRoot
				)
			);
		}
	}

	unset($dossiqNcRoot);
}

// Register OCP and NCU namespaces from the nextcloud/ocp stub package so that
// PHPUnit can mock OCP interfaces without a full Nextcloud installation.
// When a real Nextcloud is present (base.php was loaded above), the NC classmap
// loader already owns the OCP\ namespace, so we skip the stub registration to
// avoid overriding real OCP classes with an older stub version.
//
// This must test whether Nextcloud ACTUALLY BOOTSTRAPPED, not whether its
// `lib/base.php` merely exists on disk. In the standard `apps-extra/` checkout
// layout that file always exists, so the previous `file_exists()` check
// unconditionally suppressed the fallback registration — including in the
// common case where base.php was never loaded at all because phpunit.xml
// defines OC_CONSOLE (see the guard above), leaving the OCP\ namespace with no
// autoloader whatsoever. `\OC_App` is declared by base.php and by nothing else,
// so its presence is a true "NC runtime is live" signal.
$ncBaseLoaded = class_exists('\OC_App', false);
if ($ncBaseLoaded === false) {
	$loaders = spl_autoload_functions();
	foreach ($loaders as $loader) {
		if (is_array($loader) && $loader[0] instanceof \Composer\Autoload\ClassLoader) {
			$loader[0]->addPsr4('OCP\\', __DIR__ . '/../vendor/nextcloud/ocp/OCP/');
			$loader[0]->addPsr4('NCU\\', __DIR__ . '/../vendor/nextcloud/ocp/NCU/');
			break;
		}
	}
}

// (DoctrineStubs.php and OcInternalStubs.php are loaded near the top of this
// file — they must precede the OCP pre-load, not follow it. See the comment
// above the pre-load block.)

// Shared in-memory ObjectService fake. Lives in tests/Unit/Fixtures/ so
// every termijnbewaking + archief-edepot unit test file can resolve
// `FakeTermijnStore` even when run standalone (previously it sat at the
// bottom of TermServiceTest.php and only loaded if PHPUnit happened
// to require that file first).
require_once __DIR__ . '/Unit/Fixtures/FakeTermijnStore.php';

// Shared engine fake for the termijn timer mapping tests. Mirrors the REAL
// FlowTimerService signatures; references the FlowTimer stub lazily, so the
// load order relative to the stub block below does not matter.
require_once __DIR__ . '/Unit/Fixtures/FlowTimerEngineFake.php';

// Shared engine-calendar fake for the Algemene termijnenwet roll. Mirrors the
// REAL WorkingCalendarService::resolve() and SlaCalculator::add() signatures,
// so a term site that drifts off the engine's contract fails here instead of
// agreeing with itself.
require_once __DIR__ . '/Unit/Fixtures/WorkingCalendarEngineFake.php';

// Schema-aware stand-in for StufRegisterAccess. Reproduces the two live object
// store behaviours a hand-written mock hides — a save drops what the schema
// does not declare, and a filter on an undeclared property matches zero rows —
// so the StUF tests cannot agree with a caller that has drifted off contract.
require_once __DIR__ . '/Unit/Fixtures/SchemaAwareStufRegister.php';

// OCP\Http\Client interface stubs — the vendored nextcloud/ocp does not ship
// the OCP\Http\Client namespace, so services depending on IClientService
// (PublicationService and others) cannot be mocked without these.
// Guarded by interface_exists() so they no-op under a real Nextcloud runtime.
require_once __DIR__ . '/Stubs/HttpClientStubs.php';

// ── The REAL flow engine, whenever OpenRegister sits next to this app ─────
//
// Everything below this line STUBS OpenRegister so the suite runs on a machine
// without it. A stub is honest about a node's own arithmetic and useless about
// the one property heartbeat recovery depends on: what the ENGINE does to a
// parked node's resume slot between passes, and what it hands back to the node
// when it re-enters it on a timer. openregister#3362 measured that class — 30
// of 32 added statements uncovered, because every recovery test mocked the
// seam it was meant to exercise.
//
// So when OpenRegister's source sits beside this app, register it and let every
// guard below resolve the REAL class. That layout is not hypothetical: the
// shared PHPUnit job clones openregister to `server/apps/openregister`, beside
// `server/apps/dossiq`, before it runs this bootstrap.
//
// ALL OR NOTHING, deliberately. A run holding the real FlowRunService and a
// stub FlowSuspension would be a third engine agreeing with neither, and its
// green would mean less than either.
//
// ⚠️ IT MUST GO IN FRONT OF tests/Stubs, AND ADDING A PSR-4 PATH CANNOT DO
// THAT. composer.json's autoload-dev maps `OCA\OpenRegister\` at tests/Stubs
// and the generated CLASSMAP names every stub file outright — a classmap hit
// is answered before PSR-4 is consulted at all, so both `addPsr4` and
// `setPsr4` leave the stub winning. Only a loader registered AHEAD of
// Composer's own decides first, which is what `register(true)` does. It knows
// exactly one prefix and returns nothing for anything else, so every other
// class still resolves exactly as before, and a class the real app does not
// have still falls through to its stub.
// ⚠️ ITS OWN DEPENDENCIES COUNT AS PART OF "PRESENT". The flow engine builds
// on symfony/workflow, which lives in OpenRegister's vendor and nowhere in
// this app's. Registering the source without them would produce classes that
// load and then fail mid-run — the worst of the three states, because it looks
// like the real engine and behaves like nothing. So an uninstalled sibling
// counts as absent and the stubs stay.
//
// The dependency loader is APPENDED, and OCP / NCU / OCA are filtered out of
// it. Composer's own generated autoloader PREPENDS itself, which is precisely
// how a sibling app's older `nextcloud/ocp` has shadowed the running one
// before (see the multi-pass OCP preload above, which exists for that). Taking
// only the third-party half, behind this app's own resolution, cannot do that.
$dossiqOpenRegisterLib = realpath(__DIR__ . '/../../openregister/lib');
$dossiqOpenRegisterVendor = realpath(__DIR__ . '/../../openregister/vendor/composer');
if (getenv('DOSSIQ_REAL_FLOW_ENGINE') === '1'
	&& $dossiqOpenRegisterLib !== false
	&& $dossiqOpenRegisterVendor !== false
	&& is_dir($dossiqOpenRegisterLib) === true
) {
	$dossiqEngineDeps = new \Composer\Autoload\ClassLoader();
	$dossiqNotNextcloud = static function (string $name): bool {
		foreach (['OCP\\', 'NCU\\', 'OCA\\', 'OC\\'] as $reserved) {
			if (strncmp($name, $reserved, strlen($reserved)) === 0) {
				return false;
			}
		}

		return true;
	};

	$dossiqEnginePsr4 = @include $dossiqOpenRegisterVendor . '/autoload_psr4.php';
	if (is_array($dossiqEnginePsr4) === true) {
		foreach ($dossiqEnginePsr4 as $dossiqPrefix => $dossiqPaths) {
			if ($dossiqNotNextcloud($dossiqPrefix) === true) {
				$dossiqEngineDeps->addPsr4($dossiqPrefix, $dossiqPaths);
			}
		}
	}

	$dossiqEngineMap = @include $dossiqOpenRegisterVendor . '/autoload_classmap.php';
	if (is_array($dossiqEngineMap) === true) {
		$dossiqEngineDeps->addClassMap(array_filter($dossiqEngineMap, $dossiqNotNextcloud, ARRAY_FILTER_USE_KEY));
	}

	$dossiqEngineDeps->register(false);

	// The app's own source goes IN FRONT of everything, including the stubs.
	$dossiqEngineLoader = new \Composer\Autoload\ClassLoader();
	$dossiqEngineLoader->addPsr4('OCA\\OpenRegister\\', $dossiqOpenRegisterLib . '/');
	$dossiqEngineLoader->register(true);

	unset($dossiqEngineDeps, $dossiqEngineLoader, $dossiqEnginePsr4, $dossiqEngineMap, $dossiqNotNextcloud, $dossiqPrefix, $dossiqPaths);
}

unset($dossiqOpenRegisterLib, $dossiqOpenRegisterVendor);

// Decision-event stubs — loaded when the decision app is absent so the dossiq
// delegation services + DecisionConcludedListener can be unit-tested against its
// event contract. These stubs no-op when the real classes are present.
//
// BOTH NAMESPACES are stubbed. The app renamed OCA\Decidesk -> OCA\Decidiq with
// no alias, and the production code now resolves whichever exists. Stubbing only
// the old one left the new spelling unknown to static analysis, which then
// proved the class_exists() call always false — reporting the resilient lookup
// as dead code. Both must be resolvable for the resolution to analyse as real.
foreach (['Decidiq', 'Decidesk'] as $stubNamespace) {
	foreach (['DecisionRequestedEvent', 'DecisionConcludedEvent', 'GovernanceBodyRequestedEvent', 'ApprovalRouteRequestedEvent'] as $stubEvent) {
		if (class_exists('\\OCA\\' . $stubNamespace . '\\Event\\' . $stubEvent) === false) {
			include_once __DIR__ . '/Stubs/' . $stubNamespace . '/Event/' . $stubEvent . '.php';
		}
	}
}

// The READ half of the same contract (decidiq#1118), which
// ContractDecisionDelegationService::readDecisionState() dispatches so a
// waiting flow node can ask what became of a decision it raised.
//
// NOT in the loop above, because it has exactly ONE spelling. It was added
// after the OCA\Decidesk -> OCA\Decidiq rename, so `OCA\Decidesk\Event\
// DecisionStateRequestedEvent` has never existed and stubbing it would teach
// static analysis that a class nobody ships is resolvable.
if (class_exists('\\OCA\\Decidiq\\Event\\DecisionStateRequestedEvent') === false) {
	include_once __DIR__ . '/Stubs/Decidiq/Event/DecisionStateRequestedEvent.php';
}

// The read half of the governance-body contract (decidiq#1694), which
// GovernanceBodyReader dispatches. One spelling only, for the same reason.
if (class_exists('\\OCA\\Decidiq\\Event\\GovernanceBodyStateRequestedEvent') === false) {
	include_once __DIR__ . '/Stubs/Decidiq/Event/GovernanceBodyStateRequestedEvent.php';
}

// The meeting command (decidiq meeting-requested-event), which SessionMeeting
// dispatches to open a planned session as a meeting. One spelling only.
if (class_exists('\\OCA\\Decidiq\\Event\\MeetingRequestedEvent') === false) {
	include_once __DIR__ . '/Stubs/Decidiq/Event/MeetingRequestedEvent.php';
}

// Integriq's ADR-041 delivery-seam contract (absorb-dossiq-deliveries).
// The connection-registry events (adopt-connection-registry) ride the same loop:
// IntegrationStatusService sends them by name, exactly like the delivery seam.
// PublicationService dispatches DeliveryRequestedEvent and
// DeliveryConcludedListener consumes DeliveryConcludedEvent; both resolve the
// classes by name so dossiq stays installable without integriq. The stubs
// mirror integriq's real constructor signatures verbatim and no-op when the
// real classes are present.
// IntakeMessageRoutedEvent rides the same loop (an-intake-message-opens-a-case):
// integriq's channel intake asks whoever owns the target to open one, and
// IntakeMessageRoutedListener answers it by name for the same reason.
// The two digital post events ride the same loop (digital-post-reaches-integriq):
// IntegriqAdapter dispatches DigitalPostSendRequestedEvent and reads its result
// slot, and DigitalPostDeliveredListener consumes DigitalPostDeliveredEvent,
// both resolved by name so dossiq stays installable without integriq. Without
// these stubs the adapter's resolve would only ever answer null, every test
// would exercise the absent branch alone, and the branch that turns a handled
// event with no tracked message into a refusal could never be reached.
// OutboundSendDecisionRequestedEvent rides it too (opt-out-before-send):
// OptOutGate asks integriq by name before a case mail goes out.
// SourceRequestedEvent rides it too (webhook-steps-through-integriq): the
// retired webhook translation asks integriq for a Source by name.
// DocumentSearchRequestedEvent and DocumentFetchRequestedEvent ride it too
// (woo-requests-gather-documents-from-sources): DisclosureSources searches and fetches
// integriq's Microsoft 365 connection by name.
// The three StUF-ZDS events ride it too (stuf onto integriq, decision 193):
// StufIntegriqBridge sends outbound StUF by name.
$integriqStubEvents = [
	'DeliveryRequestedEvent',
	'DeliveryConcludedEvent',
	'ConnectionStatusReportedEvent',
	'ConnectionRefreshRequestedEvent',
	'IntakeMessageRoutedEvent',
	'DigitalPostSendRequestedEvent',
	'DigitalPostDeliveredEvent',
	'MessageReceivedEvent',
	'SourceRequestedEvent',
	'OutboundSendDecisionRequestedEvent',
	'DocumentSearchRequestedEvent',
	'DocumentFetchRequestedEvent',
	'StufZdsCaseRequestedEvent',
	'StufZdsCaseConcludedEvent',
	'StufProviderQueryEvent',
	'StufCaseQueryEvent',
	'StufPersonQueryEvent',
	'StufCaseMutationEvent',
	'StufDocumentMutationEvent',
	'OpenWorkQueryEvent',
	'GatewayDeliveryRequestedEvent',
];
foreach ($integriqStubEvents as $stubEvent) {
	if (class_exists('\\OCA\\Integriq\\Event\\' . $stubEvent) === false) {
		include_once __DIR__ . '/Stubs/Integriq/Event/' . $stubEvent . '.php';
	}
}

// Portaliq's citizen write and withdrawal facts (dossiq#3142). portaliq raises
// one typed event per act a resident takes on their own case, and dossiq's two
// listeners tell the case handler. Both are bound by FQN string behind a
// class_exists guard so dossiq stays installable without portaliq; without
// these stubs the guard could only ever answer false and the listeners could
// never be exercised against the real getter names.
foreach (['PortalClientWriteEvent', 'PortalClientWithdrawalEvent', 'PortalContactDetailsChangedEvent', 'PortalReportRevealedEvent'] as $stubEvent) {
	if (class_exists('\\OCA\\Portaliq\\Event\\' . $stubEvent) === false) {
		include_once __DIR__ . '/Stubs/Portaliq/Event/' . $stubEvent . '.php';
	}
}

// Nextcloud Forms' submission fact (leaf-integrations), which
// FormSubmittedListener hears by FQN string. Without the stub the class can
// never be loaded here, so the dispatch test could only skip. The abstract
// parent goes first: the subclass extends it.
foreach (['AbstractFormEvent', 'FormSubmittedEvent'] as $stubEvent) {
	if (class_exists('\\OCA\\Forms\\Events\\' . $stubEvent) === false) {
		include_once __DIR__ . '/Stubs/Forms/Events/' . $stubEvent . '.php';
	}
}

// Shillinq's payment-request leaf (fees-and-payments-on-the-case). dossiq reads
// a case's payment state through it and resolves the class by name, so the app
// stays installable without the money app. Without this stub the lookup can
// only ever answer false, every test of the reader would exercise the absent
// branch alone, and static analysis would report the resolution as dead code.
if (class_exists('\\OCA\\Shillinq\\Integration\\PaymentRequestLeafProvider') === false) {
	include_once __DIR__ . '/Stubs/Shillinq/Integration/PaymentRequestLeafProvider.php';
}

// Shillinq's invoice command (dossiq-delivers-nothing phase 5, decision 174).
// ShillinqIntegrationService raises it by name so dossiq installs without
// shillinq; without this stub only the absent branch could ever run.
if (class_exists('\\OCA\\Shillinq\\Event\\BillablePeriodClosedEvent') === false) {
	include_once __DIR__ . '/Stubs/Shillinq/Event/BillablePeriodClosedEvent.php';
}

// Hermiq's oversight contract. procest resolves it by name so it stays
// installable without hermiq, which means the contract is only exercised in
// tests if something supplies the class.
if (class_exists('\\OCA\\Hermiq\\Event\\AiOversightRecordedEvent') === false) {
	include_once __DIR__ . '/Stubs/Hermiq/Event/AiOversightRecordedEvent.php';
}

// OpenRegister's bulk-action contract. dossiq's four case actions IMPLEMENT the
// interface and RETURN the result type, so without these stubs they cannot even
// be loaded in a unit test on a host where OpenRegister is absent. BulkJobMember
// is here for its four outcome constants, which is all BulkActionResult names.
if (class_exists('\\OCA\\OpenRegister\\Db\\BulkJobMember') === false) {
	include_once __DIR__ . '/Stubs/Db/BulkJobMember.php';
}

if (interface_exists('\\OCA\\OpenRegister\\BulkAction\\BulkActionInterface') === false) {
	include_once __DIR__ . '/Stubs/BulkAction/BulkActionInterface.php';
}

if (class_exists('\\OCA\\OpenRegister\\BulkAction\\BulkActionResult') === false) {
	include_once __DIR__ . '/Stubs/BulkAction/BulkActionResult.php';
}

if (class_exists('\\OCA\\OpenRegister\\Event\\BulkActionRegistrationEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/BulkActionRegistrationEvent.php';
}

// OpenRegister's flow-node contract. procest's six action nodes implement it,
// so without the stub they cannot even be loaded in a unit test on an instance
// where OpenRegister is absent.
if (interface_exists('\\OCA\\OpenRegister\\Service\\Flow\\IFlowNode') === false) {
	include_once __DIR__ . '/Stubs/Flow/IFlowNode.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\RegisterFlowNodesEvent') === false) {
	include_once __DIR__ . '/Stubs/Flow/RegisterFlowNodesEvent.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowNodeRegistry') === false) {
	include_once __DIR__ . '/Stubs/Flow/FlowNodeRegistry.php';
}

// OpenRegister's principal-resolver contract: dossiq contributes the `role`
// type (flow-typed-principals 8.1).
if (interface_exists('\\OCA\\OpenRegister\\Service\\Flow\\Principal\\IPrincipalResolver') === false) {
	include_once __DIR__ . '/Stubs/Flow/Principal/IPrincipalResolver.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\Principal\\RegisterPrincipalResolversEvent') === false) {
	include_once __DIR__ . '/Stubs/Flow/Principal/RegisterPrincipalResolversEvent.php';
}

// The flow-run surface the human-step listener reads: the run itself, the
// mapper that finds it, the service that resumes it, and the assignee rule.
//
// ⚠️ The FlowRunAssignee stub PERMITS EVERYTHING by design. The authorization
// rule belongs to OpenRegister and is tested there; a copy of it here would be
// a second implementation validated against itself. dossiq's tests inject their
// own double and assert the listener obeys its answer.
if (class_exists('\\OCA\\OpenRegister\\Db\\FlowRun') === false) {
	include_once __DIR__ . '/Stubs/Db/FlowRun.php';
}

if (class_exists('\\OCA\\OpenRegister\\Db\\FlowRunMapper') === false) {
	include_once __DIR__ . '/Stubs/Db/FlowRunMapper.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowRunService') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowRunService.php';
}

if (class_exists('\\OCA\\OpenRegister\\Exception\\FlowSignalRefused') === false) {
	include_once __DIR__ . '/Stubs/Exception/FlowSignalRefused.php';
}

if (class_exists('\\OCA\\OpenRegister\\Exception\\LockedException') === false) {
	include_once __DIR__ . '/Stubs/Exception/LockedException.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowRunSignalService') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowRunSignalService.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowRunAssignee') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowRunAssignee.php';
}

// The suspend/resume vocabulary the two waiting nodes use. FlowSuspension must
// extend RuntimeException here as it does in the real app: a node suspends by
// THROWING it, so a stub that did not would make `@throws` tags analyse as
// not-a-Throwable and any catch in a test meaningless.
if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowSuspension') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowSuspension.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowNodeResumeState') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowNodeResumeState.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowRunContext') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowRunContext.php';
}

if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowResumeState') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowResumeState.php';
}

// The engine's value templating, which DossiqAskPersonNode uses to render a
// declared `{{ case.assignee }}` against the case before stamping a task.
if (class_exists('\\OCA\\OpenRegister\\Service\\Flow\\FlowValueTemplate') === false) {
	include_once __DIR__ . '/Stubs/Service/Flow/FlowValueTemplate.php';
}

// bag-location-save-validation: pre-persist OpenRegister event stubs —
// loaded when the openregister runtime is absent so
// LocationBagValidationListenerTest can exercise handle() against real
// stopPropagation()/setErrors() semantics. Self-skip when openregister is
// installed (real classes present).
if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectCreatingEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectCreatingEventStub.php';
}

if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectUpdatingEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectUpdatingEventStub.php';
}

// bezwaar-decision: the post-persist counterpart, so
// ObjectionDecisionListenerTest can exercise the guard's real decision through
// handle() — including the probe's call shape, which is what silently broke.
if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectUpdatedEvent') === false) {
	include_once __DIR__ . '/Stubs/Db/Task.php';
	include_once __DIR__ . '/Stubs/Event/TaskTerminalEventStub.php';
	include_once __DIR__ . '/Stubs/Event/ObjectUpdatedEventStub.php';
	include_once __DIR__ . '/Stubs/Event/ObjectCreatedEventStub.php';
}

if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectDeletedEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectDeletedEventStub.php';
}

// people-on-the-case: OpenRegister's three person-link events, so
// PersonLinkListenerTest can exercise handle() against the real getLink()
// shape on a bare container. Declaration-only stubs, shared with psalm and
// phpstan (see psalm.xml <stubs> and phpstan.neon scanFiles).
if (class_exists('\\OCA\\OpenRegister\\Event\\PersonLinkedEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/PersonLinkedEvent.php';
	include_once __DIR__ . '/Stubs/OpenRegister/Event/PersonLinkUpdatedEvent.php';
	include_once __DIR__ . '/Stubs/OpenRegister/Event/PersonUnlinkedEvent.php';
}

// flow-nodes-to-their-owners: the events that hand a sent mail and a generated
// document back to dossiq. OpenRegister's FlowEmailSentEvent (from
// feat/flow-send-email-external-recipients) and Filinq's two document events.
// Verbatim copies, loaded only when the real classes are absent, shared with
// psalm and phpstan.
if (class_exists('\\OCA\\OpenRegister\\Event\\FlowEmailSentEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/FlowEmailSentEvent.php';
}

// Filinq's signing events (signing-through-filinq): a decision asks filinq for a
// signature and hears how the request ended. SigningProvenance first: both events take it.
$filinqStubEvents = [
	'DocumentGeneratedEvent',
	'DocumentGenerationRequestedEvent',
	'SigningProvenance',
	'DocumentSigningRequestedEvent',
	'SigningConcludedEvent',
	'VendorRenderSettledEvent',
];
foreach ($filinqStubEvents as $stubEvent) {
	if (class_exists('\\OCA\\Filinq\\Event\\' . $stubEvent) === false) {
		include_once __DIR__ . '/Stubs/Filinq/Event/' . $stubEvent . '.php';
	}
}

// Shillinq's payout commands (inbound-payable-from-another-app, REQ-IPY-001 and
// REQ-IPY-005): Money\PayoutRequester raises and withdraws a payout through them.
// Verbatim copies, loaded only when the real classes are absent, shared with
// psalm and phpstan.
foreach (['PayableRaisedEvent', 'PayableCancelRequestedEvent', 'PayablesRequestedEvent'] as $stubEvent) {
	if (class_exists('\\OCA\\Shillinq\\Event\\' . $stubEvent) === false) {
		include_once __DIR__ . '/Stubs/Shillinq/Event/' . $stubEvent . '.php';
	}
}

// Filinq's detector refusal (dossiq#3191): FilinqRedactionClient recognises it
// by name, so only the tests need the class.
if (class_exists('\\OCA\\Filinq\\Exception\\DetectionUnavailableException') === false) {
	include_once __DIR__ . '/Stubs/Filinq/Exception/DetectionUnavailableException.php';
}

// Filinq's review gate (partly-public-documents-get-a-redacted-copy): the
// redaction step is tested against filinq's own guard, gate and run identity,
// with the marks kept in memory.
if (class_exists('\\OCA\\Filinq\\Exception\\RedactionNotReviewedException') === false) {
	include_once __DIR__ . '/Stubs/Filinq/Exception/RedactionNotReviewedException.php';
}

// Filinq's anonymise options (redaction-four-eyes-setting): the redaction
// client passes the acting user, the output format and whether the run is a
// Woo case through them.
if (class_exists('\\OCA\\Filinq\\Service\\AnonymizeOptions') === false) {
	include_once __DIR__ . '/Stubs/Filinq/Service/AnonymizeOptions.php';
}

foreach (['DetectionRunIdentity', 'RedactionReviewGate', 'RedactionReviewMarkRepository', 'RedactionOutputGuard'] as $stubRedaction) {
	if (class_exists('\\OCA\\Filinq\\Service\\Redaction\\' . $stubRedaction) === false) {
		include_once __DIR__ . '/Stubs/Filinq/Service/Redaction/' . $stubRedaction . '.php';
	}
}

// case-merge: OpenRegister's merge event. CaseMergeRegistrar names it by
// `::class`, which does not autoload, so the registration is silent at runtime
// without openregister and reads to the analysers as a class that does not
// exist. Declaration-only, shared with psalm and phpstan.
// a-request-form-opens-the-case-at-once: the event OpenRegister sends when a
// draft leaves draft (openregister#4566), so the receipt listeners' tests can
// drive it.
if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectActivatedEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/ObjectActivatedEvent.php';
}

if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectsMergedEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/ObjectsMergedEvent.php';
}

// tenancy-onto-openregister-organisation 6.9: the organisation update event,
// so OrganisationStatusChangeListenerTest can drive handle() with the real shape.
if (class_exists('\\OCA\\OpenRegister\\Event\\OrganisationUpdatedEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/OrganisationUpdatedEvent.php';
}

// woo-request-scoped-access 5.2: OpenRegister's vetoable decision event
// (openregister#4583), so CaseDecisionAccessListenerTest drives handle() with
// the real getter names. Declaration-only, shared with psalm and phpstan.
// The two types those events carry. Declaration-only, so the stubs stay as
// typed as OpenRegister's own and StubApiDriftTest has nothing to report.
if (class_exists('\\OCA\\OpenRegister\\Db\\Decision') === false) {
	include_once __DIR__ . '/Stubs/Db/Decision.php';
}
if (class_exists('\\OCA\\OpenRegister\\Service\\Decision\\ReviewPolicy') === false) {
	include_once __DIR__ . '/Stubs/Service/Decision/ReviewPolicy.php';
}
if (class_exists('\\OCA\\OpenRegister\\Event\\DecisionChangeRequestedEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/DecisionChangeRequestedEvent.php';
}
// reviewer-owns-their-decisions REQ-DEC-003 (openregister#4592): the visibility
// question CaseDecisionAccessListener answers for a case-type supervisor.
if (class_exists('\\OCA\\OpenRegister\\Event\\DecisionVisibilityRequestedEvent') === false) {
	include_once __DIR__ . '/Stubs/OpenRegister/Event/DecisionVisibilityRequestedEvent.php';
}

// REQ-SUB-007 bewijsstuk immutability: the pre-persist delete counterpart, so
// BewijsstukImmutabilityListenerTest can exercise the reject path on delete.
if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectDeletingEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectDeletingEventStub.php';
}

// identity-survives-a-move: a move out of the register is a deleting event to a guard.
if (class_exists('\\OCA\\OpenRegister\\Event\\ObjectLeavingEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/ObjectLeavingEventStub.php';
}

// termijnbewaking-op-engine-timers: the business-timer surface the termijn
// mapping arms and the fired-listener consumes. The event stub mirrors the
// REAL engine constructor signature — a stub that agrees with the caller
// cannot fail — and needs the FlowTimer stub declared first.
if (class_exists('\\OCA\\OpenRegister\\Db\\FlowTimer') === false) {
	include_once __DIR__ . '/Stubs/Db/FlowTimer.php';
}

include_once __DIR__ . '/Stubs/Service/Flow/Timer/TimerFiringStubs.php';

if (class_exists('\\OCA\\OpenRegister\\Event\\FlowTimerFiredEvent') === false) {
	include_once __DIR__ . '/Stubs/Event/FlowTimerFiredEventStub.php';
}

// OpenRegister AppHost stubs (ADR-040) — loaded when the openregister runtime
// is absent so Application::register() (Bootstrap::register) and dossiq's
// DashboardController (extends GenericDashboardController) resolve in bare CI
// containers + standalone static analysis. The stubs self-skip when the real
// classes are present (openregister installed).
if (class_exists('\\OCA\\OpenRegister\\AppHost\\Bootstrap') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Bootstrap.php';
}

if (class_exists('\\OCA\\OpenRegister\\AppHost\\Controller\\GenericDashboardController') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Controller/GenericDashboardController.php';
}

// Observability plane (ADR-006): HealthController and MetricsController extend
// these, so a reflection over either controller loads the parent or dies.
if (class_exists('\\OCA\\OpenRegister\\AppHost\\Controller\\GenericHealthController') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Controller/GenericHealthController.php';
}

if (class_exists('\\OCA\\OpenRegister\\AppHost\\Observability\\MetricsAccessGuard') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Observability/MetricsAccessGuard.php';
}

if (class_exists('\\OCA\\OpenRegister\\AppHost\\Controller\\GenericMetricsController') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Controller/GenericMetricsController.php';
}

// Store plane (ADR-080): OpenRegister owns discovery, dossiq owns install.
// StoreController injects both types, so both have to resolve when the
// openregister runtime is absent. The stubs answer "not_configured" and
// nothing else — a stub that invented cards would let StoreControllerTest
// pass against behaviour no engine actually provides.
if (class_exists('\\OCA\\OpenRegister\\AppHost\\Service\\StoreDescriptor') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Service/StoreDescriptor.php';
}

if (class_exists('\\OCA\\OpenRegister\\AppHost\\Service\\GenericStoreService') === false) {
	include_once __DIR__ . '/Stubs/AppHost/Service/GenericStoreService.php';
}

if (defined('OC_CONSOLE') === false && class_exists('\OC_App') === true) {
	\OC_App::loadApps();
	\OC_App::loadApp('dossiq');
	OC_Hook::clear();
}
