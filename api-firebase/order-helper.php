<?php
/**
 * Razorpay & Order Processing Helper
 * Provides shared logic for order placement, webhook handling, and orphan payment recovery.
 */

if (!function_exists('log_razorpay_webhook')) {
    function log_razorpay_webhook($message)
    {
        $logPath = __DIR__ . "/razorpay_webhook.log";
        $myfile = @fopen($logPath, "a");
        if ($myfile) {
            fwrite($myfile, date('Y-m-d H:i:s') . " - " . $message . "\n");
            fclose($myfile);
        } else {
            error_log("Could not open razorpay_webhook.log at " . $logPath);
        }
    }
}

if (!function_exists('init_razorpay_orders_table')) {
    function init_razorpay_orders_table($db)
    {
        static $initialized = false;
        if ($initialized)
            return true;

        $sql = "CREATE TABLE IF NOT EXISTS `razorpay_orders` (
          `id` INT AUTO_INCREMENT PRIMARY KEY,
          `razorpay_order_id` VARCHAR(100) NOT NULL,
          `user_id` INT DEFAULT 0,
          `seller_id` INT DEFAULT 0,
          `amount` DECIMAL(10,2) NOT NULL,
          `receipt` VARCHAR(100) DEFAULT '',
          `order_payload` LONGTEXT DEFAULT NULL,
          `payment_id` VARCHAR(100) DEFAULT NULL,
          `local_order_id` INT DEFAULT 0,
          `status` VARCHAR(50) DEFAULT 'initiated',
          `notes` TEXT DEFAULT NULL,
          `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          UNIQUE KEY `idx_rp_order_id` (`razorpay_order_id`),
          KEY `idx_rp_payment_id` (`payment_id`),
          KEY `idx_rp_user_id` (`user_id`),
          KEY `idx_rp_local_order_id` (`local_order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $db->sql($sql);
        $initialized = true;
        return true;
    }
}

if (!function_exists('get_table_string_constraints')) {
    /**
     * Inspect varchar lengths and utf8mb4 support for a table once per request,
     * falling back to conservative schema defaults if metadata cannot be read.
     */
    function get_table_string_constraints($table, $db, $default_limits = array())
    {
        static $cache = array();
        if (isset($cache[$table])) {
            return $cache[$table];
        }

        $limits = $default_limits;
        $needs_3byte_utf8 = array();
        foreach ($default_limits as $col => $_) {
            $needs_3byte_utf8[$col] = true;
        }

        $safe_table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
        if ($safe_table !== '') {
            $db->sql("SHOW FULL COLUMNS FROM `$safe_table`");
            $cols = $db->getResult();
            if (is_array($cols) && !empty($cols)) {
                foreach ($cols as $col_info) {
                    if (!isset($col_info['Field'])) {
                        continue;
                    }
                    $field = $col_info['Field'];
                    $type = isset($col_info['Type']) ? strtolower((string) $col_info['Type']) : '';
                    if (preg_match('/^varchar\((\d+)\)/', $type, $m)) {
                        $limits[$field] = (int) $m[1];
                    }
                    $collation = isset($col_info['Collation']) ? strtolower((string) $col_info['Collation']) : '';
                    if ($collation !== '') {
                        $needs_3byte_utf8[$field] = (strpos($collation, 'utf8mb4') !== 0);
                    }
                }
            }
        }

        $cache[$table] = array(
            'limits' => $limits,
            'needs_3byte_utf8' => $needs_3byte_utf8,
        );
        return $cache[$table];
    }
}

if (!function_exists('normalize_order_mobile')) {
    function normalize_order_mobile($mobile, $max_len = 10)
    {
        $val = trim((string) $mobile);
        if ($max_len > 0 && mb_strlen($val, 'UTF-8') > $max_len) {
            $digits = preg_replace('/\D+/', '', $val);
            if ($digits !== '') {
                $val = (strlen($digits) > $max_len) ? substr($digits, -$max_len) : $digits;
            } else {
                $val = mb_substr($val, 0, $max_len, 'UTF-8');
            }
        }
        return $val;
    }
}

if (!function_exists('sanitize_db_string_value')) {
    function sanitize_db_string_value($value, $max_len, $strip_4byte, $db)
    {
        $str = trim((string) ($value ?? ''));
        if ($strip_4byte && $str !== '') {
            $stripped = @preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $str);
            if ($stripped !== null) {
                $str = $stripped;
            }
        }
        if ($max_len > 0 && mb_strlen($str, 'UTF-8') > $max_len) {
            $str = mb_substr($str, 0, $max_len, 'UTF-8');
        }
        return $db->escapeString($str);
    }
}

if (!function_exists('prepare_order_insert_data')) {
    /**
     * Normalize, cast, truncate, and escape raw order row fields so strict MySQL
     * mode never rejects valid customer orders on column length, empty ints, or utf8mb3.
     */
    function prepare_order_insert_data(array $raw_data, $db)
    {
        $defaults = array(
            'mobile' => 10,
            'alternate_mobile' => 20,
            'name' => 55,
            'email' => 55,
            'payment_method' => 16,
            'delivery_method' => 255,
            'gst_no' => 300,
            'delivery_time' => 128,
            'latitude' => 256,
            'longitude' => 256,
            'promo_code' => 28,
            'status' => 1024,
            'active_status' => 16,
            'address' => 65535,
            'notes' => 65535,
        );
        $schema = get_table_string_constraints('orders', $db, $defaults);
        $limits = $schema['limits'];
        $needs_3byte = $schema['needs_3byte_utf8'];

        $int_cols = array('user_id', 'seller_id', 'store_id', 'payment_status', 'delivery_city', 'delivery_state', 'delivery_zone', 'zone_id');
        $float_cols = array('delivery_charge', 'platform_fee', 'convenience_fee', 'seller_commission', 'delivery_boy_commission', 'wallet_balance', 'total', 'tax_amount', 'final_total', 'promo_discount', 'discount');

        $clean = array();
        foreach ($raw_data as $key => $val) {
            if (in_array($key, $int_cols, true)) {
                $clean[$key] = is_numeric($val) ? (int) $val : 0;
            } elseif (in_array($key, $float_cols, true)) {
                $clean[$key] = is_numeric($val) ? (float) $val : 0.0;
            } elseif ($key === 'mobile') {
                $max_len = isset($limits['mobile']) ? (int) $limits['mobile'] : 10;
                $normalized = normalize_order_mobile($val, $max_len);
                $strip = isset($needs_3byte['mobile']) ? $needs_3byte['mobile'] : true;
                $clean[$key] = sanitize_db_string_value($normalized, $max_len, $strip, $db);
            } else {
                $max_len = isset($limits[$key]) ? (int) $limits[$key] : 0;
                $strip = isset($needs_3byte[$key]) ? $needs_3byte[$key] : true;
                $clean[$key] = sanitize_db_string_value($val, $max_len, $strip, $db);
            }
        }
        return $clean;
    }
}

if (!function_exists('prepare_order_item_insert_data')) {
    function prepare_order_item_insert_data(array $raw_data, $db)
    {
        $defaults = array(
            'product_name' => 256,
            'measurement' => 64,
            'unit' => 32,
            'vendor_price' => 55,
            'sgst' => 10,
            'cgst' => 10,
            'igst' => 10,
            'status' => 1024,
            'active_status' => 16,
        );
        $schema = get_table_string_constraints('order_items', $db, $defaults);
        $limits = $schema['limits'];
        $needs_3byte = $schema['needs_3byte_utf8'];

        $int_cols = array('user_id', 'order_id', 'product_variant_id', 'quantity');
        $float_cols = array('price', 'discounted_price', 'discount', 'sub_total');

        $clean = array();
        foreach ($raw_data as $key => $val) {
            if (in_array($key, $int_cols, true)) {
                $clean[$key] = is_numeric($val) ? (int) $val : 0;
            } elseif (in_array($key, $float_cols, true)) {
                $clean[$key] = is_numeric($val) ? (float) $val : 0.0;
            } else {
                $max_len = isset($limits[$key]) ? (int) $limits[$key] : 0;
                $strip = isset($needs_3byte[$key]) ? $needs_3byte[$key] : true;
                $clean[$key] = sanitize_db_string_value($val, $max_len, $strip, $db);
            }
        }
        return $clean;
    }
}

if (!function_exists('execute_order_placement')) {
    /**
     * Executes order placement given a standardized parameters array.
     * Can be invoked either by app POST request or Razorpay Webhook.
     */
    function execute_order_placement($params, $db, $function)
    {
        init_razorpay_orders_table($db);

        $rp_order_id = isset($params['razorpay_order_id']) ? $db->escapeString($function->xss_clean($params['razorpay_order_id'])) : '';
        $payment_id = isset($params['payment_id']) ? $db->escapeString($function->xss_clean($params['payment_id'])) : (isset($params['razorpay_payment_id']) ? $db->escapeString($function->xss_clean($params['razorpay_payment_id'])) : '');

        // Idempotency check 1: If razorpay_order_id already has a local_order_id > 0, do NOT place duplicate order!
        if (!empty($rp_order_id)) {
            $db->sql("SELECT local_order_id FROM razorpay_orders WHERE razorpay_order_id = '$rp_order_id' AND local_order_id > 0 LIMIT 1");
            $ex_rp = $db->getResult();
            if (!empty($ex_rp) && (int) $ex_rp[0]['local_order_id'] > 0) {
                log_razorpay_webhook("execute_order_placement: Order already exists for rp_order $rp_order_id -> #" . $ex_rp[0]['local_order_id']);
                return array('error' => false, 'order_id' => (int) $ex_rp[0]['local_order_id'], 'message' => 'Order already placed.');
            }
        }

        // Idempotency check 2: If payment_id is already in transactions with order_id > 0, do NOT place duplicate order!
        if (!empty($payment_id)) {
            $db->sql("SELECT order_id FROM transactions WHERE txn_id = '$payment_id' AND order_id > 0 LIMIT 1");
            $ex_tx = $db->getResult();
            if (!empty($ex_tx) && (int) $ex_tx[0]['order_id'] > 0) {
                log_razorpay_webhook("execute_order_placement: Order already exists for payment_id $payment_id -> #" . $ex_tx[0]['order_id']);
                return array('error' => false, 'order_id' => (int) $ex_tx[0]['order_id'], 'message' => 'Order already placed.');
            }
        }

        $user_id = isset($params['user_id']) ? (int) $function->xss_clean($params['user_id']) : 0;
        $seller_id = isset($params['seller_id']) ? (int) $function->xss_clean($params['seller_id']) : 0;
        $mobile_raw = isset($params['mobile']) ? (string) $function->xss_clean($params['mobile']) : '';
        $name_raw = isset($params['name']) ? (string) $function->xss_clean($params['name']) : '';
        $email_raw = isset($params['email']) ? (string) $function->xss_clean($params['email']) : '';

        // Alternate mobile
        $alternate_mobile_raw = isset($params['alternate_mobile']) ? (string) $function->xss_clean($params['alternate_mobile']) : '';
        if (empty($alternate_mobile_raw) && !empty($user_id)) {
            $db->sql("SELECT alternate_mobile FROM user_address WHERE user_id = '$user_id' AND alternate_mobile != '' ORDER BY is_default DESC LIMIT 1");
            $alt_res = $db->getResult();
            if (!empty($alt_res) && !empty($alt_res[0]['alternate_mobile'])) {
                $alternate_mobile_raw = (string) $alt_res[0]['alternate_mobile'];
            }
        }

        // Fill user details from users table if empty (e.g. from webhook recovery)
        if ((empty($name_raw) || empty($mobile_raw)) && !empty($user_id)) {
            $db->sql("SELECT name, mobile, email FROM users WHERE id = '$user_id' LIMIT 1");
            $u_res = $db->getResult();
            if (!empty($u_res)) {
                if (empty($name_raw))
                    $name_raw = (string) $u_res[0]['name'];
                if (empty($mobile_raw))
                    $mobile_raw = (string) $u_res[0]['mobile'];
                if (empty($email_raw))
                    $email_raw = (string) $u_res[0]['email'];
            }
        }

        $store_id = (isset($params['store_id']) && is_numeric($params['store_id'])) ? (int) $function->xss_clean($params['store_id']) : 0;
        $wallet_balance = (isset($params['wallet_balance']) && is_numeric($params['wallet_balance'])) ? (float) $function->xss_clean($params['wallet_balance']) : 0;
        $wallet_used = (isset($params['wallet_used']) && $params['wallet_used'] == 'true') ? 'true' : 'false';

        // Parse items
        $items_raw = isset($params['product_variant_id']) ? $params['product_variant_id'] : '';
        if (is_array($items_raw)) {
            $items = $db->escapeString(json_encode($items_raw));
            $variant_ids_arr = $items_raw;
        } else {
            $items = $db->escapeString(stripslashes($function->xss_clean($items_raw)));
            $variant_ids_arr = json_decode($items_raw, true);
        }

        if (empty($variant_ids_arr)) {
            return array('error' => true, 'order_id' => 0, 'message' => 'Order without items cannot be placed!');
        }

        // Parse quantities
        $qty_raw = isset($params['quantity']) ? $params['quantity'] : '';
        if (is_array($qty_raw)) {
            $quantity_arr = $qty_raw;
        } else {
            $quantity_arr = json_decode($function->xss_clean($qty_raw), true);
        }

        $total = (isset($params['total']) && is_numeric($params['total'])) ? (float) $function->xss_clean($params['total']) : 0;
        $delivery_method_raw = isset($params['delivery_method']) ? (string) $function->xss_clean($params['delivery_method']) : '';
        $delivery_method = $db->escapeString($delivery_method_raw);
        $delivery_charge = (isset($params['delivery_charge']) && is_numeric($params['delivery_charge'])) ? (float) $function->xss_clean($params['delivery_charge']) : 0;
        $discount = (isset($params['discount']) && is_numeric($params['discount'])) ? (float) $function->xss_clean($params['discount']) : 0;
        $tax_amount = (isset($params['tax_amount']) && is_numeric($params['tax_amount'])) ? (float) $function->xss_clean($params['tax_amount']) : 0;
        $final_total = (isset($params['final_total']) && is_numeric($params['final_total'])) ? (float) $function->xss_clean($params['final_total']) : 0;
        $payment_method_raw = isset($params['payment_method']) ? (string) $function->xss_clean($params['payment_method']) : 'Online Payment';
        $address_raw = isset($params['address']) ? (string) $function->xss_clean($params['address']) : '';
        $delivery_city = (isset($params['delivery_city']) && is_numeric($params['delivery_city'])) ? (int) $function->xss_clean($params['delivery_city']) : 0;
        $delivery_state = (isset($params['delivery_state']) && is_numeric($params['delivery_state'])) ? (int) $function->xss_clean($params['delivery_state']) : 0;
        $delivery_zone = (isset($params['delivery_zone']) && is_numeric($params['delivery_zone'])) ? (int) $function->xss_clean($params['delivery_zone']) : 0;
        $gst_no_raw = isset($params['gst_no']) ? (string) $function->xss_clean($params['gst_no']) : '';
        $delivery_time_raw = isset($params['delivery_time']) ? (string) $function->xss_clean($params['delivery_time']) : '';
        $latitude = isset($params['latitude']) ? $db->escapeString($function->xss_clean($params['latitude'])) : '';
        $longitude = isset($params['longitude']) ? $db->escapeString($function->xss_clean($params['longitude'])) : '';
        $promo_code_raw = (isset($params['promo_code']) && !empty($params['promo_code'])) ? (string) $function->xss_clean($params['promo_code']) : '-';
        $promo_discount = (isset($params['promo_discount']) && is_numeric($params['promo_discount'])) ? (float) $function->xss_clean($params['promo_discount']) : 0;
        $notes_raw = isset($params['notes']) ? (string) $params['notes'] : '';

        // If address is empty, fetch default address for user
        if (empty($address_raw) && !empty($user_id)) {
            $db->sql("SELECT address, latitude, longitude FROM user_address WHERE user_id = '$user_id' ORDER BY is_default DESC LIMIT 1");
            $addr_res = $db->getResult();
            if (!empty($addr_res)) {
                $address_raw = (string) $addr_res[0]['address'];
                if (empty($latitude))
                    $latitude = $db->escapeString($addr_res[0]['latitude']);
                if (empty($longitude))
                    $longitude = $db->escapeString($addr_res[0]['longitude']);
            }
        }

        // Zone detection
        $order_zone_id = null;
        if (!empty($latitude) && !empty($longitude)) {
            $order_zone_id = $function->get_zone_id_from_latlng($latitude, $longitude);
        }

        // Zone fees
        $db->sql("SELECT value FROM `settings` WHERE variable = 'system_timezone'");
        $fee_cfg = $db->getResult();
        $fee_settings = isset($fee_cfg[0]['value']) ? json_decode($fee_cfg[0]['value'], true) : array();

        $order_zone_fees = $function->split_zone_fees((float) $total, $order_zone_id, $fee_settings);
        $order_platform_fee = isset($order_zone_fees['platform_fee']) ? $order_zone_fees['platform_fee'] : 0.0;
        $order_convenience_fee = isset($order_zone_fees['convenience_fee']) ? $order_zone_fees['convenience_fee'] : 0.0;

        // Delivery charge recomputation / verification: door delivery must never be 0
        if ($delivery_charge == 'Free' || $delivery_method == 'storepickup') {
            $delivery_charge = 0;
        } else {
            $db->sql("SELECT * FROM delivery_method WHERE id=1");
            $dm_rows = $db->getResult();
            $dm_row = !empty($dm_rows) ? $dm_rows[0] : array();
            $dm_dunzo_enable = isset($dm_row['dunzo']) ? $dm_row['dunzo'] : 0;
            $dm_zone_cfg = $function->get_zone_delivery_config($order_zone_id, $dm_row);

            $dm_store_lat = 0;
            $dm_store_long = 0;
            if (!empty($seller_id)) {
                $db->sql("SELECT latitude, longitude FROM `seller` WHERE id = '" . (int) $seller_id . "' LIMIT 1");
                $dm_seller_rows = $db->getResult();
                if (!empty($dm_seller_rows[0]['latitude'])) {
                    $dm_store_lat = (float) $dm_seller_rows[0]['latitude'];
                    $dm_store_long = (float) $dm_seller_rows[0]['longitude'];
                }
            }
            if ($dm_store_lat == 0 && isset($fee_settings['store_lattitude'])) {
                $dm_store_lat = (float) $fee_settings['store_lattitude'];
            }
            if ($dm_store_long == 0 && isset($fee_settings['store_longitude'])) {
                $dm_store_long = (float) $fee_settings['store_longitude'];
            }

            $tariff_data = !empty($dm_zone_cfg['in_persion_data']) ? $dm_zone_cfg['in_persion_data'] : (isset($dm_row['in_persion_data']) ? $dm_row['in_persion_data'] : array());

            if ($dm_dunzo_enable != '1' && !empty($tariff_data)) {
                if ($dm_store_lat != 0 && $dm_store_long != 0 && (float) $latitude != 0 && (float) $longitude != 0) {
                    $dm_charge = $function->get_food_delivery_charge($dm_store_lat, $dm_store_long, (float) $latitude, (float) $longitude, $tariff_data);
                    if ($dm_charge['error'] === '' && (float) $dm_charge['delivery_charge'] > 0) {
                        $delivery_charge = $dm_charge['delivery_charge'];
                    } else {
                        $straight_dist = (float) $function->GetDeliveryDistance($dm_store_lat, (float) $latitude, $dm_store_long, (float) $longitude);
                        $fallback_chg = (float) $function->food_delivery_tariff_charge(round($straight_dist, 2), $tariff_data);
                        if ($fallback_chg > 0) {
                            $delivery_charge = $fallback_chg;
                        }
                    }
                }
            }

            // Fallback: If delivery charge is still 0 or empty for door delivery, use base slab
            if ((float) $delivery_charge <= 0) {
                $decoded_t = is_string($tariff_data) ? json_decode($tariff_data, true) : $tariff_data;
                if (!empty($decoded_t['first_km_amount']) && (float) $decoded_t['first_km_amount'] > 0) {
                    $delivery_charge = (float) $decoded_t['first_km_amount'];
                } else {
                    $delivery_charge = 20.0;
                }
            }
        }

        // Seller & delivery commissions
        $order_seller_commission = 0.0;
        if (!empty($seller_id)) {
            $db->sql("SELECT commission FROM `seller` WHERE id = '" . (int) $seller_id . "' LIMIT 1");
            $s_comm_res = $db->getResult();
            if (!empty($s_comm_res) && isset($s_comm_res[0]['commission']) && $s_comm_res[0]['commission'] !== '' && floatval($s_comm_res[0]['commission']) > 0) {
                $order_seller_commission = floatval($s_comm_res[0]['commission']);
            } else {
                $order_seller_commission = isset($fee_settings['seller_commission']) && $fee_settings['seller_commission'] !== '' ? floatval($fee_settings['seller_commission']) : 0.0;
            }
        }
        $order_db_commission = isset($fee_settings['delivery_boy_commission']) && $fee_settings['delivery_boy_commission'] !== '' ? floatval($fee_settings['delivery_boy_commission']) : 5.0;

        $item_details = $function->get_product_by_variant_id($items);
        if (empty($item_details)) {
            return array('error' => true, 'order_id' => 0, 'message' => 'Product variant details not found.');
        }

        $status = array();
        $status[] = array('received', date("d-m-Y h:i:sa"));

        $order_data = prepare_order_insert_data(array(
            'user_id' => $user_id,
            'seller_id' => $seller_id,
            'store_id' => $store_id,
            'mobile' => $mobile_raw,
            'alternate_mobile' => $alternate_mobile_raw,
            'name' => $name_raw,
            'email' => $email_raw,
            'delivery_method' => $delivery_method_raw,
            'delivery_charge' => $delivery_charge,
            'platform_fee' => $order_platform_fee,
            'convenience_fee' => $order_convenience_fee,
            'seller_commission' => $order_seller_commission,
            'delivery_boy_commission' => $order_db_commission,
            'wallet_balance' => ($wallet_used == 'true') ? $wallet_balance : 0,
            'total' => $total,
            'tax_amount' => $tax_amount,
            'final_total' => $final_total,
            'payment_method' => $payment_method_raw,
            'payment_status' => 1,
            'address' => $address_raw,
            'delivery_city' => $delivery_city,
            'delivery_state' => $delivery_state,
            'delivery_zone' => $delivery_zone,
            'zone_id' => ($order_zone_id !== null) ? (int) $order_zone_id : 0,
            'gst_no' => $gst_no_raw,
            'delivery_time' => $delivery_time_raw,
            'status' => json_encode($status),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'promo_code' => $promo_code_raw,
            'promo_discount' => $promo_discount,
            'discount' => $discount,
            'notes' => $notes_raw,
            'active_status' => 'received',
            'date_added' => date("Y-m-d H:i:s")
        ), $db);

        $db->insert('orders', $order_data);
        $insert_res = $db->getResult();
        $order_id = isset($insert_res[0]) ? $insert_res[0] : 0;

        if (!$order_id) {
            return array('error' => true, 'order_id' => 0, 'message' => 'Could not insert order into database.');
        }

        // Atomically claim local_order_id in razorpay_orders immediately to prevent concurrent insertions
        if (!empty($rp_order_id)) {
            $db->sql("UPDATE razorpay_orders SET local_order_id = '$order_id', status = 'order_placed'" . (!empty($payment_id) ? ", payment_id = '$payment_id'" : "") . " WHERE razorpay_order_id = '$rp_order_id'");
        }

        log_razorpay_webhook("Order #$order_id inserted successfully for user #$user_id (seller #$seller_id).");

        // Insert order items
        for ($i = 0; $i < count($item_details); $i++) {
            $product_id = $item_details[$i]['product_id'];
            $measurement = $item_details[$i]['measurement'];
            $product_variant_id = $item_details[$i]['id'];
            $price = $item_details[$i]['price'];
            $discounted_price = $item_details[$i]['discounted_price'];
            $vendor_price = $item_details[$i]['vendor_price'];
            $is_offer = isset($item_details[$i]['is_offer']) ? (int) $item_details[$i]['is_offer'] : 0;
            $offer_price = isset($item_details[$i]['offer_price']) ? (float) $item_details[$i]['offer_price'] : 0;
            $sgstp = isset($item_details[$i]['sgst']) ? $item_details[$i]['sgst'] : 0;
            $cgstp = isset($item_details[$i]['cgst']) ? $item_details[$i]['cgst'] : 0;
            $igstp = isset($item_details[$i]['igst']) ? $item_details[$i]['igst'] : 0;
            $type = isset($item_details[$i]['type']) ? $item_details[$i]['type'] : '';
            $total_stock = isset($item_details[$i]['stock']) ? $item_details[$i]['stock'] : 0;
            $quantity = isset($quantity_arr[$i]) ? $quantity_arr[$i] : 1;

            if ($is_offer == 1 && $offer_price > 0) {
                $unit_price_used = $offer_price;
            } else {
                $unit_price_used = ($discounted_price != 0) ? $discounted_price : $price;
            }
            $sub_total = $unit_price_used * $quantity;

            $item_data = prepare_order_item_insert_data(array(
                'user_id' => $user_id,
                'order_id' => $order_id,
                'product_variant_id' => $product_variant_id,
                'product_name' => isset($item_details[$i]['name']) ? $item_details[$i]['name'] : '',
                'measurement' => isset($item_details[$i]['measurement']) ? $item_details[$i]['measurement'] : '',
                'unit' => isset($item_details[$i]['measurement_unit_name']) ? $item_details[$i]['measurement_unit_name'] : '',
                'quantity' => $quantity,
                'price' => $price,
                'discounted_price' => ($is_offer == 1 && $offer_price > 0) ? $offer_price : $discounted_price,
                'vendor_price' => $vendor_price,
                'discount' => $discount,
                'sgst' => $sgstp,
                'cgst' => $cgstp,
                'igst' => $igstp,
                'sub_total' => $sub_total,
                'status' => json_encode($status),
                'active_status' => 'received'
            ), $db);
            $db->insert('order_items', $item_data);

            // Stock decrement
            if ($type == 'packet') {
                $stock = $total_stock - $quantity;
                $sql = "UPDATE product_variant SET stock = $stock WHERE id = $product_variant_id";
                $db->sql($sql);
            } elseif ($type == 'loose') {
                $sql = "SELECT id FROM unit WHERE name = '" . $item_details[$i]['measurement_unit_name'] . "'";
                $db->sql($sql);
                $unit = $db->getResult();
                $stock = $quantity;
                if (!empty($unit)) {
                    $stock = $function->convert_to_parent(($measurement * $quantity), $unit[0]['id']);
                }
                $sql = "UPDATE product_variant SET stock = stock - $stock WHERE product_id = $product_id AND type='loose'";
                $db->sql($sql);
            }
        }

        // Clear user cart
        if (!empty($user_id)) {
            $db->sql("DELETE FROM carts WHERE user_id = '$user_id'");
        }

        // Send notifications
        $message = "New order ID : #" . $order_id . " received, please take note of it and proceed further.";
        try {
            $function->send_new_order_notification("New Order Received", $message, 'order');
        } catch (Exception $e) {
            log_razorpay_webhook("Notification exception: " . $e->getMessage());
        } catch (Error $e) {
            log_razorpay_webhook("Notification error: " . $e->getMessage());
        }

        if (!empty($seller_id)) {
            try {
                $function->send_notification_to_seller($seller_id, "New Order Received", $message, 'order', $order_id);
            } catch (Exception $e) {
                log_razorpay_webhook("Seller notification exception: " . $e->getMessage());
            } catch (Error $e) {
                log_razorpay_webhook("Seller notification error: " . $e->getMessage());
            }
        }

        return array(
            'error' => false,
            'order_id' => $order_id,
            'message' => 'Order placed successfully.'
        );
    }
}

if (!function_exists('process_razorpay_captured_payment')) {
    /**
     * Handles captured payment from Razorpay Webhook or manual resolution.
     */
    function process_razorpay_captured_payment($payment_id, $rp_order_id, $amount, $contact = '', $email = '', $notes = array(), $db = null, $function = null)
    {
        init_razorpay_orders_table($db);

        $payment_id = $db->escapeString(trim($payment_id));
        $rp_order_id = $db->escapeString(trim($rp_order_id));

        log_razorpay_webhook("Processing captured payment: $payment_id, rp_order: $rp_order_id, amount: $amount");

        // Named MySQL lock to serialize concurrent webhook calls (e.g. payment.captured and order.paid arriving simultaneously)
        $lock_name = 'krish_rp_' . (!empty($rp_order_id) ? $rp_order_id : $payment_id);
        $db->sql("SELECT GET_LOCK('$lock_name', 15) as lock_acquired");
        $lock_res = $db->getResult();
        $has_lock = (!empty($lock_res) && isset($lock_res[0]['lock_acquired']) && $lock_res[0]['lock_acquired'] == 1);
        if (!$has_lock) {
            log_razorpay_webhook("Warning: Could not acquire MySQL lock $lock_name within 15 seconds.");
        }

        try {
            // 1. Check if transaction is already recorded
            $db->sql("SELECT id, order_id FROM transactions WHERE txn_id = '$payment_id' LIMIT 1");
            $existing_txn = $db->getResult();
            $txn_already_exists = !empty($existing_txn);
            $existing_txn_id = $txn_already_exists ? (int) $existing_txn[0]['id'] : 0;
            $linked_order_id = $txn_already_exists ? (int) $existing_txn[0]['order_id'] : 0;

            if ($txn_already_exists && $linked_order_id > 0) {
                log_razorpay_webhook("Payment $payment_id already exists in transactions linked to Order #$linked_order_id.");
                $db->sql("UPDATE orders SET payment_status = 1 WHERE id = '$linked_order_id'");
                if (!empty($rp_order_id)) {
                    $db->sql("UPDATE razorpay_orders SET local_order_id = '$linked_order_id', payment_id = '$payment_id', status = 'order_placed' WHERE razorpay_order_id = '$rp_order_id'");
                }
                if ($has_lock)
                    $db->sql("SELECT RELEASE_LOCK('$lock_name')");
                return array('status' => 'already_processed', 'order_id' => $linked_order_id);
            }

            // 2. Check razorpay_orders table for initiated order record
            $rp_record = null;
            if (!empty($rp_order_id)) {
                $db->sql("SELECT * FROM razorpay_orders WHERE razorpay_order_id = '$rp_order_id' LIMIT 1");
                $res = $db->getResult();
                if (!empty($res)) {
                    $rp_record = $res[0];
                }
            }

            // Case A: razorpay_orders record found
            if ($rp_record) {
                $local_order_id = (int) $rp_record['local_order_id'];

                // Case A1: App or previous webhook thread already placed the order, just link the transaction
                if ($local_order_id > 0) {
                    $db->sql("UPDATE orders SET payment_status = 1 WHERE id = '$local_order_id'");
                    if ($txn_already_exists) {
                        $db->sql("UPDATE transactions SET order_id = '$local_order_id', status = 'success' WHERE id = '$existing_txn_id'");
                    } else {
                        $txn_data = array(
                            'user_id' => $rp_record['user_id'],
                            'order_id' => $local_order_id,
                            'type' => 'razorpay',
                            'txn_id' => $payment_id,
                            'amount' => $amount,
                            'status' => 'success',
                            'message' => 'Payment captured via Razorpay Webhook',
                            'transaction_date' => date('Y-m-d H:i:s')
                        );
                        $db->insert('transactions', $txn_data);
                    }
                    $db->sql("UPDATE razorpay_orders SET payment_id = '$payment_id', status = 'order_placed' WHERE id = '" . $rp_record['id'] . "'");
                    log_razorpay_webhook("Payment $payment_id linked to existing local order #$local_order_id.");
                    if ($has_lock)
                        $db->sql("SELECT RELEASE_LOCK('$lock_name')");
                    return array('status' => 'order_linked', 'order_id' => $local_order_id);
                }

                // Case A2: App crashed/closed, but order_payload was saved! Place order now!
                if (!empty($rp_record['order_payload'])) {
                    // Mark status = 'processing' temporarily
                    $db->sql("UPDATE razorpay_orders SET status = 'processing', payment_id = '$payment_id' WHERE id = '" . $rp_record['id'] . "'");

                    $payload = json_decode($rp_record['order_payload'], true);
                    if (!empty($payload)) {
                        $payload['payment_method'] = 'Online Payment';
                        $payload['razorpay_order_id'] = $rp_order_id;
                        $payload['payment_id'] = $payment_id;
                        $place_res = execute_order_placement($payload, $db, $function);
                        if (!$place_res['error'] && $place_res['order_id'] > 0) {
                            $new_order_id = $place_res['order_id'];
                            if ($txn_already_exists) {
                                $db->sql("UPDATE transactions SET order_id = '$new_order_id', status = 'success', message = 'Order recovered and created automatically' WHERE id = '$existing_txn_id'");
                            } else {
                                $txn_data = array(
                                    'user_id' => $rp_record['user_id'],
                                    'order_id' => $new_order_id,
                                    'type' => 'razorpay',
                                    'txn_id' => $payment_id,
                                    'amount' => $amount,
                                    'status' => 'success',
                                    'message' => 'Order created automatically via Razorpay Webhook',
                                    'transaction_date' => date('Y-m-d H:i:s')
                                );
                                $db->insert('transactions', $txn_data);
                            }
                            $db->sql("UPDATE razorpay_orders SET payment_id = '$payment_id', local_order_id = '$new_order_id', status = 'order_placed' WHERE id = '" . $rp_record['id'] . "'");
                            log_razorpay_webhook("Order #$new_order_id placed successfully via webhook payload for payment $payment_id.");
                            if ($has_lock)
                                $db->sql("SELECT RELEASE_LOCK('$lock_name')");
                            return array('status' => 'order_created', 'order_id' => $new_order_id);
                        } else {
                            $fail_reason = isset($place_res['message']) ? $place_res['message'] : 'Auto-order execution failed';
                            log_razorpay_webhook("Failed placing order from saved payload: " . $fail_reason);
                            $user_id = (int) $rp_record['user_id'];
                            if (!$txn_already_exists) {
                                $txn_data = array(
                                    'user_id' => $user_id,
                                    'order_id' => 0,
                                    'type' => 'razorpay',
                                    'txn_id' => $payment_id,
                                    'amount' => $amount,
                                    'status' => 'success',
                                    'message' => 'Payment captured, auto-order failed: ' . $fail_reason,
                                    'transaction_date' => date('Y-m-d H:i:s')
                                );
                                $db->insert('transactions', $txn_data);
                            }
                            $db->sql("UPDATE razorpay_orders SET payment_id = '$payment_id', status = 'captured_unlinked' WHERE id = '" . $rp_record['id'] . "'");
                            if ($has_lock)
                                $db->sql("SELECT RELEASE_LOCK('$lock_name')");
                            return array('status' => 'recorded_unlinked', 'user_id' => $user_id, 'reason' => $fail_reason);
                        }
                    }
                } else {
                    // Record exists in razorpay_orders but has no payload
                    $user_id = (int) $rp_record['user_id'];
                    if (!$txn_already_exists) {
                        $txn_data = array(
                            'user_id' => $user_id,
                            'order_id' => 0,
                            'type' => 'razorpay',
                            'txn_id' => $payment_id,
                            'amount' => $amount,
                            'status' => 'success',
                            'message' => 'Payment captured via Razorpay (No order payload available)',
                            'transaction_date' => date('Y-m-d H:i:s')
                        );
                        $db->insert('transactions', $txn_data);
                    }
                    $db->sql("UPDATE razorpay_orders SET payment_id = '$payment_id', status = 'captured_unlinked' WHERE id = '" . $rp_record['id'] . "'");
                    if ($has_lock)
                        $db->sql("SELECT RELEASE_LOCK('$lock_name')");
                    return array('status' => 'recorded_unlinked', 'user_id' => $user_id);
                }
            }

            // If transaction already existed with order_id = 0 and no rp_record could recover it:
            if ($txn_already_exists) {
                if ($has_lock)
                    $db->sql("SELECT RELEASE_LOCK('$lock_name')");
                return array('status' => 'already_processed', 'order_id' => 0);
            }

            // Case B: Orphan payment / No saved payload (like direct or unlinked payments)
            // Find user by phone number or email
            $user_id = 0;
            if (!empty($notes['user_id'])) {
                $user_id = (int) $notes['user_id'];
            }

            if (empty($user_id) && !empty($contact)) {
                $clean_phone = substr(preg_replace('/[^0-9]/', '', $contact), -10);
                if (!empty($clean_phone)) {
                    $db->sql("SELECT id FROM users WHERE mobile LIKE '%$clean_phone' LIMIT 1");
                    $u_res = $db->getResult();
                    if (!empty($u_res)) {
                        $user_id = (int) $u_res[0]['id'];
                    }
                }
            }

            if (empty($user_id) && !empty($email)) {
                $db->sql("SELECT id FROM users WHERE email = '" . $db->escapeString($email) . "' LIMIT 1");
                $u_res = $db->getResult();
                if (!empty($u_res)) {
                    $user_id = (int) $u_res[0]['id'];
                }
            }

            // Record captured payment in transactions table with order_id = 0
            $txn_data = array(
                'user_id' => $user_id,
                'order_id' => 0,
                'type' => 'razorpay',
                'txn_id' => $payment_id,
                'amount' => $amount,
                'status' => 'success',
                'message' => 'Payment captured via Razorpay (App disconnected before order placement)',
                'transaction_date' => date('Y-m-d H:i:s')
            );
            $db->insert('transactions', $txn_data);

            // Record in razorpay_orders as captured_unlinked
            $rp_id_to_store = !empty($rp_order_id) ? $rp_order_id : ('unlinked_' . $payment_id);
            $notes_json = $db->escapeString(json_encode(array(
                'contact' => $contact,
                'email' => $email,
                'raw_notes' => $notes
            )));

            $db->sql("INSERT INTO razorpay_orders (razorpay_order_id, user_id, amount, payment_id, status, notes)
                      VALUES ('$rp_id_to_store', '$user_id', '$amount', '$payment_id', 'captured_unlinked', '$notes_json')
                      ON DUPLICATE KEY UPDATE payment_id = '$payment_id', status = 'captured_unlinked', notes = '$notes_json'");

            log_razorpay_webhook("Recorded orphan payment $payment_id for user #$user_id as captured_unlinked.");

            if ($has_lock)
                $db->sql("SELECT RELEASE_LOCK('$lock_name')");
            return array('status' => 'recorded_unlinked', 'user_id' => $user_id);
        } catch (Exception $e) {
            if ($has_lock)
                $db->sql("SELECT RELEASE_LOCK('$lock_name')");
            throw $e;
        } catch (Error $e) {
            if ($has_lock)
                $db->sql("SELECT RELEASE_LOCK('$lock_name')");
            throw $e;
        }
    }
}

