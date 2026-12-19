-- Sessions a program offers but does not count on.
--   optional   1 for an easy cardio session on a free day, or the bonus session; 0 for the
--              program's own training days (lifting or cardio)
--   only_week  the one week a session belongs to (the bonus, in the hardest week); null for
--              every week
-- Until now every cardio session was an optional easy one: cardio days are new.
ALTER TABLE program_sessions
    ADD COLUMN optional  TINYINT(1)       NOT NULL DEFAULT 0 AFTER kind,
    ADD COLUMN only_week TINYINT UNSIGNED NULL     AFTER optional;

UPDATE program_sessions SET optional = 1 WHERE kind = 'cardio';
