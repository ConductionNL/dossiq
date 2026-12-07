# mandate-matrix (delta)

## ADDED Requirements

### Requirement: Every mandate question is asked of decidiq

dossiq MUST answer every mandate question (may this person perform this act for this amount, which authorities does a person hold, who may perform an act the requester may not, and the record of a use) by asking decidiq's delegatie- en mandaatregister in-process, and MUST keep no mandate matrix of its own. When decidiq is not installed or cannot be read, every mandate question MUST be refused (fail closed).

#### Scenario: The guard asks decidiq and records the use

- GIVEN a case type whose transition requires the act of its `mandaatCategorie`, and a person decidiq authorises for that act
- WHEN the person makes the transition
- THEN the transition proceeds and decidiq's use log holds one use naming the person, the act, the case and the delegation

#### Scenario: A refused act goes to someone who may

- GIVEN a person decidiq refuses for an act on a case
- WHEN they escalate
- THEN an OpenRegister user task opens on the case whose candidates are the accounts and groups decidiq names as holders of that act for that amount

#### Scenario: No decidiq, no mandate

- GIVEN decidiq is not installed
- WHEN any mandate question is asked
- THEN it is refused
