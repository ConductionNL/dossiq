# Design

- The flag lives on the role (organisation data), not in app config: which team holds whose work is the
  organisation's tree, and the tree is already where the team is found (`ncGroupId`, `parentRoleId`).
- `teams()` keeps its shape. A team whose queue holds more than its own group carries an extra `groupIds` list; the
  others do not, so callers that compare whole entries (primary team, hand-over) see no difference.
- Descendants are found through the existing cycle-safe `ancestorIds`; unbound roles, the admin group and repeats are
  skipped.
- A member of a sub-team keeps the sub-team as team: inclusion goes down, never up.
- Rights are untouched: a member still reads only the cases the matrix grants; the queue only stops narrowing them
  to one group.
