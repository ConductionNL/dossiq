# Tasks: set-status-from-item

## 1. Spec

- [x] 1.1 OpenSpec change with the three scenarios

## 2. Build

- [x] 2.1 `StatusMove` reads `statusFrom` (dot path into the item) when `status` and `role` are empty
- [x] 2.2 `DossiqTxSetStatusNode` accepts a step that names only `statusFrom`; the node already passes the item to the handler

## 3. Tests

- [x] 3.1 PHPUnit tests: `StatusMoveTest`, `SetStatusHandlerTest`, `DossiqTransitionNodesTest`
