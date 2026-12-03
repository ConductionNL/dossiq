"""Writes lib/Settings/packages/handelsregister-inschrijving: the first registration in the Handelsregister.

Run: python3 scripts/packages/handelsregister/inschrijving.py
"""
from kvklib import (BEZOEKADRES, DATUM_INGANG, DATUM_INSCHRIJVING, DOC_CONFIRMATION, DOC_ID, DOC_REFUSAL, DOC_SUPPLEMENT, HANDELSNAAM,
                    HANDELSNAMEN, ID_CHECK, KANAAL, KVK_NUMBER, R_CONTACT, R_DIRECTOR, R_ENTREPRENEUR, R_HANDLER, R_LEAD,
                    R_LEGAL, R_NOTARY, RECHTSVORM, REFUSAL_GROUND, REMEDY_BEZWAAR, RESULT_REFUSED, RESULT_WITHDRAWN,
                    SBI_ACTIVITEITEN, UBO_DATE, VESTIGINGSNUMMER, WRITE_ORGANISATION, address_lookup_sections, date_property,
                    fee_property, manifest,
                    registration_buttons, registration_statuses, registration_steps, registration_transitions,
                    write_package)

CATEGORY = 'Inschrijven'
GROUP = 'kvk-registratie'
DONE = 'Ingeschreven'
DONE_DESCRIPTION = 'De onderneming staat in het Handelsregister. De indiener heeft het KVK-nummer en een bevestiging.'
RESULT_REGISTERED = ('Ingeschreven', 'De onderneming is ingeschreven en heeft een KVK-nummer.', 'P10Y', 'vernietigen')


def common_properties(*extra):
    return [KVK_NUMBER, VESTIGINGSNUMMER, HANDELSNAAM, HANDELSNAMEN, RECHTSVORM, SBI_ACTIVITEITEN, KANAAL, DATUM_INGANG,
            DATUM_INSCHRIJVING, *extra, fee_property(), REFUSAL_GROUND]


EENMANSZAAK = {
    'identifier': 'kvk-inschrijving-eenmanszaak',
    'title': 'Inschrijving eenmanszaak',
    'shortName': 'Eenmanszaak',
    'category': CATEGORY,
    'colour': 'blue',
    'icon': 'StoreOutline',
    'group': GROUP,
    'description': 'Een ondernemer schrijft een eenmanszaak in. Na het online formulier komt de ondernemer naar een KVK-kantoor, '
                   'waar de medewerker het identiteitsbewijs controleert en de onderneming inschrijft.',
    'purpose': 'De eenmanszaak staat juist en op tijd in het Handelsregister, met een KVK-nummer en een vestigingsnummer.',
    'trigger': 'Een ingevuld inschrijfformulier en een geboekte afspraak op kantoor.',
    'subject': 'Inschrijving van een eenmanszaak',
    'deadline': 'P8W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave, afspraak op kantoor, identiteitscontrole, controle en inschrijving of weigering.',
    'extra': {
        'deadlineRule': {
            'opensAt': {'anchor': 'datumIngang', 'offset': '-P7D', 'label': 'Een week voor de start (Hrw 20)'},
            'terms': [{'anchor': 'datumIngang', 'offset': 'P7D', 'label': 'Uiterlijk een week na de start (Hrw 20)'}],
        },
        # The address check of the counter (board DqCaseSoleProprietorship): the BAG, and who else is registered there.
        'overviewSections': address_lookup_sections(),
    },
    'properties': common_properties(
        {'name': 'activiteiten', 'definition': 'Activiteiten', 'group': 'Onderneming',
         'description': 'Wat de onderneming doet, in de woorden van de ondernemer.'},
        date_property('datumAfspraak', 'Datum afspraak', 'De dag van de afspraak op het KVK-kantoor.', 'Registratie'),
        ID_CHECK,
        {'name': 'bezoekadresAfschermen', 'definition': 'Bezoekadres afschermen', 'group': 'Onderneming',
         'enumValues': ['ja', 'nee'], 'description': 'De ondernemer vraagt bij de inschrijving om het bezoekadres af te schermen.'},
        *BEZOEKADRES,
    ),
    'roles': [R_ENTREPRENEUR, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Inschrijfformulier', 'Het online inschrijfformulier dat de ondernemer vooraf invult.', True),
                  DOC_ID, DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [RESULT_REGISTERED, RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses(DONE, DONE_DESCRIPTION, counter=True),
    'steps': registration_steps(DONE, counter=True),
    **registration_buttons(DONE, 'Inschrijving bevestigen'),
    # The counter checks the ID and keeps no copy (board DqCaseSoleProprietorship): the guard is the check's date.
    'transitions': registration_transitions(DONE, done_fields=('kvkNummer', 'datumInschrijving', 'datumIdentiteitscontrole'),
                                            counter=True,
                                            notify_message='Uw eenmanszaak is ingeschreven. U krijgt een bevestiging met uw KVK-nummer.',
                                            done_actions=(WRITE_ORGANISATION,)),
}

SAMENWERKINGSVERBAND = {
    'identifier': 'kvk-inschrijving-samenwerkingsverband',
    'title': 'Inschrijving vof, maatschap of cv',
    'shortName': 'Vof, maatschap of cv',
    'category': CATEGORY,
    'colour': 'blue',
    'icon': 'HandshakeOutline',
    'group': GROUP,
    'description': 'Vennoten schrijven een vennootschap onder firma, maatschap of commanditaire vennootschap in. Iedere vennoot die een '
                   'natuurlijk persoon is, komt met een geldig identiteitsbewijs naar de afspraak. De medewerker legt daar ook de '
                   'uiteindelijk belanghebbenden vast.',
    'purpose': 'Het samenwerkingsverband staat in het Handelsregister met al zijn vennoten en uiteindelijk belanghebbenden.',
    'trigger': 'Een ingevuld inschrijfformulier en een geboekte afspraak op kantoor.',
    'subject': 'Inschrijving van een samenwerkingsverband',
    'deadline': 'P8W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave, afspraak met alle vennoten, identiteitscontrole, UBO-registratie, controle en inschrijving of weigering.',
    'extra': {
        'deadlineRule': {
            'opensAt': {'anchor': 'datumIngang', 'offset': '-P7D', 'label': 'Een week voor de start (Hrw 20)'},
            'terms': [{'anchor': 'datumIngang', 'offset': 'P7D', 'label': 'Uiterlijk een week na de start (Hrw 20)'}],
        },
    },
    'properties': common_properties(
        {'name': 'aantalVennoten', 'definition': 'Aantal vennoten', 'type': 'integer', 'minimum': 2, 'group': 'Onderneming',
         'description': 'Hoeveel vennoten, maten of beherend vennoten het samenwerkingsverband heeft.'},
        date_property('datumAfspraak', 'Datum afspraak', 'De dag van de afspraak op het KVK-kantoor.', 'Registratie'),
        ID_CHECK,
        UBO_DATE,
    ),
    'roles': [('Vennoot', 'initiator', 'De vennoot die de inschrijving start en contactpersoon is.'),
              ('Medevennoot', 'co_initiator', 'Een andere vennoot. Komt mee naar de afspraak als natuurlijk persoon.'),
              R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Inschrijfformulier', 'Het online inschrijfformulier dat een vennoot vooraf invult.', True),
                  ('Identiteitsbewijs', 'De controle van het identiteitsbewijs van iedere vennoot die een natuurlijk persoon is.', True,
                   'Identiteit'),
                  ('Vennootschapscontract', 'Het contract tussen de vennoten. Niet verplicht, wel aanbevolen.', False),
                  ('UBO-gegevens', 'De gegevens van de uiteindelijk belanghebbenden met de stukken die hun belang laten zien.', True),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [RESULT_REGISTERED, RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses(DONE, DONE_DESCRIPTION, counter=True,
                                      check_items=['Bevoegdheid van de vennoten controleren', 'Gegevens vergelijken met BRP en BAG',
                                                   'Uiteindelijk belanghebbenden vastleggen']),
    'steps': registration_steps(DONE, counter=True),
    **registration_buttons(DONE, 'Inschrijving bevestigen'),
    'transitions': registration_transitions(DONE, done_fields=('kvkNummer', 'datumInschrijving', 'datumUboRegistratie',
                                                               'datumIdentiteitscontrole'),
                                            done_documents=('UBO-gegevens',), counter=True,
                                            notify_role='Vennoot',
                                            notify_message='Uw samenwerkingsverband is ingeschreven. U krijgt een bevestiging met het KVK-nummer.',
                                            done_actions=(WRITE_ORGANISATION,)),
}

KAPITAALVENNOOTSCHAP = {
    'identifier': 'kvk-inschrijving-bv-nv',
    'title': 'Inschrijving bv of nv',
    'shortName': 'Bv of nv',
    'category': CATEGORY,
    'colour': 'blue',
    'icon': 'OfficeBuildingOutline',
    'group': GROUP,
    'description': 'De notaris schrijft een besloten of naamloze vennootschap in na het passeren van de oprichtingsakte, met de '
                   'bestuurders en de uiteindelijk belanghebbenden. De oprichters hoeven niet naar KVK te komen.',
    'purpose': 'De rechtspersoon, de onderneming, de vestiging, de bestuurders en de uiteindelijk belanghebbenden staan in het '
               'Handelsregister.',
    'trigger': 'Een opgave van de notaris na de oprichting, of een opgave van een vennootschap in oprichting.',
    'subject': 'Inschrijving van een kapitaalvennootschap',
    'deadline': 'P2W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave door de notaris, controle van bevoegdheid en juistheid, inschrijving met bestuurders en UBO\'s of weigering.',
    'properties': common_properties(
        date_property('datumOprichting', 'Datum oprichting', 'De dag waarop de oprichtingsakte is gepasseerd.', 'Onderneming'),
        {'name': 'inOprichting', 'definition': 'In oprichting', 'enumValues': ['ja', 'nee'], 'group': 'Onderneming',
         'description': 'De vennootschap wordt ingeschreven voordat de akte is gepasseerd.'},
        {'name': 'rsin', 'definition': 'RSIN', 'pattern': '^[0-9]{9}$', 'group': 'Onderneming',
         'description': 'Het nummer waarmee de rechtspersoon gegevens uitwisselt met andere overheden.'},
        UBO_DATE,
    ),
    'roles': [('Notaris', 'initiator', 'De notaris die de vennootschap opricht en de opgave indient.'),
              R_DIRECTOR[:1] + ('stakeholder', 'Een bestuurder van de vennootschap. Komt in het register als functionaris.'),
              R_CONTACT, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Oprichtingsakte', 'De notariële akte met de statuten.', True),
                  ('Aandeelhoudersregister', 'Het register van aandeelhouders bij de oprichting.', False),
                  ('Opgave bestuurders', 'De gegevens van de bestuurders en andere functionarissen.', True),
                  ('UBO-gegevens', 'De gegevens van de uiteindelijk belanghebbenden met de stukken die hun belang laten zien.', True),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [RESULT_REGISTERED, RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses(DONE, DONE_DESCRIPTION,
                                      check_items=['Bevoegdheid van de notaris controleren', 'Akte en statuten nalezen',
                                                   'Uiteindelijk belanghebbenden controleren']),
    'steps': registration_steps(DONE, closing='Bevestiging'),
    **registration_buttons(DONE, 'Inschrijving bevestigen'),
    'transitions': registration_transitions(DONE, done_fields=('kvkNummer', 'datumInschrijving', 'datumUboRegistratie'),
                                            done_documents=('Oprichtingsakte', 'UBO-gegevens'), notify_role='Notaris',
                                            notify_message='De vennootschap is ingeschreven. De bevestiging met het KVK-nummer gaat naar het postadres.',
                                            done_actions=(WRITE_ORGANISATION,)),
}

RECHTSPERSOON_ZONDER_AANDELEN = {
    'identifier': 'kvk-inschrijving-stichting-vereniging',
    'title': 'Inschrijving stichting, vereniging of vve',
    'shortName': 'Stichting of vereniging',
    'category': CATEGORY,
    'colour': 'blue',
    'icon': 'AccountGroupOutline',
    'group': GROUP,
    'description': 'Een stichting, vereniging of vereniging van eigenaars wordt ingeschreven. Meestal doet de notaris de opgave. '
                   'Een vereniging zonder notariële akte schrijft een bestuurder zelf in, met formulieren of op afspraak.',
    'purpose': 'De rechtspersoon en zijn bestuurders staan in het Handelsregister, en waar dat moet ook de uiteindelijk belanghebbenden.',
    'trigger': 'Een opgave van de notaris, of formulieren van het bestuur.',
    'subject': 'Inschrijving van een stichting of vereniging',
    'deadline': 'P2W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave door notaris of bestuur, controle, inschrijving of weigering.',
    'properties': common_properties(
        date_property('datumOprichting', 'Datum oprichting', 'De dag waarop de rechtspersoon is opgericht.', 'Onderneming'),
        {'name': 'heeftOnderneming', 'definition': 'Drijft een onderneming', 'enumValues': ['ja', 'nee'], 'group': 'Onderneming',
         'description': 'De rechtspersoon drijft een onderneming. Dan krijgt hij ook een vestigingsnummer.'},
        {'name': 'uboPlichtig', 'definition': 'UBO-plichtig', 'enumValues': ['ja', 'nee'], 'group': 'Onderneming',
         'description': 'De rechtspersoon moet uiteindelijk belanghebbenden registreren. Een vereniging van eigenaars hoeft dat niet.'},
        UBO_DATE,
    ),
    'roles': [R_DIRECTOR, R_NOTARY, R_CONTACT, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Oprichtingsakte', 'De notariële akte met de statuten, of de oprichtingsstukken van de vereniging.', True),
                  ('Opgave bestuurders', 'De gegevens van de bestuurders.', True),
                  ('UBO-gegevens', 'De gegevens van de uiteindelijk belanghebbenden, als de rechtspersoon UBO-plichtig is.', False),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [RESULT_REGISTERED, RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses(DONE, DONE_DESCRIPTION,
                                      check_items=['Bevoegdheid van de indiener controleren', 'Akte en statuten nalezen',
                                                   'UBO-plicht vaststellen']),
    'steps': registration_steps(DONE, closing='Bevestiging'),
    **registration_buttons(DONE, 'Inschrijving bevestigen'),
    'transitions': registration_transitions(DONE, done_fields=('kvkNummer', 'datumInschrijving', 'uboPlichtig'),
                                            done_documents=('Oprichtingsakte',), notify_role='Bestuurder',
                                            notify_message='De rechtspersoon is ingeschreven. U krijgt een bevestiging met het KVK-nummer.',
                                            done_actions=(WRITE_ORGANISATION,)),
}

BUITENLANDS = {
    'identifier': 'kvk-inschrijving-buitenlandse-rechtspersoon',
    'title': 'Inschrijving buitenlandse rechtspersoon',
    'shortName': 'Buitenlandse rechtspersoon',
    'category': CATEGORY,
    'colour': 'blue',
    'icon': 'Earth',
    'group': GROUP,
    'description': 'Een buitenlandse rechtspersoon of vennootschap schrijft zijn Nederlandse vestiging in met formulier 6. Dat doet een '
                   'bestuurder, de gevolmachtigde van de Nederlandse vestiging, of een Nederlandse notaris.',
    'purpose': 'De Nederlandse vestiging van een buitenlandse rechtspersoon staat in het Handelsregister, met de bestuurders en de '
               'gevolmachtigde.',
    'trigger': 'Formulier 6 per post of op afspraak, met een gewaarmerkt uittreksel uit het buitenlandse register.',
    'subject': 'Inschrijving van een buitenlandse rechtspersoon',
    'deadline': 'P4W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Formulier 6 met buitenlandse stukken, controle van echtheid en actualiteit, inschrijving of weigering.',
    'properties': common_properties(
        {'name': 'landVanVestiging', 'definition': 'Land van de hoofdvestiging', 'group': 'Onderneming',
         'description': 'Het land waar de rechtspersoon is opgericht en ingeschreven.'},
        {'name': 'buitenlandsRegistratienummer', 'definition': 'Buitenlands registratienummer', 'group': 'Onderneming',
         'description': 'Het nummer in het buitenlandse handelsregister.'},
        date_property('datumBuitenlandsUittreksel', 'Datum buitenlands uittreksel',
                      'De datum van het gewaarmerkte buitenlandse uittreksel. Het mag niet ouder zijn dan een maand.', 'Registratie'),
    ),
    'roles': [('Gevolmachtigde', 'initiator', 'De gevolmachtigde van de Nederlandse vestiging die de opgave tekent.'),
              ('Bestuurder', 'stakeholder', 'Een bestuurder van de buitenlandse rechtspersoon.'),
              R_NOTARY, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Formulier 6', 'Het ingevulde en getekende formulier 6.', True),
                  ('Buitenlands uittreksel', 'Een gewaarmerkt uittreksel uit het buitenlandse register, niet ouder dan een maand.', True),
                  ('Statuten', 'Een gewaarmerkt afschrift van de oprichtingsakte en de statuten, met vertaling waar nodig.', True),
                  ('Volmacht', 'De volmacht van de bestuurders aan de gevolmachtigde van de Nederlandse vestiging.', False),
                  ('Identiteitsbewijs', 'Een geldig identiteitsbewijs of gewaarmerkte kopie van wie tekent.', True, 'Identiteit'),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [RESULT_REGISTERED, RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses(DONE, DONE_DESCRIPTION,
                                      check_items=['Echtheid van het buitenlandse uittreksel controleren',
                                                   'Datum van het uittreksel controleren', 'Vertalingen controleren']),
    'steps': registration_steps(DONE, closing='Bevestiging'),
    **registration_buttons(DONE, 'Inschrijving bevestigen'),
    'transitions': registration_transitions(DONE, done_fields=('kvkNummer', 'datumInschrijving', 'datumBuitenlandsUittreksel'),
                                            done_documents=('Formulier 6', 'Buitenlands uittreksel'), notify_role='Gevolmachtigde',
                                            notify_message='De Nederlandse vestiging is ingeschreven. U krijgt een bevestiging met het KVK-nummer.',
                                            done_actions=(WRITE_ORGANISATION,)),
}


if __name__ == '__main__':
    write_package(
        manifest('handelsregister-inschrijving', 'Handelsregister: inschrijven',
                 'Five case types for a first registration in the Handelsregister.',
                 'Case types for a first registration in the Handelsregister: eenmanszaak (counter appointment with an identity check), '
                 'vof, maatschap or cv (every partner checked, UBOs recorded), bv or nv through the notary, stichting, vereniging or '
                 'vve, and the Dutch branch of a foreign legal entity (form 6). Each runs received, check, optional request for more '
                 'information, assessment, then registered or refused; a refusal opens bezwaar through the bezwaar-beroep package. '
                 'Installed on request: occ dossiq:package:install handelsregister-inschrijving. Generated by '
                 'scripts/packages/handelsregister/inschrijving.py.'),
        [EENMANSZAAK, SAMENWERKINGSVERBAND, KAPITAALVENNOOTSCHAP, RECHTSPERSOON_ZONDER_AANDELEN, BUITENLANDS],
    )
