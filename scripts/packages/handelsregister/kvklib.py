"""Shared builders for the Handelsregister case-type packages (generator, not shipped)."""
import json
import os
import uuid

NS = uuid.UUID('6b7a1f0e-4c2d-5e8f-9a10-b2c3d4e5f601')
BEZWAAR_CASE_TYPE = 'b3c1a000-0000-4000-a000-00000000be2a'
BEROEP_CASE_TYPE = 'b3c1a000-0000-4000-a000-00000000be30'

PALETTE = {
    'Ontvangen': 'blue', 'Aanvraag ontvangen': 'blue', 'Voorbereiding': 'blue',
    'In behandeling': 'purple', 'Beoordeling': 'purple', 'Identiteit vastgesteld': 'purple', 'Onderzoek': 'purple',
    'Wacht op aanvulling': 'orange', 'Besluit': 'teal', 'Afgehandeld': 'green', 'Betaald': 'green',
    'Ingetrokken': 'grey', 'Afgewezen': 'red',
    # Added to StatusTypePalette by these packages.
    'Afspraak gepland': 'orange', 'Geweigerd': 'red', 'In onderzoek': 'purple', 'Voornemen verzonden': 'orange',
    'Geselecteerd': 'blue', 'Wacht op deponering': 'blue', 'Te laat': 'red', 'Overgedragen': 'grey',
    'Besteld': 'blue', 'Geleverd': 'green', 'Uitgegeven': 'green',
}


def uid(*parts):
    return str(uuid.uuid5(NS, 'dossiq-handelsregister:' + ':'.join(parts)))


def status(name, description, phase=None, role=None, final=False, off=False, term=None, public=None):
    return dict(name=name, description=description, phase=phase, role=role, final=final, off=off, term=term, public=public)


def build_case_type(spec):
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
        if s['public']:
            row['publicLabel'] = s['public']
        row['colour'] = PALETTE[s['name']]
        statuses.append(row)

    case_type = {
        'id': ct_id,
        'identifier': key,
        'title': spec['title'],
        'shortName': spec['shortName'],
        'category': 'Handelsregister',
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
        'handling': {'defaultGroup': spec['group']},
        'workflowDefinition': flow_id,
        'legalBasis': spec['legalBasis'],
        'processesPersonalData': True,
        'personalDataCategories': spec.get('personalData', ['naw']),
    }
    if 'remedy' in spec:
        case_type['remedy'] = spec['remedy']
    if 'obligationKinds' in spec:
        case_type['obligationKinds'] = spec['obligationKinds']
    if 'extensionPeriod' in spec:
        case_type['extensionPeriod'] = spec['extensionPeriod']

    props = []
    for order, p in enumerate(spec.get('properties', []), start=1):
        row = {'id': uid(key, 'property', p['name']), 'name': p['name'], 'definition': p['definition'],
               'description': p['description'], 'propertyType': p.get('type', 'string'), 'caseType': ct_id,
               'order': order}
        for extra in ('enumValues', 'pattern', 'defaultValue', 'format', 'group', 'isRequired', 'filterable', 'minimum'):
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


def write_package(root, manifest, specs):
    out = os.path.join(root, manifest['id'])
    os.makedirs(os.path.join(out, 'flows'), exist_ok=True)
    collections = {k: [] for k in ('caseType', 'propertyDefinitions', 'statusTypes', 'roleTypes', 'documentTypes', 'resultTypes')}
    for spec in specs:
        parts, flow = build_case_type(spec)
        for k, v in parts.items():
            if isinstance(v, list):
                collections[k].extend(v)
            else:
                collections[k].append(v)
        with open(os.path.join(out, 'flows', spec['identifier'] + '.json'), 'w', encoding='utf-8') as fh:
            json.dump(flow, fh, ensure_ascii=False, indent=2)
            fh.write('\n')
    with open(os.path.join(out, 'case-type.json'), 'w', encoding='utf-8') as fh:
        json.dump(collections, fh, ensure_ascii=False, indent=2)
        fh.write('\n')
    with open(os.path.join(out, 'package.json'), 'w', encoding='utf-8') as fh:
        json.dump(manifest, fh, ensure_ascii=False, indent=2)
        fh.write('\n')


# Shared building blocks.

def fee_property(amount='85.15'):
    return {'name': 'inschrijfvergoeding', 'definition': 'Inschrijfvergoeding', 'type': 'number', 'defaultValue': amount,
            'minimum': 0, 'group': 'Kosten',
            'description': 'De vergoeding in euro voor een nieuwe inschrijving. De factuur volgt na de inschrijving.'}


KVK_NUMBER = {'name': 'kvkNummer', 'definition': 'KVK-nummer', 'pattern': '^[0-9]{8}$', 'filterable': True,
              'description': 'Het KVK-nummer van de onderneming of rechtspersoon, acht cijfers.'}
VESTIGINGSNUMMER = {'name': 'vestigingsnummer', 'definition': 'Vestigingsnummer', 'pattern': '^[0-9]{12}$',
                    'description': 'Het vestigingsnummer, twaalf cijfers.'}
HANDELSNAAM = {'name': 'handelsnaam', 'definition': 'Handelsnaam', 'filterable': True,
               'description': 'De naam waaronder de onderneming handelt.'}
DATUM_INGANG = {'name': 'datumIngang', 'definition': 'Datum ingang', 'type': 'date',
                'description': 'De datum waarop het feit ingaat. Die kan in de toekomst liggen.'}
DATUM_INSCHRIJVING = {'name': 'datumInschrijving', 'definition': 'Datum inschrijving', 'type': 'date',
                      'description': 'De datum waarop het feit in het Handelsregister staat. Pas vanaf die datum kan iemand zich er tegenover derden op beroepen.'}
RECHTSVORM = {'name': 'rechtsvorm', 'definition': 'Rechtsvorm', 'type': 'string', 'filterable': True,
              'enumValues': ['eenmanszaak', 'vennootschap onder firma', 'maatschap', 'commanditaire vennootschap',
                             'besloten vennootschap', 'naamloze vennootschap', 'stichting', 'vereniging',
                             'vereniging van eigenaars', 'coöperatie', 'buitenlandse rechtspersoon'],
              'description': 'De rechtsvorm zoals die in het Handelsregister komt.'}
KANAAL = {'name': 'indieningswijze', 'definition': 'Ingediend via', 'type': 'string',
          'enumValues': ['online', 'afspraak op kantoor', 'notaris', 'post'],
          'description': 'Hoe de opgave binnenkwam.'}
REFUSAL_GROUND = {'name': 'weigeringsgrond', 'definition': 'Weigeringsgrond', 'type': 'string',
                  'enumValues': ['indiener niet bevoegd', 'in strijd met de wet of openbare orde', 'onvolledig of tegenstrijdig',
                                 'in strijd met een ander basisregister', 'gerede twijfel'],
                  'description': 'Waarom de opgave is geweigerd (Handelsregisterbesluit 2008, artikel 5).'}

R_HANDLER = ('Registratiemedewerker', 'handler', 'De medewerker die de opgave controleert en verwerkt.')
R_LEGAL = ('Juridisch medewerker', 'decision_maker', 'Neemt het besluit bij een weigering of een ambtshalve besluit.')
R_LEAD = ('Teamleider', 'coordinator', 'Kijkt mee bij een weigering (vier ogen) en bij escalaties.')
R_NOTARY = ('Notaris', 'gemachtigde', 'De notaris die de opgave namens de rechtspersoon indient.')
R_CONTACT = ('Contactpersoon', 'contact', 'De persoon met wie de medewerker contact houdt over de opgave.')

REMEDY_BEZWAAR = {'enabled': True, 'kind': 'bezwaar', 'termDays': 42, 'body': 'de Kamer van Koophandel',
                  'caseType': BEZWAAR_CASE_TYPE}

DOC_CONFIRMATION = ('Bevestiging', 'De brief of e-mail waarmee de indiener hoort wat er is ingeschreven.', False, 'Uitgaand')
DOC_REFUSAL = ('Weigeringsbesluit', 'Het besluit waarin staat waarom de opgave is geweigerd, met de bezwaarclausule.', False, 'Besluit')
DOC_ID = ('Identiteitsbewijs', 'Een kopie of controle van een geldig identiteitsbewijs.', True, 'Identiteit')
DOC_SUPPLEMENT = ('Aanvulling', 'Gegevens of stukken die de indiener op ons verzoek nastuurt.', False, 'Opgave')

RESULT_REFUSED = ('Geweigerd', 'De opgave is geweigerd. Er staat bezwaar open.', 'P10Y', 'vernietigen')
RESULT_WITHDRAWN = ('Ingetrokken', 'De indiener heeft de opgave ingetrokken.', 'P2Y', 'vernietigen')


def registration_statuses(counter=False):
    rows = [status('Ontvangen', 'De opgave is binnengekomen.', 'Ontvangst', 'intake')]
    if counter:
        rows += [status('Afspraak gepland', 'De indiener heeft een afspraak op een KVK-kantoor.', 'Ontvangst', None),
                 status('Identiteit vastgesteld', 'De medewerker heeft aan de balie de identiteit van de indieners gecontroleerd.', 'Controle', None)]
    rows += [status('In behandeling', 'We controleren of de indiener bevoegd is en of de opgave juist is.', 'Controle', 'in-progress'),
             status('Wacht op aanvulling', 'We hebben om aanvullende gegevens of stukken gevraagd. De termijn staat stil.', 'Controle', 'pending-info', term=14),
             status('Beoordeling', 'De opgave is gecontroleerd. De medewerker schrijft in of bereidt een weigering voor.', 'Beoordeling', 'review'),
             status('Afgehandeld', 'De opgave is verwerkt en de indiener heeft een bevestiging.', None, 'closed', final=True),
             status('Geweigerd', 'De opgave is geweigerd. De indiener kan bezwaar maken.', None, None, final=True, off=True),
             status('Ingetrokken', 'De indiener heeft de opgave ingetrokken.', None, None, final=True, off=True)]
    return rows


def registration_transitions(done_label, done_en, done_checklist, counter=False, notify_role='Ondernemer'):
    t = []
    if counter:
        t += [('Ontvangen', 'Afspraak gepland', 'Afspraak inplannen', 'Schedule the appointment'),
              ('Afspraak gepland', 'Identiteit vastgesteld', 'Identiteit vaststellen', 'Establish identity',
               [{'type': 'checklist', 'requiredItems': ['Geldig identiteitsbewijs van iedere indiener gecontroleerd'],
                 'message': 'Controleer eerst het identiteitsbewijs van iedere indiener.'}]),
              ('Identiteit vastgesteld', 'In behandeling', 'Opgave controleren', 'Check the filing')]
    t += [('Ontvangen', 'In behandeling', 'In behandeling nemen', 'Start handling'),
          ('In behandeling', 'Wacht op aanvulling', 'Aanvulling vragen', 'Ask for more information'),
          ('Wacht op aanvulling', 'In behandeling', 'Aanvulling ontvangen', 'Information received'),
          ('In behandeling', 'Beoordeling', 'Controle afronden', 'Finish the check',
           [{'type': 'checklist', 'requiredItems': ['Indiener is bevoegd', 'Gegevens kloppen met BRP en BAG'],
             'message': 'Rond eerst de controle op bevoegdheid en juistheid af.'}]),
          ('Beoordeling', 'Afgehandeld', done_label, done_en,
           [{'type': 'checklist', 'requiredItems': done_checklist, 'message': 'Rond eerst de inschrijving af.'}],
           [{'type': 'notify', 'roleName': notify_role, 'message': 'Uw opgave is verwerkt. U krijgt een bevestiging.'}]),
          ('Beoordeling', 'Wacht op aanvulling', 'Aanvulling vragen', 'Ask for more information'),
          ('Beoordeling', 'Geweigerd', 'Weigeren', 'Refuse',
           [{'type': 'requiredField', 'field': 'weigeringsgrond'},
            {'type': 'requiredDocument', 'documentType': 'Weigeringsbesluit'}]),
          (['Ontvangen', 'In behandeling', 'Wacht op aanvulling'] + (['Afspraak gepland'] if counter else []),
           'Ingetrokken', 'Intrekken', 'Withdraw')]
    return t


def registration_steps(counter=False):
    s = [('Opgave registreren', 'Ontvangen', 'Leg vast wie de opgave doet, via welk kanaal en voor welke onderneming.')]
    if counter:
        s += [('Afspraak plannen', 'Afspraak gepland', 'Plan de afspraak op kantoor. Dat kan tot acht weken vooruit.'),
              ('Identiteit vaststellen', 'Identiteit vastgesteld', 'Controleer aan de balie het identiteitsbewijs van iedere indiener.')]
    s += [('Bevoegdheid en juistheid controleren', 'In behandeling', 'Controleer of de indiener bevoegd is en of de gegevens kloppen met BRP en BAG.'),
          ('Inschrijven of weigeren', 'Beoordeling', 'Schrijf de gegevens in, of bereid een weigering voor. Laat de indiener eerst aanvullen.')]
    return s
