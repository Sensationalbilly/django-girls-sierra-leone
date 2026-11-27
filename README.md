# Django Girls Sierra Leone: Community Management Platform

DCOMP207 Web Programming, **Final Project** (continuation of Assignment 1).
Built with PHP 8, MySQL/MariaDB, HTML, CSS and plain JavaScript. No frameworks; the only library is PHPMailer (for sending confirmation emails), bundled in `includes/phpmailer`.

Assignment 1 was a sign-up, sign-in and tutorial-progress portal. The final project turns it into a full community platform with member profiles, events and workshops, a learning library, a discussion forum, mentorship, a personalised dashboard and an admin panel with reports.

This is an academic project. It is not an official Django Girls service.

---

## Run it locally (XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the `django-girls-php` folder to `C:\xampp\htdocs\django-girls-php`.
3. Open `http://localhost/phpmyadmin`, choose **Import** and import `database/django_girls_portal_full.sql` (one file: structure and demo data). Or import the two parts separately, in this order:
   1. `database/schema.sql`: creates the database and all 20 tables. It is safe to run on your Assignment 1 database: it only adds what is missing and keeps your existing accounts.
      If you imported the database **before** the latest features, import `database/update_database.sql` once instead. It is safe to run again.
2. `database/seed.sql`: demo members, events, resources, forum threads and activity history, so the platform and reports have something to show. Import it **once** (a second import stops on purpose).
4. Check the database settings in `includes/config.php` (default: `root` with an empty password).
5. Open `http://localhost/django-girls-php/`.

### Demo accounts (all fictional)

| Role | Email | Password |
|---|---|---|
| Administrator | `admin@dgsl.test` | `Admin@2026` |
| Mentor | `isatu.bangura@dgsl.test` | `Member@2026` |
| Member | `fatmata.koroma@dgsl.test` | `Member@2026` |

Every other demo member uses `firstname.lastname@dgsl.test` with `Member@2026`. Demo accounts are already confirmed; accounts you register yourself need confirming.

To make your own account an administrator, run this in phpMyAdmin (SQL tab):

```sql
UPDATE django_girls_portal.users SET role = 'admin' WHERE email = 'you@example.com';
```

---

## Hosted database (TiDB Cloud)

The live database is TiDB Cloud (MySQL-compatible, TLS required), database `dgsl_portal`.
`includes/config.php` picks the connection in this order:

1. a `DATABASE_URL` environment variable, e.g. `mysql://user:pass@host:4000/dgsl_portal`,
2. `includes/db_settings.php` (private, ignored by Git; copy `db_settings.example.php`),
3. local XAMPP defaults (`root`, no password, `django_girls_portal`).

Delete or rename `includes/db_settings.php` to go back to the local XAMPP database.
To load the schema and demo data into a fresh hosted database:
`cd tools && npm install && DATABASE_URL="mysql://…/dgsl_portal" node db-import.mjs --ssl`.

---

## Features by marking criterion

| Criterion | Where | What it does |
|---|---|---|
| 1. User registration | `register.php` | Name, email, password with strength meter, optional photo, experience level and **interests** (used for personalisation). Members choose to join as a **Learner or a Mentor**: mentors must be intermediate or advanced, pick the topics they can help with and how many mentees they can take. They are **not** made mentors straight away: after confirming their email they go to the mentor test (row 8b). Server-side validation, duplicate-email check, bcrypt hashing. |
| 1b. Email confirmation | `check_email.php`, `verify.php`, `includes/verification.php`, `includes/mail.php` | New accounts get a welcome email with a **Confirm my email** button (PHPMailer through Gmail). Until they click it they cannot sign in. The link is single-use, expires after 24 hours and can be re-sent (once a minute). Only a hash of the link is stored. Admins can confirm someone by hand. |
| 6b. Event reminders | `includes/reminders.php`, header bar | Registered members get a reminder **the day before**, **about an hour before** and **when it starts** for each event, as an in-app notification and an email (they can turn emails off in Settings). A "starting soon" bar with a live countdown appears on every page from 2 hours before, with a check-in link. Event cards and pages show countdowns. Free hosting has no scheduler, so due reminders are checked during normal page visits (at most once a minute, 3 emails at a time); each reminder is recorded so it is never sent twice. |
| 2. Login | `login.php` | Generic error message, "keep me signed in" (hashed rotating tokens), account chooser, **suspended accounts blocked**. Every sign-in is logged. |
| 3. Member profiles | `profile.php`, `settings.php`, `members.php` | Public profile with photo, bio, town, level, interests, mentor badge, tutorial progress, events attended, resources finished, forum posts and a recent-activity feed. Photo upload with type and size checks. Searchable members directory with filters. |
| 4. Logout | `logout.php` | POST + CSRF token, clears the session, its cookie and the remember-me token. |
| 5. Dashboard | `dashboard.php` | Greeting and progress ring, stats, **recommended for you** (events and resources matched to interests and level), your upcoming events with check-in, training progress (chapters + events + resources), mentorship status, latest discussions, tutorial chapter tracker, activity heatmap, achievements, notes. |
| 6. Events and workshops | `events.php`, `event.php`, `event_action.php` | Upcoming, past and My events tabs, search and filters, capacity bars, register and cancel (row-locked so the last place cannot be double-booked), **self check-in with a code on the day**, participation summary with attendance rate. |
| 7. Resources and learning materials | `resources.php`, `resource.php`, `resource_action.php` | Library of links, uploaded PDFs, guides written on the site and **video lessons**: paste a YouTube link and the video plays inside the site, with a Videos tab and thumbnails. Filter by topic, type and level. Save and mark complete without reloading. For you, Saved and Completed tabs. |
| 8. Community interaction | `community.php`, `thread.php`, `thread_new.php`, `forum_action.php`, `mentorship.php`, `mentorship_action.php`, `notifications.php` | Forum with categories, search, Unanswered and My discussions tabs, replies, "solved" marking, views. **Mentorship**: mentors listed by shared interests and free places, request, accept or decline, contact details shared once active, capacity limits. In-app notifications. |
| 8b. Mentor screening | `mentor_apply.php`, `includes/mentor_quiz.php`, `admin_mentors.php` | Nobody can make themselves a mentor. Applicants take a **15-minute technical test**: 10 questions picked at random from a bank of 20 (Python, Django, HTML and CSS, Git, SQL, security, helping beginners), with the answer order shuffled. The pass mark is 7. A timer submits the test automatically when time runs out; leaving or reopening the page does not give new questions. They also write about a project they built and how they would help a stuck beginner. Passing sends the application to the organisers, who see the score, every marked answer and the written answers, then **approve** or **reject with a note**. The applicant gets an email and a notification either way. After failing they can retry in 3 days; after a rejection, in 7 days. |
| 9. Administrative panel | `admin.php`, `admin_users.php`, `admin_mentors.php`, `admin_events.php`, `admin_resources.php`, `admin_forum.php`, `admin_reports.php` | Overview KPIs and charts. Manage members (role, mentor, suspend, delete). Review **mentor applications**. Create, edit and cancel events, record attendance, regenerate check-in codes. Manage resources, including PDF upload. Moderate the forum (pin, lock, delete) and manage categories. **Reports**: engagement score per member, event participation, tutorial progress, resource usage, with CSV export and print. |
| 10. Light and dark theme | `includes/header.php`, `assets/css/style.css`, `assets/js/main.js` | A sun/moon switch in the header changes the whole site between light and dark. The first visit follows the phone or laptop setting; after that the choice is remembered in the browser. The theme is applied before the page draws, so there is no white flash. All colours come from CSS variables, so every page, chart and badge changes together. |
| 10. Presentation | whole site | Same design system as Assignment 1, responsive down to phone width, keyboard accessible, reduced-motion support. |

---

## Email confirmation setup (Gmail)

Out of the box no email is sent: after sign-up the site shows a **Confirm my email** button on screen instead (development mode, fine on XAMPP). To send real emails:

1. Pick a Gmail account for the site and turn on **2-Step Verification** for it.
2. Open https://myaccount.google.com/apppasswords, create an app password and copy the 16-character code.
3. Open `includes/mail_settings.php` and fill in `MAIL_USERNAME` (the Gmail address) and `MAIL_PASSWORD` (the app password).
4. When the site is live, set `MAIL_SHOW_LINK_IF_NOT_SENT` to `false`.

`includes/mail_settings.php` is listed in `.gitignore`, so the app password is never uploaded to GitHub. Anyone who clones the repository gets the blank `mail_settings.example.php` instead.

If you imported the database before these features, import `database/update_database.sql` once. It adds the video lessons, email confirmation, event reminders and mentor screening, and existing accounts stay able to sign in. It is safe to run again.

## Security

- Passwords stored with `password_hash()` (bcrypt) and checked with `password_verify()`.
- Every query uses PDO prepared statements (no SQL injection).
- All output is escaped with `htmlspecialchars` (no cross-site scripting).
- Every form that changes data is POST-only with a CSRF token.
- Role checks on every admin page and action. Members are redirected away from admin pages.
- Suspending an account ends its sessions immediately and revokes its remember-me tokens.
- Uploads are checked by real file type (`finfo`), saved under random names, and stored in folders where scripts cannot run (`.htaccess`).
- Redirect targets are restricted to pages on this site (no open redirects).
- CSV exports neutralise spreadsheet formulas.
- Simple flood limits on new forum posts and pending mentorship requests.
- Email confirmation links are random 64-character tokens, stored only as SHA-256 hashes, single-use and valid for 24 hours.

## Database (20 tables)

`users`, `interests`, `user_interests`, `chapter_progress`, `login_events`, `remember_tokens`, `known_accounts`, `user_notes`, `events`, `event_registrations`, `resources`, `user_resources`, `forum_categories`, `forum_threads`, `forum_posts`, `mentorships`, `mentor_applications`, `notifications`, `event_reminders`, `app_meta`. Foreign keys cascade on delete, so deleting a member removes their data, while their forum posts remain as "Former member".

## Folder structure

```
index.php                  Homepage (features, upcoming events, curriculum, FAQ)
register.php login.php logout.php
check_email.php verify.php   Email confirmation pages
dashboard.php              Personalised member dashboard
profile.php members.php settings.php
events.php event.php event_action.php
resources.php resource.php resource_action.php
community.php thread.php thread_new.php forum_action.php
mentorship.php mentorship_action.php notifications.php
mentor_apply.php             Mentor test and application
admin.php admin_users.php admin_mentors.php admin_events.php admin_resources.php admin_forum.php admin_reports.php
progress.php goal.php notes.php avatar.php     Assignment 1 endpoints (still used)
includes/config.php        Session, database, CSRF, helpers, icons
includes/platform.php      Roles, interests, notifications, formatting, uploads
includes/events.php includes/resources.php includes/dashboard_data.php includes/admin.php
includes/mail.php includes/verification.php     Sending email and confirmation links
includes/mentor_quiz.php   Mentor test questions and marking
includes/mail_settings.php    Your Gmail settings (private, not uploaded to GitHub)
includes/phpmailer/           PHPMailer library (LGPL)
includes/header.php includes/footer.php includes/curriculum.php includes/auth_aside.php
assets/css/style.css assets/js/main.js assets/img/
uploads/avatars/ uploads/resources/            Uploaded files (scripts disabled)
database/schema.sql database/seed.sql database/django_girls_portal_full.sql
database/update_database.sql   Brings an existing database up to date (videos, email, reminders, mentor test)
```

## Demo checklist

1. Register a new account and choose some interests. The dashboard recommends matching events and resources.
2. Tick a tutorial chapter: the dashboard updates without reloading.
3. Register for an event, then cancel it. Open My events to see participation.
4. Save a resource and mark one complete.
5. Start a forum discussion. Sign in as `isatu.bangura@dgsl.test` and reply: the author gets a notification.
6. Request a mentor, then sign in as the mentor and accept. Both see each other's email.
7. Sign up as a Mentor, confirm the email and take the test. Then sign in as the admin, open **Mentor applications** and approve it. (Zainab's application is already waiting there.)
8. Sign in as `admin@dgsl.test`: create an event, mark attendance, suspend and reactivate a member, open Reports and export a CSV.
9. While suspended, the member cannot sign in and any open session is ended.

## Before submission

- Replace the text wordmark in `assets/img/` with the official Django Girls logo if your lecturer requires it.
- To credit your group, edit the copyright line in `includes/footer.php`.
