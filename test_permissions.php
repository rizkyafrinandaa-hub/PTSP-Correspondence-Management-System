<?php
session_start();

// Test permission functions
function checkUserPermission($required_level) {
    if (!isset($_SESSION['level'])) {
        return false;
    }

    $user_level = $_SESSION['level'];

    switch($required_level) {
        case 'admin':
            return ($user_level === 'admin');
        case 'kepsek':
            return ($user_level === 'kepsek' || $user_level === 'admin');
        case 'staff':
            return in_array($user_level, ['staff', 'petugas', 'kepsek', 'admin']);
        default:
            return false;
    }
}

function isKepsekUser() {
    return checkUserPermission('kepsek');
}

function isAdminUser() {
    return checkUserPermission('admin');
}

// Test with different user levels
echo "=== PERMISSION TEST ===\n";
echo "Current session level: " . (isset($_SESSION['level']) ? $_SESSION['level'] : 'NOT SET') . "\n";
echo "Is Kepsek: " . (isKepsekUser() ? 'YES' : 'NO') . "\n";
echo "Is Admin: " . (isAdminUser() ? 'YES' : 'NO') . "\n";

// Test with kepsek level
$_SESSION['level'] = 'kepsek';
echo "\n--- Testing with level 'kepsek' ---\n";
echo "Is Kepsek: " . (isKepsekUser() ? 'YES' : 'NO') . "\n";
echo "Is Admin: " . (isAdminUser() ? 'YES' : 'NO') . "\n";

// Test with admin level
$_SESSION['level'] = 'admin';
echo "\n--- Testing with level 'admin' ---\n";
echo "Is Kepsek: " . (isKepsekUser() ? 'YES' : 'NO') . "\n";
echo "Is Admin: " . (isAdminUser() ? 'YES' : 'NO') . "\n";
?>