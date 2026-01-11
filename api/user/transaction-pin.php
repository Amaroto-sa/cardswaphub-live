<?php
/**
 * Transaction PIN Management API
 */

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/security.php';
require_once __DIR__ . '/../../includes/functions.php';

Security::startSession();
Security::requireLogin();
header('Content-Type: application/json');

$userId = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method', null, 405);
}

$input = json_decode(file_get_contents('php://input'), true);

$currentPin = trim($input['current_pin'] ?? '');
$newPin = trim($input['new_pin'] ?? '');
$confirmPin = trim($input['confirm_pin'] ?? '');

if (empty($newPin) || empty($confirmPin)) {
    jsonResponse(false, 'New transaction PIN and confirmation are required', null, 400);
}

if ($newPin !== $confirmPin) {
    jsonResponse(false, 'PINs do not match', null, 400);
}

if (!isValidTransactionPin($newPin)) {
    $length = defined('TRANSACTION_PIN_LENGTH') ? (int) TRANSACTION_PIN_LENGTH : 4;
    jsonResponse(false, 'Transaction PIN must be exactly ' . $length . ' digits', null, 400);
}

$pinData = getTransactionPinData($userId);
$hasExistingPin = $pinData && !empty($pinData['transaction_pin_hash']);

if ($hasExistingPin) {
    if (empty($currentPin)) {
        jsonResponse(false, 'Current transaction PIN is required to update it', null, 400);
    }

    $verification = verifyTransactionPin($userId, $currentPin);
    if (!$verification['success']) {
        jsonResponse(false, $verification['message'], null, 401);
    }
}

if (!setTransactionPin($userId, $newPin)) {
    jsonResponse(false, 'Unable to save transaction PIN. Please try again.', null, 500);
}

jsonResponse(true, $hasExistingPin ? 'Transaction PIN updated successfully.' : 'Transaction PIN set successfully.');
