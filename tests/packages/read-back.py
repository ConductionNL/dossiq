#!/usr/bin/env python3
"""Install every shipped package on a running instance and read its rows back.

procedures-are-configuration-dossiq T03. Run it against a clean instance of your own, never a shared
one: it installs every package, including the on-request ones.

    python3 tests/packages/read-back.py --occ ~/nextcloud/occ --url http://localhost:8080 --user admin:admin

What it checks, per package under lib/Settings/packages/:
  1. `occ dossiq:package:install --all` installs it (or refuses it because an app it needs is absent,
     which is reported as SKIP with the reason, not as a failure);
  2. GET /api/packages says the installed version is the shipped version;
  3. every row the package ships with an `id` (case-type.json collections, seed/*.json, and examples/*.json
     with --examples, on an instance that opted into example data) answers 200 on OpenRegister's GET /api/objects/dossiq/{schema}/{id}.

Exit 0 when nothing failed. Standard library only.
"""

import argparse
import base64
import json
import os
import re
import subprocess
import sys
import urllib.error
import urllib.parse
import urllib.request

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'lib', 'Settings', 'packages')

# The settings key each case-type.json collection is written to (PackageInstaller::CASE_TYPE_SCHEMAS).
CASE_TYPE_SCHEMAS = {
    'caseType': 'case_type_schema',
    'propertyDefinitions': 'property_definition_schema',
    'statusTypes': 'status_type_schema',
    'roleTypes': 'role_type_schema',
    'documentTypes': 'document_type_schema',
    'resultTypes': 'result_type_schema',
}

LINE = re.compile(r'^(?P<id>[a-z0-9-]+) (?P<version>\S+): (?P<state>installed|current|refused|failed)\.?(?P<rest>.*)$')


def run_occ(occ, *args):
    """Run one occ command and return (exit code, output)."""
    proc = subprocess.run(['php', '-d', 'memory_limit=2G', occ, *args], capture_output=True, text=True, check=False)
    return proc.returncode, proc.stdout + proc.stderr


def get(url, auth):
    """GET a URL with basic auth; return (status, parsed JSON or None)."""
    req = urllib.request.Request(url, headers={
        'Authorization': 'Basic ' + base64.b64encode(auth.encode()).decode(),
        'OCS-APIRequest': 'true',
        'Accept': 'application/json',
    })
    try:
        with urllib.request.urlopen(req, timeout=60) as res:
            body = res.read()
            return res.status, json.loads(body) if body else None
    except urllib.error.HTTPError as err:
        return err.code, None


def shipped_rows(package_dir, with_examples):
    """Yield (settings key, row) for every row the package ships with an id.

    Example rows are fake data, written only on an instance that opted into example data (PackageExamples),
    so they are read back only with --examples.
    """
    case_type = os.path.join(package_dir, 'case-type.json')
    if os.path.exists(case_type):
        with open(case_type, encoding='utf-8') as fh:
            data = json.load(fh)
        for key, setting in CASE_TYPE_SCHEMAS.items():
            rows = data.get(key, [])
            rows = [rows] if isinstance(rows, dict) else rows
            for row in rows:
                if isinstance(row, dict) and row.get('id'):
                    yield setting, row
    for part in ('seed', 'examples') if with_examples else ('seed',):
        folder = os.path.join(package_dir, part)
        if not os.path.isdir(folder):
            continue
        for name in sorted(os.listdir(folder)):
            if not name.endswith('.json'):
                continue
            with open(os.path.join(folder, name), encoding='utf-8') as fh:
                data = json.load(fh)
            if not isinstance(data, dict) or not isinstance(data.get('schema'), str):
                continue
            for row in data.get('rows', []):
                if isinstance(row, dict) and row.get('id'):
                    yield data['schema'], row


def adopted_row(args, schema, row):
    """Whether the instance already held this row under another id, which the installer adopts.

    ExistingRowMatcher matches a shipped row to an existing one with the same identifier (or slug) and points
    the package's references at it, so the shipped id is absent by design.
    """
    for field in ('identifier', 'slug'):
        value = row.get(field)
        if isinstance(value, str) and value != '':
            query = urllib.parse.urlencode({field: value, '_limit': 1})
            code, body = get(f'{args.url}/index.php/apps/openregister/api/objects/dossiq/{schema}?{query}', args.user)
            if code == 200 and body and body.get('results'):
                return True
    return False


def main():
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--occ', required=True, help='Path to the instance occ.')
    parser.add_argument('--url', default='http://localhost:8080', help='Base URL of the instance.')
    parser.add_argument('--user', default='admin:admin', help='user:password of an admin.')
    parser.add_argument('--no-install', action='store_true', help='Only read back; install nothing.')
    parser.add_argument('--examples', action='store_true', help='Also read back example rows (instance opted into example data).')
    args = parser.parse_args()

    states = {}
    if not args.no_install:
        _, out = run_occ(args.occ, 'dossiq:package:install', '--all')
        for line in out.splitlines():
            match = LINE.match(line.strip())
            if match:
                states[match['id']] = (match['state'], match['rest'].strip())

    status, index = get(args.url + '/index.php/apps/dossiq/api/packages', args.user)
    if status != 200 or not index:
        print(f'FAIL GET /api/packages answered {status}')
        return 1
    catalogue = {p['id']: p for p in index.get('results', [])}

    schema_ids = {}
    failures = 0
    for package_id in sorted(os.listdir(ROOT)):
        package_dir = os.path.join(ROOT, package_id)
        if not os.path.isfile(os.path.join(package_dir, 'package.json')):
            continue
        state, reason = states.get(package_id, ('', ''))
        entry = catalogue.get(package_id)
        if state == 'refused' and 'is not installed' in reason:
            print(f'SKIP {package_id}: {reason}')
            continue
        if entry is None or entry.get('installed') != entry.get('version'):
            print(f'FAIL {package_id}: shipped {entry and entry.get("version")}, installed {entry and entry.get("installed")} {reason}')
            failures += 1
            continue
        read, adopted, missing = 0, 0, []
        for setting, row in shipped_rows(package_dir, args.examples):
            row_id = row['id']
            if setting not in schema_ids:
                code, value = run_occ(args.occ, 'config:app:get', 'dossiq', setting)
                schema_ids[setting] = value.strip() if code == 0 else ''
            schema = schema_ids[setting]
            if schema == '':
                missing.append(f'{setting} (setting empty)')
                continue
            code, _ = get(f'{args.url}/index.php/apps/openregister/api/objects/dossiq/{schema}/{row_id}', args.user)
            if code == 200:
                read += 1
            elif adopted_row(args, schema, row):
                adopted += 1
            else:
                missing.append(f'{setting}/{row_id} ({code})')
        if missing:
            print(f'FAIL {package_id} {entry["version"]}: {read} rows read back, {adopted} adopted, {len(missing)} not: {", ".join(missing[:5])}')
            failures += 1
        else:
            print(f'OK   {package_id} {entry["version"]}: {read} rows read back, {adopted} adopted')

    return 1 if failures else 0


if __name__ == '__main__':
    sys.exit(main())
