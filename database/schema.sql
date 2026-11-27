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
