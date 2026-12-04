# Tasks: message-template-sent-on-its-moment

- [ ] 1.1 Map each `moment` to the case event that reaches it (case created, status changed, information requested, term extended, decision recorded, case closed)
- [ ] 1.2 On that event, send the case type's active template with that moment through its channel, once per case and moment, filed on the case (PHPUnit)
- [ ] 1.3 An opted-out applicant receives only the statutory moments (decision recorded)
- [ ] 1.4 Live: a case with the shipped templates sends its acknowledgement on creation and nothing twice (decision 139)
