# Sanne's work instruction session carries the start board's meta line

## Why
Board kvk/LpStart lists Sanne's 15:30 session as the fourth "Vandaag eerst" row, with the meta line
"geldt vanaf 1 december · online sessie van Iris Brouwer". Since launchpad #3324 that row comes from her calendar
event "Werkinstructie UBO-opgave 2.3" and its meta line reads the event's description, which still says
"De nieuwe verdeling van de aandelen naast de inschrijving van de bv leggen.".

## What changes
Configuration only (example set `kvk`, no code): the description of Sanne's appointment `kvk-ubo-sanne`. The name
comes from the cast (`{{cast:iris.displayName}}`). Iris's and Ruud's copies of the session keep their descriptions.
