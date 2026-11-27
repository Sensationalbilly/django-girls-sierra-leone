/* Brings a database you already imported up to date with the latest features:
     1. video lessons   2. email confirmation   3. event reminders   4. mentor screening
   Safe to run more than once, and works with or without a database selected in phpMyAdmin.
   Existing accounts keep working (they are marked as having confirmed their email). */

/* 1. Video lessons */
SET @admin = (SELECT id FROM django_girls_portal.users WHERE role = 'admin' ORDER BY id LIMIT 1);
SET @i_python = (SELECT id FROM django_girls_portal.interests WHERE slug = 'python');
SET @i_django = (SELECT id FROM django_girls_portal.interests WHERE slug = 'django');
SET @i_deploy = (SELECT id FROM django_girls_portal.interests WHERE slug = 'deployment');
SET @i_html = (SELECT id FROM django_girls_portal.interests WHERE slug = 'html-css');
INSERT INTO django_girls_portal.resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at)
  SELECT 'Learn Python: full course for beginners (video)', 'video', 'beginner', @i_python, 'freeCodeCamp''s complete beginner course: variables, functions, loops and small projects. Watch it in parts alongside the tutorial.', 'https://www.youtube.com/watch?v=rfscVS0vtbw', NULL, 270, @admin, NOW()-INTERVAL 26 DAY FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM django_girls_portal.resources WHERE url = 'https://www.youtube.com/watch?v=rfscVS0vtbw');
INSERT INTO django_girls_portal.resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at)
  SELECT 'Django web app, part 1: getting started (video)', 'video', 'intermediate', @i_django, 'Corey Schafer installs Django and starts a project step by step. A good companion to the Django installation and first project chapters.', 'https://www.youtube.com/watch?v=UmljXZIypDc', NULL, 30, @admin, NOW()-INTERVAL 22 DAY FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM django_girls_portal.resources WHERE url = 'https://www.youtube.com/watch?v=UmljXZIypDc');
INSERT INTO django_girls_portal.resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at)
  SELECT 'Git and GitHub for beginners: crash course (video)', 'video', 'beginner', @i_deploy, 'freeCodeCamp explains commits, branches and pushing to GitHub with clear examples. Watch before the Git training session.', 'https://www.youtube.com/watch?v=RGOj5yH7evk', NULL, 70, @admin, NOW()-INTERVAL 18 DAY FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM django_girls_portal.resources WHERE url = 'https://www.youtube.com/watch?v=RGOj5yH7evk');
INSERT INTO django_girls_portal.resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at)
  SELECT 'HTML full course: build a website (video)', 'video', 'beginner', @i_html, 'freeCodeCamp walks through HTML from the first tag to a complete page. Pairs well with the Introduction to HTML chapter.', 'https://www.youtube.com/watch?v=pQN-pnXPaVg', NULL, 120, @admin, NOW()-INTERVAL 14 DAY FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM django_girls_portal.resources WHERE url = 'https://www.youtube.com/watch?v=pQN-pnXPaVg');
INSERT INTO django_girls_portal.resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at)
  SELECT 'Learn CSS in 20 minutes (video)', 'video', 'beginner', @i_html, 'Web Dev Simplified covers selectors, colours, spacing and the box model in one short lesson. Watch before the CSS chapter.', 'https://www.youtube.com/watch?v=1PnVor36_40', NULL, 20, @admin, NOW()-INTERVAL 11 DAY FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM django_girls_portal.resources WHERE url = 'https://www.youtube.com/watch?v=1PnVor36_40');

/* 2. Email confirmation */
ALTER TABLE django_girls_portal.users ADD COLUMN IF NOT EXISTS email_verified_at TIMESTAMP NULL DEFAULT NULL AFTER email;
ALTER TABLE django_girls_portal.users ADD COLUMN IF NOT EXISTS verify_token CHAR(64) NULL DEFAULT NULL AFTER email_verified_at;
ALTER TABLE django_girls_portal.users ADD COLUMN IF NOT EXISTS verify_sent_at TIMESTAMP NULL DEFAULT NULL AFTER verify_token;
ALTER TABLE django_girls_portal.users ADD INDEX IF NOT EXISTS idx_users_verify_token (verify_token);
UPDATE django_girls_portal.users SET email_verified_at = created_at
    WHERE email_verified_at IS NULL AND NOT EXISTS (SELECT 1 FROM django_girls_portal.app_meta WHERE k = 'email_verification_added');
INSERT IGNORE INTO django_girls_portal.app_meta (k, v) VALUES ('email_verification_added', NOW());

/* 3. Event reminders */
ALTER TABLE django_girls_portal.users ADD COLUMN IF NOT EXISTS email_reminders TINYINT(1) NOT NULL DEFAULT 1 AFTER mentor_capacity;
CREATE TABLE IF NOT EXISTS django_girls_portal.event_reminders (
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    kind ENUM('day','hour') NOT NULL,
    email_state ENUM('pending','sending','sent','skipped','failed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id, user_id, kind),
    KEY idx_rem_email (email_state, created_at),
    CONSTRAINT fk_rem_event FOREIGN KEY (event_id) REFERENCES django_girls_portal.events (id) ON DELETE CASCADE,
    CONSTRAINT fk_rem_user FOREIGN KEY (user_id) REFERENCES django_girls_portal.users (id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT IGNORE INTO django_girls_portal.app_meta (k, v) VALUES ('reminders_last_run', '2000-01-01 00:00:00');
ALTER TABLE django_girls_portal.event_reminders MODIFY kind ENUM('day','hour','start') NOT NULL;

/* 4. Mentor screening */
ALTER TABLE django_girls_portal.users ADD COLUMN IF NOT EXISTS mentor_intent TINYINT(1) NOT NULL DEFAULT 0 AFTER is_mentor;
CREATE TABLE IF NOT EXISTS django_girls_portal.mentor_applications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    score TINYINT UNSIGNED NOT NULL,
    total TINYINT UNSIGNED NOT NULL,
    answers TEXT NOT NULL,
    experience TEXT NULL,
    approach TEXT NULL,
    project_link VARCHAR(255) NULL,
    status ENUM('failed','pending','approved','rejected') NOT NULL,
    admin_note VARCHAR(500) NULL,
    reviewed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_mapp_status (status, created_at),
    KEY idx_mapp_user (user_id, created_at),
    CONSTRAINT fk_mapp_user FOREIGN KEY (user_id) REFERENCES django_girls_portal.users (id) ON DELETE CASCADE,
    CONSTRAINT fk_mapp_reviewer FOREIGN KEY (reviewed_by) REFERENCES django_girls_portal.users (id) ON DELETE SET NULL
) ENGINE=InnoDB;
