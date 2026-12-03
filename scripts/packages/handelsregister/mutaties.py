"""Writes lib/Settings/packages/handelsregister-mutaties: changes, deregistration, UBO filings and annual accounts.

Run: python3 scripts/packages/handelsregister/mutaties.py
"""
from kvklib import (DATUM_INGANG, DATUM_INSCHRIJVING, DOC_CONFIRMATION, DOC_REFUSAL, DOC_SUPPLEMENT, HANDELSNAAM, ID_CHECK, KANAAL,
                    KVK_NUMBER, R_CONTACT, R_DIRECTOR, R_ENTREPRENEUR, R_HANDLER, R_LEAD, R_LEGAL, R_NOTARY, RECHTSVORM, REFUSAL_GROUND,
                    REMEDY_BEZWAAR, REMEDY_NONE, RESULT_REFUSED, RESULT_WITHDRAWN, VESTIGINGSNUMMER, date_property, fee_property,
                    manifest, REGISTRATION_TABS, registration_statuses, registration_steps, registration_transitions, status,
                    write_package)

CATEGORY = 'Wijzigen en uitschrijven'
GROUP = 'kvk-registratie'


def base_properties(*extra):
    return [KVK_NUMBER, HANDELSNAAM, RECHTSVORM, KANAAL, DATUM_INGANG, DATUM_INSCHRIJVING, *extra, REFUSAL_GROUND]


def done_result(name, description):
    return (name, description, 'P10Y', 'vernietigen')


NEVENVESTIGING = {
    'identifier': 'kvk-nevenvestiging',
    'title': 'Nevenvestiging inschrijven',
    'shortName': 'Nevenvestiging',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'MapMarkerPlusOutline',
    'group': GROUP,
    'description': 'Een onderneming gaat ook vanaf een ander adres werken. De nieuwe vestiging krijgt een eigen vestigingsnummer; '
                   'het KVK-nummer blijft hetzelfde.',
    'purpose': 'Iedere vestiging van de onderneming staat in het Handelsregister met een eigen vestigingsnummer.',
    'trigger': 'Een opgave van een nieuwe vestiging door de ondernemer of een bestuurder.',
    'subject': 'Inschrijving van een nevenvestiging',
    'deadline': 'P2W',
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave, controle van adres en bevoegdheid, inschrijving van de vestiging of weigering.',
    'properties': base_properties(
        VESTIGINGSNUMMER,
        {'name': 'vestigingsadres', 'definition': 'Adres van de vestiging', 'group': 'Onderneming',
         'description': 'Het bezoekadres van de nieuwe vestiging, zoals het in de BAG staat.'},
    ),
    'roles': [R_ENTREPRENEUR, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Opgave vestiging', 'De opgave van de nieuwe vestiging.', True), DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Ingeschreven', 'De vestiging is ingeschreven en heeft een vestigingsnummer.'), RESULT_REFUSED,
                RESULT_WITHDRAWN],
    'statuses': registration_statuses('Ingeschreven', 'De vestiging staat in het Handelsregister. De ondernemer heeft een bevestiging.',
                                      check_items=['Bevoegdheid van de indiener controleren', 'Adres vergelijken met de BAG']),
    'steps': registration_steps('Ingeschreven'),
    'transitions': registration_transitions('Ingeschreven', done_fields=('vestigingsnummer', 'datumInschrijving'),
                                            notify_message='De nieuwe vestiging is ingeschreven. U krijgt een bevestiging met het vestigingsnummer.'),
}

WIJZIGING = {
    'identifier': 'kvk-wijziging-gegevens',
    'title': 'Wijziging ondernemingsgegevens',
    'shortName': 'Wijziging gegevens',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'PencilOutline',
    'group': GROUP,
    'description': 'Een onderneming geeft een wijziging door: een ander adres, een andere handelsnaam of andere activiteiten. Een '
                   'adres moet eerst kloppen in de BAG en de BRP. Een wijziging mag ingaan op een datum in de toekomst.',
    'purpose': 'De gegevens van de onderneming in het Handelsregister blijven juist.',
    'trigger': 'Een wijziging via Mijn KVK of met formulier 14 of 18 per post.',
    'subject': 'Wijziging van ondernemings- of vestigingsgegevens',
    'deadline': 'P2W',
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave, controle tegen BAG en BRP, wijziging inschrijven of weigeren.',
    'properties': base_properties(
        VESTIGINGSNUMMER,
        {'name': 'soortWijziging', 'definition': 'Soort wijziging', 'group': 'Wijziging',
         'enumValues': ['bezoekadres', 'postadres', 'handelsnaam', 'activiteiten', 'overig'],
         'description': 'Welk gegeven verandert.'},
        {'name': 'oudeWaarde', 'definition': 'Oude waarde', 'group': 'Wijziging', 'description': 'Het gegeven zoals het nu in het register staat.'},
        {'name': 'nieuweWaarde', 'definition': 'Nieuwe waarde', 'group': 'Wijziging', 'description': 'Het gegeven zoals het moet worden.'},
    ),
    'roles': [R_ENTREPRENEUR, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Wijzigingsformulier', 'De opgave van de wijziging, online of op formulier 14 of 18.', True), DOC_SUPPLEMENT,
                  DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Gewijzigd', 'De wijziging staat in het Handelsregister.'), RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses('Afgehandeld', 'De wijziging staat in het Handelsregister. De ondernemer heeft een bevestiging.',
                                      check_items=['Bevoegdheid van de indiener controleren', 'Adres vergelijken met BAG en BRP']),
    'steps': registration_steps('Afgehandeld'),
    'transitions': registration_transitions('Afgehandeld', 'Wijziging inschrijven', 'Register the change',
                                            done_fields=('soortWijziging', 'nieuweWaarde', 'datumInschrijving'),
                                            notify_message='Uw wijziging is verwerkt. U krijgt een bevestiging.'),
}

# A move (verhuizing) is the address change a business requests in the business portal (KVK movie step 5-6). The new
# address arrives as four structured answers, checked against the BAG, so registering the change can write it into the
# organisation register: an update of the dossiq kvkCompany object matched by its KVK number (generic `writeObject`).
WRITE_ADDRESS = {
    'type': 'writeObject', 'register': 'dossiq', 'schema': 'kvkCompany', 'operation': 'update',
    'match': {'kvkNumber': '{{answers.kvkNummer}}'},
    'fields': {'address': {'streetName': '{{answers.nieuweStraatnaam}}', 'houseNumber': '{{answers.nieuwHuisnummer}}',
                           'postcode': '{{answers.nieuwePostcode}}', 'place': '{{answers.nieuwePlaats}}'}},
}

VERHUIZING = {
    'identifier': 'kvk-verhuizing',
    'title': 'Verhuizing onderneming',
    'shortName': 'Verhuizing',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'MapMarkerPath',
    'group': GROUP,
    'description': 'Een onderneming verhuist en geeft het nieuwe bezoekadres door. Het adres moet bestaan in de BAG. Na de '
                   'inschrijving staat het nieuwe adres in het register van ondernemingen.',
    'purpose': 'Het bezoekadres van de onderneming in het Handelsregister klopt.',
    'trigger': 'Een verhuizing doorgegeven in het ondernemersportaal of met formulier 14 per post.',
    'subject': 'Verhuizing van de onderneming naar een nieuw bezoekadres',
    'deadline': 'P2W',
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave van het nieuwe adres, controle tegen de BAG, verhuizing inschrijven of weigeren.',
    'properties': base_properties(
        {'name': 'nieuweStraatnaam', 'definition': 'Straat', 'group': 'Nieuw adres',
         'description': 'De straat van het nieuwe bezoekadres, zoals in de BAG.'},
        {'name': 'nieuwHuisnummer', 'definition': 'Huisnummer', 'type': 'integer', 'minimum': 1, 'group': 'Nieuw adres',
         'description': 'Het huisnummer van het nieuwe bezoekadres.'},
        {'name': 'nieuwePostcode', 'definition': 'Postcode', 'pattern': '^[1-9][0-9]{3} ?[A-Z]{2}$', 'group': 'Nieuw adres',
         'description': 'De postcode van het nieuwe bezoekadres.'},
        {'name': 'nieuwePlaats', 'definition': 'Plaats', 'group': 'Nieuw adres',
         'description': 'De plaats van het nieuwe bezoekadres.'},
        {'name': 'nummeraanduiding', 'definition': 'BAG-nummeraanduiding', 'group': 'Nieuw adres',
         'description': 'De identificatie van het adres in de BAG, gevonden bij het invullen.'},
    ),
    'roles': [R_ENTREPRENEUR, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Wijzigingsformulier', 'De opgave van de verhuizing, in het portaal of op formulier 14.', False), DOC_SUPPLEMENT,
                  DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Verhuisd', 'Het nieuwe bezoekadres staat in het Handelsregister.'), RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses('Afgehandeld', 'Het nieuwe adres staat in het Handelsregister. De ondernemer heeft een bevestiging.',
                                      check_items=['Bevoegdheid van de indiener controleren', 'Adres vergelijken met de BAG']),
    'steps': registration_steps('Afgehandeld'),
    'transitions': registration_transitions('Afgehandeld', 'Verhuizing inschrijven', 'Register the move',
                                            done_fields=('nieuweStraatnaam', 'nieuwHuisnummer', 'nieuwePostcode', 'nieuwePlaats',
                                                         'datumIngang'),
                                            notify_message='Uw verhuizing is verwerkt. Het nieuwe adres staat in het Handelsregister.',
                                            done_actions=(WRITE_ADDRESS,)),
}

FUNCTIONARIS = {
    'identifier': 'kvk-functionaris',
    'title': 'Functionaris inschrijven, wijzigen of uitschrijven',
    'shortName': 'Functionaris',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'AccountTieOutline',
    'group': GROUP,
    'description': 'Een rechtspersoon of onderneming geeft een bestuurder, commissaris, vennoot of gevolmachtigde door, of een '
                   'wijziging of uitschrijving daarvan. Een nieuwe functionaris laat zich meestal op een KVK-kantoor legitimeren.',
    'purpose': 'Wie de onderneming bestuurt en vertegenwoordigt staat juist in het Handelsregister.',
    'trigger': 'Een opgave via Mijn KVK of met formulier 11, 13 of 16.',
    'subject': 'Inschrijving of wijziging van een functionaris',
    'deadline': 'P2W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave, identiteitscontrole van een nieuwe functionaris, controle, inschrijven of weigeren.',
    'properties': base_properties(
        {'name': 'soortMutatie', 'definition': 'Soort opgave', 'group': 'Functionaris',
         'enumValues': ['inschrijven', 'wijzigen', 'uitschrijven'], 'description': 'Of de functionaris erbij komt, verandert of vertrekt.'},
        {'name': 'functie', 'definition': 'Functie', 'group': 'Functionaris',
         'enumValues': ['bestuurder', 'commissaris', 'vennoot', 'gevolmachtigde', 'vereffenaar', 'overig'],
         'description': 'De functie die in het register komt.'},
        {'name': 'naamFunctionaris', 'definition': 'Naam functionaris', 'group': 'Functionaris',
         'description': 'De naam van de functionaris.'},
        ID_CHECK,
    ),
    'roles': [R_DIRECTOR, ('Functionaris', 'stakeholder', 'De persoon die als functionaris in het register komt of eruit gaat.'),
              R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Opgave functionaris', 'De opgave van de functionaris, online of op formulier 11, 13 of 16.', True),
                  ('Identiteitsbewijs', 'De controle van het identiteitsbewijs van een nieuwe functionaris.', False, 'Identiteit'),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Verwerkt', 'De functionaris is ingeschreven, gewijzigd of uitgeschreven.'), RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses('Afgehandeld', 'De opgave van de functionaris is verwerkt.',
                                      check_items=['Bevoegdheid van de indiener controleren', 'Identiteit van een nieuwe functionaris vaststellen',
                                                   'Nagaan of de functionaris ook UBO is']),
    'steps': registration_steps('Afgehandeld'),
    'transitions': registration_transitions('Afgehandeld', 'Opgave verwerken', 'Process the filing',
                                            done_fields=('soortMutatie', 'functie', 'naamFunctionaris', 'datumInschrijving'),
                                            notify_role='Bestuurder',
                                            notify_message='De opgave van de functionaris is verwerkt. U krijgt een bevestiging.'),
}

VOORTZETTING = {
    'identifier': 'kvk-voortzetting',
    'title': 'Voortzetting of rechtsvormwijziging',
    'shortName': 'Voortzetting',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'SwapHorizontal',
    'group': GROUP,
    'description': 'Een onderneming gaat verder in een andere rechtsvorm of wordt overgenomen, bijvoorbeeld een vof die verdergaat '
                   'als bv. De onderneming krijgt een nieuw KVK-nummer en de vorige wordt uitgeschreven op dezelfde datum.',
    'purpose': 'De voortzetting staat in het Handelsregister: de nieuwe onderneming ingeschreven, de vorige uitgeschreven.',
    'trigger': 'Een opgave op afspraak of door de notaris, met de uitschrijving van de vorige onderneming.',
    'subject': 'Voortzetting van een onderneming',
    'deadline': 'P2W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave van de voortzetting, controle, inschrijving onder een nieuw KVK-nummer en uitschrijving van de vorige.',
    'properties': [
        {'name': 'vorigKvkNummer', 'definition': 'Vorig KVK-nummer', 'pattern': '^[0-9]{8}$', 'filterable': True, 'group': 'Onderneming',
         'description': 'Het KVK-nummer van de onderneming die wordt voortgezet.'},
        KVK_NUMBER, HANDELSNAAM, RECHTSVORM, KANAAL,
        date_property('datumVoortzetting', 'Datum voortzetting', 'De dag waarop de nieuwe onderneming verdergaat. Op die dag eindigt de vorige.',
                      'Registratie'),
        DATUM_INSCHRIJVING, fee_property(), REFUSAL_GROUND,
    ],
    'roles': [R_ENTREPRENEUR, R_NOTARY, R_CONTACT, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Opgave voortzetting', 'De opgave van de nieuwe onderneming.', True),
                  ('Uitschrijving vorige onderneming', 'De uitschrijving van de vorige onderneming, op formulier 14, 17 of 17a.', True),
                  ('Oprichtingsakte', 'De akte van de nieuwe rechtspersoon, als die is opgericht.', False),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Voortgezet', 'De nieuwe onderneming is ingeschreven en de vorige uitgeschreven.'), RESULT_REFUSED,
                RESULT_WITHDRAWN],
    'statuses': registration_statuses('Ingeschreven', 'De nieuwe onderneming staat in het Handelsregister en de vorige is uitgeschreven.',
                                      check_items=['Bevoegdheid van de indiener controleren', 'Datum van voortzetting vergelijken',
                                                   'Uitschrijving van de vorige onderneming controleren']),
    'steps': registration_steps('Ingeschreven'),
    'transitions': registration_transitions('Ingeschreven', done_fields=('vorigKvkNummer', 'kvkNummer', 'datumVoortzetting', 'datumInschrijving'),
                                            done_documents=('Uitschrijving vorige onderneming',),
                                            notify_message='De voortzetting is ingeschreven. U krijgt een bevestiging met het nieuwe KVK-nummer.'),
}

UITSCHRIJVING = {
    'identifier': 'kvk-uitschrijving-onderneming',
    'title': 'Uitschrijving eenmanszaak of samenwerkingsverband',
    'shortName': 'Uitschrijving',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'StopCircleOutline',
    'group': GROUP,
    'description': 'Een ondernemer of de vennoten stoppen en schrijven de eenmanszaak, vof, maatschap of cv uit. Op de uitschrijfdatum '
                   'zijn alle activiteiten gestopt. Tijdelijk uitschrijven kan niet.',
    'purpose': 'Een onderneming die is gestopt staat niet meer als actief in het Handelsregister.',
    'trigger': 'Een uitschrijving via Mijn KVK, of formulier 14 per post met een kopie van het identiteitsbewijs.',
    'subject': 'Uitschrijving van een onderneming',
    'deadline': 'P2W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave van de uitschrijving, controle, uitschrijven of weigeren.',
    'properties': base_properties(
        date_property('uitschrijfdatum', 'Uitschrijfdatum', 'De dag waarop alle activiteiten zijn gestopt.', 'Registratie'),
    ),
    'roles': [R_ENTREPRENEUR, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Uitschrijfformulier', 'De opgave van de uitschrijving, online of op formulier 14.', True),
                  ('Identiteitsbewijs', 'Een kopie van het identiteitsbewijs bij een opgave per post.', False, 'Identiteit'),
                  DOC_SUPPLEMENT, ('Bevestiging', 'De brief waarmee de ondernemer de uitschrijving bevestigd krijgt. Bewaar die als bewijs.',
                                   False, 'Uitgaand'), DOC_REFUSAL],
    'results': [done_result('Uitgeschreven', 'De onderneming is uitgeschreven.'), RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': registration_statuses('Uitgeschreven', 'De onderneming is uitgeschreven. De ondernemer heeft een bevestigingsbrief.'),
    'steps': registration_steps('Uitgeschreven'),
    'transitions': registration_transitions('Uitgeschreven', 'Uitschrijven', 'Deregister', done_fields=('uitschrijfdatum', 'datumInschrijving'),
                                            notify_message='Uw onderneming is uitgeschreven. Bewaar de bevestigingsbrief als bewijs.'),
}

ONTBINDING_STATUSES = registration_statuses(
    'Uitgeschreven', 'De rechtspersoon is ontbonden en uitgeschreven. De bewaarder van de boeken heeft een bevestiging.',
    check_items=['Ontbindingsbesluit controleren', 'Nagaan of alle jaarrekeningen zijn gedeponeerd', 'Balans en staat van baten en lasten controleren'])
ONTBINDING_STATUSES.insert(1, status('Wacht op deponering', 'Er ontbreekt een jaarrekening. De ontbinding wacht tot die is '
                                                            'gedeponeerd.', 'Controle', 'pending-info', waiting='applicant'))
ONTBINDING_STATUSES.insert(5, status('In liquidatie', 'De rechtspersoon is ontbonden en wordt vereffend. Na de vereffening volgt de '
                                                      'uitschrijving.', 'Vereffening', 'in-progress', waiting='applicant'))
ONTBINDING = {
    'identifier': 'kvk-ontbinding-rechtspersoon',
    'title': 'Ontbinding en uitschrijving rechtspersoon',
    'shortName': 'Ontbinding',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'ArchiveOutline',
    'group': GROUP,
    'description': 'Een rechtspersoon wordt ontbonden. Zonder bezittingen gaat dat met een turboliquidatie: ontbinden en uitschrijven in '
                   'één keer. Blijft er vermogen over, dan is de rechtspersoon in liquidatie tot de vereffenaars klaar zijn.',
    'purpose': 'Een ontbonden rechtspersoon staat met de juiste datum en status in het Handelsregister.',
    'trigger': 'Een opgave via Mijn KVK of met formulier 17a, en na een vereffening formulier 17b.',
    'subject': 'Ontbinding van een rechtspersoon',
    'deadline': 'P4W',
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave van de ontbinding, controle van besluit en stukken, uitschrijven bij turboliquidatie of in liquidatie tot '
                       'het einde van de vereffening.',
    'properties': base_properties(
        {'name': 'wijzeVanOntbinding', 'definition': 'Wijze van ontbinding', 'group': 'Ontbinding',
         'enumValues': ['turboliquidatie', 'vereffening'], 'description': 'Turboliquidatie als er geen bezittingen meer zijn, anders vereffening.'},
        date_property('datumOntbinding', 'Datum ontbinding', 'De dag van het ontbindingsbesluit of een latere datum. Nooit een datum in het verleden.',
                      'Ontbinding'),
        {'name': 'bewaarder', 'definition': 'Bewaarder van boeken en bescheiden', 'group': 'Ontbinding',
         'description': 'Wie de administratie na de ontbinding ten minste zeven jaar bewaart.'},
    ),
    'roles': [R_DIRECTOR, ('Vereffenaar', 'stakeholder', 'De vereffenaar die het vermogen afwikkelt.'), R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Ontbindingsbesluit', 'Het getekende besluit tot ontbinding, met datum.', True),
                  ('Balans', 'De balans per de datum van het ontbindingsbesluit.', False),
                  ('Staat van baten en lasten', 'De staat van baten en lasten over het laatste boekjaar.', False),
                  ('Einde vereffening', 'De opgave dat de vereffening is afgerond, op formulier 17b.', False),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Uitgeschreven', 'De rechtspersoon is ontbonden en uitgeschreven.'), RESULT_REFUSED, RESULT_WITHDRAWN],
    'statuses': ONTBINDING_STATUSES,
    'steps': [('Ontvangst', 'Ontvangen', 'Leg vast wie de ontbinding opgeeft en via welke route.'),
              ('Deponering afwachten', 'Wacht op deponering', 'Een rechtspersoon met een ontbrekende jaarrekening deponeert die eerst.'),
              ('Controle stukken', 'In behandeling', 'Controleer het ontbindingsbesluit, de balans en de staat van baten en lasten.'),
              ('Beoordeling', 'Beoordeling', 'Schrijf uit bij een turboliquidatie, of zet de rechtspersoon in liquidatie.'),
              ('Uitschrijving', 'Uitgeschreven', 'De bewaarder van de boeken krijgt een bevestiging.')],
    'transitions': registration_transitions(
        'Uitgeschreven', 'Turboliquidatie verwerken', 'Process the dissolution without assets',
        done_fields=('wijzeVanOntbinding', 'datumOntbinding', 'datumInschrijving'),
        done_documents=('Ontbindingsbesluit', 'Balans', 'Staat van baten en lasten'), notify_role='Bestuurder',
        notify_message='De rechtspersoon is ontbonden en uitgeschreven. U krijgt een bevestiging.') + [
        ('Ontvangen', 'Wacht op deponering', 'Deponering afwachten', 'Wait for the annual accounts'),
        ('In behandeling', 'Wacht op deponering', 'Deponering afwachten', 'Wait for the annual accounts'),
        ('Wacht op deponering', 'In behandeling', 'Jaarrekening gedeponeerd', 'Annual accounts filed'),
        ('Beoordeling', 'In liquidatie', 'In liquidatie zetten', 'Put into liquidation',
         [{'type': 'requiredField', 'field': 'datumOntbinding'}, {'type': 'requiredDocument', 'documentType': 'Ontbindingsbesluit'}]),
        ('In liquidatie', 'Uitgeschreven', 'Einde vereffening verwerken', 'Process the end of liquidation',
         [{'type': 'requiredDocument', 'documentType': 'Einde vereffening'}, {'type': 'requiredField', 'field': 'datumInschrijving'}],
         [{'type': 'notify', 'roleName': 'Bestuurder', 'message': 'De vereffening is afgerond en de rechtspersoon is uitgeschreven.'}]),
    ],
}

UBO_STATUSES = registration_statuses('Ingeschreven', 'De uiteindelijk belanghebbenden staan in het UBO-register. De organisatie en iedere '
                                                     'UBO hebben een bevestiging.',
                                     check_items=['BSN vergelijken met het identiteitsbewijs', 'Aard en omvang van het belang controleren'])
UBO_STATUSES.append(status('Overgedragen', 'De opgave is niet aangevuld. Het dossier is overgedragen aan de Minister van Financiën, die de '
                                           'UBO-plicht handhaaft.', None, 'closed', final=True, off=True))
UBO = {
    'identifier': 'kvk-ubo-opgave',
    'title': 'UBO-opgave',
    'shortName': 'UBO-opgave',
    'category': 'UBO-register',
    'colour': 'purple',
    'icon': 'ShieldAccountOutline',
    'group': 'kvk-ubo-register',
    'description': 'Een organisatie schrijft haar uiteindelijk belanghebbenden in, wijzigt ze of schrijft ze uit. KVK controleert ieder '
                   'BSN tegen het identiteitsbewijs en de stukken die het belang laten zien. Wordt een opgave niet aangevuld, dan '
                   'draagt KVK het dossier over aan de Minister van Financiën, die de UBO-plicht handhaaft.',
    'purpose': 'Het UBO-register is juist en volledig.',
    'trigger': 'Een UBO-opgave online of per post, of een opgave van de notaris bij de oprichting.',
    'subject': 'Opgave van uiteindelijk belanghebbenden',
    'deadline': 'P2W',
    'confidentiality': 'vertrouwelijk',
    'personalData': ['naw', 'bsn', 'financieel'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Opgave, controle van identiteit en belang, inschrijving in het UBO-register, of overdracht aan de Minister van '
                       'Financiën als de opgave niet wordt aangevuld.',
    'properties': [
        KVK_NUMBER, HANDELSNAAM, KANAAL,
        {'name': 'soortOpgave', 'definition': 'Soort opgave', 'group': 'UBO',
         'enumValues': ['inschrijven', 'wijzigen', 'uitschrijven'], 'description': 'Of een UBO erbij komt, verandert of vertrekt.'},
        {'name': 'aantalUbos', 'definition': 'Aantal UBO\'s', 'type': 'integer', 'minimum': 0, 'group': 'UBO',
         'description': 'Hoeveel uiteindelijk belanghebbenden de opgave noemt.'},
        {'name': 'belangKlasse', 'definition': 'Omvang van het belang', 'group': 'UBO',
         'enumValues': ['meer dan 25% tot en met 50%', 'meer dan 50% tot en met 75%', 'meer dan 75% tot en met 100%'],
         'description': 'De klasse van het grootste belang in de opgave.'},
        {'name': 'buitenlandsFiscaalNummer', 'definition': 'Buitenlands fiscaal nummer', 'group': 'UBO', 'sensitive': True,
         'description': 'Het fiscaal nummer van een UBO zonder BSN.'},
        date_property('uiterlijkeAanvullingsdatum', 'Uiterlijke aanvullingsdatum',
                      'De dag waarop de gevraagde aanvulling binnen moet zijn. Daarna kan het dossier worden overgedragen.', 'Registratie'),
        DATUM_INSCHRIJVING, REFUSAL_GROUND,
    ],
    'roles': [R_DIRECTOR, R_NOTARY, ('Uiteindelijk belanghebbende', 'stakeholder', 'Een persoon die als UBO in het register komt.'),
              ('Medewerker UBO-register', 'handler', 'De medewerker die de UBO-opgave controleert en verwerkt.'), R_LEGAL, R_LEAD],
    'documents': [('UBO-opgave', 'De opgave met de gegevens van iedere uiteindelijk belanghebbende.', True),
                  ('Kopie identiteitsbewijs', 'Een kopie van het identiteitsbewijs van iedere UBO.', True, 'Identiteit'),
                  ('Stukken over het belang', 'Stukken die de aard en omvang van het belang laten zien, zoals het aandeelhoudersregister.',
                   True),
                  ('Overdrachtsbericht', 'Het bericht aan de Minister van Financiën over een opgave die niet is aangevuld.', False, 'Uitgaand'),
                  DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Ingeschreven', 'De UBO-opgave staat in het UBO-register.'), RESULT_REFUSED, RESULT_WITHDRAWN,
                ('Overgedragen', 'De opgave is niet aangevuld en overgedragen aan de Minister van Financiën.', 'P10Y', 'vernietigen')],
    'statuses': UBO_STATUSES,
    'steps': registration_steps('Ingeschreven'),
    'transitions': registration_transitions(
        'Ingeschreven', done_fields=('soortOpgave', 'datumInschrijving'), done_documents=('Kopie identiteitsbewijs', 'Stukken over het belang'),
        notify_role='Bestuurder', notify_message='Uw UBO-opgave is verwerkt. De organisatie en iedere UBO krijgen een bevestiging.') + [
        ('Wacht op aanvulling', 'Overgedragen', 'Overdragen aan de Minister van Financiën', 'Hand over to the Minister of Finance',
         [{'type': 'dateReached', 'field': 'uiterlijkeAanvullingsdatum', 'after': True},
          {'type': 'requiredDocument', 'documentType': 'Overdrachtsbericht'}],
         [{'type': 'notify', 'roleName': 'Bestuurder',
           'message': 'Uw UBO-opgave is niet aangevuld. KVK heeft het dossier overgedragen aan de Minister van Financiën.'}]),
    ],
}

DEPONERING = {
    'identifier': 'kvk-deponering-jaarrekening',
    'title': 'Deponering jaarrekening',
    'shortName': 'Jaarrekening',
    'category': 'Deponeren',
    'colour': 'teal',
    'icon': 'FileChartOutline',
    'group': 'kvk-deponeringen',
    'description': 'Een rechtspersoon deponeert de jaarrekening uiterlijk twaalf maanden na het einde van het boekjaar. Is die datum '
                   'voorbij, dan staat de zaak op te laat en kan de medewerker het signaal doorgeven aan het Openbaar Ministerie. '
                   'Te laat deponeren leidt niet tot een besluit van KVK, dus er staat bij KVK geen bezwaar tegen open.',
    'purpose': 'De jaarrekening ligt op tijd ter inzage in het Handelsregister.',
    'trigger': 'Het einde van het boekjaar van een rechtspersoon met een deponeringsplicht.',
    'subject': 'Deponering van de jaarrekening',
    'deadline': 'P12M',
    'remedy': REMEDY_NONE,
    'flowDescription': 'Wachten op de jaarrekening tot de uiterste deponeerdatum, ontvangen en publiceren, of te laat en het signaal aan '
                       'het Openbaar Ministerie.',
    'extra': {
        'deadlineRule': {
            'terms': [
                {'anchor': 'vaststellingsdatum', 'offset': 'P8D', 'label': 'Deponeren binnen 8 dagen na vaststelling (BW2 394 lid 1)'},
                {'anchor': 'einddatumBoekjaar', 'offset': 'P12M',
                 'label': 'Wettelijk uiterlijk 12 maanden na einde boekjaar (BW2 394 lid 3)'},
            ],
        },
        # The "Wat nu?" card per stage. Late filing is no decision of KVK, so no step names a besluit.
        'nextStep': {'stages': {
            'intake': {'title': 'Wat nu? De uiterste deponeerdatum bewaken',
                       'checklist': [{'label': 'De jaarrekening is ontvangen', 'doneField': 'datumDeponering'}],
                       'after': 'Daarna: de deponering registreren, of na de uiterste datum het bestuur herinneren'},
            'in-progress': {'title': 'Wat nu? Signaal aan het OM verzenden',
                            'checklist': [{'label': 'Het bestuur is herinnerd aan de deponeringsplicht'},
                                          {'label': 'De jaarrekening is ontvangen', 'doneField': 'datumDeponering'}],
                            'after': 'Daarna: signaal aan het OM verzenden. Geen besluit van KVK, dus geen bezwaar; het OM beslist over vervolging.'},
            'review': {'title': 'Wat nu? De jaarrekening ter inzage leggen',
                       'checklist': [{'label': 'De jaarrekening is gecontroleerd op volledigheid'}],
                       'after': 'Daarna: de zaak afsluiten'},
        }},
    },
    'properties': [
        KVK_NUMBER, HANDELSNAAM, RECHTSVORM,
        {'name': 'boekjaar', 'definition': 'Boekjaar', 'pattern': '^[0-9]{4}$', 'filterable': True, 'group': 'Jaarrekening',
         'description': 'Het boekjaar van de jaarrekening.'},
        date_property('einddatumBoekjaar', 'Einde boekjaar', 'De laatste dag van het boekjaar.', 'Jaarrekening'),
        date_property('vaststellingsdatum', 'Datum vaststelling',
                      'De dag waarop de jaarrekening is vastgesteld, bij ondertekening door alle aandeelhouders-bestuurders de dag van ondertekening.',
                      'Jaarrekening'),
        {'name': 'grootteklasse', 'definition': 'Grootteklasse', 'group': 'Jaarrekening',
         'enumValues': ['micro', 'klein', 'middelgroot', 'groot'], 'description': 'De grootteklasse die bepaalt welke jaarrekening wordt gedeponeerd.'},
        date_property('datumDeponering', 'Datum deponering', 'De dag waarop de jaarrekening binnenkwam.', 'Jaarrekening'),
    ],
    'roles': [R_DIRECTOR, ('Medewerker deponeringen', 'handler', 'De medewerker die deponeringen ontvangt en bewaakt.'),
              ('Openbaar Ministerie', 'stakeholder', 'Het Openbaar Ministerie, dat te laat deponeren kan vervolgen.'), R_LEAD],
    'documents': [('Jaarrekening', 'De gedeponeerde jaarrekening.', False),
                  ('Signaal aan het OM', 'Het signaal aan het Openbaar Ministerie dat de jaarrekening te laat is.', False, 'Uitgaand')],
    'results': [done_result('Gedeponeerd', 'De jaarrekening ligt ter inzage.'),
                ('Te laat gedeponeerd', 'De jaarrekening kwam na de uiterste deponeerdatum binnen.', 'P10Y', 'vernietigen'),
                ('Overgedragen', 'De jaarrekening is niet gedeponeerd. Het signaal is doorgegeven aan het Openbaar Ministerie.', 'P10Y',
                 'vernietigen')],
    'statuses': [
        status('Wacht op deponering', 'Het boekjaar is voorbij. We wachten op de jaarrekening tot de uiterste deponeerdatum.', 'Bewaking',
               'intake', waiting='applicant'),
        status('Ontvangen', 'De jaarrekening is binnen.', 'Verwerking', 'review',
               checklist=['Jaarrekening controleren op volledigheid']),
        status('Te laat gesignaleerd', 'De uiterste deponeerdatum is voorbij en de jaarrekening is er niet. Het bestuur krijgt een herinnering.',
               'Bewaking', 'in-progress', waiting='applicant', checklist=['Bestuur herinneren aan de deponeringsplicht']),
        status('Te laat', 'Het bestuur is herinnerd en de jaarrekening is er nog niet. Het signaal aan het Openbaar Ministerie wordt samengesteld.',
               'Signalering', 'in-progress', waiting='applicant', checklist=['Signaal aan het OM samenstellen']),
        status('Afgehandeld', 'De jaarrekening ligt ter inzage in het Handelsregister.', None, 'closed', final=True),
        status('Overgedragen', 'Het signaal over de ontbrekende jaarrekening is doorgegeven aan het Openbaar Ministerie.', None, 'closed',
               final=True, off=True),
    ],
    # The five steps of board DqCaseAnnualAccounts. A filing that never came reads as a missed step 2.
    'steps': [('Termijn bewaken', 'Wacht op deponering', 'Bewaak de uiterste deponeerdatum.'),
              ('Deponering', 'Ontvangen', 'Controleer de jaarrekening en leg die ter inzage.'),
              ('Te laat gesignaleerd', 'Te laat gesignaleerd', 'Herinner het bestuur aan de deponeringsplicht.'),
              ('Signaal aan het OM', 'Te laat', 'Stel het signaal samen en geef het door aan het Openbaar Ministerie.'),
              ('Afgesloten', 'Afgehandeld', 'De jaarrekening ligt ter inzage, of het signaal is overgedragen.')],
    'buttons': [('send-reminder', 'Herinnering sturen', 'Te laat', None, None),
                ('register-filing', 'Deponering registreren', 'Ontvangen', None, 'Check'),
                ('signal-prosecutor', 'Signaal aan het OM verzenden', 'Overgedragen', None, None)],
    'header': ['send-reminder', 'signal-prosecutor'],
    'primary': 'register-filing',
    'tabs': list(REGISTRATION_TABS),
    'transitions': [
        ('Wacht op deponering', 'Ontvangen', 'Jaarrekening ontvangen', 'Accounts received',
         [{'type': 'requiredDocument', 'documentType': 'Jaarrekening'}, {'type': 'requiredField', 'field': 'datumDeponering'}]),
        ('Wacht op deponering', 'Te laat gesignaleerd', 'Te laat markeren', 'Mark as late',
         [{'type': 'dateReached', 'field': 'deadline', 'after': True}]),
        ('Te laat gesignaleerd', 'Te laat', 'Herinnering sturen', 'Send a reminder', [],
         [{'type': 'notify', 'roleName': 'Bestuurder',
           'message': 'De jaarrekening is niet gedeponeerd en de uiterste deponeerdatum is voorbij. Deponeer de jaarrekening zo snel mogelijk.'}]),
        ('Te laat gesignaleerd', 'Ontvangen', 'Jaarrekening ontvangen', 'Accounts received',
         [{'type': 'requiredDocument', 'documentType': 'Jaarrekening'}, {'type': 'requiredField', 'field': 'datumDeponering'}]),
        ('Te laat', 'Ontvangen', 'Jaarrekening ontvangen', 'Accounts received',
         [{'type': 'requiredDocument', 'documentType': 'Jaarrekening'}, {'type': 'requiredField', 'field': 'datumDeponering'}]),
        ('Te laat', 'Overgedragen', 'Signaal aan het OM geven', 'Signal the public prosecutor',
         [{'type': 'requiredDocument', 'documentType': 'Signaal aan het OM'}]),
        ('Ontvangen', 'Afgehandeld', 'Ter inzage leggen', 'Make available for inspection'),
    ],
}

TERUGDRAAIEN = {
    'identifier': 'kvk-uitschrijving-terugdraaien',
    'title': 'Uitschrijving terugdraaien',
    'shortName': 'Terugdraaien',
    'category': CATEGORY,
    'colour': 'green',
    'icon': 'Restore',
    'group': GROUP,
    'description': 'Een eenmanszaak die is uitgeschreven terwijl de ondernemer gewoon doorwerkte, kan binnen zes weken na de '
                   'bevestigingsbrief de uitschrijving laten terugdraaien. Met bewijs van onafgebroken activiteit blijft het KVK-nummer '
                   'hetzelfde. Daarna kan alleen een nieuwe inschrijving.',
    'purpose': 'Een onderneming die nooit is gestopt staat weer als actief in het Handelsregister, onder hetzelfde KVK-nummer.',
    'trigger': 'Formulier 18 met bewijs van activiteit na de uitschrijfdatum.',
    'subject': 'Terugdraaien van een uitschrijving',
    'deadline': 'P2W',
    'personalData': ['naw', 'bsn'],
    'remedy': REMEDY_BEZWAAR,
    'flowDescription': 'Verzoek met bewijs, controle van termijn en activiteit, terugdraaien of weigeren.',
    'properties': base_properties(
        date_property('datumBevestigingsbrief', 'Datum bevestigingsbrief', 'De datum op de brief die de uitschrijving bevestigde.',
                      'Registratie'),
    ),
    'roles': [R_ENTREPRENEUR, R_HANDLER, R_LEGAL, R_LEAD],
    'documents': [('Formulier 18', 'Het verzoek om de uitschrijving terug te draaien.', True),
                  ('Bewijs van activiteit', 'Facturen, opdrachtbevestigingen of een verklaring van de accountant van na de uitschrijfdatum.',
                   True), DOC_SUPPLEMENT, DOC_CONFIRMATION, DOC_REFUSAL],
    'results': [done_result('Teruggedraaid', 'De uitschrijving is teruggedraaid. Het KVK-nummer is ongewijzigd.'), RESULT_REFUSED,
                RESULT_WITHDRAWN],
    'statuses': registration_statuses('Afgehandeld', 'De uitschrijving is teruggedraaid. De ondernemer heeft een bevestiging.',
                                      check_items=['Termijn van zes weken controleren', 'Bewijs van activiteit beoordelen']),
    'steps': registration_steps('Afgehandeld'),
    'transitions': registration_transitions('Afgehandeld', 'Uitschrijving terugdraaien', 'Reverse the deregistration',
                                            done_fields=('datumBevestigingsbrief', 'datumInschrijving'),
                                            done_documents=('Formulier 18', 'Bewijs van activiteit'),
                                            notify_message='De uitschrijving is teruggedraaid. Uw KVK-nummer blijft hetzelfde.'),
}


if __name__ == '__main__':
    write_package(
        manifest('handelsregister-mutaties', 'Handelsregister: wijzigen en uitschrijven',
                 'Ten case types for changes, deregistration, UBO filings and annual accounts.',
                 'Case types for what follows a registration: a new branch, a change of address, trade name or activities, a move that '
                 'writes the new address into the organisation register, an officer, '
                 'a continuation under a new KVK number, deregistration of a sole proprietorship or partnership, dissolution of a legal '
                 'entity (turboliquidatie or liquidation), a UBO filing (an unsupplemented filing is handed over to the Minister of '
                 'Finance), the annual accounts (late after twelve months, then a signal to the public prosecutor, no bezwaar) and '
                 'reversing a deregistration. Installed on request: occ dossiq:package:install handelsregister-mutaties. Generated by '
                 'scripts/packages/handelsregister/mutaties.py.'),
        [NEVENVESTIGING, WIJZIGING, VERHUIZING, FUNCTIONARIS, VOORTZETTING, UITSCHRIJVING, ONTBINDING, UBO, DEPONERING, TERUGDRAAIEN],
    )
