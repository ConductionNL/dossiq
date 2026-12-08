# E-mail bij zaken

Een mail die bij een zaak hoort, zet je op die zaak vanuit Nextcloud Mail, waar je hem leest. Je hoeft de mail niet te downloaden en opnieuw te uploaden. Het bericht en de bijlagen worden documenten van de zaak.

## Vanuit een mail in Nextcloud Mail

Open een mail in Nextcloud Mail en klik op **Verbindingen**. Het paneel Verbindingen van OpenRegister opent naast het bericht. Het biedt twee mogelijkheden voor een zaak.

![Een mail aan een zaak koppelen vanuit Nextcloud Mail](/screenshots/case-email-connect-from-mail.png)

### De mail op een bestaande zaak zetten

Typ onder **Zaak** een zaaknummer of woorden uit de titel en kies de zaak. Het paneel koppelt de mail eraan. Dossiq zet de mail daarna op de zaak:

- het bericht zelf als `.eml`-document van het type **E-mail**,
- elke bijlage als document van het type **Bijlage**,

allemaal gemarkeerd als inkomend, elk in de map van de zaak en gekoppeld aan de zaak. Heeft een partij van de zaak het adres van de afzender, dan is die partij de correspondent van de documenten.

### Een nieuwe zaak maken van de mail

Klik op **New case from this mail**. Het eigen dialoogvenster **Nieuwe zaak** van Dossiq opent, hetzelfde als **Nieuwe zaak** in Dossiq: de vragen van het zaaktype, de keuze van de aanvrager en de controle op dubbele zaken. Het onderwerp staat al ingevuld als titel, de tekst als omschrijving en e-mail als intakekanaal. Maak je de zaak aan, dan koppelt het paneel de mail eraan. De mail en de bijlagen komen dan op dezelfde manier op de nieuwe zaak.

![De mail en de bijlage op de zaak](/screenshots/case-email-filed-on-the-case.png)

### Waar je op kunt rekenen

- **Alleen je eigen mail.** Het bericht wordt gelezen als jou, uit je eigen Mail-account, bericht en map. Koppel je een verwijzing naar de mail van iemand anders, dan wordt er niets op de zaak gezet.
- **Eén keer opgeslagen.** Koppel je een mail die de zaak al heeft, dan wordt er niets opnieuw opgeslagen.
- **Opslaan maakt de koppeling nooit ongedaan.** Kan een bestand niet worden opgeslagen, dan blijft de mail gekoppeld en noemt het serverlog het bestand.
- **De zaak laat het zien.** De mail staat op het tabblad **E-mail** van de zaak, de `.eml` en de bijlagen op het tabblad **Bestanden**.

## Een gedeelde mailbox

Een postbus kan rechtstreeks Dossiq vullen. Je kiest een Nextcloud Mail-account in de mailinstellingen van Dossiq. Elk bericht gaat door de intakefilters, en elk bericht laat een regel achter in het intakelogboek. Een behandelaar kan een gelogd bericht op een zaak naar keuze zetten, of er een nieuwe zaak van maken. Zie [Filters voor inkomende mail](inbound-mail-filters.md).

## Schrijven aan de aanvrager

Elk zaaktype kan e-mailsjablonen hebben. Een sjabloon vult een concept in Nextcloud Mail met de waarden van de zaak. Dossiq verstuurt zelf geen mail: je controleert het concept en verstuurt het vanuit Mail.

## Wat het nodig heeft

- De Nextcloud Mail-app met een account voor de persoon die mail op zaken zet.
- OpenRegister, dat het paneel Verbindingen in Mail levert.

Het gedrag is beschreven in `openspec/specs/case-email-integration/spec.md` en `openspec/specs/friendly-case-create-form/spec.md` (REQ-FCF-011). De stromen zijn van begin tot eind getest met `tests/e2e/mail-to-case.spec.ts`.
