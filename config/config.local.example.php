<?php
/**
 * ============================================================================
 * NIS Learning Platform — Optional Local / Production Secrets Override
 * Copy this file to config.local.php (git-ignored) and set your real DB &
 * break-glass Vault keys safely without committing secrets to GitHub!
 * ============================================================================
 */

$DB_HOST = '127.0.0.1';
$DB_PORT = '3306';
$DB_NAME = 'nis_platform';
$DB_USER = 'root';
$DB_PASS = '';

// Change these before deploying publicly!
$CEO_RECOVERY_MASTER_KEY    = 'NIS-VAULT-CHANGE-ME';
$CEO_RECOVERY_DEFAULT_PIN   = '901921';
$SOVEREIGN_KEYRING_PASSCODE = 'NIS-KEYRING-CHANGE-ME';
$NIS_CRYPTO_SECRET          = 'NIS-CRYPTO-CHANGE-ME-32-CHARS-MIN';
