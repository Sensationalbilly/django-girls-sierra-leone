<?php
// Example email settings. Copy this file to mail_settings.php and fill it in there.
// (mail_settings.php is not uploaded to GitHub, so your app password stays private.)
// Email settings for confirmation emails, sent through Gmail.
//
// HOW TO SET UP (once):
//   1. Use a Gmail account for the site, for example djangogirls.sl.test@gmail.com.
//   2. Turn on 2-Step Verification on that Google account.
//   3. Open https://myaccount.google.com/apppasswords, create an app password
//      (name it "Django Girls site") and copy the 16-character code.
//   4. Fill in MAIL_USERNAME and MAIL_PASSWORD below and save.
//
// While MAIL_USERNAME or MAIL_PASSWORD is empty, no email is sent. The site then
// shows the confirmation link on screen instead (handy on XAMPP), as long as
// MAIL_SHOW_LINK_IF_NOT_SENT is true. Set it to false when the site is live.
//
// KEEP THIS FILE PRIVATE: never upload it to GitHub with your app password in it.
// It is listed in .gitignore so Git skips it.

const MAIL_HOST = 'smtp.gmail.com';
const MAIL_PORT = 465;                 // 465 = SSL. Use 587 with MAIL_SECURE = 'tls' if 465 is blocked.
const MAIL_SECURE = 'ssl';             // 'ssl', 'tls', or '' for no encryption (testing only)
const MAIL_USERNAME = '';              // the full Gmail address
const MAIL_PASSWORD = '';              // the 16-character app password (spaces are fine)
const MAIL_FROM_NAME = 'Django Girls Sierra Leone';

const MAIL_SHOW_LINK_IF_NOT_SENT = true;

// Leave empty to detect it automatically. Set it if links in emails point to the wrong
// address, for example 'https://djangogirls-sl.infinityfreeapp.com'.
const APP_URL = '';
