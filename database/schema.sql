CREATE TABLE users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY users_email_unique (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    due_date DATE NULL,
    status ENUM('pending', 'in_progress', 'completed') NOT NULL DEFAULT 'pending',
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    first_started_at DATETIME(6) NULL,
    completed_at DATETIME(6) NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY tasks_user_status_index (user_id, status),
    KEY tasks_due_date_index (due_date),
    CONSTRAINT tasks_user_id_foreign
        FOREIGN KEY (user_id) REFERENCES users (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE task_status_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id BIGINT UNSIGNED NOT NULL,
    from_status ENUM('pending', 'in_progress', 'completed') NULL,
    to_status ENUM('pending', 'in_progress', 'completed') NOT NULL,
    changed_at DATETIME(6) NOT NULL,
    PRIMARY KEY (id),
    KEY task_status_history_task_changed_index (task_id, changed_at),
    CONSTRAINT task_status_history_task_id_foreign
        FOREIGN KEY (task_id) REFERENCES tasks (id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DELIMITER //

CREATE TRIGGER tasks_before_insert
BEFORE INSERT ON tasks
FOR EACH ROW
BEGIN
    IF NEW.status = 'in_progress' AND NEW.first_started_at IS NULL THEN
        SET NEW.first_started_at = UTC_TIMESTAMP(6);
    END IF;

    IF NEW.status = 'completed' AND NEW.completed_at IS NULL THEN
        SET NEW.completed_at = UTC_TIMESTAMP(6);
    END IF;
END//

CREATE TRIGGER tasks_before_update
BEFORE UPDATE ON tasks
FOR EACH ROW
BEGIN
    IF NEW.status <> OLD.status AND NEW.status = 'in_progress' AND NEW.first_started_at IS NULL THEN
        SET NEW.first_started_at = UTC_TIMESTAMP(6);
    END IF;

    IF NEW.status <> OLD.status AND NEW.status = 'completed' THEN
        SET NEW.completed_at = UTC_TIMESTAMP(6);
    ELSEIF NEW.status <> 'completed' AND OLD.status = 'completed' THEN
        SET NEW.completed_at = NULL;
    END IF;
END//

CREATE TRIGGER tasks_after_insert
AFTER INSERT ON tasks
FOR EACH ROW
BEGIN
    INSERT INTO task_status_history (task_id, from_status, to_status, changed_at)
    VALUES (NEW.id, NULL, NEW.status, UTC_TIMESTAMP(6));
END//

CREATE TRIGGER tasks_after_update
AFTER UPDATE ON tasks
FOR EACH ROW
BEGIN
    IF NEW.status <> OLD.status THEN
        INSERT INTO task_status_history (task_id, from_status, to_status, changed_at)
        VALUES (NEW.id, OLD.status, NEW.status, UTC_TIMESTAMP(6));
    END IF;
END//

DELIMITER ;
