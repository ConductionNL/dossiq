# KvK parties carry the shared master entity

## Why
Pipelinq's company page reads a party's cases from Dossiq by master entity (`CaseLeafProvider::byMasterEntity`).
The `kvk` set's `kvkCompany` and `brpPerson` parties carry no `masterEntityRef`, so Pipelinq shows "Alle 0 zaken"
(board PqCompany draws four cases for Groenwerk Van Dijk B.V.). Dossiq's own party panel reads Pipelinq's tickets by
the same ref.

## What changes
- The eight companies get `6b766b00-0000-4000-8000-0000<KVK number>` (inline `{{cast:<org>.kvk}}`); Fenna Roelofs,
  Tim Bos and Sem de Bruijn (Pipelinq clients as persons) get `6b766b00-0000-4000-8001-0000000000nn` (01, 02, 03).
  Pipelinq's `kvk` set carries the same refs (pipelinq#4493). Configuration only.
