# The kvk set's appointments carry the boards' place lines

## Why
The agenda cards print an appointment's `location` under its title. Boards kvk/Dashboard and kvk/LpStart both print
Sanne's weekstart as "kamer 3.08 · Ruud Hofstede", and kvk/LpTeamLead prints Ruud's five appointments with their own
second line ("kamer 3.08 · verdeling december", "deponeringen en de signalen aan het OM", "met Esmée Vos en Bas
Wolters · terugbelverzoeken", "online · Iris Brouwer", "met facilitair") and the title "Rooster balie zaterdag 5
december". Live reads "kamer 3.08" / "online" and "Rooster balie zaterdag".

## What changes
Configuration only (example set `kvk`, no code): the location of Sanne's weekstart and of Ruud's five appointments,
and the title of Ruud's balie roster, as the boards print them. Names come from the cast (`{{cast:<key>.displayName}}`).
Nothing generic changes; the agenda widgets read the location as before.
