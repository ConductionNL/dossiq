# Design

Decode on read, not on write. The case schema types an answer's `value` as text and the edit form relies on
reading that text back (`readStoredAnswer`), so writing arrays would change the register contract for every
reader. The `answers` map is built in one place (`withAnswers`); decoding there makes `{{answers.x}}` (a
whole placeholder keeps the value's type in OpenRegister's `FlowValueRenderer`) and `{{answers.x.0}}` work.

Only text starting with `[` or `{` that decodes to an array is decoded, so `12`, `true` and `"x"` stay text
and a free-text answer like `[let op] ...` stays as typed.
