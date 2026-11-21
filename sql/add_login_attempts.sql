CREATE TABLE IF NOT EXISTS login_attempts (
    client_key   CHAR(64) CHARACTER SET ascii NOT NULL,
    window_start INT UNSIGNED NOT NULL,
    attempts     TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (client_key, window_start),
    INDEX idx_login_attempts_window (window_start)
) ENGINE=InnoDB;
