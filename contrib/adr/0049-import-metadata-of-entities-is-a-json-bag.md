# 0049. What the import keeps about an entity is a JSON bag of metadata

- **Status:** Accepted
- **Date:** 2026-12-31
- **Applies to:** `api/src/Entity/**`, `api/src/DataImport/**`, `api/src/Provider/*/DataImporter/**`

## Context

The import sometimes needs to remember something about a row that isn't the provider's data and that nothing but the
import reads, for example that it derived a track's kind itself (#359). A column per such flag widens the tables, needs
a migration on three engines each time, and puts import bookkeeping next to the data the API serves.

## Considered options

1. **A column per flag**: typed and queryable, but every flag is a schema change, and the columns multiply.
2. **A JSON column of metadata, behind an interface, a trait and a value type**: one column per table, new flags need
   no migration; JSON can't be queried portably across SQLite, MariaDB and Postgres.
3. **A separate key-value table**: no change to the entity tables, but a join or extra query for every read, and rows
   to collect when their entity goes.

## Decision

We will keep what the import derives about an entity for its own use in its metadata (option 2): entities implement
`MetadataAwareInterface` with `MetadataTrait`, a nullable JSON `metadata` column, read and written as an
`Entity\Metadata` value (a parameter bag whose changes are copies). Only the import reads it.

## Consequences

- A new flag is a key, not a migration; an entity gets metadata once, with its column.
- Metadata can't be filtered on in SQL: code selects by other columns and reads the metadata in PHP.
- Metadata isn't validated by the schema; each key's writer owns its meaning.

## Compliance

- Values only the import reads and that aren't the provider's data go in metadata, not in a new column.
- Metadata is read and written through `getMetadata()` / `setMetadata()` of `MetadataAwareInterface`, keys are
  constants of the class that writes them.
- DTOs, converters and controllers don't read metadata; no query filters on the JSON.
