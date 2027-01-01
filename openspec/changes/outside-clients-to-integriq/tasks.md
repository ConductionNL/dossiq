# Tasks

- [ ] BRK and WOZ: point the dossiq adapters and registrars at integriq's property sources from integriq#5310 (done)
- [ ] PDOK Locatieserver: add the integriq source (in integriq), then point dossiq at it
- [ ] Appointments: add JCC, Qmatic and REST appointment providers in integriq behind one appointment seam, then point dossiq's backends at it (see `openspec/changes/appointment-backends-spec/` in dossiq). Seam and REST provider: dossiq#11322 (`IntegriqAppointmentSeam`, integriq `OCA\Integriq\Appointment`); JCC and Qmatic ride on it, their own providers follow
- [ ] Tests on both sides
