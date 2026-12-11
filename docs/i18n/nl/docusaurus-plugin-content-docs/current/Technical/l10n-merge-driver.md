# De vertaalcatalogi mergen

Voer deze regels één keer per clone uit:

```bash
git config merge.l10n.name 'l10n catalogue key-wise merge'
git config merge.l10n.driver 'node tools/merge-l10n.js %O %A %B %P'
```

`npm install` doet dit voor je. In een clone die al geïnstalleerd is, voer je ze met de hand uit.

## Waarom dit bestaat

`l10n/source/en.json` en `l10n/source/nl.json` (en daarna `l10n/en.json` en `l10n/nl.json`) groeiden vroeger aan de onderkant. Elke nieuwe sleutel kwam na de laatste. Twee branches die elk een string toevoegden, schreven daarom dezelfde laatste regel, en git weigerde de merge.

Dat kostte echt tijd. Van de laatste 20 gemergde pull requests raakten er 14 beide catalogi. Eén branch had vijf mergerondes nodig om binnen te komen.

Twee wijzigingen nemen dat weg.

**De catalogi zijn gesorteerd.** Een nieuwe sleutel komt naast zijn alfabetische buren te staan in plaats van aan het eind. "Add a case" en "Zoom to fit" staan duizenden regels uit elkaar, dus twee branches die verschillende strings toevoegen, bewerken niet langer dezelfde plek. `npm run test:l10n` faalt als een catalogus uit de volgorde raakt, en `npm run test:l10n:write` zet hem terug.

**Wat overblijft, wordt per sleutel gemerged.** `tools/merge-l10n.js` leest alle drie de versies als verzamelingen sleutels, niet als regels. Een sleutel die één kant toevoegde, blijft staan. Een sleutel die één kant verwijderde, verdwijnt. Een sleutel die maar één kant opnieuw vertaalde, krijgt de tekst van die kant.

Alleen een sleutel die beide kanten verschillend vertaalden, is een conflict. Je krijgt dan de gebruikelijke markeringen, en het bestand is pas weer te parsen als je er één kiest. Dat is bewust: een kapotte catalogus laat `npm run test:l10n` luid falen, terwijl een stille keuze iemands vertaling zou laten vallen zonder dat je iets op het scherm ziet.

De gegenereerde `l10n/en.js` en `l10n/nl.js` volgen hun bron, dus de driver leest die ook. Een schone merge van zo'n bestand is byte voor byte gelijk aan `npm run l10n:build`.

## Waarom de configregel niet in de repository staat

`.gitattributes` noemt de driver. Het kan het commando niet meeleveren, want git weigert een commando uit te voeren dat een repository meelevert. Anders zou elke branch die je ophaalt code op je machine kunnen draaien.

Dus de naam staat in de repository en het commando in je lokale config. Zonder die config valt git terug op de gewone merge en krijg je de conflicten die je eerder had. Er gaat niets stuk, het is alleen trager.

## De ene merge die nog wel conflicteert

Een branch die je aanmaakte voordat dit binnenkwam, heeft geen `.gitattributes`. Git leest merge-attributen uit je werkmap, dus juist de merge die het bestand binnenhaalt, kan de driver nog niet gebruiken. Die merge conflicteert één keer, op de catalogi. Elke merge daarna is schoon.

Los het niet op met `git checkout --theirs`. Dan neem je de hele catalogus van development over en verlies je je eigen Nederlandse vertalingen. Draai de driver in plaats daarvan met de hand, op de drie versies die git al heeft gestaged:

```bash
git merge origin/development     # conflicts on the catalogues

for f in $(git diff --name-only --diff-filter=U -- l10n); do
  git show ":1:$f" > /tmp/l10n-base || : > /tmp/l10n-base
  git show ":2:$f" > /tmp/l10n-ours
  git show ":3:$f" > /tmp/l10n-theirs
  node tools/merge-l10n.js /tmp/l10n-base /tmp/l10n-ours /tmp/l10n-theirs "$f" \
    && cp /tmp/l10n-ours "$f" && git add "$f"
done

npm run test:l10n                # must exit 0
```

Gecontroleerd op de echte catalogi: de sleutels van beide branches blijven bestaan, de Nederlandse vertalingen blijven bestaan, en beide bestanden komen gesorteerd uit de merge.

## Waarom niet merge=union

`union` behoudt beide kanten van elke hunk. Bij een JSON-object levert dat twee items op zonder komma ertussen, of twee sluitaccolades. De catalogus is dan niet meer te parsen, en elke string in de app valt terug op zijn kale sleutel. `union` is veilig voor changelogs, niet voor gestructureerde data.

## Een string toevoegen

Hieraan verandert niets:

```bash
npm run test:l10n:write   # extracts new keys into en.json, sorts both catalogues
# translate the new keys in l10n/source/nl.json, then npm run l10n:build
npm run l10n:build        # regenerates the browser catalogues
npm run test:l10n         # must exit 0
```

Zet je Nederlandse vertaling waar je wilt in `nl.json`. De volgende `test:l10n:write` sorteert hem op zijn plek.

## Controleer of de driver geregistreerd is

```bash
git config --get merge.l10n.driver
```

Een leeg antwoord betekent dat je nog regel voor regel merget. Voer dan de twee regels bovenaan deze pagina uit.
