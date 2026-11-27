<?php
// Example database settings. Copy this file to db_settings.php and fill it in there.
// db_settings.php is listed in .gitignore, so your password never goes to GitHub.
// Delete db_settings.php to go back to the local XAMPP database (root, no password).
// A DATABASE_URL environment variable, if set, wins over this file.
return [
    'host' => 'gateway01.us-east-1.prod.aws.tidbcloud.com',
    'port' => 4000,
    'name' => 'dgsl_portal',
    'user' => 'xxxxxxxx.root',
    'pass' => '',
    'ssl'  => true,   // TiDB Cloud only accepts TLS connections
];
