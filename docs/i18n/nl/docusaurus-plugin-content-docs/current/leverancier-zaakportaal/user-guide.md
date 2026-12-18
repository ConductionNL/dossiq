# Leverancier Zaakportaal: gebruikershandleiding

Deze handleiding helpt leveranciersmedewerkers en gemeenteambtenaren
bij het gebruik van het leveranciersportaal.

## Inloggen met eHerkenning

1. Klik op de inlogknop op de inlogpagina van het portaal.
2. Kies je eHerkenningsmakelaar en log in.
3. Het portaal controleert je KvK-nummer tegen de geregistreerde
   leverancier. Bij een onbekende of gedeactiveerde leverancier krijg je
   de melding "Onbekende leverancier (KvK-nummer niet geregistreerd)"
   of "Leverancier is inactive".
4. Na een geslaagde inlog krijg je een sessie van 2 uur. 15
   minuten voor het verlopen wordt de sessie op de achtergrond vernieuwd. Verloopt
   de sessie echt, dan word je teruggestuurd naar de inlogpagina.

## Rollen en zichtbaarheid

| Rol         | Zichtbare tabs                                                     |
|-------------|--------------------------------------------------------------------|
| admin       | dashboard, profile, tenders, contracts, invoices, messages, team   |
| finance     | dashboard, profile_limited, invoices, messages                     |
| contracts   | dashboard, profile, contracts, tenders, messages                   |
| sales       | dashboard, profile, tenders, messages                              |
| read_only   | dashboard, profile_limited, messages                               |

Alleen de rollen `admin` en `contracts` kunnen een contractverlenging
aanvragen. De rol `read_only` kan geen wijzigingen in stamgegevens
indienen.

## Dashboard

Het dashboard toont vier kaarten:

- **Tenders**: totaal aantal, plus het aantal gegund, in evaluatie en afgewezen
- **Facturen**: totaal aantal, plus het aantal meer dan 90 dagen te laat, het aantal in
  dispuut en een ouderdomsanalyse (0-30 / 31-60 / 61-90 / 90+)
- **Contracten**: totaal aantal, plus het aantal binnen het venster van 90 dagen en het
  aantal met automatische verlenging
- **KPI**: beschikbaar zodra je minstens 3 facturen hebt

## Facturen

- Statuslabels: ontvangen (grijs), in beoordeling (blauw), goedgekeurd
  (groen), in dispuut (oranje), afgewezen (rood), betaald (groen).
- Bij `goedgekeurd` zie je de verwachte betaaldatum (invoiceDate +
  routing + betalingstermijn).
- Bij meer dan 90 dagen te laat zie je een rood label.
- Bij een dispuut kun je via "Reactie geven" een bericht plaatsen in de
  zaak.

## Contracten

- Bij contracten die binnen 90 dagen verlopen, verschijnt een
  oranje waarschuwing "Vervalt over [n] dagen".
- Bij `renewalOption: manual_request` en binnen 90 dagen verschijnt
  de knop "Verlenging aanvragen". Die maakt een Dossiq-zaak
  `leverancier-contractverlenging-verzoek` aan.

## IBAN wijzigen (vier ogen)

Een IBAN-wijziging wordt **niet direct** doorgevoerd. Dien je een
nieuw IBAN in (met geldige mod-97-controlecijfers), dan wordt er
een vier-ogenzaak `leverancier-iban-wijziging` aangemaakt. Pas na
goedkeuring door twee gemeenteambtenaren wordt je IBAN gewijzigd.

## KPI's

- **Gemiddelde betaaldagen**: `actualPaymentDate − invoiceDate`
  voor betaalde facturen. Uitschieters boven 200 dagen worden
  uitgesloten.
- **Percentage op tijd**: `betaald-op-of-voor-dueDate / totaal × 100`
- **Dispuutpercentage**: `disputed / totaal × 100`
- **Compliancescore**: gewogen gemiddelde (40% op tijd + 30%
  dispuutvrij + 30% volledigheid)
- Maanden met minder dan 3 facturen krijgen de markering
  "Onvoldoende gegevens".
- Naast je eigen waarden zie je de gemeentelijke benchmark (het gemiddelde
  over alle leveranciers).

## Berichten

- Berichten zijn write-once (onveranderlijke audit trail).
- Bijlagen: maximaal 5 per bericht, elk maximaal 10 MB.
- Toegestane bestandstypen: PDF, PNG, JPEG, WebP, DOC(X), XLS(X).
