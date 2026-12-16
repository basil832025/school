CREATE TABLE IF NOT EXISTS school_works (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    instructions TEXT NOT NULL,
    prompts JSON NOT NULL,
    rubric JSON NOT NULL,
    editor_url VARCHAR(2048) DEFAULT NULL,
    deadline DATETIME DEFAULT NULL,
    published BOOLEAN NOT NULL DEFAULT FALSE,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS school_work_classes (
    work_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (work_id, class_id),
    FOREIGN KEY (work_id) REFERENCES school_works(id),
    FOREIGN KEY (class_id) REFERENCES classes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_work_submissions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    work_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    answers JSON NOT NULL,
    grades JSON DEFAULT NULL,
    feedback TEXT DEFAULT NULL,
    deadline_override DATETIME DEFAULT NULL,
    submitted_at DATETIME DEFAULT NULL,
    UNIQUE (work_id, student_id),
    FOREIGN KEY (work_id) REFERENCES school_works(id),
    FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS school_work_files (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id INT UNSIGNED NOT NULL,
    result_group TINYINT UNSIGNED NOT NULL,
    name VARCHAR(180) NOT NULL,
    contents MEDIUMBLOB NOT NULL,
    UNIQUE (submission_id, result_group, name),
    FOREIGN KEY (submission_id) REFERENCES school_work_submissions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
