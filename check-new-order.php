<?php
/*
    check-new-order.php
    ----------------------------------------------------------------
    Polled every 5 seconds from the browser (see header.php). Returns
    any new food orders (orders table) and new parcel / shipping / ride
    requests (parcel_requests table) since the browser's last seen IDs.
*/

session_start();
include_once('includes/crud.php');
include_once('includes/custom-functions.php');
$db = new Database();
$db->connect();
$db->sql("SET NAMES 'utf8'");
$fn = new custom_functions();

header('Content-Type: application/json');

// Must be logged in
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}

$last_id = isset($_GET['last_id']) ? (int) $_GET['last_id'] : 0;
$last_parcel_id = isset($_GET['last_parcel_id']) ? (int) $_GET['last_parcel_id'] : 0;

$role = isset($_SESSION['role']) ? $_SESSION['role'] : '';
$user_session_id = isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0;
$is_seller = ($role === 'seller');
$is_sub_admin = ($role === 'sub admin');
$permissions = $fn->get_permissions($user_session_id);
$zone_scope = $fn->get_zone_scope($user_session_id);
$zone_scope_sql = !empty($zone_scope) ? " IN (" . implode(',', $zone_scope) . ")" : "";

$can_view_food = !$is_sub_admin || (is_array($permissions) && !empty($permissions['orders']['read']));
$can_view_parcel = !$is_seller && (!$is_sub_admin || (is_array($permissions) && !empty($permissions['delivery_boys']['read'])));

// ---- 1. Food orders (orders table) ----
$current_max_id = 0;
$new_orders = [];

if ($can_view_food) {
    $food_filter = '';
    if ($is_seller) {
        $food_filter .= " AND seller_id = '$user_session_id' ";
    } elseif (!empty($zone_scope_sql)) {
        $food_filter .= " AND zone_id" . $zone_scope_sql . " ";
    }

    $db->sql("SELECT MAX(id) AS max_id FROM orders WHERE 1 $food_filter");
    $max_res = $db->getResult();
    $current_max_id = isset($max_res[0]['max_id']) ? (int) $max_res[0]['max_id'] : 0;

    if ($last_id > 0 && $current_max_id > $last_id) {
        $last_id_safe = (int) $last_id;
        $sql = "SELECT * FROM orders WHERE id > $last_id_safe $food_filter ORDER BY id DESC";
        $db->sql($sql);
        $rows = $db->getResult();

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $amount = '';
                if (isset($row['final_total']) && $row['final_total'] !== '' && $row['final_total'] !== null) {
                    $amount = $row['final_total'];
                } elseif (isset($row['grand_total']) && $row['grand_total'] !== '' && $row['grand_total'] !== null) {
                    $amount = $row['grand_total'];
                } elseif (isset($row['total'])) {
                    $amount = $row['total'];
                }

                $new_orders[] = [
                    'id'            => (int) $row['id'],
                    'order_number'  => isset($row['order_number']) ? $row['order_number'] : $row['id'],
                    'customer_name' => isset($row['customer_name'])
                        ? $row['customer_name']
                        : (isset($row['name']) && $row['name'] !== '' ? $row['name'] : 'Customer'),
                    'amount'        => $amount,
                    'service_type'  => 'food',
                    'detail'        => isset($row['payment_method']) ? $row['payment_method'] : '',
                    'date_added'    => isset($row['date_added']) ? $row['date_added'] : '',
                ];
            }
        }
    }
}

// ---- 2. Parcel, Shipping, and Passenger Ride orders (parcel_requests table) ----
$current_max_parcel_id = 0;
$new_parcel_orders = [];
$new_shipping_orders = [];
$new_ride_orders = [];

if ($can_view_parcel) {
    $parcel_filter = '';
    if (!empty($zone_scope_sql)) {
        $parcel_filter .= " AND zone_id" . $zone_scope_sql . " ";
    }

    $db->sql("SELECT MAX(id) AS max_id FROM parcel_requests WHERE 1 $parcel_filter");
    $max_parcel_res = $db->getResult();
    $current_max_parcel_id = isset($max_parcel_res[0]['max_id']) ? (int) $max_parcel_res[0]['max_id'] : 0;

    if ($last_parcel_id > 0 && $current_max_parcel_id > $last_parcel_id) {
        $last_parcel_safe = (int) $last_parcel_id;
        $sql_p = "SELECT * FROM parcel_requests WHERE id > $last_parcel_safe $parcel_filter ORDER BY id DESC";
        $db->sql($sql_p);
        $p_rows = $db->getResult();

        if (is_array($p_rows)) {
            foreach ($p_rows as $row) {
                $svc = isset($row['service_type']) ? strtolower(trim((string) $row['service_type'])) : 'parcel';
                $amount = (isset($row['grand_total']) && (float) $row['grand_total'] > 0)
                    ? $row['grand_total']
                    : (isset($row['total_price']) ? $row['total_price'] : '');
                $customer = !empty($row['sender_name']) ? $row['sender_name'] : 'Customer';

                $item = [
                    'id'            => (int) $row['id'],
                    'order_number'  => $row['id'],
                    'customer_name' => $customer,
                    'amount'        => $amount,
                    'date_added'    => isset($row['created_at']) ? $row['created_at'] : '',
                ];

                if ($svc === 'shipping') {
                    $item['service_type'] = 'shipping';
                    $detail_parts = [];
                    if (!empty($row['shipping_vehicle_name'])) {
                        $detail_parts[] = $row['shipping_vehicle_name'];
                    }
                    if (!empty($row['goods_type'])) {
                        $detail_parts[] = $row['goods_type'];
                    }
                    $item['detail'] = implode(' - ', $detail_parts);
                    $new_shipping_orders[] = $item;
                } elseif ($svc === 'passenger') {
                    $item['service_type'] = 'ride';
                    $item['detail'] = !empty($row['passenger_vehicle']) ? ucfirst($row['passenger_vehicle']) . ' Ride' : 'Passenger Ride';
                    $new_ride_orders[] = $item;
                } else {
                    $item['service_type'] = 'parcel';
                    $item['detail'] = !empty($row['item_type_name']) ? $row['item_type_name'] : 'Parcel Pickup';
                    $new_parcel_orders[] = $item;
                }
            }
        }
    }
}

$food_count = count($new_orders);
$parcel_count = count($new_parcel_orders);
$shipping_count = count($new_shipping_orders);
$ride_count = count($new_ride_orders);

echo json_encode([
    'new_orders'          => $new_orders,
    'new_parcel_orders'   => $new_parcel_orders,
    'new_shipping_orders' => $new_shipping_orders,
    'new_ride_orders'     => $new_ride_orders,
    'count'               => $food_count,
    'parcel_count'        => $parcel_count,
    'shipping_count'      => $shipping_count,
    'ride_count'          => $ride_count,
    'total_count'         => $food_count + $parcel_count + $shipping_count + $ride_count,
    'last_id'             => $current_max_id,
    'last_parcel_id'      => $current_max_parcel_id,
]);
exit;
