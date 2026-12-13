<?php

if (!function_exists('normalize_parcel_service_type')) {
    function normalize_parcel_service_type($raw_type)
    {
        $t = strtolower(trim((string) $raw_type));
        if ($t === 'shipping' || $t === 'passenger') {
            return $t;
        }
        return 'parcel';
    }
}

if (!function_exists('get_parcel_service_statuses')) {
    function get_parcel_service_statuses($service_type)
    {
        $svc = normalize_parcel_service_type($service_type);
        if ($svc === 'passenger') {
            return array(
                'searching' => 'Searching Driver',
                'accepted'  => 'Driver On Way',
                'arrived'   => 'Driver Arrived',
                'started'   => 'In Progress',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled',
            );
        }
        if ($svc === 'shipping') {
            return array(
                'pending'   => 'Order Placed',
                'accepted'  => 'Driver Assigned',
                'picked'    => 'Goods Loaded',
                'delivered' => 'Delivered',
                'cancelled' => 'Cancelled',
            );
        }
        return array(
            'pending'   => 'Order Placed',
            'accepted'  => 'Order Accepted',
            'picked'    => 'Order Picked',
            'delivered' => 'Order Delivered',
            'cancelled' => 'Cancelled',
        );
    }
}

if (!function_exists('get_parcel_service_status_badge')) {
    function get_parcel_service_status_badge($service_type, $status)
    {
        $svc = normalize_parcel_service_type($service_type);
        $st = strtolower(trim((string) $status));
        if ($st === 'confirmed') {
            $st = 'accepted';
        }
        $labels = get_parcel_service_statuses($svc);
        $label = isset($labels[$st]) ? $labels[$st] : ucwords(str_replace('_', ' ', $st));

        $cls = 'label-default';
        if ($svc === 'passenger') {
            if ($st === 'completed') {
                $cls = 'label-success';
            } elseif ($st === 'started') {
                $cls = 'label-info';
            } elseif ($st === 'arrived') {
                $cls = 'label-warning';
            } elseif ($st === 'accepted') {
                $cls = 'label-primary';
            } elseif ($st === 'cancelled') {
                $cls = 'label-danger';
            }
        } else {
            if ($st === 'delivered') {
                $cls = 'label-success';
            } elseif ($st === 'picked') {
                $cls = 'label-info';
            } elseif ($st === 'accepted') {
                $cls = 'label-primary';
            } elseif ($st === 'cancelled') {
                $cls = 'label-danger';
            } else {
                $cls = 'label-warning';
            }
        }

        return "<label class='label " . $cls . "'>" . htmlspecialchars($label) . "</label>";
    }
}

if (!function_exists('admin_update_parcel_service_order')) {
    /**
     * Shared admin handler for updating status & delivery boy/driver assignment
     * on parcel, shipping, and passenger ride orders in `parcel_requests`.
     */
    function admin_update_parcel_service_order(Database $db, custom_functions $fn, $order_id, $new_status, $delivery_boy_id = null, array $options = array())
    {
        $order_id = (int) $order_id;
        if ($order_id <= 0) {
            return array('error' => true, 'message' => 'Valid order ID is required.');
        }

        $db->sql("SELECT * FROM `parcel_requests` WHERE id = '$order_id' LIMIT 1");
        $res = $db->getResult();
        if (empty($res)) {
            return array('error' => true, 'message' => 'Order request not found.');
        }
        $order = $res[0];

        if (isset($_SESSION['id'])) {
            $zone_scope = $fn->get_zone_scope($_SESSION['id']);
            if (!empty($zone_scope) && !in_array((int) $order['zone_id'], $zone_scope)) {
                return array('error' => true, 'message' => 'Permission denied: order is outside your assigned zone.');
            }
        }

        $service_type = normalize_parcel_service_type(isset($order['service_type']) ? $order['service_type'] : 'parcel');
        $allowed_map = get_parcel_service_statuses($service_type);

        $old_status = strtolower(trim((string) $order['status']));
        $old_boy_id = (int) $order['delivery_boy_id'];

        $target_status = strtolower(trim((string) $new_status));
        if ($target_status === '') {
            $target_status = $old_status;
        }
        if ($target_status === 'confirmed') {
            $target_status = 'accepted';
        }
        if ($service_type === 'passenger' && $target_status === 'pending') {
            $target_status = 'searching';
        }

        if ($old_status === 'cancelled' && $target_status !== 'cancelled') {
            return array('error' => true, 'message' => 'Could not update order status once cancelled!');
        }

        if (!array_key_exists($target_status, $allowed_map)) {
            return array('error' => true, 'message' => 'Invalid status selected for ' . ucfirst($service_type) . ' order.');
        }

        $target_boy_id = $old_boy_id;
        $boy_info = null;
        if ($delivery_boy_id !== null) {
            $req_boy = (int) $delivery_boy_id;
            if ($req_boy > 0) {
                $db->sql("SELECT id, name, mobile, bonus, commission FROM `delivery_boys` WHERE id = '$req_boy' AND status = 1 LIMIT 1");
                $res_boy = $db->getResult();
                if (empty($res_boy)) {
                    return array('error' => true, 'message' => 'Selected delivery boy/driver is invalid or inactive.');
                }
                $boy_info = $res_boy[0];
                $target_boy_id = (int) $boy_info['id'];
            } else {
                $target_boy_id = 0;
            }
        } elseif ($target_boy_id > 0) {
            $db->sql("SELECT id, name, mobile, bonus, commission FROM `delivery_boys` WHERE id = '$target_boy_id' LIMIT 1");
            $res_boy = $db->getResult();
            if (!empty($res_boy)) {
                $boy_info = $res_boy[0];
            }
        }

        // Auto-promote pending/searching to accepted when a driver is assigned and admin did not specify a later status
        $boy_assigned_now = ($target_boy_id > 0 && $target_boy_id !== $old_boy_id);
        if ($target_boy_id > 0 && ($target_status === 'pending' || $target_status === 'searching')) {
            $target_status = 'accepted';
        }

        // Optional OTP validation (enforced only when caller explicitly requests it and provides OTP or requires it)
        $require_otp = !empty($options['require_otp']);
        $provided_otp = isset($options['otp']) ? trim((string) $options['otp']) : '';
        if ($target_status === 'delivered' && $service_type !== 'passenger') {
            if ($provided_otp !== '' && !empty($order['otp']) && (string) $provided_otp !== (string) $order['otp']) {
                return array('error' => true, 'message' => 'Invalid OTP. Please ask the customer for the correct OTP.');
            }
            if ($require_otp && $provided_otp === '') {
                return array('error' => true, 'message' => 'OTP is required to mark this parcel as delivered.');
            }
        }

        $set_clauses = array();
        $set_clauses[] = "`status` = '" . $db->escapeString($target_status) . "'";

        if ($delivery_boy_id !== null) {
            $set_clauses[] = "`delivery_boy_id` = '$target_boy_id'";
            if ($target_boy_id > 0) {
                $set_clauses[] = "`accept_status` = 'yes'";
                $set_clauses[] = "`dispatch_stage` = 'assigned'";
                if (empty($order['delivery_boy_commission']) || floatval($order['delivery_boy_commission']) <= 0) {
                    $comm_to_save = 0.0;
                    if (!empty($boy_info['commission']) && floatval($boy_info['commission']) > 0) {
                        $comm_to_save = floatval($boy_info['commission']);
                    } else {
                        $sys_cfg = $fn->get_configurations();
                        if (is_array($sys_cfg) && isset($sys_cfg['delivery_boy_commission']) && $sys_cfg['delivery_boy_commission'] !== '') {
                            $comm_to_save = floatval($sys_cfg['delivery_boy_commission']);
                        }
                    }
                    if ($comm_to_save > 0) {
                        $set_clauses[] = "`delivery_boy_commission` = '" . $comm_to_save . "'";
                    }
                }
            } else {
                $set_clauses[] = "`accept_status` = ''";
                $set_clauses[] = "`dispatch_stage` = ''";
            }
        } elseif ($target_boy_id > 0 && in_array($target_status, array('accepted', 'picked', 'arrived', 'started', 'delivered', 'completed'), true)) {
            $set_clauses[] = "`accept_status` = 'yes'";
            $set_clauses[] = "`dispatch_stage` = 'assigned'";
        }

        // Ensure passenger ride has a 4-digit Start OTP when moving out of searching
        $effective_otp = !empty($order['otp']) ? (string) $order['otp'] : '';
        if ($service_type === 'passenger' && $effective_otp === '' && in_array($target_status, array('accepted', 'arrived', 'started', 'completed'), true)) {
            $effective_otp = str_pad((string) mt_rand(1000, 9999), 4, '0', STR_PAD_LEFT);
            $set_clauses[] = "`otp` = '" . $db->escapeString($effective_otp) . "'";
        }

        if ($service_type === 'passenger') {
            if ($target_status === 'started' && empty($order['start_time'])) {
                $set_clauses[] = "`start_time` = NOW()";
            }
            if ($target_status === 'completed') {
                if (empty($order['end_time'])) {
                    $set_clauses[] = "`end_time` = NOW()";
                }
                $pm_chk = strtolower(trim((string) $order['payment_method']));
                $ps_chk = strtolower(trim((string) $order['payment_status']));
                $dps_chk = strtolower(trim((string) $order['driver_payment_status']));
                if ($ps_chk === 'paid') {
                    $set_clauses[] = "`driver_payment_status` = 'collected'";
                } elseif ($dps_chk === '') {
                    $set_clauses[] = "`driver_payment_status` = 'pending'";
                }
            }
        } else {
            if ($target_status === 'delivered') {
                $order_pm = strtolower(trim((string) $order['payment_method']));
                $order_ps = strtolower(trim((string) $order['payment_status']));
                $is_cod_order = in_array($order_pm, array('cod', 'cash', 'cash on delivery', ''), true);
                if ($is_cod_order && $order_ps !== 'paid' && $order_ps !== 'failed') {
                    $set_clauses[] = "`payment_status` = 'paid'";
                    $set_clauses[] = "`driver_payment_status` = 'collected'";
                }
            }
        }

        $sql_update = "UPDATE `parcel_requests` SET " . implode(', ', $set_clauses) . " WHERE id = '$order_id'";
        if (!$db->sql($sql_update)) {
            return array('error' => true, 'message' => 'Database error while updating order.');
        }

        $svc_label = ($service_type === 'passenger') ? 'Passenger Ride' : (($service_type === 'shipping') ? 'Shipping Order' : 'Parcel Order');
        $extra_notes = array();

        // Notify newly assigned delivery boy / driver
        if ($boy_assigned_now && $boy_info !== null) {
            $driver_name = ucwords($boy_info['name']);
            $title = "New " . $svc_label . " Assigned (#" . $order_id . ")";
            $msg = "Hello " . $driver_name . ", " . $svc_label . " #" . $order_id . " has been assigned to you.";
            try {
                $fn->send_notification_to_delivery_boy($target_boy_id, $title, $msg, 'delivery_boys', $order_id, $service_type);
                $fn->store_delivery_boy_notification($target_boy_id, $order_id, $title, $msg, $service_type === 'passenger' ? 'passenger' : 'parcel');
            } catch (\Throwable $e) {
            }

            if ($service_type === 'passenger' && !empty($order['user_id'])) {
                try {
                    $fn->send_notification_to_user(
                        $order['user_id'],
                        "Driver On The Way!",
                        "Driver " . $driver_name . " has been assigned to your ride #" . $order_id . ($effective_otp !== '' ? ". Start OTP: " . $effective_otp : ""),
                        'passenger_ride',
                        $order_id
                    );
                } catch (\Throwable $e) {
                }
            }
        }

        $status_changed = ($target_status !== $old_status);

        if ($service_type === 'passenger') {
            if ($status_changed && !empty($order['user_id'])) {
                try {
                    if ($target_status === 'arrived') {
                        $fn->send_notification_to_user($order['user_id'], "Driver Arrived!", "Your driver has arrived at the pickup location for Ride #" . $order_id . ".", 'passenger_ride', $order_id);
                    } elseif ($target_status === 'started') {
                        $fn->send_notification_to_user($order['user_id'], "Ride Started!", "Your ride #" . $order_id . " has started. Have a safe journey!", 'passenger_ride', $order_id);
                    } elseif ($target_status === 'completed') {
                        $fare_disp = (!empty($order['grand_total']) && (float) $order['grand_total'] > 0) ? (float) $order['grand_total'] : (float) $order['total_price'];
                        $fn->send_notification_to_user($order['user_id'], "Destination Reached!", "You have arrived at your destination for Ride #" . $order_id . ". Total fare: Rs. " . number_format($fare_disp, 2) . ".", 'passenger_ride', $order_id);
                    } elseif ($target_status === 'cancelled') {
                        $fn->send_notification_to_user($order['user_id'], "Ride Cancelled", "Your passenger ride #" . $order_id . " has been cancelled.", 'passenger_ride', $order_id);
                    }
                } catch (\Throwable $e) {
                }
            }
        } else {
            if ($status_changed && $target_status === 'accepted' && $target_boy_id === 0) {
                try {
                    $fn->dispatch_new_order(
                        'parcel',
                        $order_id,
                        'New ' . $svc_label,
                        'New ' . strtolower($svc_label) . ' #' . $order_id . ' is ready. Open the app to view the details.'
                    );
                } catch (\Throwable $e) {
                }
            }

            if ($status_changed && $target_status === 'picked') {
                if (!empty($order['user_id'])) {
                    try {
                        $fn->send_order_update_notification(
                            $order['user_id'],
                            "Your " . strtolower($svc_label) . " has been picked up",
                            "Hello, your " . strtolower($svc_label) . " #" . $order_id . " has been picked up.",
                            'order'
                        );
                    } catch (\Throwable $e) {
                    }
                }
            }

            if ($status_changed && $target_status === 'delivered') {
                if ($target_boy_id > 0 && $boy_info !== null && floatval($boy_info['bonus']) > 0) {
                    $comm_msg = 'Parcel Delivery Boy Commission (#' . $order_id . ')';
                    $db->sql("SELECT id FROM `fund_transfers` WHERE `delivery_boy_id` = '$target_boy_id' AND (`message` = '" . $db->escapeString($comm_msg) . "' OR `message` LIKE '%#" . $order_id . "%') LIMIT 1");
                    $existing_comm = $db->getResult();
                    if (empty($existing_comm)) {
                        $base_amt = (!empty($order['grand_total']) && (float) $order['grand_total'] > 0) ? (float) $order['grand_total'] : (float) $order['total_price'];
                        $reward = $base_amt / 100.0 * floatval($boy_info['bonus']);
                        if ($reward > 0) {
                            $db->sql("UPDATE `delivery_boys` SET `balance` = `balance` + ceil($reward) WHERE `id` = '$target_boy_id'");
                            $fn->add_delivery_boy_commission($target_boy_id, 'credit', $reward, $comm_msg);
                            try {
                                $fn->store_delivery_boy_notification($target_boy_id, $order_id, $svc_label . " Commission Credited", "Your commission for " . $svc_label . " #" . $order_id . " has been credited.", 'parcel');
                            } catch (\Throwable $e) {
                            }
                        }
                    }
                }

                if (!empty($order['user_id'])) {
                    try {
                        $fn->send_order_update_notification(
                            $order['user_id'],
                            "Your " . strtolower($svc_label) . " has been Delivered",
                            "Hello, your " . strtolower($svc_label) . " #" . $order_id . " has been delivered successfully.",
                            'order'
                        );
                    } catch (\Throwable $e) {
                    }
                }
            }
        }

        if ($status_changed && $target_status === 'cancelled') {
            $refund_info = $fn->refund_parcel_payment($order_id);
            if (is_array($refund_info)) {
                if ($refund_info['status'] === 'success' || $refund_info['status'] === 'processing') {
                    $extra_notes[] = $refund_info['message'];
                } elseif ($refund_info['status'] === 'already_refunded') {
                    $extra_notes[] = 'Payment was already refunded.';
                } elseif ($refund_info['status'] === 'failed' && !empty($refund_info['is_online'])) {
                    return array(
                        'error' => true,
                        'message' => $svc_label . ' status set to cancelled, but online refund failed: ' . $refund_info['message'],
                    );
                }
            }
        }

        $final_label = isset($allowed_map[$target_status]) ? $allowed_map[$target_status] : ucwords($target_status);
        $summary = $svc_label . " #" . $order_id . " updated to " . $final_label;
        if ($boy_assigned_now && $boy_info !== null) {
            $summary .= " (Assigned to " . $boy_info['name'] . ")";
        } elseif ($delivery_boy_id !== null && $target_boy_id === 0 && $old_boy_id > 0) {
            $summary .= " (Driver unassigned)";
        }
        if (!empty($extra_notes)) {
            $summary .= ". " . implode(' ', $extra_notes);
        }

        return array(
            'error' => false,
            'message' => $summary,
            'status' => $target_status,
            'status_label' => $final_label,
            'delivery_boy_id' => $target_boy_id,
            'service_type' => $service_type,
        );
    }
}
