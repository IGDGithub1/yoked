-- The exercise library. database/seed/exercises.json is its source of truth: bin/seed-exercises.php
-- makes these tables match the file on every deploy, and nothing else writes them.
--
-- The vocabulary columns (category, pattern, level, load_type, primary_muscle, and the values in
-- the JSON lists) are VARCHAR. The seeder checks them against the enums in src/Exercises, so a new
-- piece of equipment is a code change rather than a migration.

CREATE TABLE exercises (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    slug              VARCHAR(80)  NOT NULL,
    name              VARCHAR(120) NOT NULL,
    category          VARCHAR(20)  NOT NULL,
    pattern           VARCHAR(30)  NOT NULL,
    level             VARCHAR(20)  NULL,
    load_type         VARCHAR(20)  NOT NULL,
    equipment         JSON         NOT NULL,
    primary_muscle    VARCHAR(20)  NULL,
    secondary_muscles JSON         NOT NULL,
    programmable      TINYINT(1)   NOT NULL DEFAULT 0,
    cues              JSON         NOT NULL,
    instructions      JSON         NOT NULL,
    source_dataset    VARCHAR(40)  NULL,
    source_id         VARCHAR(120) NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_exercises_slug (slug),
    UNIQUE KEY uq_exercises_name (name),
    KEY ix_exercises_programmable (programmable)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Other names that find an exercise. Unique across the library, and never another exercise's name.
CREATE TABLE exercise_aliases (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    exercise_id INT UNSIGNED NOT NULL,
    alias       VARCHAR(120) NOT NULL,
    UNIQUE KEY uq_exercise_aliases_alias (alias),
    KEY ix_exercise_aliases_exercise (exercise_id),
    CONSTRAINT fk_exercise_aliases_exercise FOREIGN KEY (exercise_id) REFERENCES exercises (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
