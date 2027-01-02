# Tasks

- [x] BRK and WOZ: point the dossiq adapters and registrars at integriq's property sources from integriq#5310 (BRK in #11286; WOZ, with the address search from integriq#6274, in the stacked PR)
- [ ] PDOK Locatieserver: add the integriq source (in integriq), then point dossiq at it
- [ ] Appointments: add JCC, Qmatic and REST appointment providers in integriq behind one appointment seam, then point dossiq's backends at it (see `openspec/changes/appointment-backends-spec/` in dossiq). Seam and REST provider: dossiq#11322 (`IntegriqAppointmentSeam`, integriq `OCA\Integriq\Appointment`); the JCC provider is dossiq#11323 (integriq `JccAppointmentProvider`); Qmatic follows
- [ ] Tests on both sides
