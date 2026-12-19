-- Workouts logged in the gym (step 2). All DATETIME columns are UTC.
--
-- The phone makes the ids (`client_id`, a UUID) and keeps every change until the server has it,
-- so the same change may arrive more than once: it changes nothing the second time.
-- `changed_at` is when a change was made on the phone, to the millisecond, never later than the
-- server's clock. An older change never overwrites a newer one.

-- One session done (or being done) in one week of a program. `done_on` is the person's own date.
-- Usually one per session per week; two phones working offline could make two, and both are
-- kept rather than lose a set.
--   open      being done; it finishes by itself 4 hours after its last change
--   finished  done; `auto_finished` is 1 when the server finished it, not the person
CREATE TABLE workouts (
    id            INT UNSIGNED     NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id       INT UNSIGNED     NOT NULL,
    program_id    INT UNSIGNED     NOT NULL,
    session_id    INT UNSIGNED     NOT NULL,
    week          TINYINT UNSIGNED NOT NULL,
    client_id     CHAR(36)         NOT NULL,
    done_on       DATE             NOT NULL,
    status        ENUM('open', 'finished') NOT NULL,
    auto_finished TINYINT(1)       NOT NULL DEFAULT 0,
    started_at    DATETIME(3)      NOT NULL,
    finished_at   DATETIME(3)      NULL,
    note          VARCHAR(500)     NULL,
    changed_at    DATETIME(3)      NOT NULL,
    created_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_workouts_client (client_id),
    KEY ix_workouts_user (user_id, status),
    KEY ix_workouts_session (session_id, week),
    CONSTRAINT fk_workouts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_workouts_program FOREIGN KEY (program_id) REFERENCES programs (id) ON DELETE CASCADE,
    CONSTRAINT fk_workouts_session FOREIGN KEY (session_id) REFERENCES program_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- One set. It points at its slot's permanent id, and keeps the exercise so its history can
-- follow the exercise from one program to the next. Which value columns are filled depends on
-- the exercise (see Yoked\Workouts\SetKind):
--   weight, weight_unit  the load, or for an assisted machine the help; as entered, in lb or kg
--   band                 which band, for a band exercise or the band that helps
--   reps, seconds, metres
--   rir                  reps left, asked on the last set of each exercise
-- A removed set keeps its row with `removed_at`, so a late change cannot bring it back.
CREATE TABLE workout_sets (
    id          BIGINT UNSIGNED   NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workout_id  INT UNSIGNED      NOT NULL,
    slot_id     INT UNSIGNED      NOT NULL,
    exercise_id INT UNSIGNED      NOT NULL,
    set_number  TINYINT UNSIGNED  NOT NULL,
    client_id   CHAR(36)          NOT NULL,
    weight      DECIMAL(6,2)      NULL,
    weight_unit ENUM('lb', 'kg')  NULL,
    band        ENUM('light', 'medium', 'heavy', 'extra_heavy') NULL,
    reps        TINYINT UNSIGNED  NULL,
    seconds     SMALLINT UNSIGNED NULL,
    metres      SMALLINT UNSIGNED NULL,
    rir         TINYINT UNSIGNED  NULL,
    logged_at   DATETIME(3)       NOT NULL,
    changed_at  DATETIME(3)       NOT NULL,
    removed_at  DATETIME(3)       NULL,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_workout_sets_client (client_id),
    KEY ix_workout_sets_workout (workout_id, slot_id, set_number),
    KEY ix_workout_sets_slot (slot_id, logged_at),
    KEY ix_workout_sets_exercise (exercise_id, logged_at),
    CONSTRAINT fk_workout_sets_workout FOREIGN KEY (workout_id) REFERENCES workouts (id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_sets_slot FOREIGN KEY (slot_id) REFERENCES program_slots (id) ON DELETE CASCADE,
    CONSTRAINT fk_workout_sets_exercise FOREIGN KEY (exercise_id) REFERENCES exercises (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
