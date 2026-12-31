# case-messages Specification

## Purpose
A handler writes a message from the case type's templates instead of from nothing.

## Requirements

### Requirement: Choosing a message template fills the message

A compose surface SHALL offer the active templates of the case's case type that fit its channel (a template without a
channel fits every channel). Choosing one SHALL fill the subject and the body with that template rendered for the case,
and both SHALL stay editable. Without fitting templates the surface SHALL show no template choice.

#### Scenario: DqSendMessage
@e2e exclude covered by tests/vitest/messageTemplateSelect.spec.js::lists the case type's templates that fit the channel, a template without one fits every channel and ::fills the message with the template rendered for this case (vitest); the fill is emitted to the form, whose subject and message stay ordinary editable fields

- **GIVEN** a Woo case whose case type has a status update template for the Berichtenbox
- **WHEN** the handler opens Bericht and chooses that template
- **THEN** Subject and Message read the template filled for this case, and the handler can still change both
