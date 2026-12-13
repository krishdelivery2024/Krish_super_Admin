<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

include_once('../includes/crud.php');
include_once('../includes/custom-functions.php');
include_once('../includes/parcel-order-helper.php');

$db = new Database();
$db->connect();
$db->sql("SET NAMES 'utf8'");
$fn = new custom_functions();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(array('error' => true, 'message' => 'Method not allowed.'));
    exit;
}

if (!isset($_SESSION['user']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], array('admin', 'super admin', 'sub admin'), true)) {
    http_response_code(403);
    echo json_encode(array('error' => true, 'message' => 'Permission denied. Admin authentication required.'));
    exit;
}

if (isset($_POST['update_parcel_request_status'])) {
    $id = isset($_POST['id']) ? (int) $_POST['id'] : 0;
    $status = isset($_POST['status']) ? $fn->xss_clean($_POST['status']) : '';
    $delivery_boy_id = isset($_POST['delivery_boy_id']) && $_POST['delivery_boy_id'] !== '' ? (int) $_POST['delivery_boy_id'] : 0;
    $otp = isset($_POST['otp']) ? $fn->xss_clean($_POST['otp']) : '';

    $result = admin_update_parcel_service_order($db, $fn, $id, $status, $delivery_boy_id, array(
        'require_otp' => false,
        'otp' => $otp,
    ));

    echo json_encode($result);
    exit;
}

echo json_encode(array('error' => true, 'message' => 'Invalid request.'));
exit;
