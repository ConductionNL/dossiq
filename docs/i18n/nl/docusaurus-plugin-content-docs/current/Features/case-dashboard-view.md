# Zaakdashboard

Op de zaakpagina werkt een behandelaar aan één zaak. Je komt er vanuit de
lijst Zaken, vanuit Mijn werk of vanuit elke lijst die een zaak noemt.

![Zaakdashboard](/screenshots/case-dashboard-view.png)

## De identiteitsregel

De eerste regel onder de titel zegt op welke zaak je zit: het zaaknummer,
het zaaktype, de huidige status als badge, de behandelaar aan wie de zaak is
toegewezen en hoeveel dagen er nog over zijn tot de termijn. Een te late zaak
toont het aantal dagen te laat, in rood. Een zaak zonder status toont
Onbekend in plaats van niets. Een lege badge en een niet ingestelde status
zien er namelijk hetzelfde uit, en maar één van de twee moet je oplossen. Een
zaak zonder termijn toont helemaal geen aftelling.

Boven die regel staat een kruimelpad: Zaken, gevolgd door deze zaak. De eerste
kruimel brengt je terug naar de lijst zonder via het menu te gaan. Hij neemt
de query van de zaakpagina mee, zodat een zoekopdracht of filter in de URL de
weg heen en terug overleeft. De laatste kruimel is de pagina waar je op staat,
dus die is geen link.

## De panelen

Onder de statusknoppen staat één strook tabbladen met elk paneel over de
zaak, in de volgorde waarin het werk loopt: Gegevens, Documenten, Partijen,
Taken, Communicatie. Bestanden, Notities, Mail en Gerelateerde zaken volgen
daarna, totdat elk ervan opgaat in zijn buur. Deelzaken, Locaties, Afspraken
en Besluiten sluiten de strook af. Alleen het open tabblad laadt. Een zaak
openen vuurt dus geen verzoek af voor de vijf panelen waar je niet om vroeg.

## De historie

De zaak houdt één historie bij, en die staat in de zijbalk onder Historie. Het
is de audittrail van het zaakobject: elke aanmaak, wijziging en verwijdering,
nieuwste eerst, met wie het deed en wanneer. Open een regel om te zien welke
velden veranderden en wat de oude waarde was. De filters Actie en Gebruiker
beperken de lijst. Zo vraag je wat één collega deed zonder langs alle anderen
te lezen.

Drie dingen doet de historie nog niet, en elk ervan is een wijziging in het
platform, geen instelling. Ze opent op elke regel in plaats van alleen op
schrijfacties, dus leesacties staan in de lijst totdat je ze wegfiltert. Er is
geen export, dus een historie die je aan iemand buiten het systeem moet geven,
kopieer je nog met de hand. En ze bevat alleen auditregels: een geüpload
document, een notitie en een verstuurde mail staan niet naast een
statuswijziging. Een samengevoegde feed per object is namelijk de
activiteiten-leaf van OpenRegister, en die bestaat nog niet.

De zaakpagina had vroeger een tweede historietabblad, Versiegeschiedenis, dat
dezelfde auditregels als veldverschillen liet zien. Dat is van deze pagina
verdwenen. Andere detailpagina's hebben het nog wel.

## Volgende stap

Stel de statussen waar een zaak doorheen gaat in via
[Zaaktypen inrichten](../user-guide/admin/01-configure-case-types.md).
