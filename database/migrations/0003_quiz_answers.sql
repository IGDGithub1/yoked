-- The training quiz: one row per user, holding their current answers.
-- `answers` is a JSON object keyed by question id; `version` is the question set it was written
-- for (Yoked\Quiz\Questions::VERSION). The weight unit is kept on users.units, not here.

CREATE TABLE quiz_answers (
    user_id    INT UNSIGNED      NOT NULL PRIMARY KEY,
    version    SMALLINT UNSIGNED NOT NULL,
    answers    JSON              NOT NULL,
    created_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_quiz_answers_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
