# Design: company-record-last-changed

One optional property, no migration: existing rows stay valid. A magic table only keeps declared properties, so the seed's value lands only once the schema declares it.
