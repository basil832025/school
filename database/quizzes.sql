CREATE TABLE IF NOT EXISTS quizzes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 teacher_id INT UNSIGNED NOT NULL,
 class_id INT UNSIGNED NOT NULL,
 subject_id INT UNSIGNED NOT NULL,
 title VARCHAR(150) NOT NULL,
 team_count TINYINT UNSIGNED NOT NULL,
 distribution ENUM('random','balanced','manual') NOT NULL,
 seconds SMALLINT UNSIGNED NOT NULL DEFAULT 30,
 tie_rule ENUM('leaders','single') NOT NULL DEFAULT 'leaders',
 show_player_team BOOLEAN NOT NULL DEFAULT TRUE,
 random_questions BOOLEAN NOT NULL DEFAULT FALSE,
 auto_advance BOOLEAN NOT NULL DEFAULT FALSE,
 reading_seconds SMALLINT UNSIGNED NOT NULL DEFAULT 15,
 FOREIGN KEY (teacher_id) REFERENCES teachers(id),
 FOREIGN KEY (class_id) REFERENCES classes(id),
 FOREIGN KEY (subject_id) REFERENCES subjects(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_classes (
 quiz_id INT UNSIGNED NOT NULL,
 class_id INT UNSIGNED NOT NULL,
 PRIMARY KEY (quiz_id, class_id),
 FOREIGN KEY (quiz_id) REFERENCES quizzes(id),
 FOREIGN KEY (class_id) REFERENCES classes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quiz_questions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 quiz_id INT UNSIGNED NOT NULL,
 prompt TEXT NOT NULL,
 kind ENUM('choice','truth','order') NOT NULL DEFAULT 'choice',
 options JSON NOT NULL,
 correct JSON NOT NULL,
 image_url VARCHAR(2048) DEFAULT NULL,
 explanation TEXT NOT NULL,
 explanation_image_url VARCHAR(2048) DEFAULT NULL,
 FOREIGN KEY (quiz_id) REFERENCES quizzes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_games (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 quiz_id INT UNSIGNED NOT NULL,
 code CHAR(8) NOT NULL UNIQUE,
 status ENUM('lobby','playing','finished') NOT NULL DEFAULT 'lobby',
 show_player_team_override BOOLEAN DEFAULT NULL,
 question_order JSON DEFAULT NULL,
 KEY quiz_games_quiz_id (quiz_id),
 FOREIGN KEY (quiz_id) REFERENCES quizzes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_teams (
 game_id INT UNSIGNED NOT NULL,
 number TINYINT UNSIGNED NOT NULL,
 PRIMARY KEY (game_id, number),
 FOREIGN KEY (game_id) REFERENCES quiz_games(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quiz_players (
 game_id INT UNSIGNED NOT NULL,
 student_id INT UNSIGNED NOT NULL,
 name VARCHAR(150) NOT NULL,
 team TINYINT UNSIGNED DEFAULT NULL,
 ready BOOLEAN NOT NULL DEFAULT FALSE,
 PRIMARY KEY (game_id, student_id),
 FOREIGN KEY (game_id) REFERENCES quiz_games(id),
 FOREIGN KEY (game_id, team) REFERENCES quiz_teams(game_id, number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS quiz_rounds (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 game_id INT UNSIGNED NOT NULL,
 question_id INT UNSIGNED NOT NULL,
 deadline BIGINT UNSIGNED NOT NULL,
 next_at BIGINT UNSIGNED DEFAULT NULL,
 status ENUM('open','closed','published','interrupted') NOT NULL DEFAULT 'open',
 points JSON DEFAULT NULL,
 UNIQUE (game_id, question_id),
 FOREIGN KEY (game_id) REFERENCES quiz_games(id),
 FOREIGN KEY (question_id) REFERENCES quiz_questions(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS quiz_round_players (
 round_id INT UNSIGNED NOT NULL,
 student_id INT UNSIGNED NOT NULL,
 question_id INT UNSIGNED DEFAULT NULL,
 name VARCHAR(150) NOT NULL,
 team TINYINT UNSIGNED NOT NULL,
 answer JSON DEFAULT NULL,
 correct BOOLEAN DEFAULT NULL,
 PRIMARY KEY (round_id, student_id),
 FOREIGN KEY (question_id) REFERENCES quiz_questions(id),
 FOREIGN KEY (round_id) REFERENCES quiz_rounds(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
