<?php

/**
 * FleetNamespaces — resolve a Conduction fleet app's PHP classes across the rename.
 *
 * The namespace half of the fleet app-id resolver: the rename moved each app's PSR-4
 * root as well as its id, and a consumer that names the old namespace finds
 * `class_exists()` false and `IContainer::get()` throwing. This class answers
 * with the candidate class names, the one that exists, or the service the
 * container holds, whichever namespace the other app ships under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Dossiq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Dossiq\Support;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Resolves fleet app classes and services across the in-flight rename.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the features that call it
 */
final class FleetNamespaces
{

    /**
     * Candidate PHP namespaces per canonical app, NEWEST FIRST.
     *
     * The rename moved each app's PSR-4 root as well as its id, and the two
     * halves break differently. A stale id makes `isInstalled()` answer false;
     * a stale namespace makes `class_exists()` answer false and
     * `IContainer::get()` throw. Both fail into the same silent no-op, because
     * every cross-app binding in the fleet is guarded.
     *
     * `appPath()` and `resolve()` above cover the id half. This map covers the
     * class half, and the two are NOT interchangeable: an app can be installed
     * under its new id while a consumer still names its old namespace, which is
     * exactly the state that took thirteen filinq integrations dark in August
     * 2026 without a single error being logged.
     *
     * Every pair below was read out of that app's own composer.json history,
     * not inferred from its id — `openbuild` shipped `OCA\OpenBuilt`, which no
     * naming rule would have produced.
     *
     * Order is the contract, as it is for CANDIDATES: newest first, old names
     * retained. Dropping an old name here re-breaks every instance still
     * running a release from before that app's rename.
     *
     * @var array<string, list<string>>
     */
    private const NAMESPACES = [
        'integriq' => ['OCA\Integriq', 'OCA\OpenConnector'],
        'filinq'   => ['OCA\Filinq', 'OCA\DocuDesk'],
        'thematiq' => ['OCA\Thematiq', 'OCA\NLDesign'],
        'stackiq'  => ['OCA\Stackiq', 'OCA\SoftwareCatalog'],
        'larpinq'  => ['OCA\Larpinq', 'OCA\LarpingApp'],
        'dossiq'   => ['OCA\Dossiq', 'OCA\Procest'],
        'learniq'  => ['OCA\Learniq', 'OCA\Scholiq'],
        'decidiq'  => ['OCA\Decidiq', 'OCA\Decidesk'],
        'buildiq'  => ['OCA\Buildiq', 'OCA\OpenBuilt'],
        'keepiq'   => ['OCA\Keepiq', 'OCA\Doriath'],
    ];


    /**
     * Every fully-qualified name a class could have, newest namespace first.
     *
     * Use this rather than {@see self::resolveClass()} when the answer is
     * needed BEFORE the other app's autoloader is certain to be registered —
     * most importantly when registering an event listener during
     * `Application::register()`. Registering the listener under every candidate
     * name is safe: dispatch matches on the concrete event class, so the names
     * that never materialise simply never fire.
     *
     * @param string $canonical Canonical (new) app name, e.g. 'filinq'.
     * @param string $relative  Class name below the app root, e.g. 'Service\PdfService'.
     *
     * @return list<string> Candidate FQCNs, newest first; empty when unknown.
     * @spec exclude infrastructure utility with no feature requirement of its own; it is
     *   exercised through the features that call it
     */
    public static function classCandidates(string $canonical, string $relative): array
    {
        $relative   = ltrim($relative, '\\');
        $candidates = [];

        foreach ((self::NAMESPACES[$canonical] ?? []) as $namespace) {
            $candidates[] = $namespace.'\\'.$relative;
        }

        return $candidates;

    }//end classCandidates()


    /**
     * The fully-qualified name this instance actually has, or null.
     *
     * @param string $canonical Canonical (new) app name, e.g. 'filinq'.
     * @param string $relative  Class name below the app root, e.g. 'Service\PdfService'.
     *
     * @return string|null The FQCN that exists, or null when none does.
     * @spec exclude infrastructure utility with no feature requirement of its own; it is
     *   exercised through the features that call it
     */
    public static function resolveClass(string $canonical, string $relative): ?string
    {
        foreach (self::classCandidates(canonical: $canonical, relative: $relative) as $fqcn) {
            if (class_exists($fqcn) === true || interface_exists($fqcn) === true) {
                return $fqcn;
            }
        }

        return null;

    }//end resolveClass()


    /**
     * Fetch a service from another fleet app, whatever namespace it ships under.
     *
     * Replaces `$container->get('OCA\SomeOldName\Service\Thing')`, which throws
     * when that app has renamed and — because every call site of that shape is
     * wrapped in a try/catch that degrades gracefully — turns a rename into a
     * feature that quietly stops working rather than an error anybody sees.
     *
     * @param ContainerInterface $container The service container.
     * @param string             $canonical Canonical (new) app name, e.g. 'filinq'.
     * @param string             $relative  Class name below the app root, e.g. 'Service\PdfService'.
     *
     * @return object|null The service, or null when no candidate resolves.
     * @spec exclude infrastructure utility with no feature requirement of its own; it is
     *   exercised through the features that call it
     */
    public static function getService(ContainerInterface $container, string $canonical, string $relative): ?object
    {
        return self::firstService(container: $container, candidates: self::classCandidates(canonical: $canonical, relative: $relative));

    }//end getService()


    /**
     * The first candidate class the container answers with an object.
     *
     * @param ContainerInterface $container  The service container.
     * @param array<int, string> $candidates Candidate class names, newest first.
     *
     * @return object|null The service, or null when no candidate resolves.
     */
    private static function firstService(ContainerInterface $container, array $candidates): ?object
    {
        foreach ($candidates as $fqcn) {
            try {
                $service = $container->get($fqcn);
                if (is_object($service) === true) {
                    return $service;
                }
            } catch (Throwable $e) {
                // This candidate is not registered — try the next name before
                // concluding the app is absent.
                continue;
            }
        }

        return null;

    }//end firstService()


    /**
     * Whether a value is an instance of the named class under any candidate namespace.
     *
     * The listener-side counterpart to {@see self::classCandidates()}: a
     * listener registered under both names receives whichever event the other
     * app actually dispatches, so the type check has to accept both too.
     *
     * @param mixed  $value     The value to test, normally a dispatched event.
     * @param string $canonical Canonical (new) app name, e.g. 'filinq'.
     * @param string $relative  Class name below the app root, e.g. 'Event\SigningConcludedEvent'.
     *
     * @return bool True when $value is an instance of some candidate.
     * @spec exclude infrastructure utility with no feature requirement of its own; it is
     *   exercised through the features that call it
     */
    public static function isInstanceOf(mixed $value, string $canonical, string $relative): bool
    {
        foreach (self::classCandidates(canonical: $canonical, relative: $relative) as $fqcn) {
            if ($value instanceof $fqcn) {
                return true;
            }
        }

        return false;

    }//end isInstanceOf()

}//end class
