# Design

The mechanism exists: `StatusPublicLabels::publicDescriptionOf()` reads the translatable `publicDescription`
(language map, the reader's language first, then nl), the case schema materialises it as
`statusPublicDescription`, and `CaseSteps::fold()` hands it to the portal per step. Nothing falls back to the
internal `description` (a disclosure nobody chose), so the package must write the public words itself.

The descriptions go into the package JSON directly. `scripts/packages/handelsregister/inschrijving.py` no longer
reproduces the package (it already lacks the remedy `onExpiry` and the refuse button `variant` that were added by
hand), so regenerating would drop those; bringing the generator back in line is out of scope.

Words (nl): Ontvangen "We hebben je opgave ontvangen."; Afspraak gepland "Je hebt een afspraak op een
KVK-kantoor. Neem je identiteitsbewijs mee."; Identiteit vastgesteld "We hebben aan de balie je identiteit
gecontroleerd."; In behandeling "We controleren of je opgave juist en volledig is."; Wacht op aanvulling "We
wachten op gegevens of stukken van jou. De termijn staat stil tot we ze hebben."; Beoordeling "Je opgave is
gecontroleerd. We nemen nu een besluit."; Ingeschreven "Je onderneming staat in het Handelsregister. Je krijgt een
bevestiging met je KVK-nummer."; Geweigerd "We hebben je opgave geweigerd. In het besluit staat waarom en hoe je
bezwaar maakt."; Ingetrokken "Je hebt je opgave ingetrokken."
