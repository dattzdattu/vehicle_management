<?php
// Command line only:  php tools/create_admin.php "Org Name" "Head Driver Name" 9876543210 admin@agency.com "StrongPassword"
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../config/config.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../includes/db.php';

if ($argc === 5) {
    $org_name = $argv[1];
    $admin_name = $argv[1];
    $mobile = $argv[2];
    $email = strtolower($argv[3]);
    $password = $argv[4];
} elseif ($argc === 6) {
    $org_name = $argv[1];
    $admin_name = $argv[2];
    $mobile = $argv[3];
    $email = strtolower($argv[4]);
    $password = $argv[5];
} else {
    exit("Usage: php tools/create_admin.php \"Org Name\" \"Head Driver Name\" mobile email password(min 8)\n");
}

if (strlen($password) < 8) exit("Password must be at least 8 characters\n");

db_begin();
$start_date = gmdate('Y-m-d');
$end_date = gmdate('Y-m-d', strtotime('+1 year'));
db_execute(
    "INSERT INTO organizations (name, plan_name, license_start_date, license_end_date, max_drivers, subscription_status, owner_name, owner_mobile, owner_email, status)
     VALUES (?, 'standard', ?, ?, 25, 'active', ?, ?, ?, 1)",
    'ssssss',
    array($org_name, $start_date, $end_date, $admin_name, $mobile, $email)
);
$organization_id = (int)db_last_id();
org_seed_defaults($organization_id, $org_name);
db_execute(
    "INSERT INTO users (organization_id, name, mobile, email, password_hash, role_id)
     SELECT ?, ?, ?, ?, ?, id FROM roles WHERE code = 'admin'",
    'issss',
    array($organization_id, $admin_name, $mobile, $email, password_hash($password, PASSWORD_DEFAULT))
);
db_commit();
echo "Organization #$organization_id and Head Driver (admin) created\n";
