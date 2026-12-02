<?php
/*login*/
include '../includes/crud.php';
include_once('../includes/variables.php');
include_once('../api-firebase/verify-token.php');
$db = new Database();
$db->connect();
include_once('../includes/custom-functions.php');
$fn = new custom_functions;
date_default_timezone_set('Asia/Kolkata');
/* accesskey:90336
 mobile:9974692496
 password:36652
 status:1   // 1 - Active & 0 Deactive */

if (isset($_POST['type'])) {
    if ($_POST['type'] == "orders") {
        //$store_id=$_POST['store_id'];
        $seller_id = (isset($_POST['seller_id'])) ? $db->escapeString($fn->xss_clean($_POST['seller_id'])) : "";

        if (isset($_POST['sub_type'])) {
            $where = "";
            if ($_POST['sub_type'] == 'received') {
                $where .= "o.active_status='received' AND (LOWER(o.payment_method) IN ('cod','cash on delivery','wallet','loyaltypoints','paid to admin') OR o.payment_status='1')";
            } else if ($_POST['sub_type'] == 'processed') {
                $where .= "o.active_status IN ('processed', 'shipped')";
            } else if ($_POST['sub_type'] == 'shipped') {
                $where .= "o.active_status='shipped'";
            } else if ($_POST['sub_type'] == 'delivered') {
                $where .= "o.active_status='delivered'";
            } else if ($_POST['sub_type'] == 'cancelled') {
                $where .= "o.active_status='cancelled'";
            } else if ($_POST['sub_type'] == 'returned') {
                $where .= "o.active_status='returned'";
            } else if ($_POST['sub_type'] == 'incomplete') {
                $where .= "LOWER(o.payment_method) NOT IN ('cod','cash on delivery','wallet','loyaltypoints','paid to admin') and o.payment_status='0' and o.active_status<>'cancelled'";
            }
        } else {
            $where = "1";
        }

        // 🔹 Add seller_id condition if present
        if (!empty($seller_id)) {
            if ($where == "1") {
                $where = "o.seller_id = '$seller_id'";
            } else {
                $where .= " AND o.seller_id = '$seller_id'";
            }
        }

        if ($where == "1") {
            $sql = "SELECT o.*,(SELECT name FROM users u WHERE u.id=o.user_id) as user_name, (SELECT name FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_name, (SELECT mobile FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_mobile, (SELECT vehicle_number FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_vehicle_number, (SELECT vehicle_type FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_vehicle_type 
                    FROM orders o 
                    WHERE LOWER(o.payment_method) IN ('cod','cash on delivery','wallet','loyaltypoints','paid to admin') OR o.payment_status='1' 
                    ORDER BY date_added DESC";
        } else {
            $sql = "SELECT o.*,(SELECT name FROM users u WHERE u.id=o.user_id) as user_name, (SELECT name FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_name, (SELECT mobile FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_mobile, (SELECT vehicle_number FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_vehicle_number, (SELECT vehicle_type FROM delivery_boys d WHERE d.id=o.delivery_boy_id) as delivery_boy_vehicle_type 
                    FROM orders o 
                    WHERE $where 
                    ORDER BY date_added DESC";
        }

        //	echo $sql;die;
        $db->sql($sql);
        $res = $db->getResult();
        $i = 0;
        $j = 0;
        foreach ($res as $row) {
            $res[$i]['o_month'] = date_format(date_create($row['date_added']), 'F');
            $res[$i]['o_day'] = date_format(date_create($row['date_added']), 'd');
            if ($row['discount'] > 0) {
                $discounted_amount = $row['total'] * $row['discount'] / 100; /*  */
                $final_total = $row['total'] - $discounted_amount;
                $discount_in_rupees = $row['total'] - $final_total;
                // echo $discount_in_rupees;
            } else {
                $discount_in_rupees = 0;
            }

            $res[$i]['discount_rupees'] = "$discount_in_rupees";
            $final_total = ($res[$i]['final_total']);
            // $res[$i]['final_total'] = "$final_total";

            $res[$i]['date_added'] = date('d-m-Y h:i:sa', strtotime($res[$i]['date_added']));
            $sql = "select oi.*,p.name,p.image,v.measurement,v.vendor_price as variant_vendor_price,(select short_code from unit u where u.id=v.measurement_unit_id) as unit from order_items oi join product_variant v on oi.product_variant_id=v.id join products p on p.id=v.product_id where order_id=" . $row['id'];
            $db->sql($sql);
            $res[$i]['items'] = $db->getResult();
            $res[$i]['status'] = json_decode($res[$i]['status']);

            $vendor_total = 0;
            for ($j = 0; $j < count($res[$i]['items']); $j++) {
                $res[$i]['items'][$j]['status'] = (!empty($res[$i]['items'][$j]['status'])) ? json_decode($res[$i]['items'][$j]['status']) : array();
                // unset($res[$i]['items'][$j]['status']);
                $res[$i]['items'][$j]['image'] = DOMAIN_URL . $res[$i]['items'][$j]['image'];

                $item_qty = !empty($res[$i]['items'][$j]['quantity']) ? (float) $res[$i]['items'][$j]['quantity'] : 0;
                $raw_vp = !empty($res[$i]['items'][$j]['vendor_price']) ? $res[$i]['items'][$j]['vendor_price'] : (!empty($res[$i]['items'][$j]['variant_vendor_price']) ? $res[$i]['items'][$j]['variant_vendor_price'] : 0);
                $res[$i]['items'][$j]['vendor_price'] = (string) $raw_vp;
                $item_vendor_price = (float) $raw_vp;

                $vendor_total += ($item_qty * $item_vendor_price);
            }

            $res[$i]['total'] = number_format($vendor_total, 2, '.', '');
            $res[$i]['final_total'] = number_format($vendor_total, 2, '.', '');
            $i++;
        }
        $orders = $order = array();

        if (!empty($res)) {
            $response['error'] = false;
            $response['data'] = array_values($res);

        } else {
            $response['error'] = true;
            $response['data'] = array();
            $response['message'] = "No orders found!";
            // return $res;
        }
    } else if ($_POST['type'] == "order-detail" && isset($_POST['id'])) {
        $seller_id = (isset($_POST['seller_id'])) ? $db->escapeString($fn->xss_clean($_POST['seller_id'])) : "";
        if (!empty($seller_id)) {
            $where = "o.seller_id = '$seller_id' AND";
        } else {
            $where = '';
        }
        $sql = "select o.*,(select name from users u where u.id=o.user_id) as user_name, (select name from delivery_boys d where d.id=o.delivery_boy_id) as delivery_boy_name, (select mobile from delivery_boys d where d.id=o.delivery_boy_id) as delivery_boy_mobile, (select vehicle_number from delivery_boys d where d.id=o.delivery_boy_id) as delivery_boy_vehicle_number, (select vehicle_type from delivery_boys d where d.id=o.delivery_boy_id) as delivery_boy_vehicle_type from orders o WHERE $where o.id=" . $_POST['id'];
        $db->sql($sql);
        $res = $db->getResult();
        $i = 0;
        $j = 0;
        foreach ($res as $row) {
            if ($row['discount'] > 0) {
                $discounted_amount = $row['total'] * $row['discount'] / 100; /*  */
                $final_total = $row['total'] - $discounted_amount;
                $discount_in_rupees = $row['total'] - $final_total;
                // echo $discount_in_rupees;
            } else {
                $discount_in_rupees = 0;
            }

            $res[$i]['discount_rupees'] = "$discount_in_rupees";
            $final_total = ($res[$i]['final_total']);
            $res[$i]['final_total'] = "$final_total";
            $res[$i]['date_added'] = date('d-m-Y h:i:sa', strtotime($res[$i]['date_added']));
            $sql = "select oi.*,p.name,p.category_id,p.subcategory_id,p.image,c.name AS category_name,v.measurement,v.vendor_price as variant_vendor_price,(select short_code from unit u where u.id=v.measurement_unit_id) as unit from order_items oi join product_variant v on oi.product_variant_id=v.id join products p on p.id=v.product_id JOIN category c ON c.id=p.category_id where order_id=" . $row['id'];
            $db->sql($sql);
            $res[$i]['items'] = $db->getResult();
            $res[$i]['status'] = json_decode($res[$i]['status']);
            $vendor_total = 0;
            for ($j = 0; $j < count($res[$i]['items']); $j++) {
                if ($res[$i]['items'][$j]['subcategory_id'] == 0) {
                    $res[$i]['items'][$j]['subcategory_name'] = '';
                } else {
                    $sql1 = "select name from subcategory WHERE id=" . $res[$i]['items'][$j]['subcategory_id'];
                    $db->sql($sql1);
                    $subc = $db->getResult();
                    $res[$i]['items'][$j]['subcategory_name'] = $subc[0]['name'];
                }
                $res[$i]['items'][$j]['status'] = (!empty($res[$i]['items'][$j]['status'])) ? json_decode($res[$i]['items'][$j]['status']) : array();
                // unset($res[$i]['items'][$j]['status']);
                $res[$i]['items'][$j]['image'] = DOMAIN_URL . $res[$i]['items'][$j]['image'];

                $item_qty = !empty($res[$i]['items'][$j]['quantity']) ? (float) $res[$i]['items'][$j]['quantity'] : 0;
                $raw_vp = !empty($res[$i]['items'][$j]['vendor_price']) ? $res[$i]['items'][$j]['vendor_price'] : (!empty($res[$i]['items'][$j]['variant_vendor_price']) ? $res[$i]['items'][$j]['variant_vendor_price'] : 0);
                $res[$i]['items'][$j]['vendor_price'] = (string) $raw_vp;
                $item_vendor_price = (float) $raw_vp;

                $vendor_total += ($item_qty * $item_vendor_price);
            }
            $res[$i]['total'] = number_format($vendor_total, 2, '.', '');
            $res[$i]['final_total'] = number_format($vendor_total, 2, '.', '');
            $i++;
        }
        $orders = $order = array();

        if (!empty($res)) {
            $response['error'] = false;
            $response['data'] = array_values($res);

        } else {
            $response['error'] = true;
            $response['data'] = array();
            $response['message'] = "No orders found!";
            // return $res;
        }
    } else if ($_POST['type'] == "delivery-boy") {
        // $store_id=$_POST['store_id'];
        //$sql="SELECT id,name FROM delivery_boys WHERE status=1";

        $sql = "SELECT * FROM delivery_method WHERE id=1";
        $db->sql($sql);
        $resut = $db->getResult();
        $dunzo = $resut[0]['dunzo'];
        $ipd = $resut[0]['in_persion_delivery'];
        if ($dunzo == '1' && $ipd == '1') {
            $sql = "SELECT id,name FROM delivery_boys WHERE status=1 and name = 'dunzo'";
        } else {
            $sql = "SELECT id,name FROM delivery_boys WHERE status=1 and name <> 'dunzo'";
        }
        //	$sql="SELECT id,name FROM delivery_boys WHERE status=1 AND store_id=".$store_id;
        //$sql="SELECT id,name FROM delivery_boys WHERE status=1";
        $db->sql($sql);
        $res = $db->getResult();
        $response['error'] = false;
        $response['data'] = $res;
    } else if ($_POST['type'] == "get_settings") {
        $sql = "select value from `settings` where variable='system_timezone'";
        $db->sql($sql);
        $res = $db->getResult();
        $sql = "select value from `settings` where variable='currency'";
        $db->sql($sql);
        $res_currency = $db->getResult();
        if (!empty($res)) {
            $response['error'] = false;
            $response['settings'] = json_decode($res[0]['value'], 1);
            $response['settings']['currency'] = $res_currency[0]['value'];
            $response['settings']['delivery_charge'] = empty($response['settings']['delivery_charge']) ? "0" : $response['settings']['delivery_charge'];
            $response['settings']['min-refer-earn-order-amount'] = empty($response['settings']['min-refer-earn-order-amount']) ? "0" : $response['settings']['min-refer-earn-order-amount'];
            $response['settings']['min_amount'] = empty($response['settings']['min_amount']) ? "0" : $response['settings']['min_amount'];
            $response['settings']['max-refer-earn-amount'] = empty($response['settings']['max-refer-earn-amount']) ? "0" : $response['settings']['max-refer-earn-amount'];
            $response['settings']['minimum-withdrawal-amount'] = empty($response['settings']['minimum-withdrawal-amount']) ? "0" : $response['settings']['minimum-withdrawal-amount'];
            $response['settings']['current_version'] = empty($response['settings']['seller_current_version']) ? (empty($response['settings']['current_version']) ? "0" : $response['settings']['current_version']) : $response['settings']['seller_current_version'];
            $response['settings']['minimum_version_required'] = empty($response['settings']['seller_min_version']) ? (empty($response['settings']['minimum_version_required']) ? "0" : $response['settings']['minimum_version_required']) : $response['settings']['seller_min_version'];
            $response['settings']['is_version_system_on'] = isset($response['settings']['is_seller_version_system_on']) ? $response['settings']['is_seller_version_system_on'] : (isset($response['settings']['is-version-system-on']) ? $response['settings']['is-version-system-on'] : "0");
            print_r(json_encode($response));

        } else {
            $response['error'] = true;
            $response['settings'] = "No settings found!";
            $response['message'] = "Something went wrong!";
            print_r(json_encode($response));

        }

    } else if ($_POST['type'] == "store_settings") {
        $seller_id = (isset($_POST['seller_id'])) ? $db->escapeString($fn->xss_clean($_POST['seller_id'])) : "";
        $response = array();
        $sql_query = "SELECT * FROM seller WHERE id = '" . $seller_id . "' AND status = '1'";
        $db->sql($sql_query);
        $res = $db->getResult();
        $num = $db->numRows($res);
        if ($num > 0) {
            if (isset($_POST['store_status']) && $_POST['store_status'] !== '') {
                $input_status = trim($fn->xss_clean($_POST['store_status']));
                $update_store_status = ($input_status === 'true' || $input_status === '1') ? 'true' : 'false';
                $sql = 'UPDATE `seller` SET `store_status`="' . $update_store_status . '" WHERE `id`="' . $seller_id . '"';
                $db->sql($sql);

                $sql_query = "SELECT * FROM seller WHERE id = '" . $seller_id . "' AND status = '1'";
                $db->sql($sql_query);
                $res11 = $db->getResult();

                $response['error'] = false;
                $response['data'] = $res11;
                $response['message'] = "Store status updated Successful!";
            } else {
                $response['error'] = false;
                $response['data'] = $res;
                $response['message'] = "Store status fetched Successful!";
            }
        } else {
            $response['error'] = true;
            $response['data'] = [];
            $response['message'] = "Invalid Seller Details!";
        }

    } else {
        $response['error'] = true;
        $response['message'] = "Something went Wrong";
    }
} else {
    $response['error'] = true;
    $response['message'] = "Something went Wrong";
}
echo json_encode($response);
$db->disconnect();
?>