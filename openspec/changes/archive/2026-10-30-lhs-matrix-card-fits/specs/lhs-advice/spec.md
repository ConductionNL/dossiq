# lhs-advice Delta

**Status**: proposed
**Scope**: dossiq
**OpenSpec changes**:

- [lhs-matrix-card-fits](../../)

## Purpose

The LHS matrix card is as high as the matrix.

## ADDED Requirements

### Requirement: The LHS matrix card fits the matrix

The LHS advice page SHALL size the matrix card to its content, with no empty band above or below the matrix.

#### Scenario: DqEnforcement

- **WHEN** a handler opens an LHS advice
- **THEN** the matrix starts right under the card's subtitle and the card ends under its last row
