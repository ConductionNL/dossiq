"""Shared builders for the Handelsregister case-type packages.

Each package script in this directory holds compact case type specs and calls
`write_package`, which writes `lib/Settings/packages/<id>/` (package.json,
case-type.json and one flow per case type). Every id is a uuid5 of the case
type identifier and the row's name, so a second run writes the same ids and an
installed package is updated in place rather than duplicated.

`write_package` refuses a spec whose flow names a status, property, document or
role the case type does not carry, an icon src/icons.js does not register, or a
status name without a board colour in lib/Service/StatusTypePalette.php: those are the mistakes that only show on a
live instance, as a transition that can never pass.
"""
import json
import os
import re
import uuid

NS = uuid.UUID('6b7a1f0e-4c2d-5e8f-9a10-b2c3d4e5f601')
BEZWAAR_CASE_TYPE = 'b3c1a000-0000-4000-a000-00000000be2a'
BEROEP_CASE_TYPE = 'b3c1a000-0000-4000-a000-00000000be30'

REPO = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..', '..'))
PACKAGES = os.path.join(REPO, 'lib', 'Settings', 'packages')
PALETTE_FILE = os.path.join(REPO, 'lib', 'Service', 'StatusTypePalette.php')
ICONS_FILE = os.path.join(REPO, 'src', 'icons.js')


# The registration team keeps the Handelsregister work queue: it reads and
# updates every Handelsregister case type, beside the specialist team that
# handles it (board DqWorkQueue, "Werkvoorraad Handelsregister"). Generic
# mechanism: `handling.teams`, published onto the case schema by dossiq's
# CaseTeamAccessProjector.
QUEUE_TEAM = 'kvk-registratie'


def handling(spec):
    """The handling block: the case type's own team, plus the queue team when that is another one."""
    block = {'defaultGroup': spec['group']}
    teams = [t for t in spec.get('teams', [QUEUE_TEAM]) if t != spec['group']]
    if teams:
        block['teams'] = teams
    return block


def palette():
    """The board colour of every status name, read from StatusTypePalette::COLOURS."""
    with open(PALETTE_FILE, encoding='utf-8') as fh:
        source = fh.read()
    block = source.split('public const COLOURS = [', 1)[1].split('];', 1)[0]
    return dict(re.findall(r"'([^']+)' => '([a-z-]+)'", block))


def icons():
    """The icon names src/icons.js registers; a case type icon outside them renders blank."""
    with open(ICONS_FILE, encoding='utf-8') as fh:
        return set(re.findall(r'^import (\w+) from ', fh.read(), re.M))


def uid(*parts):
    return str(uuid.uuid5(NS, 'dossiq-handelsregister:' + ':'.join(parts)))


def status(name, description, phase=None, role=None, final=False, off=False, term=None, waiting=None, checklist=None):
    return dict(name=name, description=description, phase=phase, role=role, final=final, off=off, term=term,
                waiting=waiting, checklist=checklist or [])


def build_case_type(spec, colours):
    """Turn one compact case type spec into the package collections and its flow row."""
    key = spec['identifier']
    ct_id = uid(key, 'caseType')
    flow_id = uid(key, 'flow')
    status_ids = {}
    statuses = []
    for order, s in enumerate(spec['statuses'], start=1):
        sid = uid(key, 'status', s['name'])
        status_ids[s['name']] = sid
        row = {'id': sid}
        if s['phase']:
            row['phase'] = s['phase']
        if s['off']:
            row['offPath'] = True
        row.update({'name': s['name'], 'description': s['description'], 'order': (90 + order) if s['off'] else order,
                    'isFinal': s['final'], 'caseType': ct_id})
        if s['role']:
            row['role'] = s['role']
        if s['term']:
            row['phaseTermDays'] = s['term']
        if s['waiting']:
            row['waitingOn'] = s['waiting']
        if s['checklist']:
            row['checklist'] = [{'title': title, 'required': False} for title in s['checklist']]
        if s['name'] not in colours:
            raise SystemExit(f"{key}: status '{s['name']}' has no colour in StatusTypePalette::COLOURS")
        row['colour'] = colours[s['name']]
        statuses.append(row)

    case_type = {
        'id': ct_id,
        'identifier': key,
        'title': spec['title'],
        'shortName': spec['shortName'],
        'category': spec['category'],
        'colour': spec.get('colour', 'blue'),
        'icon': spec['icon'],
        'description': spec['description'],
        'purpose': spec['purpose'],
        'trigger': spec['trigger'],
        'subject': spec['subject'],
        'processingDeadline': spec['deadline'],
        'extensionAllowed': spec.get('extension', False),
        'suspensionAllowed': True,
        'internalOrExternal': 'extern',
        'publicationRequired': False,
        'isDraft': False,
        'confidentiality': spec.get('confidentiality', 'zaakvertrouwelijk'),
        'initialStatus': status_ids[spec['statuses'][0]['name']],
        'handling': handling(spec),
        'workflowDefinition': flow_id,
        'legalBasis': 'public_task',
        'processesPersonalData': True,
        'personalDataCategories': spec.get('personalData', ['naw']),
        'remedy': spec.get('remedy', REMEDY_NONE),
        'stepProgress': True,
    }
    case_type.update(spec.get('extra', {}))
    case_type.update(case_page(key, spec, status_ids))

    props = []
    for order, p in enumerate(spec.get('properties', []), start=1):
        row = {'id': uid(key, 'property', p['name']), 'name': p['name'], 'definition': p['definition'],
               'description': p['description'], 'propertyType': p.get('type', 'string'), 'caseType': ct_id,
               'order': order}
        for extra in ('enumValues', 'items', 'pattern', 'defaultValue', 'format', 'group', 'isRequired', 'filterable', 'minimum',
                      'sensitive'):
            if extra in p:
                row[extra] = p[extra]
        props.append(row)

    roles = [{'id': uid(key, 'role', r[0]), 'name': r[0], 'description': r[2], 'genericRole': r[1], 'caseType': ct_id}
             for r in spec['roles']]
    docs = []
    for d in spec['documents']:
        row = {'id': uid(key, 'document', d[0]), 'name': d[0], 'description': d[1], 'caseType': ct_id,
               'isRequired': d[2], 'isDraft': False, 'confidentiality': spec.get('confidentiality', 'zaakvertrouwelijk'),
               'category': d[3] if len(d) > 3 else 'Opgave'}
        docs.append(row)
    results = [{'id': uid(key, 'result', r[0]), 'name': r[0], 'description': r[1], 'archivalPeriod': r[2],
                'archivalAction': r[3], 'caseType': ct_id} for r in spec['results']]

    steps = []
    for order, st in enumerate(spec['steps'], start=1):
        steps.append({'id': uid(key, 'step', st[0]), 'title': st[0], 'order': order, 'isRequired': True,
                      'description': st[2], 'status': status_ids[st[1]]})
    transitions = []
    for t in spec['transitions']:
        frm, to, nl, en = t[0], t[1], t[2], t[3]
        guards = t[4] if len(t) > 4 else []
        actions = t[5] if len(t) > 5 else []
        check_references(key, nl, guards, actions, props, docs, roles)
        froms = frm if isinstance(frm, list) else [frm]
        for f in froms:
            transitions.append({'id': uid(key, 'transition', f, to, nl), 'label': {'nl': nl, 'en': en}, 'guards': guards,
                                'fromStatus': status_ids[f], 'toStatus': status_ids[to], 'automaticActions': actions})
    flow = {
        'id': flow_id,
        'title': spec['title'],
        'description': spec['flowDescription'],
        'version': 1,
        'isActive': True,
        'isDraft': False,
        'steps': json.dumps(steps, ensure_ascii=False),
        'transitions': json.dumps(transitions, ensure_ascii=False),
        'caseType': ct_id,
        'lifecycleStatus': 'published',
    }
    return {'caseType': case_type, 'propertyDefinitions': props, 'statusTypes': statuses, 'roleTypes': roles,
            'documentTypes': docs, 'resultTypes': results}, flow


def case_page(key, spec, status_ids):
    """The case page keys of a case type: its transition buttons, header row, primary button and tabs.

    A button is (id, label, target status name, reason label or None, icon or None). Its `to` is the target's status id,
    so the case page offers it whenever a move into that status is open; a reason label asks for a required reason first.
    """
    page = {}
    buttons = spec.get('buttons', [])
    targets = {t[1] for t in spec['transitions']}
    if buttons:
        page['transitionActions'] = []
        for button_id, label, target, reason, icon in buttons:
            if target not in status_ids or target not in targets:
                raise SystemExit(f"{key}: button '{button_id}' leads to '{target}', which no transition reaches")
            row = {'id': button_id, 'label': label, 'to': status_ids[target]}
            if reason:
                row['reason'] = {'label': reason, 'required': True}
            if icon:
                row['icon'] = icon
            page['transitionActions'].append(row)
    ids = {b[0] for b in buttons}
    for button_id in spec.get('header', []) + ([spec['primary']] if spec.get('primary') else []):
        if button_id not in ids:
            raise SystemExit(f"{key}: header names '{button_id}', which is not one of its buttons")
    if spec.get('header'):
        page['headerActions'] = list(spec['header'])
    if spec.get('primary'):
        page['primaryAction'] = spec['primary']
    if spec.get('tabs'):
        page['tabs'] = list(spec['tabs'])
    return page


# The tabs a registration case shows: the boards draw overview, files, tasks and history.
REGISTRATION_TABS = ('overview', 'case-files', 'case-tasks-card', 'case-timeline-panel')


def registration_buttons(done, confirm_label):
    """The header of a registration case: ask for a supplement, refuse, and confirm the registration as primary."""
    return {
        'buttons': [('ask-supplement', 'Aanvulling vragen', 'Wacht op aanvulling', 'Welke aanvulling is nodig?', None),
                    ('refuse', 'Weigeren (Hrb 5)', 'Geweigerd', 'Grond voor weigering', None),
                    ('confirm-registration', confirm_label, done, None, 'Check')],
        'header': ['ask-supplement', 'refuse'],
        'primary': 'confirm-registration',
        'tabs': list(REGISTRATION_TABS),
    }


# Date fields every case carries itself, so a guard may name them next to the case type's own properties.
CASE_FIELDS = {'deadline', 'deadlineOpensAt', 'startDate'}


def check_references(key, label, guards, actions, props, docs, roles):
    """Refuse a guard or action that names something this case type does not carry."""
    names = {'field': {p['name'] for p in props} | CASE_FIELDS, 'documentType': {d['name'] for d in docs},
             'roleName': {r['name'] for r in roles}}
    for entry in guards + actions:
        for field, known in names.items():
            if field in entry and entry[field] not in known:
                raise SystemExit(f"{key}: transition '{label}' names {field} '{entry[field]}', which the case type does not carry")


def write_package(manifest, specs):
    colours = palette()
    known_icons = icons()
    for spec in specs:
        if spec['icon'] not in known_icons:
            raise SystemExit(f"{spec['identifier']}: icon '{spec['icon']}' is not registered in src/icons.js")
    out = os.path.join(PACKAGES, manifest['id'])
    os.makedirs(os.path.join(out, 'flows'), exist_ok=True)
    collections = {k: [] for k in ('caseType', 'propertyDefinitions', 'statusTypes', 'roleTypes', 'documentTypes', 'resultTypes')}
    for spec in specs:
        parts, flow = build_case_type(spec, colours)
        for k, v in parts.items():
            if isinstance(v, list):
                collections[k].extend(v)
            else:
                collections[k].append(v)
        dump(os.path.join(out, 'flows', spec['identifier'] + '.json'), flow)
    dump(os.path.join(out, 'case-type.json'), collections)
    dump(os.path.join(out, 'package.json'), manifest)


def dump(path, value):
    with open(path, 'w', encoding='utf-8') as fh:
        json.dump(value, fh, ensure_ascii=False, indent=2)
        fh.write('\n')


def manifest(package_id, title, summary, description):
    return {'id': package_id, 'title': title, 'summary': summary, 'version': '1.0.0', 'requires': [],
            'parts': ['case-type', 'flows'], 'install': 'on-request', 'description': description}


# Shared building blocks.

def fee_property(amount='85.15', name='inschrijfvergoeding', definition='Inschrijfvergoeding',
                 description='De vergoeding in euro voor een nieuwe inschrijving. De factuur volgt na de inschrijving.'):
    return {'name': name, 'definition': definition, 'type': 'number', 'defaultValue': amount, 'minimum': 0,
            'group': 'Kosten', 'description': description}


def date_property(name, definition, description, group=None):
    row = {'name': name, 'definition': definition, 'type': 'date', 'description': description}
    if group:
        row['group'] = group
    return row


# The visiting address as the entrepreneur gives it; the address cards look it up in the BAG and the KVK register.
BEZOEKADRES = [
    {'name': 'bezoekadresStraat', 'definition': 'Straat bezoekadres', 'group': 'Bezoekadres',
     'description': 'De straat van het bezoekadres van de onderneming.'},
    {'name': 'bezoekadresHuisnummer', 'definition': 'Huisnummer bezoekadres', 'pattern': '^[0-9]{1,5}$', 'group': 'Bezoekadres',
     'description': 'Het huisnummer van het bezoekadres, zonder letter of toevoeging.'},
    {'name': 'bezoekadresPostcode', 'definition': 'Postcode bezoekadres', 'pattern': '^[1-9][0-9]{3}[A-Z]{2}$',
     'group': 'Bezoekadres', 'description': 'De postcode van het bezoekadres, vier cijfers en twee hoofdletters zonder spatie.'},
    {'name': 'bezoekadresPlaats', 'definition': 'Plaats bezoekadres', 'group': 'Bezoekadres',
     'description': 'De woonplaats van het bezoekadres.'},
]


def address_lookup_sections():
    """Two overview cards that look the visiting address up: in the BAG, and in the KVK register for other branches there."""
    match_bag = {'postcode': 'bezoekadresPostcode', 'huisnummer': 'bezoekadresHuisnummer'}
    match_kvk = {'_element[adressen][postcode]': 'bezoekadresPostcode',
                 '_element[adressen][huisnummer]': 'bezoekadresHuisnummer'}
    return [
        {'id': 'adres-bag', 'title': {'nl': 'Adres in de BAG', 'en': 'Address in the BAG'},
         'intro': {'nl': 'Het bezoekadres van de opgave, opgezocht in de Basisregistratie Adressen en Gebouwen.',
                   'en': 'The visiting address of the filing, looked up in the Basisregistratie Adressen en Gebouwen.'},
         'lookup': {'register': 'bag', 'schema': 'nummeraanduiding', 'match': match_bag, 'limit': 5,
                    'label': {'nl': 'Adres', 'en': 'Address'},
                    'value': '{openbareRuimteNaam} {huisnummer}{huisletter}, {postcode} {woonplaatsNaam}',
                    'found': {'nl': 'Bestaat', 'en': 'Exists'},
                    'notFoundPill': {'nl': 'Niet gevonden', 'en': 'Not found'},
                    'notFound': {'nl': 'Dit adres staat niet in de BAG. Vraag de ondernemer om het adres te controleren.',
                                 'en': 'This address is not in the BAG. Ask the entrepreneur to check the address.'},
                    'unknown': {'nl': 'Vul postcode en huisnummer van het bezoekadres in om het adres te controleren.',
                                'en': 'Fill in the postcode and house number of the visiting address to check it.'}}},
        {'id': 'adres-andere-inschrijvingen', 'title': {'nl': 'Andere inschrijvingen op dit adres',
                                                        'en': 'Other registrations at this address'},
         'lookup': {'register': 'kvk', 'schema': 'vestiging', 'match': match_kvk, 'limit': 10,
                    'label': '{eersteHandelsnaam}',
                    'value': {'nl': 'KVK {kvkNummer}, vestiging {vestigingsnummer}',
                              'en': 'KVK {kvkNummer}, branch {vestigingsnummer}'},
                    'notFound': {'nl': 'Op dit adres staat geen andere vestiging ingeschreven.',
                                 'en': 'No other branch is registered at this address.'},
                    'unknown': {'nl': 'Vul postcode en huisnummer van het bezoekadres in.',
                                'en': 'Fill in the postcode and house number of the visiting address.'}}},
    ]


KVK_NUMBER = {'name': 'kvkNummer', 'definition': 'KVK-nummer', 'pattern': '^[0-9]{8}$', 'filterable': True,
              'group': 'Onderneming', 'description': 'Het KVK-nummer van de onderneming of rechtspersoon, acht cijfers.'}
VESTIGINGSNUMMER = {'name': 'vestigingsnummer', 'definition': 'Vestigingsnummer', 'pattern': '^[0-9]{12}$',
                    'group': 'Onderneming', 'description': 'Het vestigingsnummer, twaalf cijfers.'}
HANDELSNAAM = {'name': 'handelsnaam', 'definition': 'Handelsnaam', 'filterable': True, 'group': 'Onderneming',
               'description': 'De naam waaronder de onderneming handelt.'}
# Every name the business trades under, the first trade name included: a list, one name per entry.
HANDELSNAMEN = {'name': 'handelsnamen', 'definition': 'Handelsnamen', 'type': 'array', 'items': {'type': 'string'},
                'group': 'Onderneming',
                'description': 'Alle namen waaronder de onderneming handelt, ook de handelsnaam hierboven. Eén naam per regel.'}
# The SBI activity codes as a code list: the answer is one or more entries of SBI_CODES, the main activity first.
SBI_CODES = ['10711 Brood- en banketbakkerijen', '47241 Winkels in brood en banketbakkerswerk',
             '47819 Markthandel in overige voedings- en genotmiddelen', '56101 Restaurants', '56102 Fastfoodrestaurants',
             '43999 Gespecialiseerde bouw', '46900 Niet-gespecialiseerde groothandel', '69102 Notariaat',
             '70221 Organisatieadviesbureaus', '81301 Hoveniers', '94991 Ideële organisaties']
SBI_ACTIVITEITEN = {'name': 'sbiActiviteiten', 'definition': 'Activiteiten (SBI)', 'type': 'array',
                    'items': {'type': 'string', 'enum': SBI_CODES}, 'filterable': True, 'group': 'Onderneming',
                    'description': 'De SBI-codes van wat de onderneming doet, de hoofdactiviteit eerst.'}
DATUM_INGANG = date_property('datumIngang', 'Datum ingang', 'De datum waarop het feit ingaat. Die kan in de toekomst liggen.',
                             'Registratie')
DATUM_INSCHRIJVING = date_property('datumInschrijving', 'Datum inschrijving',
                                   'De datum waarop het feit in het Handelsregister staat. Vanaf die datum kan iedereen zich erop beroepen.',
                                   'Registratie')
RECHTSVORM = {'name': 'rechtsvorm', 'definition': 'Rechtsvorm', 'filterable': True, 'group': 'Onderneming',
              'enumValues': ['eenmanszaak', 'vennootschap onder firma', 'maatschap', 'commanditaire vennootschap',
                             'besloten vennootschap', 'naamloze vennootschap', 'stichting', 'vereniging',
                             'vereniging van eigenaars', 'coöperatie', 'buitenlandse rechtspersoon'],
              'description': 'De rechtsvorm zoals die in het Handelsregister komt.'}
KANAAL = {'name': 'indieningswijze', 'definition': 'Ingediend via', 'group': 'Registratie',
          'enumValues': ['online', 'afspraak op kantoor', 'notaris', 'post', 'Digimelding', 'griffie'],
          'description': 'Hoe de opgave of melding binnenkwam.'}
REFUSAL_GROUND = {'name': 'weigeringsgrond', 'definition': 'Weigeringsgrond', 'group': 'Besluit',
                  'enumValues': ['indiener niet bevoegd', 'in strijd met de wet of openbare orde', 'onvolledig of tegenstrijdig',
                                 'in strijd met een ander basisregister', 'gerede twijfel'],
                  'description': 'Waarom de opgave is geweigerd (Handelsregisterbesluit 2008, artikel 5).'}
ID_CHECK = date_property('datumIdentiteitscontrole', 'Datum identiteitscontrole',
                         'De dag waarop de medewerker het identiteitsbewijs heeft gecontroleerd.', 'Registratie')
UBO_DATE = date_property('datumUboRegistratie', 'Datum UBO-registratie',
                         'De dag waarop de uiteindelijk belanghebbenden zijn vastgelegd.', 'Registratie')

R_HANDLER = ('Registratiemedewerker', 'handler', 'De medewerker die de opgave controleert en verwerkt.')
R_LEGAL = ('Juridisch medewerker', 'decision_maker', 'Neemt het besluit bij een weigering of een ambtshalve besluit.')
R_LEAD = ('Teamleider', 'coordinator', 'Kijkt mee bij een weigering en bij escalaties.')
R_NOTARY = ('Notaris', 'gemachtigde', 'De notaris die de opgave namens de rechtspersoon indient.')
R_CONTACT = ('Contactpersoon', 'contact', 'De persoon met wie de medewerker contact houdt over de opgave.')
R_ENTREPRENEUR = ('Ondernemer', 'initiator', 'De ondernemer die de opgave doet.')
R_DIRECTOR = ('Bestuurder', 'initiator', 'De bestuurder die de opgave namens de rechtspersoon doet.')

REMEDY_BEZWAAR = {'enabled': True, 'kind': 'bezwaar', 'termDays': 42, 'body': 'de Kamer van Koophandel',
                  'caseType': BEZWAAR_CASE_TYPE, 'id': 'objection', 'label': 'Bezwaar registreren',
                  'description': 'Pas na een bekendgemaakt besluit. Maakt een bezwaarzaak die aan deze zaak hangt.'}
REMEDY_BEROEP_CBB = {'enabled': True, 'kind': 'beroep', 'termDays': 42,
                     'body': 'het College van Beroep voor het bedrijfsleven', 'caseType': BEROEP_CASE_TYPE,
                     'id': 'objection', 'label': 'Beroep registreren',
                     'description': 'Pas na de bekendgemaakte beschikking. Maakt een beroepszaak die aan deze zaak hangt.'}
REMEDY_NONE = {'enabled': False}

DOC_CONFIRMATION = ('Bevestiging', 'De brief of e-mail waarmee de indiener hoort wat er is ingeschreven.', False, 'Uitgaand')
DOC_REFUSAL = ('Weigeringsbesluit', 'Het besluit waarin staat waarom de opgave is geweigerd, met de bezwaarclausule.', False, 'Besluit')
DOC_ID = ('Identiteitsbewijs', 'De controle van een geldig identiteitsbewijs.', True, 'Identiteit')
DOC_SUPPLEMENT = ('Aanvulling', 'Gegevens of stukken die de indiener op ons verzoek nastuurt.', False, 'Opgave')

RESULT_REFUSED = ('Geweigerd', 'De opgave is geweigerd. Er staat bezwaar open.', 'P10Y', 'vernietigen')
RESULT_WITHDRAWN = ('Ingetrokken', 'De indiener heeft de opgave ingetrokken.', 'P2Y', 'vernietigen')


def registration_statuses(done='Afgehandeld', done_description='De opgave is verwerkt en de indiener heeft een bevestiging.',
                          counter=False, check_items=None):
    """The generic opgave lifecycle: received, checked, assessed, then registered or refused."""
    rows = [status('Ontvangen', 'De opgave is binnengekomen.', 'Ontvangst', 'intake')]
    if counter:
        # A wait on the applicant is a side status: off the main path, so the
        # step count follows the board's steps (stap 4 van 5).
        rows += [status('Afspraak gepland', 'De indiener heeft een afspraak op een KVK-kantoor.', 'Ontvangst', 'in-progress',
                        waiting='applicant', off=True),
                 status('Identiteit vastgesteld', 'De medewerker heeft aan de balie de identiteit van de indieners gecontroleerd.',
                        'Controle', 'in-progress')]
    rows += [status('In behandeling', 'We controleren of de indiener bevoegd is en of de opgave juist is.', 'Controle',
                    'in-progress', checklist=check_items or ['Bevoegdheid van de indiener controleren',
                                                              'Gegevens vergelijken met BRP en BAG']),
             status('Wacht op aanvulling', 'We hebben om aanvullende gegevens of stukken gevraagd. De termijn staat stil.',
                    'Controle', 'pending-info', term=14, waiting='applicant', off=True),
             status('Beoordeling', 'De opgave is gecontroleerd. De medewerker schrijft in of bereidt een weigering voor.',
                    'Beoordeling', 'review'),
             status(done, done_description, None, 'closed', final=True),
             status('Geweigerd', 'De opgave is geweigerd. De indiener kan bezwaar maken.', None, 'closed', final=True, off=True),
             status('Ingetrokken', 'De indiener heeft de opgave ingetrokken.', None, 'closed', final=True, off=True)]
    return rows


def registration_transitions(done='Afgehandeld', done_label='Inschrijven', done_en='Register', done_fields=('datumInschrijving',),
                             done_documents=(), counter=False, notify_role='Ondernemer',
                             notify_message='Uw opgave is verwerkt. U krijgt een bevestiging.', done_actions=()):
    t = []
    if counter:
        t += [('Ontvangen', 'Afspraak gepland', 'Afspraak inplannen', 'Schedule the appointment'),
              ('Afspraak gepland', 'Identiteit vastgesteld', 'Identiteit vastgesteld', 'Identity established',
               [{'type': 'requiredField', 'field': 'datumIdentiteitscontrole'}]),
              ('Identiteit vastgesteld', 'In behandeling', 'Opgave controleren', 'Check the filing')]
    else:
        t += [('Ontvangen', 'In behandeling', 'In behandeling nemen', 'Start handling')]
    guards = [{'type': 'requiredField', 'field': f} for f in done_fields]
    guards += [{'type': 'requiredDocument', 'documentType': d} for d in done_documents]
    t += [('In behandeling', 'Wacht op aanvulling', 'Aanvulling vragen', 'Ask for more information'),
          ('Wacht op aanvulling', 'In behandeling', 'Aanvulling ontvangen', 'Information received'),
          ('In behandeling', 'Beoordeling', 'Controle afronden', 'Finish the check'),
          ('Beoordeling', done, done_label, done_en, guards,
           [{'type': 'notify', 'roleName': notify_role, 'message': notify_message}, *done_actions]),
          ('Beoordeling', 'Wacht op aanvulling', 'Aanvulling vragen', 'Ask for more information'),
          ('Beoordeling', 'Geweigerd', 'Weigeren', 'Refuse',
           [{'type': 'requiredField', 'field': 'weigeringsgrond'},
            {'type': 'requiredDocument', 'documentType': 'Weigeringsbesluit'}]),
          (['Ontvangen', 'In behandeling', 'Wacht op aanvulling'] + (['Afspraak gepland'] if counter else []),
           'Ingetrokken', 'Intrekken', 'Withdraw')]
    return t


# Finishing a registration puts the business in the organisation register (KVK movie step 3f): an upsert of the
# dossiq kvkCompany object matched by its KVK number, from the case's answers (generic `writeObject` action).
WRITE_ORGANISATION = {
    'type': 'writeObject', 'register': 'dossiq', 'schema': 'kvkCompany', 'operation': 'upsert',
    'match': {'kvkNumber': '{{answers.kvkNummer}}'},
    'fields': {'kvkNumber': '{{answers.kvkNummer}}', 'tradeName': '{{answers.handelsnaam}}',
               'legalForm': '{{answers.rechtsvorm}}', 'registeredOn': '{{answers.datumInschrijving}}',
               'legalStatus': 'Actief'},
}


def registration_steps(done, counter=False, closing='Afronding'):
    """The steps the boards draw: five for a counter registration, four otherwise. The last step names the closing status."""
    s = [('Ontvangst', 'Ontvangen', 'Leg vast wie de opgave doet, via welk kanaal en voor welke onderneming.')]
    if counter:
        s += [('Controle identiteit', 'Afspraak gepland',
               'Plan de afspraak op kantoor en controleer daar het identiteitsbewijs van iedere indiener.'),
              ('Beoordeling', 'In behandeling', 'Controleer of de indiener bevoegd is en of de gegevens kloppen met BRP en BAG.'),
              ('Inschrijving', 'Beoordeling', 'Schrijf in en reik het KVK-nummer uit, of bereid een weigering voor.'),
              ('Bevestiging', done, 'Stuur de bevestiging en de factuur. KVK geeft de inschrijving door aan de Belastingdienst.')]
        return s
    s += [('Controle bevoegdheid', 'In behandeling', 'Controleer of de indiener bevoegd is en of de gegevens kloppen met BRP en BAG.'),
          ('Beoordeling', 'Beoordeling', 'Verwerk de opgave, of bereid een weigering voor. Laat de indiener eerst aanvullen.'),
          (closing, done, 'De indiener krijgt een bevestiging.')]
    return s
