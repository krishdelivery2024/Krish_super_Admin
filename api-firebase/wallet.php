<?php
ini_set('display_errors', '0');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
if (ob_get_level() == 0) { ob_start(); }
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');
header('Expires: 0');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s') . ' GMT');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

include_once('../includes/crud.php');
include_once('../includes/variables.php');
include_once('../includes/custom-functions.php');
include_once('verify-token.php');

$db = new Database();
$db->connect();
$db->sql('SET NAMES utf8');
$fn = new custom_functions();
$config = $fn->get_configurations();

$response = array('error' => true, 'message' => 'Invalid request');

$accesskey = isset($_POST['accesskey']) ? $_POST['accesskey'] : '';
if (empty($accesskey) || $access_key != $db->escapeString($fn->xss_clean($accesskey))) {
    echo json_encode(array('error' => true, 'message' => 'Invalid access key'));
    return false;
}
if (!verify_token()) {
    return false;
}

function wallet_json($arr) {
    if (ob_get_length()) { ob_clean(); }
    header('Content-Type: application/json');
    echo json_encode($arr);
    exit;
}

$action = isset($_POST['type']) ? $fn->xss_clean($_POST['type']) : (isset($_POST['action']) ? $fn->xss_clean($_POST['action']) : '');
$user_id = isset($_POST['user_id']) && is_numeric($_POST['user_id']) ? (int) $fn->xss_clean($_POST['user_id']) : 0;

if ($user_id <= 0) {
    wallet_json(array('error' => true, 'message' => 'User id required'));
}

// verify user exists
$db->sql("SELECT id, name, balance, status FROM users WHERE id=" . $user_id . " LIMIT 1");
$user = $db->getResult();
if (empty($user)) {
    wallet_json(array('error' => true, 'message' => 'User not found'));
}
$user = $user[0];

/* GET BALANCE */
if ($action === 'get_balance') {
    wallet_json(array(
        'error' => false,
        'message' => 'Balance fetched',
        'balance' => (string) (float) $user['balance'],
        'data' => array('balance' => (string) (float) $user['balance'])
    ));
}

/* GET TRANSACTIONS */
if ($action === 'get_transactions' || (isset($_POST['get_wallet_transactions']) && $_POST['get_wallet_transactions'] == '1')) {
    $offset = (isset($_POST['offset']) && is_numeric($_POST['offset'])) ? (int) $_POST['offset'] : 0;
    $limit = (isset($_POST['limit']) && is_numeric($_POST['limit'])) ? (int) $_POST['limit'] : 20;
    if ($limit <= 0) $limit = 20;
    if ($limit > 100) $limit = 100;
    if ($offset < 0) $offset = 0;

    $sql = "SELECT id, user_id, type, amount, message, status, date_created, last_updated
            FROM wallet_transactions
            WHERE user_id = $user_id
            ORDER BY id DESC LIMIT $offset, $limit";
    $db->sql($sql);
    $rows = $db->getResult();

    $transactions = array();
    if (!empty($rows)) {
        foreach ($rows as $row) {
            $transactions[] = array(
                'id' => (string) $row['id'],
                'user_id' => (string) $row['user_id'],
                'type' => $row['type'],
                'amount' => (string) $row['amount'],
                'message' => $row['message'],
                'status' => (string) $row['status'],
                'date_created' => isset($row['date_created']) ? $row['date_created'] : '',
                'last_updated' => isset($row['last_updated']) ? $row['last_updated'] : ''
            );
        }
    }

    // also return current balance for convenience
    $db->sql("SELECT balance FROM users WHERE id=" . $user_id . " LIMIT 1");
    $u2 = $db->getResult();
    $balance = !empty($u2) ? (string) (float) $u2[0]['balance'] : '0';

    wallet_json(array(
        'error' => false,
        'message' => empty($transactions) ? 'No wallet transactions found' : 'Transactions fetched',
        'balance' => $balance,
        'data' => $transactions,
        'offset' => $offset,
        'limit' => $limit
    ));
}

/* RECHARGE WALLET (confirm Razorpay payment and credit) */
if ($action === 'recharge' || $action === 'recharge_wallet' || $action === 'add_money') {
    $amount = isset($_POST['amount']) ? (float) $fn->xss_clean($_POST['amount']) : 0;
    $razorpay_payment_id = isset($_POST['razorpay_payment_id']) ? trim($fn->xss_clean($_POST['razorpay_payment_id'])) : '';
    $razorpay_order_id = isset($_POST['razorpay_order_id']) ? trim($fn->xss_clean($_POST['razorpay_order_id'])) : '';

    if ($amount <= 0) {
        wallet_json(array('error' => true, 'message' => 'Enter a valid amount'));
    }
    if ($amount > 100000) {
        wallet_json(array('error' => true, 'message' => 'Maximum recharge amount is 100000'));
    }
    if (empty($razorpay_payment_id)) {
        wallet_json(array('error' => true, 'message' => 'Payment id is required'));
    }

    // Prevent duplicate credit for same payment id
    $safe_payment_id = $db->escapeString($razorpay_payment_id);
    $db->sql("SELECT id FROM wallet_transactions WHERE user_id = $user_id AND message LIKE '%$safe_payment_id%' AND type='credit' LIMIT 1");
    $dup = $db->getResult();
    if (!empty($dup)) {
        $current_balance = $fn->get_wallet_balance($user_id);
        wallet_json(array(
            'error' => false,
            'message' => 'Wallet already credited for this payment',
            'balance' => (string) (float) $current_balance,
            'already_credited' => true
        ));
    }

    // Verify payment with Razorpay
    $payment_verified = false;
    $verify_message = '';
    try {
        $payment_settings = $fn->get_settings('payment_methods', true);
        $key = isset($payment_settings['razorpay_key']) ? $payment_settings['razorpay_key'] : '';
        $secret = isset($payment_settings['razorpay_secret_key']) ? $payment_settings['razorpay_secret_key'] : '';
        if (!empty($key) && !empty($secret)) {
            require_once(__DIR__ . '/razorpay/Razorpay.php');
            $api = new Razorpay\Api\Api($key, $secret);
            $payment = $api->payment->fetch($razorpay_payment_id);
            $status = isset($payment['status']) ? $payment['status'] : '';
            $captured_amount = isset($payment['amount']) ? ((float)$payment['amount'] / 100.0) : 0;
            $payment_order_id = isset($payment['order_id']) ? $payment['order_id'] : '';

            if ($status === 'captured' || $status === 'authorized') {
                // if order id provided, ensure it matches
                if (!empty($razorpay_order_id) && !empty($payment_order_id) && $razorpay_order_id !== $payment_order_id) {
                    wallet_json(array('error' => true, 'message' => 'Payment order mismatch'));
                }
                // amount sanity check (allow small rounding diff)
                if ($captured_amount > 0 && abs($captured_amount - $amount) > 1.0) {
                    // use captured amount as source of truth
                    $amount = $captured_amount;
                }
                $payment_verified = true;
            } else {
                $verify_message = 'Payment not captured (status: ' . $status . ')';
            }
        } else {
            // If keys missing, cannot verify securely
            $verify_message = 'Payment gateway configuration missing';
        }
    } catch (Throwable $e) {
        error_log('Wallet recharge verification error: ' . $e->getMessage());
        $verify_message = 'Payment verification failed';
    }

    if (!$payment_verified) {
        wallet_json(array('error' => true, 'message' => $verify_message ?: 'Payment verification failed'));
    }

    $current_balance = (float) $fn->get_wallet_balance($user_id);
    $new_balance = $current_balance + (float) $amount;
    $fn->update_wallet_balance($new_balance, $user_id);

    $msg = 'Wallet recharge via Razorpay. Payment ID: ' . $razorpay_payment_id;
    if (!empty($razorpay_order_id)) {
        $msg .= ', Order ID: ' . $razorpay_order_id;
    }
    $fn->add_wallet_transaction($user_id, 'credit', $amount, $msg, 1);

    // Also record in transactions table for audit (best-effort)
    $txn_data = array(
        'user_id' => $user_id,
        'order_id' => 0,
        'type' => 'wallet_recharge',
        'txn_id' => $db->escapeString($razorpay_payment_id),
        'amount' => $amount,
        'status' => 'success',
        'message' => 'Wallet recharge',
        'transaction_date' => date('Y-m-d H:i:s')
    );
    // insert only if transactions table has expected columns; use raw insert guarded
    try {
        $db->insert('transactions', $txn_data);
    } catch (Throwable $e) {
        // ignore schema mismatch
    }

    $updated_balance = $fn->get_wallet_balance($user_id);
    wallet_json(array(
        'error' => false,
        'message' => 'Wallet recharged successfully',
        'balance' => (string) (float) $updated_balance,
        'amount' => (string) (float) $amount
    ));
}

/* WITHDRAW / PAYMENT REQUEST */
if ($action === 'withdraw' || $action === 'withdraw_request' || isset($_POST['payment_request'])) {
    $amount_requested = isset($_POST['amount_requested']) ? (float) $fn->xss_clean($_POST['amount_requested']) : (isset($_POST['amount']) ? (float) $fn->xss_clean($_POST['amount']) : 0);
    $payment_type = isset($_POST['payment_type']) ? $fn->xss_clean($_POST['payment_type']) : 'mobile';
    $payment_address = isset($_POST['payment_address']) ? $fn->xss_clean($_POST['payment_address']) : '';

    if ($amount_requested <= 0) {
        wallet_json(array('error' => true, 'message' => 'Enter a valid amount'));
    }
    $min_withdraw = isset($config['minimum-withdrawal-amount']) ? (float) $config['minimum-withdrawal-amount'] : 0;
    if ($min_withdraw > 0 && $amount_requested < $min_withdraw) {
        wallet_json(array('error' => true, 'message' => 'Minimum withdrawal amount is ' . $min_withdraw));
    }

    $current_balance = (float) $fn->get_wallet_balance($user_id);
    if ($amount_requested > $current_balance) {
        wallet_json(array('error' => true, 'message' => 'Insufficient wallet balance'));
    }

    $payment_type_esc = $db->escapeString($payment_type);
    $payment_address_esc = $db->escapeString($payment_address);
    $amount_esc = $db->escapeString((string)$amount_requested);

    $sql = "INSERT INTO payment_requests (user_id, payment_type, payment_address, amount_requested, status, date_created)
            VALUES ('$user_id', '$payment_type_esc', '$payment_address_esc', '$amount_esc', '0', '" . date('Y-m-d H:i:s') . "')";
    $db->sql($sql);
    $ins = $db->getResult();
    $request_id = (!empty($ins) && isset($ins[0])) ? $ins[0] : 0;

    $new_balance = $current_balance - $amount_requested;
    $fn->update_wallet_balance($new_balance, $user_id);
    $fn->add_wallet_transaction($user_id, 'debit', $amount_requested, 'Withdrawal request' . ($request_id ? ' #' . $request_id : ''), 1);

    wallet_json(array(
        'error' => false,
        'message' => 'Withdrawal request submitted successfully',
        'balance' => (string) (float) $new_balance,
        'request_id' => (string) $request_id
    ));
}

/* GET WITHDRAWAL REQUESTS */
if ($action === 'get_withdrawal_requests' || $action === 'get_payment_requests' || isset($_POST['get_payment_requests'])) {
    $sql = "SELECT id, user_id, payment_type, payment_address, amount_requested, remarks, status, date_created
            FROM payment_requests WHERE user_id = $user_id ORDER BY id DESC";
    $db->sql($sql);
    $rows = $db->getResult();
    $data = array();
    if (!empty($rows)) {
        foreach ($rows as $row) {
            $addr = $row['payment_address'];
            if ($row['payment_type'] === 'bank') {
                $decoded = json_decode($row['payment_address'], true);
                if (json_last_error() === JSON_ERROR_NONE) $addr = $decoded;
            }
            $data[] = array(
                'id' => (string) $row['id'],
                'user_id' => (string) $row['user_id'],
                'payment_type' => $row['payment_type'],
                'payment_address' => $addr,
                'amount_requested' => (string) $row['amount_requested'],
                'remarks' => isset($row['remarks']) ? $row['remarks'] : '',
                'status' => (string) $row['status'],
                'date_created' => $row['date_created']
            );
        }
    }
    wallet_json(array('error' => false, 'message' => empty($data) ? 'No requests found' : 'Requests fetched', 'data' => $data));
}

wallet_json(array('error' => true, 'message' => 'Invalid action'));
?>
