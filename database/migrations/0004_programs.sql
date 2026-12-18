-- Programs written by Claude, and the log of every call to Claude.
-- All DATETIME columns are UTC; the connection sets time_zone to +00:00.

-- One row per request to the Claude API: what it was for, what it used and what it cost.
CREATE TABLE ai_calls (
    id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id            INT UNSIGNED  NULL,
    program_id         INT UNSIGNED  NULL,
    purpose            VARCHAR(40)   NOT NULL,
    model              VARCHAR(64)   NOT NULL,
    served_model       VARCHAR(64)   NULL,
    status             ENUM('ok', 'refused', 'cut_off', 'error') NOT NULL,
    input_tokens       INT UNSIGNED  NOT NULL DEFAULT 0,
    output_tokens      INT UNSIGNED  NOT NULL DEFAULT 0,
    cache_write_tokens INT UNSIGNED  NOT NULL DEFAULT 0,
    cache_read_tokens  INT UNSIGNED  NOT NULL DEFAULT 0,
    cost_usd           DECIMAL(10,6) NOT NULL DEFAULT 0,
    duration_ms        INT UNSIGNED  NOT NULL,
    request_id         VARCHAR(100)  NULL,
    stop_reason        VARCHAR(40)   NULL,
    error              TEXT          NULL,
    created_at         DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_ai_calls_user (user_id, created_at),
    KEY ix_ai_calls_program (program_id),
    CONSTRAINT fk_ai_calls_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- A program is a week of sessions; code builds the four weeks from it and its scheme.
--   generating  Claude is writing it (the request returned; the work runs on)
--   draft       ready to read; the person starts it or asks for changes
--   failed      could not be made; `failure` says why in a word, `error` has the detail
--   active      started on start_date
--   archived    replaced by a newer draft or program
CREATE TABLE programs (
    id             INT UNSIGNED      NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id        INT UNSIGNED      NOT NULL,
    status         ENUM('generating', 'draft', 'failed', 'active', 'archived') NOT NULL,
    answers        JSON              NOT NULL,
    quiz_version   SMALLINT UNSIGNED NOT NULL,
    revises_id     INT UNSIGNED      NULL,
    revision_note  TEXT              NULL,
    prompt_version VARCHAR(20)       NOT NULL,
    rationale      TEXT              NULL,
    start_date     DATE              NULL,
    failure        VARCHAR(30)       NULL,
    error          TEXT              NULL,
    created_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    finished_at    DATETIME          NULL,
    started_at     DATETIME          NULL,
    KEY ix_programs_user (user_id, status),
    CONSTRAINT fk_programs_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_programs_revises FOREIGN KEY (revises_id) REFERENCES programs (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- The sessions of a program's week. `weekday` is ISO (1 = Monday), chosen by code.
CREATE TABLE program_sessions (
    id         INT UNSIGNED     NOT NULL AUTO_INCREMENT PRIMARY KEY,
    program_id INT UNSIGNED     NOT NULL,
    position   TINYINT UNSIGNED NOT NULL,
    code       VARCHAR(4)       NOT NULL,
    kind       ENUM('training', 'cardio') NOT NULL,
    name       VARCHAR(60)      NOT NULL,
    focus      VARCHAR(160)     NOT NULL,
    weekday    TINYINT UNSIGNED NOT NULL,
    UNIQUE KEY uq_program_sessions_position (program_id, position),
    CONSTRAINT fk_program_sessions_program FOREIGN KEY (program_id) REFERENCES programs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- One prescribed exercise. The id is permanent: logs (step 2) and edits (step 3) refer to it.
-- `rir` is the reps in reserve for the hardest week; code eases the other weeks. Null for cardio.
-- An exercise a program uses cannot be deleted, so the seeder fails loudly rather than
-- breaking a program.
CREATE TABLE program_slots (
    id           INT UNSIGNED      NOT NULL AUTO_INCREMENT PRIMARY KEY,
    session_id   INT UNSIGNED      NOT NULL,
    position     TINYINT UNSIGNED  NOT NULL,
    exercise_id  INT UNSIGNED      NOT NULL,
    sets         TINYINT UNSIGNED  NOT NULL,
    target_unit  ENUM('reps', 'seconds', 'metres') NOT NULL,
    target_min   SMALLINT UNSIGNED NOT NULL,
    target_max   SMALLINT UNSIGNED NOT NULL,
    rir          TINYINT UNSIGNED  NULL,
    rest_seconds SMALLINT UNSIGNED NOT NULL,
    superset     CHAR(1)           NULL,
    note         VARCHAR(255)      NULL,
    reason       VARCHAR(255)      NOT NULL,
    UNIQUE KEY uq_program_slots_position (session_id, position),
    KEY ix_program_slots_exercise (exercise_id),
    CONSTRAINT fk_program_slots_session FOREIGN KEY (session_id) REFERENCES program_sessions (id) ON DELETE CASCADE,
    CONSTRAINT fk_program_slots_exercise FOREIGN KEY (exercise_id) REFERENCES exercises (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
