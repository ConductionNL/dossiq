/*!
 * SPDX-FileCopyrightText: 2026 Dossiq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * How the e2e suite reaches `occ`.
 *
 * The suite is otherwise pure HTTP, and deliberately so. This one file is the
 * exception, because OpenRegister's sanctioned way to destroy a record on an
 * archival schema is a CLI command and nothing else:
 *
 *     occ openregister:objects:purge <uuid>... --force --apply
 *
 * That is not an oversight to route around. `occ` needs shell access to the
 * server, which is an authorization boundary an HTTP caller cannot cross by
 * sending a header, and `dossiq/case` — the entity this whole suite exists to
 * exercise — declares `x-openregister-archival`. Every HTTP delete route
 * refuses it (see openregister#3428). So the fixtures have to be able to run a
 * command on the instance they are testing, and this module is the only place
 * that knows how.
 *
 * The SECOND CLI-only capability is one pass of OpenRegister's flow worker.
 * A flow run that has been queued, or woken by a completed task, is advanced
 * by `FlowRunWorker` on cron and by nothing else: `POST /api/flow-runs/{uuid}/
 * resume` answers with the parked run and says "the worker advances it on its
 * next pass". A spec cannot wait for cron, so `occFlowWorkerPass()` performs
 * that pass the way an operator would, through `occ background-job:execute`.
 * It resolves `occ` exactly as the purge does, so a rig that can clean up can
 * also drive a flow.
 *
 * ── Resolution order ─────────────────────────────────────────────────────────
 *
 *  1. `DOSSIQ_E2E_OCC` — a complete command prefix, e.g.
 *     `docker compose -p dq-e2e exec -T -u www-data nextcloud php occ`. This is
 *     the escape hatch for any rig shape the two guesses below do not cover,
 *     and it always wins.
 *  2. `NEXTCLOUD_CONTAINER` — a container name, turned into
 *     `docker exec -u www-data <name> php occ`. The common developer-rig case.
 *  3. `php occ` from the Nextcloud server root — `NEXTCLOUD_ROOT` when set,
 *     otherwise two directories above the app, which is where the server root
 *     sits both on CI (`server/apps/dossiq`) and in the docker dev images
 *     (`server/apps-extra/dossiq`). This is the CI case: the shared workflow
 *     serves Nextcloud with `php -S` on the runner itself, and
 *     `tests/e2e/ci-seed.sh` already runs `php occ` that way.
 *
 * ── When none of them works ──────────────────────────────────────────────────
 *
 * The suite fails, loudly, naming what it tried. It does NOT quietly leave
 * fixtures behind: an unreachable `occ` means teardown cannot remove a case at
 * all, and a run that cannot clean up is one that poisons the next run on the
 * same instance — the exact failure dossiq#1824 existed to end.
 *
 * The reachability probe is `openregister:objects:purge --help`, not `status`,
 * so "occ works" and "this OpenRegister build has the purge command" are one
 * answer rather than two. An OpenRegister older than #3428 fails it with
 * Symfony's own "command is not defined", which names the real problem.
 */

import { request } from '@playwright/test'
import { execFile } from 'child_process'
import * as fs from 'fs'
import * as path from 'path'
import { promisify } from 'util'
import { IS_SHARED_INSTANCE, SHARED_INSTANCE_FLAG } from '../base-url.ts'

const execFileAsync = promisify(execFile)

/** Repository root of the dossiq app (tests/e2e/helpers → app root). */
const APP_ROOT = path.resolve(__dirname, '..', '..', '..')

/** How long a single occ invocation may take on a loaded developer box. */
const OCC_TIMEOUT_MS = 180_000

/**
 * Raised when the suite cannot run `occ` against the instance under test.
 *
 * A distinct type so teardown can tell "this object survived" (a finding worth
 * naming) from "the suite has no way to remove any object" (a rig problem that
 * must abort rather than accumulate one survivor message per fixture).
 */
export class OccUnavailableError extends Error {
	constructor(message: string) {
		super(message)
		this.name = 'OccUnavailableError'
	}
}

/** One candidate way of invoking occ. */
interface OccInvocation {
	/** argv, already split — `execFile` is used, so nothing is shell-parsed. */
	argv: string[]
	/** Working directory the invocation needs. */
	cwd: string
	/** Human-readable origin, for the failure message. */
	source: string
}

/** Cached resolution: `undefined` = not probed yet, `null` = probed and failed. */
let resolved: OccInvocation | null | undefined
/** Why every candidate was rejected, kept for the error message. */
let rejections: string[] = []

/**
 * Split a command prefix on whitespace. Deliberately not a shell parser: the
 * invocation is passed to `execFile`, so there is no shell, no quoting rules
 * and no injection surface. A path with a space needs `DOSSIQ_E2E_OCC` to be
 * expressed some other way, which is a fair trade for not spawning a shell.
 *
 * @param value The raw command prefix.
 */
function splitCommand(value: string): string[] {
	return value
		.trim()
		.split(/\s+/)
		.filter((part) => part !== '')
}

/**
 * Every invocation worth trying, in priority order.
 */
function candidates(): OccInvocation[] {
	const found: OccInvocation[] = []

	const explicit = process.env.DOSSIQ_E2E_OCC ?? process.env.NEXTCLOUD_OCC
	if (explicit !== undefined && explicit.trim() !== '') {
		found.push({
			argv: splitCommand(explicit),
			cwd: APP_ROOT,
			source: 'DOSSIQ_E2E_OCC',
		})
	}

	const container =
		process.env.DOSSIQ_E2E_CONTAINER ?? process.env.NEXTCLOUD_CONTAINER
	if (container !== undefined && container.trim() !== '') {
		found.push({
			argv: [
				'docker',
				'exec',
				'-u',
				'www-data',
				container.trim(),
				'php',
				'occ',
			],
			cwd: APP_ROOT,
			source: `NEXTCLOUD_CONTAINER=${container.trim()}`,
		})
	}

	const roots = [process.env.NEXTCLOUD_ROOT, path.resolve(APP_ROOT, '..', '..')]
	for (const root of roots) {
		if (root === undefined || root.trim() === '') continue
		const abs = path.resolve(root)
		if (fs.existsSync(path.join(abs, 'occ')) === false) continue
		found.push({
			argv: ['php', 'occ'],
			cwd: abs,
			source: `php occ in ${abs}`,
		})
	}

	return found
}

/**
 * Run one occ invocation and return its exit code and combined output.
 *
 * `stdout` is also returned on its own, for the one caller that parses it:
 * a PHP notice on stderr must not land inside the JSON it reads.
 *
 * @param invocation The resolved invocation.
 * @param args       Arguments to append after the occ prefix.
 */
async function run(
	invocation: OccInvocation,
	args: string[],
): Promise<{ code: number; output: string; stdout: string }> {
	const [bin, ...prefix] = invocation.argv
	try {
		const { stdout, stderr } = await execFileAsync(bin, [...prefix, ...args], {
			cwd: invocation.cwd,
			timeout: OCC_TIMEOUT_MS,
			maxBuffer: 16 * 1024 * 1024,
		})
		return { code: 0, output: `${stdout}${stderr}`, stdout: String(stdout) }
	} catch (error: any) {
		const output = `${error?.stdout ?? ''}${error?.stderr ?? ''}${
			error?.stdout === undefined && error?.stderr === undefined
				? String(error?.message ?? error)
				: ''
		}`
		return {
			code: typeof error?.code === 'number' ? error.code : 1,
			output,
			stdout: String(error?.stdout ?? ''),
		}
	}
}

/**
 * Resolve — once per process — how this environment reaches occ.
 *
 * Probing costs one occ bootstrap, so the answer is cached including the
 * negative one: a rig with no occ should say so once, not once per fixture.
 */
async function resolveOcc(): Promise<OccInvocation | null> {
	if (resolved !== undefined) return resolved

	rejections = []
	for (const candidate of candidates()) {
		const probe = await run(candidate, ['openregister:objects:purge', '--help'])
		if (probe.code === 0) {
			resolved = candidate
			return resolved
		}
		rejections.push(
			`  - ${candidate.source} (${candidate.argv.join(' ')}) exited `
				+ `${probe.code}: ${probe.output.trim().split('\n').slice(0, 3).join(' / ')}`,
		)
	}

	if (rejections.length === 0) {
		rejections.push('  - no candidate invocation was even configured')
	}
	resolved = null
	return resolved
}

/**
 * The message a rig operator needs when occ cannot be reached.
 */
function unavailableMessage(): string {
	return (
		'The e2e suite cannot run `occ` against the instance under test, so it '
		+ 'cannot remove the cases it creates.\n'
		+ '`dossiq/case` declares x-openregister-archival, and every OpenRegister '
		+ 'HTTP delete route refuses an archival record (openregister#3428). The '
		+ 'only sanctioned removal is '
		+ '`occ openregister:objects:purge <uuid> --force --apply`.\n'
		+ 'Tried:\n'
		+ rejections.join('\n')
		+ '\nSet one of:\n'
		+ '  DOSSIQ_E2E_OCC="docker compose -p <project> exec -T -u www-data nextcloud php occ"\n'
		+ '  NEXTCLOUD_CONTAINER=<container name>   (becomes: docker exec -u www-data <name> php occ)\n'
		+ '  NEXTCLOUD_ROOT=/path/to/nextcloud      (becomes: php occ, run from there)\n'
		+ 'If the probe failed with "command is not defined", the instance runs an '
		+ 'OpenRegister older than #3428 — upgrade it rather than working around this.'
	)
}

/**
 * Read one system config value through occ.
 *
 * @param key The config key, e.g. `instanceid`.
 * @return The trimmed value, or `null` when the command did not answer.
 */
export async function occSystemGet(key: string): Promise<string | null> {
	const result = await occRun(['config:system:get', key]).catch(() => null)
	if (result === null || result.code !== 0) return null
	const value = result.output.trim()
	return value === '' ? null : value
}

/**
 * Read the instance id of the Nextcloud answering on `baseURL`, over HTTP.
 *
 * Nextcloud names its PHP session after its own instance id, so the first
 * `Set-Cookie` whose name looks like `oc<alnum>` and is not one of the fixed
 * `oc_*` cookies IS the instance id. No login and no write is needed, which is
 * what makes this usable as a pre-flight check.
 *
 * @param baseURL The instance under test.
 * @return The instance id, or `null` when no session cookie came back.
 */
export async function readInstanceIdOverHttp(
	baseURL: string,
): Promise<string | null> {
	const ctx = await request.newContext()
	try {
		const res = await ctx.get(`${baseURL}/index.php/login`, {
			failOnStatusCode: false,
		})
		for (const header of res.headersArray()) {
			if (header.name.toLowerCase() !== 'set-cookie') continue
			const name = header.value.split('=')[0]?.trim() ?? ''
			if (/^oc[a-z0-9]{6,}$/i.test(name) && name.startsWith('oc_') === false) {
				return name
			}
		}
		return null
	} catch {
		return null
	} finally {
		await ctx.dispose()
	}
}

/**
 * The message an operator reads when occ answered on the wrong Nextcloud.
 *
 * @param invocation How occ was reached.
 * @param baseURL    The instance under test.
 * @param http       The instance id the HTTP target reported, if any.
 * @param cli        The instance id occ reported, if any.
 * @return The full error text.
 */
function wrongInstanceMessage(
	invocation: string,
	baseURL: string,
	http: string | null,
	cli: string | null,
): string {
	const observed =
		http !== null && cli !== null
			? `${baseURL} reports instance ${http}. occ reports instance ${cli}.\n`
			: `The instance ids could not both be read (http=${http ?? 'unknown'}, `
				+ `occ=${cli ?? 'unknown'}).\n`

	return (
		'[dossiq e2e] occ is not talking to the instance under test.\n'
		+ observed
		+ `occ was reached via ${invocation}.\n`
		+ 'Teardown purges archival cases through occ, so a wrong target means this '
		+ 'run destroys records on one Nextcloud while testing another.\n\n'
		+ 'Name the container that serves the instance you aimed at:\n\n'
		+ '    DOSSIQ_E2E_CONTAINER=nextcloud\n\n'
		+ 'or spell the whole prefix out:\n\n'
		+ '    DOSSIQ_E2E_OCC="docker exec -u www-data nextcloud php occ"\n\n'
		+ 'Find the container with `docker ps` and confirm it with '
		+ '`docker exec -u www-data <name> php occ config:system:get instanceid`.'
	)
}

/**
 * Confirm occ is reachable AND lands on the instance under test, or throw with
 * the whole diagnosis.
 *
 * Called from `global-setup.ts` so a wrong or unreachable occ fails ONE step
 * before any spec runs, instead of surfacing as a teardown failure 30 minutes
 * in.
 *
 * The binding check exists because "occ answered" and "occ answered on the right
 * Nextcloud" are different questions, and on a dev box carrying five containers
 * the second one is the one that matters. Nextcloud names its session cookie
 * after its instance id, so both halves can be read without logging in and
 * without writing anything.
 *
 * A mismatch is fatal on a shared instance and a warning elsewhere. On a
 * disposable rig a wrong occ costs you a dirty rig you were going to throw
 * away; on the shared container it costs somebody else their records.
 *
 * @param baseURL The instance under test.
 * @return A human-readable description of the invocation that answered.
 */
export async function assertOccReachable(baseURL: string): Promise<string> {
	const invocation = await resolveOcc()
	if (invocation === null) {
		throw new OccUnavailableError(unavailableMessage())
	}
	const described = `${invocation.source} (${invocation.argv.join(' ')})`

	const http = await readInstanceIdOverHttp(baseURL)
	const cli = await occSystemGet('instanceid')
	const bound = http !== null && cli !== null && http === cli

	if (bound === false) {
		if (IS_SHARED_INSTANCE === true) {
			throw new OccUnavailableError(
				wrongInstanceMessage(described, baseURL, http, cli)
					+ `\nThis is fatal because ${SHARED_INSTANCE_FLAG} is set: the target is `
					+ 'shared with other people.',
			)
		}
		console.warn(wrongInstanceMessage(described, baseURL, http, cli))
		return described
	}

	return `${described}, bound to instance ${cli}`
}

/**
 * Run one arbitrary occ command against the instance under test.
 *
 * The second sanctioned CLI use, and it exists for the same shape of reason as
 * the purge above: some behaviour the suite has to exercise simply has no HTTP
 * entry point. OpenRegister's flow worker is a background job, so a run parked
 * for resumption only moves when cron fires, and a test cannot wait for cron.
 *
 * The exit code is RETURNED, never thrown on. Callers decide: a job listing
 * that finds nothing and a job that ran and did nothing are different answers,
 * and both are more useful read than raised.
 *
 * @param args Arguments appended after the resolved occ prefix.
 * @return The command's exit code and combined output.
 */
export async function occRun(
	args: string[],
): Promise<{ code: number; output: string }> {
	const invocation = await resolveOcc()
	if (invocation === null) {
		throw new OccUnavailableError(unavailableMessage())
	}

	return run(invocation, args)
}

/**
 * Permanently destroy the named objects through the sanctioned CLI purge.
 *
 * `--force` is required and passed deliberately: it is what makes the suite say
 * out loud that it is destroying records on an archival schema. `--apply` turns
 * off the command's dry-run default.
 *
 * The exit code is REPORTED, not trusted. The command exits 1 if any named uuid
 * was refused OR simply no longer exists, and "already gone" is a perfectly good
 * outcome for a teardown that may be sweeping the same id twice. Every caller
 * decides by re-reading the object instead.
 *
 * @param ids Object uuids to purge.
 * @return The command's exit code and combined output.
 */
export async function occPurge(
	ids: string[],
): Promise<{ code: number; output: string }> {
	if (ids.length === 0) return { code: 0, output: '' }

	const invocation = await resolveOcc()
	if (invocation === null) {
		throw new OccUnavailableError(unavailableMessage())
	}

	return run(invocation, [
		'openregister:objects:purge',
		...ids,
		'--force',
		'--apply',
	])
}

/** The worker's class, exactly as Nextcloud stores it in the jobs table. */
const FLOW_RUN_WORKER = 'OCA\\OpenRegister\\BackgroundJob\\FlowRunWorker'

/**
 * The worker's job id, resolved once per process, and kept as TEXT.
 *
 * 🔴 A NUMBER CANNOT HOLD IT. Nextcloud 34 gives background jobs 64-bit
 * snowflake ids, around 1.28e17, and a JavaScript number is exact only up to
 * 2^53 (about 9.0e15). At that size a double can only land on multiples of 16,
 * so `JSON.parse` silently rounds: measured, 17 distinct real ids from
 * ...360 to ...376 all parse to 128102179729338370. The first CI run sent that
 * rounded id to `background-job:execute`, which answered "Job with ID ...
 * could not be found in the database", and the test failed on an id the
 * helper had corrupted itself. The id is read out of occ's raw output as a
 * string and never passes through Number.
 */
let flowRunWorkerJobId: string | undefined

/**
 * Perform ONE pass of OpenRegister's flow worker: what cron would do next.
 *
 * `--force-execute` is what makes a pass happen on demand. It resets the job's
 * `last_run` before starting it, so the worker's 60-second interval does not
 * turn a second pass a few seconds after the first into a silent no-op.
 *
 * The exit code is REPORTED, not trusted, for the reason `occPurge` gives:
 * Nextcloud logs a job that throws and still exits 0. Callers read the run
 * back to learn what the pass did.
 *
 * @return The command's exit code and combined output.
 * @throws OccUnavailableError When occ cannot be reached.
 * @throws Error When the instance has no FlowRunWorker job registered.
 */
export async function occFlowWorkerPass(): Promise<{
	code: number
	output: string
}> {
	const invocation = await resolveOcc()
	if (invocation === null) {
		throw new OccUnavailableError(unavailableMessage())
	}

	if (flowRunWorkerJobId === undefined) {
		// `--class` is an exact match on the stored class name, and `execFile`
		// passes the backslashes through untouched because no shell is involved.
		const listed = await run(invocation, [
			'background-job:list',
			`--class=${FLOW_RUN_WORKER}`,
			'--output=json',
		])
		// The FIRST job's id, read as TEXT out of the raw JSON, never parsed into
		// a number (see flowRunWorkerJobId). The listing is an array of flat job
		// objects, so the first top-level `"id":` is the first job's. An `id`
		// nested inside a job's `argument` is an escaped string (`\"id\"`) and
		// does not match, because the regex needs a bare quote before `id`.
		const match = /"id"\s*:\s*"?(\d+)"?/.exec(listed.stdout)
		const id = match === null ? '' : match[1].replace(/^0+/, '')
		if (id === '') {
			throw new Error(
				`occ background-job:list found no ${FLOW_RUN_WORKER} job, so no flow `
					+ 'run on this instance can move past its first wait. OpenRegister '
					+ 'registers the job from its appinfo/info.xml when it is enabled. '
					+ `The listing exited ${listed.code}: `
					+ listed.output.trim().split('\n').slice(0, 3).join(' / '),
			)
		}
		flowRunWorkerJobId = id
	}

	return run(invocation, [
		'background-job:execute',
		flowRunWorkerJobId,
		'--force-execute',
	])
}

/**
 * Run now every queued job of one class whose argument names the given text.
 *
 * A throwaway instance's cron can run minutes behind, and a test that waits for
 * it measures the cron rather than the job. The exit code of each run is
 * returned, never thrown on.
 *
 * @param jobClass The job's class name, as stored.
 * @param argumentHas Text the job's argument must contain, such as a case uuid.
 * @return One result per job that was run.
 */
export async function occRunQueuedJobs(
	jobClass: string,
	argumentHas: string,
): Promise<Array<{ code: number; output: string }>> {
	const invocation = await resolveOcc()
	if (invocation === null) {
		throw new OccUnavailableError(unavailableMessage())
	}

	// `background-job:list` answers 500 jobs unless told otherwise, oldest
	// first. An instance whose cron is not draining a class (every e2e rig)
	// holds more than that after a sweep, and the job this test just queued
	// was then never in the listing: ontvangstbevestiging stayed 'pending'
	// with 788 AcknowledgementDispatchJob rows queued (live, 7 Dec). Page on.
	const PAGE = 500
	const jobs: Array<{ id: string | number; argument?: string }> = []
	for (let offset = 0; ; offset += PAGE) {
		const listed = await run(invocation, [
			'background-job:list',
			`--class=${jobClass}`,
			`--limit=${PAGE}`,
			`--offset=${offset}`,
			'--output=json',
		])
		let page: Array<{ id: string | number; argument?: string }>
		try {
			page = JSON.parse(listed.stdout)
		} catch {
			break
		}
		if (Array.isArray(page) === false) {
			break
		}
		jobs.push(...page)
		if (page.length < PAGE) {
			break
		}
	}

	const results: Array<{ code: number; output: string }> = []
	for (const job of jobs) {
		if (String(job.argument ?? '').includes(argumentHas) === false) {
			continue
		}
		results.push(
			await run(invocation, [
				'background-job:execute',
				String(job.id),
				'--force-execute',
			]),
		)
	}
	return results
}
