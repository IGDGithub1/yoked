-- The profile (docs/specs/profile.md): facts about a person that training and food both draw on.
-- All DATETIME columns are UTC.

-- The profile's answers, kept like the quiz's: checked against the questions when saved and when
-- read, so a question can be added without a migration. Units stay on `users`, and the weight
-- now is the latest of `body_weights`.
CREATE TABLE profile_answers (
    user_id    INT UNSIGNED      NOT NULL PRIMARY KEY,
    version    SMALLINT UNSIGNED NOT NULL,
    answers    JSON              NOT NULL,
    created_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_profile_answers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Body weight, at most one a day: a new one replaces the day's. `on_date` is the person's own
-- date. `changed_at` is when it was entered, to the millisecond, so a change sent late from a
-- phone never overwrites a newer one (food tracking sends them through the queue).
CREATE TABLE body_weights (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED  NOT NULL,
    on_date    DATE          NOT NULL,
    kg         DECIMAL(5, 2) NOT NULL,
    changed_at DATETIME(3)   NOT NULL,
    created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_body_weights_day (user_id, on_date),
    CONSTRAINT fk_body_weights_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
