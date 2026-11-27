-- Django Girls Sierra Leone: complete database (structure + demo data).
-- Import this ONE file in phpMyAdmin (Import tab). It creates the database 'django_girls_portal'.
-- If you already have the Assignment 1 database, this keeps your accounts and only adds what is missing.

CREATE DATABASE IF NOT EXISTS django_girls_portal
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE django_girls_portal;

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    avatar VARCHAR(64) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

-- Upgrade databases created before profile photos were added.
ALTER TABLE users ADD COLUMN IF NOT EXISTS avatar VARCHAR(64) NULL AFTER password_hash;

-- One row per tutorial chapter a member has marked as complete.
CREATE TABLE IF NOT EXISTS chapter_progress (
    user_id INT UNSIGNED NOT NULL,
    chapter VARCHAR(64) NOT NULL,
    completed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, chapter),
    CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Successful sign-ins, shown on the dashboard as recent activity.
CREATE TABLE IF NOT EXISTS login_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_login_user_time (user_id, created_at),
    CONSTRAINT fk_login_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- "Keep me signed in": long-lived login tokens. The cookie holds selector:validator;
-- only a SHA-256 hash of the validator is stored here.
CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    selector CHAR(24) NOT NULL,
    validator_hash CHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_remember_selector (selector),
    KEY idx_remember_user (user_id),
    CONSTRAINT fk_remember_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Accounts recently used on a browser, for the "Choose an account" screen.
-- device_hash is a SHA-256 of a random id kept in a cookie on that browser.
CREATE TABLE IF NOT EXISTS known_accounts (
    device_hash CHAR(64) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    last_used_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (device_hash, user_id),
    CONSTRAINT fk_known_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Dashboard: weekly chapter goal and a personal notes pad.
ALTER TABLE users ADD COLUMN IF NOT EXISTS weekly_goal TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER avatar;

CREATE TABLE IF NOT EXISTS user_notes (
    user_id INT UNSIGNED NOT NULL,
    body TEXT NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_notes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =============================================================================
-- Final project: community management platform
-- Everything below is additive and safe to re-run on an Assignment 1 database.
-- =============================================================================

-- Member profile, role and account status.
ALTER TABLE users ADD COLUMN IF NOT EXISTS role ENUM('member','admin') NOT NULL DEFAULT 'member' AFTER weekly_goal;
ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('active','suspended') NOT NULL DEFAULT 'active' AFTER role;
ALTER TABLE users ADD COLUMN IF NOT EXISTS bio VARCHAR(500) NULL AFTER status;
ALTER TABLE users ADD COLUMN IF NOT EXISTS location VARCHAR(100) NULL AFTER bio;
ALTER TABLE users ADD COLUMN IF NOT EXISTS skill_level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner' AFTER location;
ALTER TABLE users ADD COLUMN IF NOT EXISTS is_mentor TINYINT(1) NOT NULL DEFAULT 0 AFTER skill_level;
ALTER TABLE users ADD COLUMN IF NOT EXISTS mentor_capacity TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER is_mentor;

-- Topics members can follow. They drive recommendations and mentor matching.
CREATE TABLE IF NOT EXISTS interests (
    id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(40) NOT NULL,
    name VARCHAR(60) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_interest_slug (slug)
) ENGINE=InnoDB;

INSERT IGNORE INTO interests (slug, name) VALUES
    ('python', 'Python'), ('django', 'Django'), ('html-css', 'HTML & CSS'), ('javascript', 'JavaScript'),
    ('databases', 'Databases & SQL'), ('deployment', 'Git & deployment'), ('data-science', 'Data science'),
    ('ui-design', 'UI/UX design'), ('careers', 'Careers in tech');

CREATE TABLE IF NOT EXISTS user_interests (
    user_id INT UNSIGNED NOT NULL,
    interest_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (user_id, interest_id),
    KEY idx_ui_interest (interest_id),
    CONSTRAINT fk_ui_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ui_interest FOREIGN KEY (interest_id) REFERENCES interests (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Events, workshops and training sessions.
CREATE TABLE IF NOT EXISTS events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    type ENUM('workshop','training','meetup','webinar') NOT NULL DEFAULT 'workshop',
    summary VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    interest_id SMALLINT UNSIGNED NULL,
    venue VARCHAR(150) NOT NULL,
    is_online TINYINT(1) NOT NULL DEFAULT 0,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    checkin_code CHAR(6) NOT NULL,
    status ENUM('published','cancelled') NOT NULL DEFAULT 'published',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_events_start (starts_at),
    CONSTRAINT fk_event_interest FOREIGN KEY (interest_id) REFERENCES interests (id) ON DELETE SET NULL,
    CONSTRAINT fk_event_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- One row per member per event. Attendance is set by self check-in or by an admin.
CREATE TABLE IF NOT EXISTS event_registrations (
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    status ENUM('registered','attended','absent','cancelled') NOT NULL DEFAULT 'registered',
    registered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id, user_id),
    KEY idx_reg_user (user_id, status),
    CONSTRAINT fk_reg_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
    CONSTRAINT fk_reg_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Learning materials: an external link, an uploaded PDF, or a guide written on the platform.
CREATE TABLE IF NOT EXISTS resources (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    type ENUM('tutorial','video','article','guide','cheatsheet') NOT NULL DEFAULT 'tutorial',
    level ENUM('beginner','intermediate','advanced') NOT NULL DEFAULT 'beginner',
    interest_id SMALLINT UNSIGNED NULL,
    summary VARCHAR(255) NOT NULL,
    url VARCHAR(255) NULL,
    file_name VARCHAR(64) NULL,
    body TEXT NULL,
    minutes SMALLINT UNSIGNED NOT NULL DEFAULT 30,
    is_published TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_res_interest (interest_id),
    CONSTRAINT fk_res_interest FOREIGN KEY (interest_id) REFERENCES interests (id) ON DELETE SET NULL,
    CONSTRAINT fk_res_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- A member's saved and completed resources.
CREATE TABLE IF NOT EXISTS user_resources (
    user_id INT UNSIGNED NOT NULL,
    resource_id INT UNSIGNED NOT NULL,
    saved TINYINT(1) NOT NULL DEFAULT 0,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (user_id, resource_id),
    KEY idx_ur_resource (resource_id),
    CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_ur_resource FOREIGN KEY (resource_id) REFERENCES resources (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Discussion board.
CREATE TABLE IF NOT EXISTS forum_categories (
    id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(40) NOT NULL,
    name VARCHAR(60) NOT NULL,
    description VARCHAR(160) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cat_slug (slug)
) ENGINE=InnoDB;

INSERT IGNORE INTO forum_categories (slug, name, description, sort_order) VALUES
    ('introductions', 'Introductions', 'Say hello and tell the community what you want to build.', 1),
    ('python-django', 'Python & Django help', 'Stuck on a chapter or an error message? Ask here.', 2),
    ('web-design', 'HTML, CSS & design', 'Layouts, styling, accessibility and design feedback.', 3),
    ('careers', 'Careers & opportunities', 'Internships, jobs, scholarships and advice.', 4),
    ('events', 'Events & meetups', 'Plan study groups and talk about upcoming workshops.', 5);

CREATE TABLE IF NOT EXISTS forum_threads (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category_id SMALLINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    title VARCHAR(150) NOT NULL,
    body TEXT NOT NULL,
    is_pinned TINYINT(1) NOT NULL DEFAULT 0,
    is_locked TINYINT(1) NOT NULL DEFAULT 0,
    is_solved TINYINT(1) NOT NULL DEFAULT 0,
    views INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_post_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_thread_cat (category_id, last_post_at),
    CONSTRAINT fk_thread_cat FOREIGN KEY (category_id) REFERENCES forum_categories (id) ON DELETE CASCADE,
    CONSTRAINT fk_thread_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS forum_posts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    thread_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_post_thread (thread_id, created_at),
    KEY idx_post_user (user_id),
    CONSTRAINT fk_post_thread FOREIGN KEY (thread_id) REFERENCES forum_threads (id) ON DELETE CASCADE,
    CONSTRAINT fk_post_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Mentorship between an experienced member (mentor) and a newer member (mentee).
CREATE TABLE IF NOT EXISTS mentorships (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    mentor_id INT UNSIGNED NOT NULL,
    mentee_id INT UNSIGNED NOT NULL,
    interest_id SMALLINT UNSIGNED NULL,
    message VARCHAR(600) NOT NULL,
    status ENUM('pending','active','declined','ended') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_m_mentor (mentor_id, status),
    KEY idx_m_mentee (mentee_id, status),
    CONSTRAINT fk_m_mentor FOREIGN KEY (mentor_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_m_mentee FOREIGN KEY (mentee_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_m_interest FOREIGN KEY (interest_id) REFERENCES interests (id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- In-app notifications (mentorship requests, forum replies, event changes).
CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    icon VARCHAR(20) NOT NULL DEFAULT 'bell',
    message VARCHAR(255) NOT NULL,
    link VARCHAR(255) NOT NULL DEFAULT 'dashboard.php',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notif_user (user_id, is_read, created_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Small key/value table, used to stop the demo data being imported twice.
CREATE TABLE IF NOT EXISTS app_meta (
    k VARCHAR(40) NOT NULL,
    v VARCHAR(255) NOT NULL,
    PRIMARY KEY (k)
) ENGINE=InnoDB;

-- Email confirmation: new members click a link in their inbox before they can sign in.
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified_at TIMESTAMP NULL DEFAULT NULL AFTER email;
ALTER TABLE users ADD COLUMN IF NOT EXISTS verify_token CHAR(64) NULL DEFAULT NULL AFTER email_verified_at;
ALTER TABLE users ADD COLUMN IF NOT EXISTS verify_sent_at TIMESTAMP NULL DEFAULT NULL AFTER verify_token;
ALTER TABLE users ADD INDEX IF NOT EXISTS idx_users_verify_token (verify_token);
-- Accounts that existed before this feature count as confirmed (runs once only).
UPDATE users SET email_verified_at = created_at
    WHERE email_verified_at IS NULL AND NOT EXISTS (SELECT 1 FROM app_meta WHERE k = 'email_verification_added');
INSERT IGNORE INTO app_meta (k, v) VALUES ('email_verification_added', NOW());

-- Event reminders: one row per member per event per reminder ("day" before and "hour" before),
-- so each reminder is only ever sent once. Members can turn reminder emails off in Settings.
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_reminders TINYINT(1) NOT NULL DEFAULT 1 AFTER mentor_capacity;
CREATE TABLE IF NOT EXISTS event_reminders (
    event_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    kind ENUM('day','hour') NOT NULL,
    email_state ENUM('pending','sending','sent','skipped','failed') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id, user_id, kind),
    KEY idx_rem_email (email_state, created_at),
    CONSTRAINT fk_rem_event FOREIGN KEY (event_id) REFERENCES events (id) ON DELETE CASCADE,
    CONSTRAINT fk_rem_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT IGNORE INTO app_meta (k, v) VALUES ('reminders_last_run', '2000-01-01 00:00:00');
ALTER TABLE event_reminders MODIFY kind ENUM('day','hour','start') NOT NULL;

-- Mentor screening: members take a short technical test and answer two questions; an organiser then approves or rejects.
ALTER TABLE users ADD COLUMN IF NOT EXISTS mentor_intent TINYINT(1) NOT NULL DEFAULT 0 AFTER is_mentor;
CREATE TABLE IF NOT EXISTS mentor_applications (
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
    CONSTRAINT fk_mapp_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_mapp_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- Demo content for presenting the platform. Import AFTER schema.sql.
-- Accounts (all fictional, .test addresses):
--   Admin:   admin@dgsl.test            password Admin@2026
--   Members: <first>.<last>@dgsl.test    password Member@2026
-- Dates are relative to the moment you import, so events are always upcoming.
-- The first statement fails if the demo data is already in the database, which stops a second import.
USE django_girls_portal;
INSERT INTO app_meta (k, v) VALUES ('demo_seeded', NOW());

SET @admin_pw  = '$2y$10$xQH6CTCF.UrYgi6q9gN6POBoWguNdYfTvVXrntook7thKtF54ctRa';
SET @member_pw = '$2y$10$MNnkVaFAyFYx8nbSm9s8wOfmMR8udpbON3XIi5K9XCo.sQnPcw1aq';

-- ---- Members ---------------------------------------------------------------
INSERT IGNORE INTO users (name, email, password_hash, role, bio, location, skill_level, is_mentor, mentor_capacity, weekly_goal, created_at) VALUES
('Aminata Conteh',     'admin@dgsl.test',                @admin_pw,  'admin',  'Community organiser for Django Girls Sierra Leone. I plan the workshops and look after the platform.', 'Freetown', 'advanced', 0, 3, 3, NOW() - INTERVAL 84 DAY),
('Isatu Bangura',      'isatu.bangura@dgsl.test',        @member_pw, 'member', 'Backend developer working with Django and PostgreSQL. Coached at two Django Girls workshops and happy to help with deployment.', 'Freetown', 'advanced', 1, 3, 5, NOW() - INTERVAL 80 DAY),
('Hawa Kamara',        'hawa.kamara@dgsl.test',          @member_pw, 'member', 'Front-end developer and designer. I love clean CSS, accessible forms and helping people with their first layouts.', 'Bo', 'advanced', 1, 2, 4, NOW() - INTERVAL 76 DAY),
('Mariama Jalloh',     'mariama.jalloh@dgsl.test',       @member_pw, 'member', 'Data analyst using Python and pandas every day. Ask me about notebooks, charts and cleaning messy data.', 'Makeni', 'intermediate', 1, 2, 3, NOW() - INTERVAL 70 DAY),
('Fatmata Koroma',     'fatmata.koroma@dgsl.test',       @member_pw, 'member', 'Year 2 computing student. Building my first blog with Django.', 'Freetown', 'beginner', 0, 3, 3, NOW() - INTERVAL 52 DAY),
('Kadiatu Turay',      'kadiatu.turay@dgsl.test',        @member_pw, 'member', 'Graphic designer learning to code so I can build websites for my clients.', 'Kenema', 'beginner', 0, 3, 2, NOW() - INTERVAL 41 DAY),
('Zainab Sesay',       'zainab.sesay@dgsl.test',         @member_pw, 'member', 'I work in a bank IT office and want to move into web development.', 'Freetown', 'intermediate', 0, 3, 4, NOW() - INTERVAL 33 DAY),
('Adama Mansaray',     'adama.mansaray@dgsl.test',       @member_pw, 'member', 'Teacher interested in using Python and data to track student results.', 'Port Loko', 'beginner', 0, 3, 2, NOW() - INTERVAL 24 DAY),
('Christiana Williams','christiana.williams@dgsl.test',  @member_pw, 'member', 'Secondary school leaver. Curious about UI design and JavaScript.', 'Freetown', 'beginner', 0, 3, 3, NOW() - INTERVAL 15 DAY),
('Marie Kargbo',       'marie.kargbo@dgsl.test',         @member_pw, 'member', 'Just joined. Hoping to attend the next Freetown workshop.', 'Waterloo', 'beginner', 0, 3, 3, NOW() - INTERVAL 6 DAY),
('Salamatu Kanu',      'salamatu.kanu@dgsl.test',        @member_pw, 'member', 'Nursing student exploring tech careers.', 'Freetown', 'beginner', 0, 3, 2, NOW() - INTERVAL 2 DAY);

-- Demo accounts have already confirmed their email.
UPDATE users SET email_verified_at = created_at WHERE email LIKE '%@dgsl.test' AND email_verified_at IS NULL;

SET @admin   = (SELECT id FROM users WHERE email = 'admin@dgsl.test');
SET @isatu   = (SELECT id FROM users WHERE email = 'isatu.bangura@dgsl.test');
SET @hawa    = (SELECT id FROM users WHERE email = 'hawa.kamara@dgsl.test');
SET @mariama = (SELECT id FROM users WHERE email = 'mariama.jalloh@dgsl.test');
SET @fatmata = (SELECT id FROM users WHERE email = 'fatmata.koroma@dgsl.test');
SET @kadiatu = (SELECT id FROM users WHERE email = 'kadiatu.turay@dgsl.test');
SET @zainab  = (SELECT id FROM users WHERE email = 'zainab.sesay@dgsl.test');
SET @adama   = (SELECT id FROM users WHERE email = 'adama.mansaray@dgsl.test');
SET @chris   = (SELECT id FROM users WHERE email = 'christiana.williams@dgsl.test');
SET @marie   = (SELECT id FROM users WHERE email = 'marie.kargbo@dgsl.test');
SET @sala    = (SELECT id FROM users WHERE email = 'salamatu.kanu@dgsl.test');

SET @i_python = (SELECT id FROM interests WHERE slug = 'python');
SET @i_django = (SELECT id FROM interests WHERE slug = 'django');
SET @i_html   = (SELECT id FROM interests WHERE slug = 'html-css');
SET @i_js     = (SELECT id FROM interests WHERE slug = 'javascript');
SET @i_db     = (SELECT id FROM interests WHERE slug = 'databases');
SET @i_deploy = (SELECT id FROM interests WHERE slug = 'deployment');
SET @i_data   = (SELECT id FROM interests WHERE slug = 'data-science');
SET @i_ui     = (SELECT id FROM interests WHERE slug = 'ui-design');
SET @i_career = (SELECT id FROM interests WHERE slug = 'careers');

INSERT IGNORE INTO user_interests (user_id, interest_id) VALUES
(@admin, @i_django), (@admin, @i_career),
(@isatu, @i_django), (@isatu, @i_python), (@isatu, @i_db), (@isatu, @i_deploy),
(@hawa, @i_html), (@hawa, @i_js), (@hawa, @i_ui),
(@mariama, @i_python), (@mariama, @i_data), (@mariama, @i_db),
(@fatmata, @i_python), (@fatmata, @i_django), (@fatmata, @i_deploy),
(@kadiatu, @i_html), (@kadiatu, @i_ui), (@kadiatu, @i_career),
(@zainab, @i_django), (@zainab, @i_db), (@zainab, @i_career),
(@adama, @i_python), (@adama, @i_data),
(@chris, @i_ui), (@chris, @i_js), (@chris, @i_html),
(@marie, @i_python), (@marie, @i_django),
(@sala, @i_career), (@sala, @i_python);

-- ---- Tutorial progress (training) --------------------------------------------
INSERT IGNORE INTO chapter_progress (user_id, chapter, completed_at) VALUES
(@isatu,'how_the_internet_works',NOW()-INTERVAL 78 DAY),(@isatu,'intro_to_command_line',NOW()-INTERVAL 78 DAY),(@isatu,'python_installation',NOW()-INTERVAL 77 DAY),(@isatu,'code_editor',NOW()-INTERVAL 77 DAY),(@isatu,'python_introduction',NOW()-INTERVAL 75 DAY),(@isatu,'django',NOW()-INTERVAL 74 DAY),(@isatu,'django_installation',NOW()-INTERVAL 74 DAY),(@isatu,'django_start_project',NOW()-INTERVAL 72 DAY),(@isatu,'django_models',NOW()-INTERVAL 71 DAY),(@isatu,'django_admin',NOW()-INTERVAL 70 DAY),(@isatu,'deploy',NOW()-INTERVAL 68 DAY),(@isatu,'django_urls',NOW()-INTERVAL 66 DAY),(@isatu,'django_views',NOW()-INTERVAL 66 DAY),(@isatu,'html',NOW()-INTERVAL 64 DAY),(@isatu,'django_orm',NOW()-INTERVAL 63 DAY),(@isatu,'django_templates',NOW()-INTERVAL 61 DAY),(@isatu,'css',NOW()-INTERVAL 60 DAY),(@isatu,'template_extending',NOW()-INTERVAL 59 DAY),(@isatu,'extend_your_application',NOW()-INTERVAL 58 DAY),(@isatu,'django_forms',NOW()-INTERVAL 56 DAY),
(@hawa,'how_the_internet_works',NOW()-INTERVAL 74 DAY),(@hawa,'intro_to_command_line',NOW()-INTERVAL 73 DAY),(@hawa,'python_installation',NOW()-INTERVAL 70 DAY),(@hawa,'code_editor',NOW()-INTERVAL 70 DAY),(@hawa,'python_introduction',NOW()-INTERVAL 66 DAY),(@hawa,'django',NOW()-INTERVAL 60 DAY),(@hawa,'django_installation',NOW()-INTERVAL 59 DAY),(@hawa,'django_start_project',NOW()-INTERVAL 52 DAY),(@hawa,'django_models',NOW()-INTERVAL 45 DAY),(@hawa,'django_admin',NOW()-INTERVAL 40 DAY),(@hawa,'deploy',NOW()-INTERVAL 33 DAY),(@hawa,'django_urls',NOW()-INTERVAL 27 DAY),(@hawa,'django_views',NOW()-INTERVAL 20 DAY),(@hawa,'html',NOW()-INTERVAL 12 DAY),
(@mariama,'how_the_internet_works',NOW()-INTERVAL 68 DAY),(@mariama,'intro_to_command_line',NOW()-INTERVAL 66 DAY),(@mariama,'python_installation',NOW()-INTERVAL 61 DAY),(@mariama,'code_editor',NOW()-INTERVAL 55 DAY),(@mariama,'python_introduction',NOW()-INTERVAL 47 DAY),(@mariama,'django',NOW()-INTERVAL 30 DAY),(@mariama,'django_installation',NOW()-INTERVAL 22 DAY),
(@fatmata,'how_the_internet_works',NOW()-INTERVAL 50 DAY),(@fatmata,'intro_to_command_line',NOW()-INTERVAL 44 DAY),(@fatmata,'python_installation',NOW()-INTERVAL 38 DAY),(@fatmata,'code_editor',NOW()-INTERVAL 31 DAY),(@fatmata,'python_introduction',NOW()-INTERVAL 23 DAY),(@fatmata,'django',NOW()-INTERVAL 15 DAY),(@fatmata,'django_installation',NOW()-INTERVAL 8 DAY),(@fatmata,'django_start_project',NOW()-INTERVAL 2 DAY),
(@kadiatu,'how_the_internet_works',NOW()-INTERVAL 39 DAY),(@kadiatu,'intro_to_command_line',NOW()-INTERVAL 30 DAY),(@kadiatu,'python_installation',NOW()-INTERVAL 18 DAY),
(@zainab,'how_the_internet_works',NOW()-INTERVAL 32 DAY),(@zainab,'intro_to_command_line',NOW()-INTERVAL 32 DAY),(@zainab,'python_installation',NOW()-INTERVAL 29 DAY),(@zainab,'code_editor',NOW()-INTERVAL 27 DAY),(@zainab,'python_introduction',NOW()-INTERVAL 21 DAY),(@zainab,'django',NOW()-INTERVAL 13 DAY),(@zainab,'django_installation',NOW()-INTERVAL 13 DAY),(@zainab,'django_start_project',NOW()-INTERVAL 9 DAY),(@zainab,'django_models',NOW()-INTERVAL 4 DAY),(@zainab,'django_admin',NOW()-INTERVAL 1 DAY),
(@adama,'how_the_internet_works',NOW()-INTERVAL 22 DAY),(@adama,'intro_to_command_line',NOW()-INTERVAL 16 DAY),(@adama,'python_installation',NOW()-INTERVAL 5 DAY),
(@chris,'how_the_internet_works',NOW()-INTERVAL 12 DAY),(@chris,'intro_to_command_line',NOW()-INTERVAL 3 DAY),
(@marie,'how_the_internet_works',NOW()-INTERVAL 4 DAY);

-- ---- Sign-in history (feeds the engagement analytics) -------------------------
INSERT INTO login_events (user_id, ip_address, user_agent, created_at) VALUES
(@admin,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 1 DAY),(@admin,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 6 DAY),(@admin,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 13 DAY),
(@isatu,'127.0.0.1','Mozilla/5.0 (Macintosh; Mac OS X) Safari/605.1',NOW()-INTERVAL 2 DAY),(@isatu,'127.0.0.1','Mozilla/5.0 (Macintosh; Mac OS X) Safari/605.1',NOW()-INTERVAL 9 DAY),(@isatu,'127.0.0.1','Mozilla/5.0 (Macintosh; Mac OS X) Safari/605.1',NOW()-INTERVAL 23 DAY),(@isatu,'127.0.0.1','Mozilla/5.0 (Macintosh; Mac OS X) Safari/605.1',NOW()-INTERVAL 41 DAY),(@isatu,'127.0.0.1','Mozilla/5.0 (Macintosh; Mac OS X) Safari/605.1',NOW()-INTERVAL 60 DAY),
(@hawa,'127.0.0.1','Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile',NOW()-INTERVAL 1 DAY),(@hawa,'127.0.0.1','Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile',NOW()-INTERVAL 12 DAY),(@hawa,'127.0.0.1','Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile',NOW()-INTERVAL 20 DAY),(@hawa,'127.0.0.1','Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile',NOW()-INTERVAL 45 DAY),
(@mariama,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Firefox/131.0',NOW()-INTERVAL 4 DAY),(@mariama,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Firefox/131.0',NOW()-INTERVAL 22 DAY),(@mariama,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Firefox/131.0',NOW()-INTERVAL 47 DAY),
(@fatmata,'127.0.0.1','Mozilla/5.0 (Linux; Android 13) Chrome/130.0 Mobile',NOW()-INTERVAL 0 DAY),(@fatmata,'127.0.0.1','Mozilla/5.0 (Linux; Android 13) Chrome/130.0 Mobile',NOW()-INTERVAL 2 DAY),(@fatmata,'127.0.0.1','Mozilla/5.0 (Linux; Android 13) Chrome/130.0 Mobile',NOW()-INTERVAL 8 DAY),(@fatmata,'127.0.0.1','Mozilla/5.0 (Linux; Android 13) Chrome/130.0 Mobile',NOW()-INTERVAL 15 DAY),(@fatmata,'127.0.0.1','Mozilla/5.0 (Linux; Android 13) Chrome/130.0 Mobile',NOW()-INTERVAL 23 DAY),(@fatmata,'127.0.0.1','Mozilla/5.0 (Linux; Android 13) Chrome/130.0 Mobile',NOW()-INTERVAL 38 DAY),
(@kadiatu,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Edg/130.0',NOW()-INTERVAL 5 DAY),(@kadiatu,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Edg/130.0',NOW()-INTERVAL 18 DAY),(@kadiatu,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Edg/130.0',NOW()-INTERVAL 30 DAY),
(@zainab,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 1 DAY),(@zainab,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 4 DAY),(@zainab,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 9 DAY),(@zainab,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 13 DAY),(@zainab,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 21 DAY),
(@adama,'127.0.0.1','Mozilla/5.0 (Linux; Android 12) Chrome/130.0 Mobile',NOW()-INTERVAL 5 DAY),(@adama,'127.0.0.1','Mozilla/5.0 (Linux; Android 12) Chrome/130.0 Mobile',NOW()-INTERVAL 16 DAY),
(@chris,'127.0.0.1','Mozilla/5.0 (iPhone; CPU iPhone OS 17) Safari/604.1',NOW()-INTERVAL 3 DAY),(@chris,'127.0.0.1','Mozilla/5.0 (iPhone; CPU iPhone OS 17) Safari/604.1',NOW()-INTERVAL 12 DAY),
(@marie,'127.0.0.1','Mozilla/5.0 (Linux; Android 14) Chrome/130.0 Mobile',NOW()-INTERVAL 4 DAY),
(@sala,'127.0.0.1','Mozilla/5.0 (Windows NT 10.0) Chrome/130.0',NOW()-INTERVAL 2 DAY);

-- ---- Events --------------------------------------------------------------------
INSERT INTO events (title, type, summary, description, interest_id, venue, is_online, starts_at, ends_at, capacity, checkin_code, created_by, created_at) VALUES
('Build Your First Blog: Django Girls Freetown Workshop', 'workshop',
 'A full-day, hands-on workshop. Leave with your own blog running on the internet.',
 'Our main workshop of the term. Work through the Django Girls tutorial in small groups, each with a coach. Bring a laptop and charger; we provide lunch, internet and a quiet room.\n\nBefore the day, please install Python and a code editor using the first chapters of the tutorial. If you get stuck, post in the Python & Django help forum and a coach will reply.\n\nBy the end of the day you will have built a blog, styled it with CSS and deployed it.',
 @i_django, 'Limkokwing University, Freetown campus', 0,
 DATE_FORMAT(NOW() + INTERVAL 12 DAY, '%Y-%m-%d 09:00:00'), DATE_FORMAT(NOW() + INTERVAL 12 DAY, '%Y-%m-%d 17:00:00'), 40, 'BLOG26', @admin, NOW() - INTERVAL 20 DAY),
('Python Basics Study Circle', 'meetup',
 'Work through the Introduction to Python chapter together, one exercise at a time.',
 'A relaxed online study group for anyone on the early chapters. We share screens, try the exercises from the Introduction to Python chapter and help each other with errors. No question is too small.',
 @i_python, 'Online (Google Meet link sent by email)', 1,
 DATE_FORMAT(NOW() + INTERVAL 4 DAY, '%Y-%m-%d 18:00:00'), DATE_FORMAT(NOW() + INTERVAL 4 DAY, '%Y-%m-%d 19:30:00'), 25, 'PYCIRC', @admin, NOW() - INTERVAL 10 DAY),
('Git and GitHub for Beginners', 'training',
 'Learn the five Git commands you will use every day and put your project on GitHub.',
 'A guided training session on version control. We cover git init, add, commit, push and pull, how to write a good commit message, and how to create a repository on GitHub. You need Git installed before the session.',
 @i_deploy, 'Online (Google Meet link sent by email)', 1,
 DATE_FORMAT(NOW() + INTERVAL 8 DAY, '%Y-%m-%d 17:30:00'), DATE_FORMAT(NOW() + INTERVAL 8 DAY, '%Y-%m-%d 19:00:00'), 30, 'GITHUB', @admin, NOW() - INTERVAL 9 DAY),
('Women in Tech: Careers Panel', 'webinar',
 'Developers and designers from Sierra Leone talk about their first jobs and answer your questions.',
 'Three members of our community share how they got into tech, what a normal working day looks like and how they prepared for interviews. There will be time for questions at the end.',
 @i_career, 'Online (YouTube live)', 1,
 DATE_FORMAT(NOW() + INTERVAL 20 DAY, '%Y-%m-%d 16:00:00'), DATE_FORMAT(NOW() + INTERVAL 20 DAY, '%Y-%m-%d 17:30:00'), 150, 'CAREER', @admin, NOW() - INTERVAL 7 DAY),
('Deploy Your Blog to PythonAnywhere', 'training',
 'Take the blog you built and publish it so anyone can visit it.',
 'A follow-up session for members who have finished the Django admin chapter. We go step by step through the Deploy chapter: pushing to GitHub, creating a PythonAnywhere account and running the deployment helper.',
 @i_deploy, 'Limkokwing University, Lab 3', 0,
 DATE_FORMAT(NOW() + INTERVAL 27 DAY, '%Y-%m-%d 10:00:00'), DATE_FORMAT(NOW() + INTERVAL 27 DAY, '%Y-%m-%d 13:00:00'), 20, 'DEPLOY', @admin, NOW() - INTERVAL 5 DAY),
('HTML & CSS Crash Course', 'workshop',
 'Build and style a one-page personal website from scratch.',
 'A half-day workshop on the building blocks of the web. We wrote a personal profile page in HTML, then styled it with CSS: colours, fonts, spacing and a simple responsive layout.',
 @i_html, 'Limkokwing University, Lab 3', 0,
 DATE_FORMAT(NOW() - INTERVAL 10 DAY, '%Y-%m-%d 10:00:00'), DATE_FORMAT(NOW() - INTERVAL 10 DAY, '%Y-%m-%d 14:00:00'), 25, 'HTMLCS', @admin, NOW() - INTERVAL 30 DAY),
('Introduction to the Command Line', 'training',
 'Get comfortable with the terminal before you start the Django chapters.',
 'We practised moving between folders, creating files and running programs from the terminal on Windows, macOS and Linux.',
 @i_python, 'Online (Google Meet)', 1,
 DATE_FORMAT(NOW() - INTERVAL 24 DAY, '%Y-%m-%d 18:00:00'), DATE_FORMAT(NOW() - INTERVAL 24 DAY, '%Y-%m-%d 19:30:00'), 30, 'CMDLIN', @admin, NOW() - INTERVAL 40 DAY),
('Data Visualisation with Python', 'workshop',
 'Turn a spreadsheet of results into clear charts with pandas and matplotlib.',
 'A practical workshop led by Mariama Jalloh. We loaded a CSV of exam results, cleaned it with pandas and drew bar and line charts with matplotlib.',
 @i_data, 'Online (Google Meet)', 1,
 DATE_FORMAT(NOW() - INTERVAL 45 DAY, '%Y-%m-%d 17:00:00'), DATE_FORMAT(NOW() - INTERVAL 45 DAY, '%Y-%m-%d 19:00:00'), 30, 'DATAVZ', @admin, NOW() - INTERVAL 60 DAY);

SET @e_blog   = (SELECT id FROM events WHERE checkin_code = 'BLOG26');
SET @e_py     = (SELECT id FROM events WHERE checkin_code = 'PYCIRC');
SET @e_git    = (SELECT id FROM events WHERE checkin_code = 'GITHUB');
SET @e_career = (SELECT id FROM events WHERE checkin_code = 'CAREER');
SET @e_deploy = (SELECT id FROM events WHERE checkin_code = 'DEPLOY');
SET @e_html   = (SELECT id FROM events WHERE checkin_code = 'HTMLCS');
SET @e_cmd    = (SELECT id FROM events WHERE checkin_code = 'CMDLIN');
SET @e_data   = (SELECT id FROM events WHERE checkin_code = 'DATAVZ');

INSERT IGNORE INTO event_registrations (event_id, user_id, status, registered_at) VALUES
(@e_blog,@fatmata,'registered',NOW()-INTERVAL 15 DAY),(@e_blog,@kadiatu,'registered',NOW()-INTERVAL 14 DAY),(@e_blog,@zainab,'registered',NOW()-INTERVAL 12 DAY),(@e_blog,@adama,'registered',NOW()-INTERVAL 9 DAY),(@e_blog,@chris,'registered',NOW()-INTERVAL 6 DAY),(@e_blog,@marie,'registered',NOW()-INTERVAL 4 DAY),(@e_blog,@isatu,'registered',NOW()-INTERVAL 18 DAY),(@e_blog,@hawa,'registered',NOW()-INTERVAL 17 DAY),
(@e_py,@fatmata,'registered',NOW()-INTERVAL 8 DAY),(@e_py,@adama,'registered',NOW()-INTERVAL 5 DAY),(@e_py,@marie,'registered',NOW()-INTERVAL 3 DAY),(@e_py,@sala,'registered',NOW()-INTERVAL 1 DAY),(@e_py,@mariama,'registered',NOW()-INTERVAL 7 DAY),
(@e_git,@zainab,'registered',NOW()-INTERVAL 6 DAY),(@e_git,@fatmata,'registered',NOW()-INTERVAL 5 DAY),(@e_git,@kadiatu,'cancelled',NOW()-INTERVAL 5 DAY),
(@e_career,@kadiatu,'registered',NOW()-INTERVAL 4 DAY),(@e_career,@sala,'registered',NOW()-INTERVAL 2 DAY),(@e_career,@chris,'registered',NOW()-INTERVAL 2 DAY),(@e_career,@zainab,'registered',NOW()-INTERVAL 3 DAY),
(@e_deploy,@zainab,'registered',NOW()-INTERVAL 1 DAY),
(@e_html,@kadiatu,'attended',NOW()-INTERVAL 25 DAY),(@e_html,@chris,'attended',NOW()-INTERVAL 14 DAY),(@e_html,@fatmata,'attended',NOW()-INTERVAL 22 DAY),(@e_html,@zainab,'absent',NOW()-INTERVAL 20 DAY),(@e_html,@hawa,'attended',NOW()-INTERVAL 26 DAY),(@e_html,@adama,'attended',NOW()-INTERVAL 18 DAY),
(@e_cmd,@fatmata,'attended',NOW()-INTERVAL 35 DAY),(@e_cmd,@kadiatu,'attended',NOW()-INTERVAL 33 DAY),(@e_cmd,@zainab,'attended',NOW()-INTERVAL 30 DAY),(@e_cmd,@adama,'absent',NOW()-INTERVAL 26 DAY),
(@e_data,@mariama,'attended',NOW()-INTERVAL 55 DAY),(@e_data,@isatu,'attended',NOW()-INTERVAL 54 DAY),(@e_data,@fatmata,'absent',NOW()-INTERVAL 50 DAY);

-- ---- Resources library -----------------------------------------------------------
INSERT INTO resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at) VALUES
('Django Girls Tutorial', 'tutorial', 'beginner', @i_django, 'The official step-by-step tutorial this community is built around. Build and deploy a blog with Python and Django.', 'https://tutorial.djangogirls.org/en/', NULL, 600, @admin, NOW()-INTERVAL 80 DAY),
('Django Girls Tutorial Extensions', 'tutorial', 'intermediate', @i_django, 'Continue your blog: add comments, drafts, security and more once you finish the main tutorial.', 'https://tutorial-extensions.djangogirls.org/en/', NULL, 240, @admin, NOW()-INTERVAL 80 DAY),
('The Python Tutorial (python.org)', 'tutorial', 'beginner', @i_python, 'The official Python tutorial. A thorough reference for variables, lists, loops and functions.', 'https://docs.python.org/3/tutorial/', NULL, 300, @admin, NOW()-INTERVAL 78 DAY),
('Writing your first Django app', 'tutorial', 'intermediate', @i_django, 'The Django project''s own tutorial. Build a polls app and learn how models, views and templates fit together.', 'https://docs.djangoproject.com/en/stable/intro/tutorial01/', NULL, 180, @admin, NOW()-INTERVAL 70 DAY),
('MDN: Learn web development', 'tutorial', 'beginner', @i_html, 'Mozilla''s free course on HTML, CSS and JavaScript, from your very first page to responsive layouts.', 'https://developer.mozilla.org/en-US/docs/Learn_web_development', NULL, 480, @admin, NOW()-INTERVAL 66 DAY),
('Basic concepts of flexbox', 'article', 'intermediate', @i_html, 'How to line things up in rows and columns with CSS flexbox, with interactive examples.', 'https://developer.mozilla.org/en-US/docs/Web/CSS/CSS_flexible_box_layout/Basic_concepts_of_flexbox', NULL, 25, @admin, NOW()-INTERVAL 60 DAY),
('JavaScript Guide (MDN)', 'tutorial', 'intermediate', @i_js, 'A guided tour of JavaScript: values, functions, objects and working with the page.', 'https://developer.mozilla.org/en-US/docs/Web/JavaScript/Guide', NULL, 240, @admin, NOW()-INTERVAL 52 DAY),
('Pro Git (free book)', 'tutorial', 'intermediate', @i_deploy, 'The complete free book on Git. Chapters 1 to 3 cover everything you need for your own projects.', 'https://git-scm.com/book/en/v2', NULL, 180, @admin, NOW()-INTERVAL 45 DAY),
('SQLBolt: interactive SQL lessons', 'tutorial', 'beginner', @i_db, 'Short interactive lessons that teach SELECT, JOIN and more right in the browser.', 'https://sqlbolt.com/', NULL, 90, @admin, NOW()-INTERVAL 40 DAY),
('Kaggle Learn: Python', 'tutorial', 'beginner', @i_data, 'A short, free course with exercises that run in the browser. A good start before pandas.', 'https://www.kaggle.com/learn/python', NULL, 300, @admin, NOW()-INTERVAL 33 DAY),
('Setting up Python on Windows: a checklist', 'guide', 'beginner', @i_python, 'The exact steps our coaches use to get Python working on a Windows laptop, and fixes for the common errors.', NULL,
 'Use this checklist before a workshop so you can start coding straight away.\n\n1. Download Python 3 from python.org (Downloads, then Windows).\n2. Run the installer and tick "Add python.exe to PATH" on the first screen. This is the step most people miss.\n3. Choose "Install Now" and wait for it to finish.\n4. Open Command Prompt and type: python --version\n   You should see a version number such as Python 3.12.\n5. Type: pip --version\n   If this works, you can install Django later in the tutorial.\n\nCommon problems\n- "python is not recognized": run the installer again, choose Modify, and make sure Python is added to PATH. Close and reopen Command Prompt.\n- The Microsoft Store opens when you type python: open Settings, search for "App execution aliases" and turn off the two Python entries.\n- Slow internet: download the installer once on Wi-Fi and share it with others on a flash drive.\n\nStill stuck? Post the exact error message in the Python & Django help forum.', 15, @admin, NOW()-INTERVAL 28 DAY),
('Git commands cheat sheet', 'cheatsheet', 'beginner', @i_deploy, 'The Git commands used in the Django Girls tutorial, on one page.', NULL,
 'Setting up (once per computer)\ngit config --global user.name "Your Name"\ngit config --global user.email you@example.com\n\nStarting a project\ngit init                 start tracking the current folder\ngit status               see what has changed\n\nSaving your work\ngit add .                stage every changed file\ngit commit -m "Message"  save a snapshot with a short description\n\nWorking with GitHub\ngit remote add origin https://github.com/you/my-first-blog.git\ngit push -u origin main  upload your commits the first time\ngit push                 upload new commits\ngit pull                 download changes, for example on PythonAnywhere\n\nUndoing\ngit restore file.py      throw away changes to one file\ngit log --oneline        list earlier commits\n\nTip: commit small and often, with messages that say what changed, such as "Add post detail page".', 10, @admin, NOW()-INTERVAL 20 DAY),
('Preparing for your first tech interview', 'guide', 'beginner', @i_career, 'What to expect in a junior developer interview and how to talk about the projects you have built.', NULL,
 'Most junior interviews in Freetown and abroad follow a similar pattern.\n\nBefore the interview\n- Put your Django Girls blog and any other projects on GitHub with a short README.\n- Be ready to explain one project in two minutes: what it does, what you built yourself and one problem you solved.\n- Read the company website and note what they build.\n\nDuring the interview\n- It is fine to think out loud. Interviewers want to see how you approach a problem.\n- If you do not know something, say so and explain how you would find out.\n- Ask a question at the end, such as how new developers are supported.\n\nAfterwards\n- Send a short thank-you message.\n- Write down the questions you were asked and share them in the Careers forum to help others.', 12, @admin, NOW()-INTERVAL 9 DAY);

-- Video lessons (YouTube; they play inside the site).
INSERT INTO resources (title, type, level, interest_id, summary, url, body, minutes, created_by, created_at) VALUES
('Learn Python: full course for beginners (video)', 'video', 'beginner', @i_python, 'freeCodeCamp''s complete beginner course: variables, functions, loops and small projects. Watch it in parts alongside the tutorial.', 'https://www.youtube.com/watch?v=rfscVS0vtbw', NULL, 270, @admin, NOW()-INTERVAL 26 DAY),
('Django web app, part 1: getting started (video)', 'video', 'intermediate', @i_django, 'Corey Schafer installs Django and starts a project step by step. A good companion to the Django installation and first project chapters.', 'https://www.youtube.com/watch?v=UmljXZIypDc', NULL, 30, @admin, NOW()-INTERVAL 22 DAY),
('Git and GitHub for beginners: crash course (video)', 'video', 'beginner', @i_deploy, 'freeCodeCamp explains commits, branches and pushing to GitHub with clear examples. Watch before the Git training session.', 'https://www.youtube.com/watch?v=RGOj5yH7evk', NULL, 70, @admin, NOW()-INTERVAL 18 DAY),
('HTML full course: build a website (video)', 'video', 'beginner', @i_html, 'freeCodeCamp walks through HTML from the first tag to a complete page. Pairs well with the Introduction to HTML chapter.', 'https://www.youtube.com/watch?v=pQN-pnXPaVg', NULL, 120, @admin, NOW()-INTERVAL 14 DAY),
('Learn CSS in 20 minutes (video)', 'video', 'beginner', @i_html, 'Web Dev Simplified covers selectors, colours, spacing and the box model in one short lesson. Watch before the CSS chapter.', 'https://www.youtube.com/watch?v=1PnVor36_40', NULL, 20, @admin, NOW()-INTERVAL 11 DAY);

SET @r_dg     = (SELECT id FROM resources WHERE url = 'https://tutorial.djangogirls.org/en/');
SET @r_py     = (SELECT id FROM resources WHERE url = 'https://docs.python.org/3/tutorial/');
SET @r_mdn    = (SELECT id FROM resources WHERE url = 'https://developer.mozilla.org/en-US/docs/Learn_web_development');
SET @r_flex   = (SELECT id FROM resources WHERE title = 'Basic concepts of flexbox');
SET @r_win    = (SELECT id FROM resources WHERE title = 'Setting up Python on Windows: a checklist');
SET @r_git    = (SELECT id FROM resources WHERE title = 'Git commands cheat sheet');
SET @r_sql    = (SELECT id FROM resources WHERE url = 'https://sqlbolt.com/');
SET @r_kaggle = (SELECT id FROM resources WHERE url = 'https://www.kaggle.com/learn/python');
SET @r_int    = (SELECT id FROM resources WHERE title = 'Preparing for your first tech interview');

SET @v_py  = (SELECT id FROM resources WHERE url = 'https://www.youtube.com/watch?v=rfscVS0vtbw');
SET @v_css = (SELECT id FROM resources WHERE url = 'https://www.youtube.com/watch?v=1PnVor36_40');
SET @v_git = (SELECT id FROM resources WHERE url = 'https://www.youtube.com/watch?v=RGOj5yH7evk');
INSERT IGNORE INTO user_resources (user_id, resource_id, saved, completed_at) VALUES
(@fatmata,@v_py,1,NULL),(@adama,@v_py,1,NOW()-INTERVAL 3 DAY),(@kadiatu,@v_css,0,NOW()-INTERVAL 6 DAY),(@chris,@v_css,1,NOW()-INTERVAL 2 DAY),(@zainab,@v_git,0,NOW()-INTERVAL 4 DAY);

INSERT IGNORE INTO user_resources (user_id, resource_id, saved, completed_at) VALUES
(@fatmata,@r_dg,1,NULL),(@fatmata,@r_win,0,NOW()-INTERVAL 37 DAY),(@fatmata,@r_py,1,NULL),(@fatmata,@r_git,1,NULL),
(@kadiatu,@r_mdn,1,NOW()-INTERVAL 20 DAY),(@kadiatu,@r_flex,1,NULL),(@kadiatu,@r_int,1,NULL),
(@zainab,@r_dg,0,NOW()-INTERVAL 10 DAY),(@zainab,@r_sql,0,NOW()-INTERVAL 16 DAY),(@zainab,@r_git,1,NOW()-INTERVAL 5 DAY),(@zainab,@r_int,1,NULL),
(@adama,@r_win,0,NOW()-INTERVAL 6 DAY),(@adama,@r_kaggle,1,NULL),
(@chris,@r_mdn,1,NULL),(@chris,@r_flex,0,NOW()-INTERVAL 4 DAY),
(@marie,@r_win,1,NULL),(@mariama,@r_kaggle,0,NOW()-INTERVAL 50 DAY),(@isatu,@r_git,0,NOW()-INTERVAL 40 DAY),(@sala,@r_int,1,NULL);

-- ---- Forum -------------------------------------------------------------------------
SET @c_intro  = (SELECT id FROM forum_categories WHERE slug = 'introductions');
SET @c_help   = (SELECT id FROM forum_categories WHERE slug = 'python-django');
SET @c_web    = (SELECT id FROM forum_categories WHERE slug = 'web-design');
SET @c_career = (SELECT id FROM forum_categories WHERE slug = 'careers');
SET @c_events = (SELECT id FROM forum_categories WHERE slug = 'events');

INSERT INTO forum_threads (category_id, user_id, title, body, is_pinned, is_solved, views, created_at, last_post_at) VALUES
(@c_intro, @admin, 'Welcome! Start here and introduce yourself', 'Welcome to the Django Girls Sierra Leone community.\n\nReply to this thread and tell us your name, where you are learning from and what you would like to build. Then pick your interests in your profile so the dashboard can recommend events and resources for you.\n\nPlease be kind and patient with each other. Everyone here started as a beginner.', 1, 0, 86, NOW()-INTERVAL 82 DAY, NOW()-INTERVAL 2 DAY),
(@c_help, @fatmata, '"python is not recognized" after installing on Windows', 'I installed Python from python.org but when I type python --version in Command Prompt I get:\n\n''python'' is not recognized as an internal or external command\n\nWhat did I do wrong?', 0, 1, 41, NOW()-INTERVAL 39 DAY, NOW()-INTERVAL 38 DAY),
(@c_help, @zainab, 'Migrations: "no such table: blog_post"', 'I added the Post model and opened the admin, but I get OperationalError: no such table: blog_post. I am on the Django admin chapter.', 0, 1, 29, NOW()-INTERVAL 5 DAY, NOW()-INTERVAL 4 DAY),
(@c_web, @kadiatu, 'How do I centre my profile card on the page?', 'I made a card with a photo and my name but it sticks to the left side. I tried text-align: center but only the text moves. Any tips?', 0, 0, 17, NOW()-INTERVAL 9 DAY, NOW()-INTERVAL 8 DAY),
(@c_career, @sala, 'Is it too late to start coding if I study nursing?', 'I am in my second year of nursing but I have become very interested in tech, especially health apps. Has anyone here switched careers? Where should I start?', 0, 0, 22, NOW()-INTERVAL 2 DAY, NOW()-INTERVAL 1 DAY),
(@c_events, @adama, 'Study group in Port Loko before the Freetown workshop?', 'Is anyone else in Port Loko going to the Freetown workshop? It would be nice to practise the first chapters together on Saturdays.', 0, 0, 11, NOW()-INTERVAL 7 DAY, NOW()-INTERVAL 7 DAY);

SET @t_welcome = (SELECT id FROM forum_threads WHERE title = 'Welcome! Start here and introduce yourself');
SET @t_path    = (SELECT id FROM forum_threads WHERE title LIKE '"python is not recognized"%');
SET @t_mig     = (SELECT id FROM forum_threads WHERE title LIKE 'Migrations:%');
SET @t_centre  = (SELECT id FROM forum_threads WHERE title LIKE 'How do I centre%');
SET @t_nurse   = (SELECT id FROM forum_threads WHERE title LIKE 'Is it too late%');

INSERT INTO forum_posts (thread_id, user_id, body, created_at) VALUES
(@t_welcome, @isatu, 'Hi everyone, I am Isatu, a backend developer in Freetown. I coach at the workshops and I am open to mentoring anyone working on Django or deployment.', NOW()-INTERVAL 79 DAY),
(@t_welcome, @fatmata, 'Hello! Fatmata here, computing student. I want to build a blog for my church youth group.', NOW()-INTERVAL 51 DAY),
(@t_welcome, @kadiatu, 'Kadiatu from Kenema. I am a graphic designer and I want to build websites for my clients myself.', NOW()-INTERVAL 40 DAY),
(@t_welcome, @marie, 'Hi, I am Marie from Waterloo. I just signed up and registered for the Freetown workshop!', NOW()-INTERVAL 2 DAY),
(@t_path, @isatu, 'This happens when Python is not on your PATH. Run the installer again, choose Modify, and on the next screen tick "Add Python to environment variables". Then close and reopen Command Prompt. There is a full checklist in Resources: "Setting up Python on Windows".', NOW()-INTERVAL 38 DAY),
(@t_path, @fatmata, 'That fixed it, thank you so much!', NOW()-INTERVAL 38 DAY),
(@t_mig, @isatu, 'You need to create and apply the migration for your new model:\n\npython manage.py makemigrations blog\npython manage.py migrate blog\n\nThen restart the server and refresh the admin.', NOW()-INTERVAL 4 DAY),
(@t_centre, @hawa, 'Give the card a width and set margin: 0 auto on it. For example: .card { max-width: 360px; margin: 0 auto; }. If the card is inside a flex container, use justify-content: center on the parent instead.', NOW()-INTERVAL 8 DAY),
(@t_nurse, @mariama, 'Not too late at all. Health data is a great area. Start with the Python tutorial and the Kaggle Python course in Resources, and come to the careers panel. Happy to chat if you request me as a mentor.', NOW()-INTERVAL 1 DAY);

-- ---- Mentorships -------------------------------------------------------------------
INSERT INTO mentorships (mentor_id, mentee_id, interest_id, message, status, created_at, responded_at) VALUES
(@isatu, @fatmata, @i_django, 'Hi Isatu, I am on the Django chapters and want to deploy my blog before the workshop. Could you guide me?', 'active', NOW()-INTERVAL 30 DAY, NOW()-INTERVAL 29 DAY),
(@mariama, @adama, @i_data, 'I am a teacher and would like to use Python to analyse my students'' results. Could you mentor me?', 'active', NOW()-INTERVAL 14 DAY, NOW()-INTERVAL 13 DAY),
(@hawa, @kadiatu, @i_ui, 'I am a designer learning HTML and CSS. I would love feedback on my first layouts.', 'pending', NOW()-INTERVAL 3 DAY, NULL),
(@isatu, @zainab, @i_django, 'Could you help me prepare for a junior Django role?', 'pending', NOW()-INTERVAL 1 DAY, NULL);

-- ---- A mentor application waiting for review (Zainab passed the test 8/10) ----------------
INSERT INTO mentor_applications (user_id, score, total, answers, experience, approach, project_link, status, created_at) VALUES
(@zainab, 8, 10, '[{"q":"py1","a":0,"ok":true},{"q":"py3","a":0,"ok":true},{"q":"dj1","a":0,"ok":true},{"q":"dj2","a":0,"ok":true},{"q":"dj3","a":0,"ok":true},{"q":"dj5","a":1,"ok":false},{"q":"web3","a":1,"ok":false},{"q":"git1","a":0,"ok":true},{"q":"sql2","a":0,"ok":true},{"q":"men1","a":0,"ok":true}]',
 'I built a small loan-tracking app for the savings group at my bank branch using Django and SQLite. Members log in and see what they owe. The hardest part was getting the dates right for monthly repayments; I learned to use Django''s DateField and to write a few tests.',
 'First I would ask them to show me the exact error and read it with me, line by line, so they learn where to look. Then we would fix one small thing at a time. I would also remind them that being stuck is normal and share an error I struggled with when I started.',
 'https://github.com/', 'pending', NOW() - INTERVAL 1 DAY);

-- ---- Notifications -----------------------------------------------------------------
INSERT INTO notifications (user_id, icon, message, link, is_read, created_at) VALUES
(@hawa, 'users', 'Kadiatu Turay asked you to be her mentor.', 'mentorship.php', 0, NOW()-INTERVAL 3 DAY),
(@isatu, 'users', 'Zainab Sesay asked you to be her mentor.', 'mentorship.php', 0, NOW()-INTERVAL 1 DAY),
(@zainab, 'chat', 'Isatu Bangura replied to "Migrations: no such table: blog_post".', CONCAT('thread.php?id=', @t_mig), 0, NOW()-INTERVAL 4 DAY),
(@sala, 'chat', 'Mariama Jalloh replied to "Is it too late to start coding if I study nursing?"', CONCAT('thread.php?id=', @t_nurse), 0, NOW()-INTERVAL 1 DAY);
