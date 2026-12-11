# Een portaalvergoeding betalen

Een formulier op het portaal kan een vergoeding hebben. Als een inwoner het
verstuurt, toont portaliq "Pay `{amount}` now" en vraagt het de zaakapp om de
betaling. Dossiq beantwoordt dat verzoek met de betaalactie `payFee`: het zet
de vergoeding als `leges`-betaalverzoek in shillinq op de zaak die de inwoner
net heeft ingediend, en geeft de checkout van shillinq terug. Dossiq rekent
geen geld uit en slaat geen geld op. De betaalstatus van de zaak wordt uit
shillinq gelezen, net als bij elk ander betaalverzoek.

## Inrichten

1. Zet op het portaalzaaktype in portaliq `portalFee.payAction` op `payFee`.
   Het bedrag, de valuta en de omschrijving komen uit de vergoeding van het
   formulier (of uit `portalFee` van het zaaktype als het formulier er geen
   heeft).
2. Geef dossiq in shillinq de actie `payment.request`: voeg `dossiq` toe aan
   `payment.request` in de instelling `paymentActionApps`. Zonder dat geeft
   elke betaalpoging "payment unavailable" terug.
3. Richt in shillinq een live betaalprovider in. Zonder provider wordt het
   betaalverzoek wel aangemaakt (een behandelaar ziet het op de zaak), maar
   krijgt de inwoner geen checkout.
4. Voeg de checkout-host van de provider toe aan de **Payment hosts** van het
   portaal in portaliq.

Na het betalen keert de inwoner terug naar het adres dat in shillinq is
ingesteld (`portal_payment_redirect_url`), niet naar de portaalpagina waar hij
vandaan betaalde.

## Wat de inwoner wel en niet kan

- Alleen een inwoner die is ingelogd op niveau `substantial` of hoger kan betalen.
- Hij kan alleen betalen voor een zaak die van hem is: het zaaknummer, de
  eerdere referentie of het id van de zaak moet een zaak noemen die zijn
  portaalsubject draagt.
- Een zaak die betaald is of waarvoor de betaling is kwijtgescholden, heeft
  niets te betalen.
- Staat er al een betaalverzoek op de zaak, dan wordt een tweede geweigerd
  (`payment_pending`).

## Technisch

`POST /index.php/apps/dossiq/api/portal/fee/pay`, aangeroepen door portaliq met
een ondertekende `X-Portal-Subject`-assertion en de body
`{reference, amount, currency, description, returnUrl}`. Antwoordt
`201 {checkoutUrl, paymentIntentId, paymentRequestId}`, of 400 `invalid`,
401, 403, 404 `not_found`, 409 `nothing_to_pay` of `payment_pending`, 503
`payment_unavailable`. Spec: `openspec/specs/portal-contribution` (gearchiveerde change `openspec/changes/archive/2026-11-29-portal-fee-pay-action`).

De pagina waar de inwoner na het betalen op terugkomt, leest de status live
via de actie `feeStatus`: `POST /index.php/apps/dossiq/api/portal/fee/status`
met `{reference}` en dezelfde assertion (`substantial`). Dossiq vraagt het op
dat moment aan shillinq, zodat "betaald" meteen zichtbaar is en niet pas na de
projectie van elk uur. Antwoordt `200 {reference, paymentState,
paymentStateCheckedAt}` (`stale` als shillinq niet te lezen is), of 400, 401,
403, 404 `not_found`, 503 `payment_unavailable`.
