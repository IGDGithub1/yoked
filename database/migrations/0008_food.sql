-- Food tracking (docs/specs/food-tracking.md). All DATETIME columns are UTC; `eaten_on` is the
-- person's own date.
--
-- Entries and favourites come from the phone's queue, as sets do (0006): the phone makes the
-- ids, a change may arrive more than once or late, and `changed_at` (when the change was made on
-- the phone, never later than the server's clock) keeps an older change from overwriting a
-- newer one.

-- One food eaten. Its numbers are for one serving; the amount says how much was eaten, in
-- servings or in grams (grams need `serving_g`). The day's totals are summed, never stored.
-- Protein, carbs, fibre and fat can be unknown (NULL) for a food added by hand; carbs are total
-- carbohydrate, fibre included. `reference` is the barcode for a scanned food.
-- A removed entry keeps its row with `removed_at`, so a late change cannot bring it back.
CREATE TABLE food_entries (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED    NOT NULL,
    client_id  CHAR(36)        NOT NULL,
    eaten_on   DATE            NOT NULL,
    meal       ENUM('breakfast', 'lunch', 'dinner', 'snacks') NOT NULL,
    name       VARCHAR(200)    NOT NULL,
    serving    VARCHAR(60)     NOT NULL,
    serving_g  DECIMAL(6, 1)   NULL,
    calories   DECIMAL(6, 1)   NOT NULL,
    protein    DECIMAL(5, 1)   NULL,
    carbs      DECIMAL(5, 1)   NULL,
    fibre      DECIMAL(5, 1)   NULL,
    fat        DECIMAL(5, 1)   NULL,
    amount     DECIMAL(7, 2)   NOT NULL,
    unit       ENUM('serving', 'g') NOT NULL,
    source     ENUM('search', 'barcode', 'usual', 'hand', 'quick') NOT NULL,
    reference  VARCHAR(14)     NULL,
    logged_at  DATETIME(3)     NOT NULL,
    changed_at DATETIME(3)     NOT NULL,
    removed_at DATETIME(3)     NULL,
    created_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_food_entries_client (client_id),
    KEY ix_food_entries_day (user_id, eaten_on),
    CONSTRAINT fk_food_entries_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Starred foods. A food is its name and serving (compared without case or accents), so the star
-- on any entry of it finds the same row. Unstarring keeps the row with `starred` 0, so a star
-- sent late cannot undo a newer unstar.
CREATE TABLE food_favourites (
    id         INT UNSIGNED  NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED  NOT NULL,
    name       VARCHAR(200)  NOT NULL,
    serving    VARCHAR(60)   NOT NULL,
    serving_g  DECIMAL(6, 1) NULL,
    calories   DECIMAL(6, 1) NOT NULL,
    protein    DECIMAL(5, 1) NULL,
    carbs      DECIMAL(5, 1) NULL,
    fibre      DECIMAL(5, 1) NULL,
    fat        DECIMAL(5, 1) NULL,
    reference  VARCHAR(14)   NULL,
    starred    TINYINT(1)    NOT NULL,
    changed_at DATETIME(3)   NOT NULL,
    created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_food_favourites_food (user_id, name, serving),
    CONSTRAINT fk_food_favourites_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Packaged foods by barcode, as Open Food Facts describes them, shared by everyone: a packet is
-- the same whoever scans it. Numbers are per 100 g (or 100 ml); `serving` and `serving_g` are
-- the packet's serving, or 100 g when it gives none. An answer older than 90 days is fetched
-- again, since products change.
CREATE TABLE food_barcodes (
    code       VARCHAR(14)   NOT NULL PRIMARY KEY,
    name       VARCHAR(200)  NOT NULL,
    serving    VARCHAR(60)   NOT NULL,
    serving_g  DECIMAL(6, 1) NOT NULL,
    calories   DECIMAL(6, 1) NOT NULL,
    protein    DECIMAL(5, 1) NULL,
    carbs      DECIMAL(5, 1) NULL,
    fibre      DECIMAL(5, 1) NULL,
    fat        DECIMAL(5, 1) NULL,
    fetched_at DATETIME      NOT NULL,
    created_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
