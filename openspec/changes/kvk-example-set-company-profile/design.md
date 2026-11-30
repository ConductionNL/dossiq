# Design

The cast is the single source of the company data. A whole-value placeholder (`"officers": "{{cast:groenwerkbv.officers}}"`)
is replaced by the cast value itself (a list stays a list), and OpenRegister fills the `{{date:n}}` days inside it.
Quoting the fields one by one keeps the object readable and lets an app leave a field out.
