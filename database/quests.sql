CREATE TABLE IF NOT EXISTS school_quests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    scenes JSON NOT NULL,
    published BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS school_quest_classes (
    quest_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (quest_id, class_id),
    FOREIGN KEY (quest_id) REFERENCES school_quests(id),
    FOREIGN KEY (class_id) REFERENCES classes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_quest_progress (
    quest_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    path JSON NOT NULL,
    PRIMARY KEY (quest_id, student_id),
    FOREIGN KEY (quest_id) REFERENCES school_quests(id),
    FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB;
