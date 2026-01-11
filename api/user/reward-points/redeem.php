<?php
/**
 * Redeem Reward Points API
 */

require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../config/database.php';
require_once __DIR__ . '/../../../includes/security.php';
require_once __DIR__ . '/../../../includes/functions.php';

Security::startSession();
Security::requireLogin();
header('Content-Type: application/json');

$db = Database::getInstance()->getConnection();
$userId = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Invalid request method', null, 405);
}

$input = json_decode(file_get_contents('php://input'), true);
$pointsToRedeem = intval($input['points'] ?? 0);

$minPoints = defined('REWARD_REDEEM_MIN_POINTS') ? (int) REWARD_REDEEM_MIN_POINTS : 500;
$stepPoints = defined('REWARD_REDEEM_STEP') ? (int) REWARD_REDEEM_STEP : 100;
$pointValue = defined('REWARD_POINT_VALUE') ? (float) REWARD_POINT_VALUE : 0.1;

if ($pointsToRedeem <= 0) {
    jsonResponse(false, 'Points to redeem is required', null, 400);
}

if ($pointsToRedeem < $minPoints) {
    jsonResponse(false, 'Minimum redeemable points is ' . number_format($minPoints), null, 400);
}

if ($pointsToRedeem % $stepPoints !== 0) {
    jsonResponse(false, 'Points must be in multiples of ' . number_format($stepPoints), null, 400);
}

try {
    $db->beginTransaction();

    // Lock user's points row
    $stmt = $db->prepare("SELECT total_points FROM user_reward_points WHERE user_id = ? FOR UPDATE");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $currentPoints = $row ? (int) $row['total_points'] : 0;

    if ($currentPoints < $pointsToRedeem) {
        $db->rollBack();
        jsonResponse(false, 'You do not have enough points to redeem this amount.', [
            'available_points' => $currentPoints
        ], 400);
    }

    $cashValue = round($pointsToRedeem * $pointValue, 2);

    // Record point deduction
    addRewardPoints($userId, $pointsToRedeem, 'redeemed', 'user_redeem', null, 'Redeemed to cash balance');

    // Credit user balance
    $newBalance = updateUserBalance($userId, $cashValue, 'add');

    // Transaction log
    createTransaction($userId, 'reward', $cashValue, null, 'Reward points redeemed', 'completed');

    $db->commit();

    $remainingPoints = getUserRewardPoints($userId);

    jsonResponse(true, 'Points redeemed successfully.', [
        'redeemed_points' => $pointsToRedeem,
        'cash_value' => $cashValue,
        'remaining_points' => $remainingPoints,
        'new_balance' => $newBalance
    ]);
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Reward redemption error: ' . $e->getMessage());
    jsonResponse(false, 'Unable to redeem points at this time. Please try again.', null, 500);
}
