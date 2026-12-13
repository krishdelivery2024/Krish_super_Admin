<?php
session_start();
// Seller Details
if (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') {
	$main_cat_id = $_SESSION['main_cat_id'];
	$seller_id = $_SESSION['id'];
} else {
	$main_cat_id = 0;
	$seller_id = 0;
}

// set time for session timeout
$currentTime = time() + 25200;
$expired = 3600;

// if session not set go to login page
if (!isset($_SESSION['user'])) {
	header("location:index.php");
}

// if current time is more than session timeout back to login page
if (isset($_SESSION['timeout']) && $currentTime > $_SESSION['timeout']) {
	if (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') {
		$redirect = 'seller-login.php';
	} else {
		$redirect = 'index.php';
	}
	session_destroy();
	header("location:$redirect");
}

// destroy previous session timeout and create new one
unset($_SESSION['timeout']);
$_SESSION['timeout'] = $currentTime + $expired;

header('Access-Control-Allow-Origin: *');
header("Content-Type: application/json");
header("Expires: 0");
header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");


include_once('../includes/custom-functions.php');
$fn = new custom_functions;
include_once('../includes/crud.php');
include_once('../includes/variables.php');
include_once('order-helper.php');
include_once('../includes/parcel-order-helper.php');
$db = new Database();
$db->connect();
$config = $fn->get_configurations();

$my_zone_scope = $fn->get_zone_scope(isset($_SESSION['id']) ? $_SESSION['id'] : 0);
$zone_scope_sql = !empty($my_zone_scope) ? " IN (" . implode(',', $my_zone_scope) . ")" : "";

if (isset($config['system_timezone']) && isset($config['system_timezone_gmt'])) {
	date_default_timezone_set($config['system_timezone']);
	$db->sql("SET `time_zone` = '" . $config['system_timezone_gmt'] . "'");
} else {
	date_default_timezone_set('Asia/Kolkata');
	$db->sql("SET `time_zone` = '+05:30'");
}

if (!function_exists('format_parcel_payment_mode')) {
	function format_parcel_payment_mode($row)
	{
		$pm = isset($row['payment_method']) ? strtolower(trim((string) $row['payment_method'])) : '';
		$ps = isset($row['payment_status']) ? strtolower(trim((string) $row['payment_status'])) : '';
		$pid = isset($row['payment_id']) ? trim((string) $row['payment_id']) : '';
		$svc = isset($row['service_type']) ? strtolower(trim((string) $row['service_type'])) : '';

		if ($pm === '' && $ps === 'paid' && $pid !== '') {
			$pm = 'razorpay';
		}

		if ($pm === 'cod' || $pm === 'cash on delivery') {
			$badge = "<span class='label label-default'>COD</span>";
		} elseif ($pm === 'cash') {
			$badge = "<span class='label label-default'>Cash</span>";
		} elseif ($pm === 'razorpay' || $pm === 'online') {
			$label = ($pm === 'razorpay') ? 'Online (Razorpay)' : 'Online';
			$badge = "<span class='label label-info'>" . $label . "</span>";
		} elseif ($pm === 'paid to admin') {
			$badge = "<span class='label label-primary'>Paid to Admin</span>";
		} elseif ($pm !== '') {
			$badge = "<span class='label label-info'>" . htmlspecialchars(ucwords($pm)) . "</span>";
		} elseif ($svc === 'passenger') {
			$badge = ($ps === 'pending_cash') ? "<span class='label label-default'>Cash</span>" : "<span class='text-muted'>Not Selected</span>";
		} else {
			$badge = "<span class='label label-default'>COD</span>";
		}

		if ($pid !== '' && $pid !== 'ADMIN_COLLECTED') {
			$badge .= "<br><small class='text-muted' style='font-family:monospace;font-size:10px;'>" . htmlspecialchars($pid) . "</small>";
		}
		return $badge;
	}
}

//data of 'ORDERS' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'orders') {
	$offset = 0;
	$limit = 10;
	$sort = 'o.id';
	$order = 'DESC';


	$sort_map = array(
		'id' => 'o.id',
		'user_id' => 'o.user_id',
		'qty' => 'o.id',
		'sname' => 'COALESCE(NULLIF(s.company_name, ""), s.name)',
		'smobile' => 's.mobile',
		'name' => 'u.name',
		'mobile' => 'o.mobile',
		'total' => 'o.total',
		'delivery_charge' => 'o.delivery_charge',
		'distance' => 'o.delivery_charge',
		'discount' => 'o.total',          // discount is computed, fallback
		'promo_code' => 'o.promo_code',
		'promo_discount' => 'o.promo_discount',
		'wallet_balance' => 'o.wallet_balance',
		'final_total' => 'o.final_total',
		'vendor_total' => 'o.total',
		'seller_received' => 'o.total',
		'payment_method' => 'o.payment_method',
		'payment_id' => 'o.id',
		'address' => 'o.address',
		'delivery_time' => 'o.delivery_time',
		'active_status' => 'o.active_status',
		'date_added' => 'o.date_added',
	);

	if (isset($_GET['user_id']) && !empty($_GET['user_id'])) {
		$user_id = (int) $_GET['user_id'];
		$where = " where o.`user_id`='" . $user_id . "'";
	} else {
		$where = " where (LOWER(o.payment_method) IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') OR o.payment_status=1)";
	}
	if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
		$where .= " AND DATE(o.date_added)>=DATE('" . $db->escapeString($_GET['start_date']) . "') AND DATE(o.date_added)<=DATE('" . $db->escapeString($_GET['end_date']) . "')";
	}

	// ---- Safely resolve sort column (whitelist only, prevents SQL injection + unknown column errors) ----
	if (isset($_GET['sort']) && array_key_exists($_GET['sort'], $sort_map)) {
		$sort = $sort_map[$_GET['sort']];
	}

	// ---- Safely resolve sort order (only ASC/DESC allowed) ----
	if (isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC') {
		$order = 'ASC';
	} else {
		$order = 'DESC';
	}

	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];

	if (isset($_GET['search']) && !empty($_GET['search'])) {
		$search = $db->escapeString($_GET['search']);
		// All columns fully qualified now -> fixes the "ambiguous column 'name'" fatal error
		$where .= " AND (u.name like '%" . $search . "%' OR o.id like '%" . $search . "%' OR o.mobile like '%" . $search . "%' OR o.address like '%" . $search . "%' OR o.`payment_method` like '%" . $search . "%' OR o.`delivery_charge` like '%" . $search . "%' OR o.`delivery_time` like '%" . $search . "%' OR o.`status` like '%" . $search . "%' OR o.`date_added` like '%" . $search . "%' OR s.name like '%" . $search . "%' OR s.company_name like '%" . $search . "%' OR s.mobile like '%" . $search . "%' OR o.id IN (SELECT order_id FROM transactions WHERE txn_id LIKE '%" . $search . "%' OR payu_txn_id LIKE '%" . $search . "%') OR o.id IN (SELECT local_order_id FROM razorpay_orders WHERE payment_id LIKE '%" . $search . "%'))";
	}

	if (isset($_GET['filter_order']) && $_GET['filter_order'] != '') {
		$filter_order = $db->escapeString($_GET['filter_order']);
		if ($filter_order == 'ready') {
			$where .= " and o.`active_status`='processed' and o.`order_ready`=1";
		} else {
			$where .= " and o.`active_status`='" . $filter_order . "'";
		}
	}

	if (isset($_GET['filter_zone']) && $_GET['filter_zone'] != '') {
		$where .= " and o.`zone_id`='" . (int) $_GET['filter_zone'] . "'";
	}

	if (!empty($zone_scope_sql)) {
		$where .= " and o.`zone_id`" . $zone_scope_sql;
	}

	if (!empty($_GET['deliver_by'])) {
		$where .= " and o.`delivery_boy_id`='" . (int) $_GET['deliver_by'] . "'";
	}
	if (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') {
		$where .= " and o.`seller_id`='" . (int) $seller_id . "'";
	}


	$sql = "SELECT COUNT(o.id) as total FROM `orders` o LEFT JOIN users u ON u.id=o.user_id LEFT JOIN seller s ON s.id=o.seller_id" . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = isset($res) ? $res[0]['total'] : 0;

	$sql = "select o.*, u.name, s.name as vendor_name, s.company_name, s.mobile as vendor_mobile, s.latitude as s_latitude, s.longitude as s_longitude, z.name as zone_name, b.name as delivery_boy_name 
              FROM orders o 
              LEFT JOIN users u ON u.id=o.user_id 
              LEFT JOIN seller s ON s.id=o.seller_id 
              LEFT JOIN zone z ON z.id=o.zone_id 
              LEFT JOIN delivery_boys b ON b.id=o.delivery_boy_id " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	for ($i = 0; $i < count($res); $i++) {
		$sql = "select oi.*, COALESCE(NULLIF(oi.product_name, ''), p.name, '-') as name, u.name as uname, COALESCE(NULLIF(oi.measurement, ''), v.measurement, '') as measurement, COALESCE(NULLIF(oi.unit, ''), (SELECT short_code FROM unit un where un.id=v.measurement_unit_id), '') as mesurement_unit_name,(SELECT status FROM orders o where o.id=oi.order_id)as order_status from `order_items` oi 
			    LEFT join product_variant v on oi.product_variant_id=v.id 
			    LEFT join products p on p.id=v.product_id 
			    LEFT JOIN users u ON u.id=oi.user_id 
			    where oi.order_id=" . $res[$i]['id'];
		$db->sql($sql);
		$res[$i]['items'] = $db->getResult();
	}
	// Fetch payment IDs for online orders in batch
	$order_payment_ids = array();
	if (!empty($res)) {
		$all_oids = array_filter(array_map('intval', array_column($res, 'id')));
		if (!empty($all_oids)) {
			$oids_str = implode(',', $all_oids);
			$db->sql("SELECT order_id, txn_id, payu_txn_id FROM transactions WHERE order_id IN ($oids_str) AND (txn_id != '' OR payu_txn_id != '') ORDER BY id DESC");
			$txns_res = $db->getResult();
			if (!empty($txns_res)) {
				foreach ($txns_res as $tr) {
					$oid = (int) $tr['order_id'];
					if (!isset($order_payment_ids[$oid])) {
						$tid = trim((string) $tr['txn_id']);
						$ptid = trim((string) $tr['payu_txn_id']);
						if (strpos($tid, 'pay_') === 0) {
							$order_payment_ids[$oid] = $tid;
						} elseif (strpos($ptid, 'pay_') === 0) {
							$order_payment_ids[$oid] = $ptid;
						} elseif (!empty($tid) && $tid !== '0') {
							$order_payment_ids[$oid] = $tid;
						} elseif (!empty($ptid) && $ptid !== '0') {
							$order_payment_ids[$oid] = $ptid;
						}
					}
				}
			}
			$missing_oids = array_diff($all_oids, array_keys($order_payment_ids));
			if (!empty($missing_oids)) {
				$missing_str = implode(',', $missing_oids);
				$db->sql("SELECT local_order_id, payment_id FROM razorpay_orders WHERE local_order_id IN ($missing_str) AND payment_id != '' ORDER BY id DESC");
				$rps_res = $db->getResult();
				if (!empty($rps_res)) {
					foreach ($rps_res as $rr) {
						$oid = (int) $rr['local_order_id'];
						if (!isset($order_payment_ids[$oid]) && !empty($rr['payment_id'])) {
							$order_payment_ids[$oid] = trim((string) $rr['payment_id']);
						}
					}
				}
			}
		}
	}

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();
	foreach ($res as $row) {
		$items1 = '';
		$discount_in_rupees = 0;
		$status = '';
		if (!empty($row['items'])) {
			$items = $row['items'];
			$temp = '';
			$total_amt = 0;
			foreach ($items as $item) {
				$temp .= "<div style='margin-bottom:4px; padding:3px 6px; background:#f9f9f9; border:1px solid #eee; border-radius:3px;'>";
				$temp .= "<span class='badge' style='background:#337ab7;'>" . $item['quantity'] . "x</span> <b>" . htmlspecialchars($item['name']) . "</b>";
				if (!empty($item['measurement']) || !empty($item['mesurement_unit_name'])) {
					$temp .= " <small class='text-muted'>(" . htmlspecialchars(trim($item['measurement'] . " " . $item['mesurement_unit_name'])) . ")</small>";
				}
				$selling_price = (!empty($item['discounted_price']) && (float) $item['discounted_price'] > 0) ? (float) $item['discounted_price'] : (float) $item['price'];
				$item_total = (!empty($item['sub_total']) && (float) $item['sub_total'] > 0) ? (float) $item['sub_total'] : ($item['quantity'] * $selling_price);
				$temp .= " <span class='text-muted pull-right'>₹" . $item_total . "</span>";
				$temp .= "</div>";
				$total_amt += $item['sub_total'];
			}
			$items1 = $temp;
			$temp = '';
			$status_arr = json_decode($row['items'][0]['order_status']);
			if (!empty($status_arr)) {
				foreach ($status_arr as $st) {
					$temp .= $st[0] . " : " . $st[1] . "<br>";
				}
			}
			$status = $temp;
			$disc_pct = isset($row['items'][0]['discount']) ? (float) $row['items'][0]['discount'] : 0;
			$discounted_amount = $row['total'] * $disc_pct / 100;
			$final_total = $row['total'] - $discounted_amount;
			$discount_in_rupees = floor($row['total'] - $final_total);
			$tempRow['qty'] = count($items);
			$tempRow['discount'] = $discount_in_rupees . '(' . $disc_pct . '%)';
		} else {
			$items1 = "<span class='text-muted'>No items</span>";
			$tempRow['qty'] = 0;
			$tempRow['discount'] = '0(0%)';
		}

		$active_status = '<label class="label label-primary">' . $row['active_status'] . '</label>';
		if ($row['active_status'] == 'received') {
			$active_status = '<label class="label label-primary">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'processed') {
			$active_status = '<label class="label label-info">' . $row['active_status'] . '</label>';
			if (isset($row['order_ready']) && (int) $row['order_ready'] == 1) {
				$active_status .= '<br><span class="label label-success" style="font-size:10px;margin-top:3px;display:inline-block;padding:2px 5px;"><i class="fa fa-clock-o"></i> Ready for Pickup</span>';
				if (!empty($row['delivery_boy_name']) || (!empty($row['delivery_boy_id']) && (int) $row['delivery_boy_id'] > 0)) {
					$active_status .= '<br><span class="label label-warning" style="font-size:10px;margin-top:2px;display:inline-block;padding:2px 5px;"><i class="fa fa-motorcycle"></i> Partner Assigned</span>';
				} else {
					$active_status .= '<br><span class="label label-default" style="font-size:10px;margin-top:2px;display:inline-block;padding:2px 5px;"><i class="fa fa-hourglass-half"></i> Awaiting Partner</span>';
				}
			}
		}
		if ($row['active_status'] == 'shipped') {
			$active_status = '<label class="label label-warning">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'delivered') {
			$active_status = '<label class="label label-success">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'returned' || $row['active_status'] == 'cancelled') {
			$active_status = '<label class="label label-danger">' . $row['active_status'] . '</label>';
			if ($row['active_status'] == 'cancelled') {
				$who_c = !empty($row['cancelled_by']) ? trim((string) $row['cancelled_by']) : '';
				if (empty($who_c) && !empty($row['status'])) {
					$st_hist = @json_decode($row['status'], true);
					if (is_array($st_hist)) {
						foreach ($st_hist as $h) {
							if (isset($h[0]) && in_array(strtolower(trim($h[0])), array('processed', 'shipped', 'delivered'))) {
								$who_c = 'Seller';
								break;
							}
						}
					}
				}
				if (empty($who_c)) {
					$who_c = 'Customer';
				}
				$lbl_cls = (strtolower($who_c) == 'seller') ? 'label-danger' : ((strtolower($who_c) == 'admin') ? 'label-primary' : 'label-warning');
				$active_status .= '<br><span class="label ' . $lbl_cls . '" style="font-size:10px;margin-top:3px;display:inline-block;padding:2px 5px;">' . htmlspecialchars($who_c) . ' Cancelled</span>';
			}
		}

		$tempRow['id'] = $row['id'];
		$tempRow['zone_name'] = (!empty($row['zone_name'])) ? $row['zone_name'] : '-';
		$tempRow['user_id'] = $row['user_id'];
		$tempRow['name'] = !empty($row['name']) ? $row['name'] : (!empty($row['items'][0]['uname']) ? $row['items'][0]['uname'] : '-');
		$tempRow['mobile'] = !empty($row['mobile']) ? $row['mobile'] : '-';
		$tempRow['delivery_charge'] = $row['delivery_charge'];
		$tempRow['items'] = $items1;
		$tempRow['total'] = $row['total'];
		$tempRow['tax'] = $row['tax_amount'] . '(' . $row['tax_percentage'] . '%)';
		$tempRow['promo_discount'] = $row['promo_discount'];
		$tempRow['wallet_balance'] = $row['wallet_balance'];
		$order_vt = 0.0;
		if (!empty($row['items'])) {
			foreach ($row['items'] as $it) {
				$v_price = !empty($it['vendor_price']) ? (float) $it['vendor_price'] : (!empty($it['price']) ? (float) $it['price'] : 0);
				$qty = !empty($it['quantity']) ? (int) $it['quantity'] : 1;
				$order_vt += ($v_price * $qty);
			}
		}
		$s_comm = (isset($row['seller_commission']) && $row['seller_commission'] !== '' && floatval($row['seller_commission']) > 0)
			? floatval($row['seller_commission'])
			: (isset($row['commission']) && $row['commission'] !== '' ? floatval($row['commission']) : 0.0);
		$order_seller_recv = round($order_vt * (1 - ($s_comm / 100)), 2);

		$tempRow['vendor_total'] = number_format($order_vt, 2, '.', '');
		$tempRow['seller_received'] = number_format($order_seller_recv, 2, '.', '');

		$is_admin_mode_ord = (isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes') || (isset($_SESSION['role']) && in_array($_SESSION['role'], array('admin', 'super admin')));
		$is_restricted_seller_ord = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller' && !$is_admin_mode_ord);
		if ($is_restricted_seller_ord) {
			$tempRow['final_total'] = number_format($order_vt, 2, '.', '');
		} else {
			$tempRow['final_total'] = ($row['final_total']);
		}
		$tempRow['promo_code'] = !empty($row['promo_code']) ? $row['promo_code'] : '-';
		$tempRow['deliver_by'] = !empty($row['delivery_boy_name']) ? $row['delivery_boy_name'] : (!empty($row['items'][0]['deliver_by']) ? $row['items'][0]['deliver_by'] : (!empty($row['delivery_boy_id']) ? $row['delivery_boy_id'] : '-'));
		$raw_pm = strtolower(trim((string) $row['payment_method']));
		$is_online_pm = (!empty($raw_pm) && !in_array($raw_pm, array('cod', 'cash on delivery', 'wallet', 'paid to admin')));
		$pay_id = isset($order_payment_ids[(int) $row['id']]) ? $order_payment_ids[(int) $row['id']] : '';

		$pm_text = strtoupper($row['payment_method']);
		if (!empty($pay_id)) {
			$tempRow['payment_method'] = $pm_text . '<br><small class="text-muted" style="font-family:monospace;font-size:10px;">' . htmlspecialchars($pay_id) . '</small>';
			$tempRow['payment_id'] = '<code style="color:#0073b7;font-weight:bold;font-size:11px;">' . htmlspecialchars($pay_id) . '</code>';
		} elseif ($is_online_pm) {
			$tempRow['payment_method'] = $pm_text;
			$tempRow['payment_id'] = '<span class="text-muted" style="font-size:11px;">-</span>';
		} else {
			$tempRow['payment_method'] = $pm_text;
			$tempRow['payment_id'] = '<span class="text-muted">-</span>';
		}
		$tempRow['address'] = $row['address'];
		$tempRow['delivery_time'] = $row['delivery_time'];
		$tempRow['status'] = $status;
		$tempRow['active_status'] = $active_status;
		$tempRow['date_added'] = date('d-m-Y H:i', strtotime($row['date_added']));

		$u_lat = (float) (!empty($row['latitude']) ? $row['latitude'] : 0);
		$u_lng = (float) (!empty($row['longitude']) ? $row['longitude'] : 0);
		$s_lat = (float) (!empty($row['s_latitude']) ? $row['s_latitude'] : 0);
		$s_lng = (float) (!empty($row['s_longitude']) ? $row['s_longitude'] : 0);
		if ($s_lat == 0 && isset($config['store_lattitude'])) {
			$s_lat = (float) $config['store_lattitude'];
		}
		if ($s_lng == 0 && isset($config['store_longitude'])) {
			$s_lng = (float) $config['store_longitude'];
		}
		$dist_val = 0.0;
		if ($u_lat != 0 && $u_lng != 0 && $s_lat != 0 && $s_lng != 0) {
			$dist_val = round($fn->GetDeliveryDistance($s_lat, $u_lat, $s_lng, $u_lng), 2);
		}
		$tempRow['distance'] = ($dist_val > 0) ? $dist_val . ' km' : '-';

		if (isset($_SESSION['role']) && $_SESSION['role'] != 'seller') {
			$restaurant_name = !empty(trim((string) $row['company_name'])) ? trim($row['company_name']) : (!empty(trim((string) $row['vendor_name'])) ? trim($row['vendor_name']) : '-');
			$vendor_name = !empty(trim((string) $row['vendor_name'])) ? trim($row['vendor_name']) : '';
			if (!empty($vendor_name) && strcasecmp($restaurant_name, $vendor_name) !== 0) {
				$tempRow['sname'] = '<b>' . htmlspecialchars($restaurant_name) . '</b><br><small class="text-muted"><i class="fa fa-user"></i> ' . htmlspecialchars($vendor_name) . '</small>';
			} else {
				$tempRow['sname'] = '<b>' . htmlspecialchars($restaurant_name) . '</b>';
			}
			$tempRow['smobile'] = !empty($row['vendor_mobile']) ? $row['vendor_mobile'] : '-';
		}
		$operate = '<a class="btn btn-xs btn-primary" href="order-detail.php?id=' . $row['id'] . '" target="_blank" title="View Order Details"><i class="fa fa-eye"></i> View</a> ';
		$ord_ready_flag = isset($row['order_ready']) ? (int) $row['order_ready'] : 0;
		if ($is_restricted_seller_ord) {
			if (in_array($row['active_status'], array('received', 'processed'))) {
				$operate .= '<button type="button" class="btn btn-xs btn-info btn-change-status" data-id="' . $row['id'] . '" data-status="' . htmlspecialchars($row['active_status']) . '" data-ready="' . $ord_ready_flag . '" data-boy="' . (int) $row['delivery_boy_id'] . '" title="Change Order Status"><i class="fa fa-pencil"></i> Status</button>';
			}
		} else {
			$operate .= '<button type="button" class="btn btn-xs btn-info btn-change-status" data-id="' . $row['id'] . '" data-status="' . htmlspecialchars($row['active_status']) . '" data-ready="' . $ord_ready_flag . '" data-boy="' . (int) $row['delivery_boy_id'] . '" title="Change Order Status"><i class="fa fa-pencil"></i> Status</button>';
			$operate .= ' <a class="btn btn-xs btn-danger" href="delete-order.php?id=' . $row['id'] . '" onclick="return confirm(\'Are you sure you want to delete this order?\');"><i class="fa fa-trash"></i></a>';
		}
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}

	// ============================================================
	// Add PARCEL orders into the same list (so the Orders page
	// shows food + parcel combined, matching the dashboard total).
	// ============================================================
	$p_where = " AND (p.service_type = 'parcel' OR p.service_type IS NULL OR p.service_type = '')";
	if (isset($_GET['user_id']) && !empty($_GET['user_id'])) {
		$p_where .= " AND p.`user_id`='" . (int) $_GET['user_id'] . "'";
	}
	if (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') {
		$p_where .= " AND 1=0";
	}
	if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
		$p_where .= " AND DATE(p.created_at)>=DATE('" . $db->escapeString($_GET['start_date']) . "') AND DATE(p.created_at)<=DATE('" . $db->escapeString($_GET['end_date']) . "')";
	}
	if (isset($_GET['filter_zone']) && $_GET['filter_zone'] != '') {
		$p_where .= " AND p.zone_id='" . (int) $_GET['filter_zone'] . "'";
	}
	if (!empty($zone_scope_sql)) {
		$p_where .= " AND p.zone_id" . $zone_scope_sql;
	}
	if (!empty($_GET['deliver_by'])) {
		$p_where .= " AND p.delivery_boy_id='" . (int) $_GET['deliver_by'] . "'";
	}
	if (isset($_GET['filter_order']) && $_GET['filter_order'] != '') {
		$p_status = $db->escapeString($_GET['filter_order']);
		if (in_array($p_status, array('delivered', 'cancelled', 'returned'))) {
			$p_where .= " AND p.status='" . $p_status . "'";
		} else {
			$p_where .= " AND 1=0";
		}
	}
	$sql_parcel_count = "SELECT COUNT(p.id) AS total FROM parcel_requests p WHERE 1=1 " . $p_where;
	$db->sql($sql_parcel_count);
	$res_parcel_count = $db->getResult();
	if (isset($res_parcel_count[0]['total'])) {
		$total += (int) $res_parcel_count[0]['total'];
		$bulkData['total'] = $total;
	}
	$sql_parcel = "SELECT p.*, u.name AS uname, u.mobile AS umobile, b.name AS boy_name
			FROM parcel_requests p
			LEFT JOIN users u ON u.id=p.user_id
			LEFT JOIN delivery_boys b ON b.id=p.delivery_boy_id
			WHERE 1=1 " . $p_where . " ORDER BY p.id DESC LIMIT " . $offset . ", " . $limit;
	$db->sql($sql_parcel);
	$res_parcel = $db->getResult();
	if ($res_parcel) {
		foreach ($res_parcel as $row) {
			$active_status = '<label class="label label-primary">' . $row['status'] . '</label>';
			if ($row['status'] == 'accepted') {
				$active_status = '<label class="label label-info">' . $row['status'] . '</label>';
			}
			if ($row['status'] == 'picked') {
				$active_status = '<label class="label label-warning">' . $row['status'] . '</label>';
			}
			if ($row['status'] == 'delivered') {
				$active_status = '<label class="label label-success">' . $row['status'] . '</label>';
			}
			if ($row['status'] == 'cancelled' || $row['status'] == 'returned') {
				$active_status = '<label class="label label-danger">' . $row['status'] . '</label>';
			}
			$tempRow = array();
			$tempRow['id'] = 'P' . $row['id'];
			$tempRow['user_id'] = $row['user_id'];
			$tempRow['qty'] = 1;
			$tempRow['name'] = !empty($row['uname']) ? $row['uname'] : $row['recipient_name'];
			$tempRow['mobile'] = $row['recipient_phone'];
			$tempRow['items'] = $row['item_type_name'];
			$tempRow['total'] = $row['total_price'];
			$tempRow['delivery_charge'] = '';
			$tempRow['tax'] = '0';
			$tempRow['discount'] = '';
			$tempRow['promo_code'] = '';
			$tempRow['promo_discount'] = '';
			$tempRow['wallet_balance'] = 0;
			$tempRow['final_total'] = !empty($row['grand_total']) ? $row['grand_total'] : $row['total_price'];
			$tempRow['deliver_by'] = $row['boy_name'];
			$p_raw_pm = strtolower(trim((string) $row['payment_method']));
			$p_is_online = (!empty($p_raw_pm) && !in_array($p_raw_pm, array('cod', 'cash on delivery', 'wallet')));
			$p_pay_id = !empty($row['payment_id']) ? trim((string) $row['payment_id']) : '';

			$p_pm_text = strtoupper($row['payment_method']);
			if (!empty($p_pay_id)) {
				$tempRow['payment_method'] = $p_pm_text . '<br><small class="text-muted" style="font-family:monospace;font-size:10px;">' . htmlspecialchars($p_pay_id) . '</small>';
				$tempRow['payment_id'] = '<code style="color:#0073b7;font-weight:bold;font-size:11px;">' . htmlspecialchars($p_pay_id) . '</code>';
			} elseif ($p_is_online) {
				$tempRow['payment_method'] = $p_pm_text;
				$tempRow['payment_id'] = '<span class="text-muted" style="font-size:11px;">-</span>';
			} else {
				$tempRow['payment_method'] = $p_pm_text;
				$tempRow['payment_id'] = '<span class="text-muted">-</span>';
			}
			$tempRow['address'] = $row['drop_location'];
			$tempRow['delivery_time'] = $row['pickup_time'];
			$tempRow['status'] = '';
			$tempRow['active_status'] = $active_status;
			$tempRow['date_added'] = date('d-m-Y', strtotime($row['created_at']));

			$p_km = (isset($row['distance_km']) && is_numeric($row['distance_km']) && (float) $row['distance_km'] > 0)
				? round((float) $row['distance_km'], 2)
				: 0.0;
			if ($p_km == 0.0) {
				$p_lat1 = (float) (!empty($row['pickup_lat']) ? $row['pickup_lat'] : 0);
				$p_lng1 = (float) (!empty($row['pickup_lng']) ? $row['pickup_lng'] : 0);
				$p_lat2 = (float) (!empty($row['drop_lat']) ? $row['drop_lat'] : 0);
				$p_lng2 = (float) (!empty($row['drop_lng']) ? $row['drop_lng'] : 0);
				if ($p_lat1 != 0 && $p_lng1 != 0 && $p_lat2 != 0 && $p_lng2 != 0) {
					$p_km = round($fn->GetDeliveryDistance($p_lat1, $p_lat2, $p_lng1, $p_lng2), 2);
				}
			}
			$tempRow['distance'] = ($p_km > 0) ? $p_km . ' km' : '-';
			if (isset($_SESSION['role']) && $_SESSION['role'] != 'seller') {
				$tempRow['sname'] = '<span class="label label-default"><i class="fa fa-cube"></i> Parcel</span>';
				$tempRow['smobile'] = '-';
			}
			$tempRow['operate'] = '<a class="btn btn-xs btn-primary" href="parcel-request-status-update.php?id=' . (int)$row['id'] . '" title="View / Update"><i class="fa fa-eye"></i> View</a>';
			if (!isset($_SESSION['role']) || $_SESSION['role'] != 'seller') {
				$p_st_raw = strtolower(trim((string) $row['status']));
				if ($p_st_raw === 'confirmed') {
					$p_st_raw = 'accepted';
				}
				$tempRow['operate'] .= ' <button type="button" class="btn btn-xs btn-info btn-change-parcel-status" data-id="' . (int) $row['id'] . '" data-service="parcel" data-status="' . htmlspecialchars($p_st_raw) . '" data-boy="' . (int) $row['delivery_boy_id'] . '" data-otp="' . htmlspecialchars((string) $row['otp']) . '" title="Assign Driver / Change Status"><i class="fa fa-pencil"></i> Status</button>';
			}
			$rows[] = $tempRow;
		}
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}



if (!function_exists('format_parcel_payment_mode')) {
	function format_parcel_payment_mode($row)
	{
		$pm = isset($row['payment_method']) ? strtolower(trim((string) $row['payment_method'])) : '';
		$ps = isset($row['payment_status']) ? strtolower(trim((string) $row['payment_status'])) : '';
		$pid = isset($row['payment_id']) ? trim((string) $row['payment_id']) : '';
		$svc = isset($row['service_type']) ? strtolower(trim((string) $row['service_type'])) : '';

		if ($pm === '' && $ps === 'paid' && $pid !== '') {
			$pm = 'razorpay';
		}

		if ($pm === 'cod' || $pm === 'cash on delivery') {
			$badge = "<span class='label label-default'>COD</span>";
		} elseif ($pm === 'cash') {
			$badge = "<span class='label label-default'>Cash</span>";
		} elseif ($pm === 'razorpay' || $pm === 'online') {
			$label = ($pm === 'razorpay') ? 'Online (Razorpay)' : 'Online';
			$badge = "<span class='label label-info'>" . $label . "</span>";
		} elseif ($pm === 'paid to admin') {
			$badge = "<span class='label label-primary'>Paid to Admin</span>";
		} elseif ($pm !== '') {
			$badge = "<span class='label label-info'>" . htmlspecialchars(ucwords($pm)) . "</span>";
		} elseif ($svc === 'passenger') {
			$badge = ($ps === 'pending_cash') ? "<span class='label label-default'>Cash</span>" : "<span class='text-muted'>Not Selected</span>";
		} else {
			$badge = "<span class='label label-default'>COD</span>";
		}

		if ($pid !== '' && $pid !== 'ADMIN_COLLECTED') {
			$badge .= "<br><small class='text-muted' style='font-family:monospace;font-size:10px;'>" . htmlspecialchars($pid) . "</small>";
		}
		return $badge;
	}
}

//data of 'ORDERS' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'incomplte_orders') {
	$offset = 0;
	$limit = 10;
	$sort = 'o.id';
	$order = 'DESC';
	$where = " where LOWER(o.payment_method) NOT IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') AND o.payment_status=0";

	if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
		$where .= " AND DATE(date_added)>=DATE('" . $_GET['start_date'] . "') AND DATE(date_added)<=DATE('" . $_GET['end_date'] . "')";
	}
	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];
	if (isset($_GET['order']))
		$order = $_GET['order'];
	if (isset($_GET['search']) && !empty($_GET['search'])) {
		$search = $_GET['search'];
		if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
			$where .= " AND (name like '%" . $search . "%' OR o.id like '%" . $search . "%' OR o.mobile like '%" . $search . "%' OR o.address like '%" . $search . "%' OR `payment_method` like '%" . $search . "%' OR `delivery_charge` like '%" . $search . "%' OR `delivery_time` like '%" . $search . "%' OR o.`status` like '%" . $search . "%' OR `date_added` like '%" . $search . "%')";
		} else {
			$where .= " AND (name like '%" . $search . "%' OR o.id like '%" . $search . "%' OR o.mobile like '%" . $search . "%' OR o.address like '%" . $search . "%' OR `payment_method` like '%" . $search . "%' OR `delivery_charge` like '%" . $search . "%' OR `delivery_time` like '%" . $search . "%' OR o.`status` like '%" . $search . "%' OR `date_added` like '%" . $search . "%')";
		}
	}

	$where .= " AND `seller_id`='" . $seller_id . "'";

	$sql = "SELECT COUNT(o.id) as total FROM `orders` o JOIN users u ON u.id=o.user_id" . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = isset($res) ? $res[0]['total'] : 0;
	$sql = "select o.*,u.name FROM orders o JOIN users u ON u.id=o.user_id" . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	//print_r($res);
	for ($i = 0; $i < count($res); $i++) {
		$sql = "select oi.*, COALESCE(NULLIF(oi.product_name, ''), p.name, '-') as name, u.name as uname, COALESCE(NULLIF(oi.measurement, ''), v.measurement, '') as measurement, COALESCE(NULLIF(oi.unit, ''), (SELECT short_code FROM unit un where un.id=v.measurement_unit_id), '') as mesurement_unit_name,(SELECT status FROM orders o where o.id=oi.order_id)as order_status from `order_items` oi 
			    LEFT join product_variant v on oi.product_variant_id=v.id 
			    LEFT join products p on p.id=v.product_id 
			    JOIN users u ON u.id=oi.user_id 
			    where oi.order_id=" . $res[$i]['id'];
		$db->sql($sql);
		$res[$i]['items'] = $db->getResult();
	}
	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();
	// print_r($res);
	foreach ($res as $row) {
		$items = $row['items'];
		// 			print_r($items);
		$items1 = '';
		$temp = '';
		$total_amt = 0;
		foreach ($items as $item) {
			$selling_price = (!empty($item['discounted_price']) && (float) $item['discounted_price'] > 0) ? (float) $item['discounted_price'] : (float) $item['price'];
			$item_total = (!empty($item['sub_total']) && (float) $item['sub_total'] > 0) ? (float) $item['sub_total'] : ($item['quantity'] * $selling_price);
			$temp .= "<b>ID :</b>" . $item['id'] . "<b> Product Variant Id :</b> " . $item['product_variant_id'] . "<b> Name : </b>" . $item['name'] . " <b>Unit : </b>" . $item['measurement'] . " " . $item['mesurement_unit_name'] . " <b>Price : </b>" . $selling_price . " <b>QTY : </b>" . $item['quantity'] . " <b>Subtotal : </b>" . $item_total . "<br>------<br>";
			$total_amt += $item['sub_total'];
		}

		$items1 = $temp;
		$temp = '';
		$status = json_decode($row['items'][0]['order_status']);
		if (!empty($status)) {
			foreach ($status as $st) {
				$temp .= $st[0] . " : " . $st[1] . "<br>------<br>";
			}
		}
		if ($row['active_status'] == 'received') {
			$active_status = '<label class="label label-primary">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'processed') {
			$active_status = '<label class="label label-info">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'shipped') {
			$active_status = '<label class="label label-warning">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'delivered') {
			$active_status = '<label class="label label-success">' . $row['active_status'] . '</label>';
		}
		if ($row['active_status'] == 'returned' || $row['active_status'] == 'cancelled') {
			$active_status = '<label class="label label-danger">' . $row['active_status'] . '</label>';
		}
		// print_r($res[0]['items']);
// 			$total = ($total_amt + $row['delivery_charge']) - $row['wallet_balance'];
// 			$discounted_amount = $total*$row['items'][0]['discount']/100;
		$status = $temp;
		$operate = "<a class='btn btn-sm btn-primary edit-fees' data-id='" . $row['id'] . "' data-toggle='modal' data-target='#editFeesModal'>Edit</a>";

		$operate .= "<a onclick='return conf(\"delete\");' class='btn btn-sm btn-danger' href='../public/db_operations.php?id=" . $row['id'] . "&delete_order=1' target='_blank'>Delete</a>";
		$discounted_amount = $row['total'] * $row['items'][0]['discount'] / 100; /*  */
		$final_total = $row['total'] - $discounted_amount;
		$discount_in_rupees = $row['total'] - $final_total;
		$discount_in_rupees = floor($discount_in_rupees);
		$tempRow['id'] = $row['id'];
		$tempRow['user_id'] = $row['user_id'];
		$tempRow['name'] = $row['items'][0]['uname'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['delivery_charge'] = $row['delivery_charge'];
		$tempRow['items'] = $items1;
		$tempRow['total'] = $row['total'];
		$tempRow['tax'] = $row['tax_amount'] . '(' . $row['tax_percentage'] . '%)';
		$tempRow['promo_discount'] = $row['promo_discount'];
		$tempRow['wallet_balance'] = $row['wallet_balance'];
		$tempRow['discount'] = $discount_in_rupees . '(' . $row['items'][0]['discount'] . '%)';
		$tempRow['qty'] = $row['items'][0]['quantity'];
		// 	$tempRow['final_total'] = $row['final_total'];
// 			$tempRow['final_total'] = ceil($total-$discounted_amount);
		$tempRow['final_total'] = ($row['final_total']);
		$tempRow['promo_code'] = $row['promo_code'];
		$tempRow['deliver_by'] = $row['items'][0]['deliver_by'];
		$tempRow['payment_method'] = $row['payment_method'];
		$tempRow['address'] = $row['address'];
		$tempRow['delivery_time'] = $row['delivery_time'];
		// $tempRow['items'] = $items;
		$tempRow['status'] = $status;
		$tempRow['active_status'] = $active_status;
		$tempRow['wallet_balance'] = $row['wallet_balance'];
		$tempRow['date_added'] = date('d-m-Y', strtotime($row['date_added']));
		$tempRow['operate'] = '<a href="order-detail.php?id=' . $row['id'] . '"><i class="fa fa-eye"></i> View</a>
				<br><a href="delete-order.php?id=' . $row['id'] . '"><i class="fa fa-trash"></i> Delete</a>
				<br><a class="btn-sm btn-primary mt-3 update_payment_status" href="javascript:void(0)" data-id=' . $row['id'] . '><i class="fa fa-arrow-up"></i> Update Payment</a>';
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'unlinked_razorpay_payments' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'unlinked_razorpay_payments') {
	init_razorpay_orders_table($db);
	$offset = isset($_GET['offset']) ? (int) $_GET['offset'] : 0;
	$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 10;
	$order = (isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC') ? 'ASC' : 'DESC';
	$sort = 't.id';

	$where = " WHERE t.type = 'razorpay' AND (t.order_id = '0' OR t.order_id = '' OR t.order_id IS NULL)";

	if (!empty($_GET['search'])) {
		$search = $db->escapeString($_GET['search']);
		$where .= " AND (t.txn_id LIKE '%$search%' OR u.name LIKE '%$search%' OR u.mobile LIKE '%$search%')";
	}

	$sql_count = "SELECT COUNT(t.id) as total FROM transactions t LEFT JOIN users u ON u.id = t.user_id " . $where;
	$db->sql($sql_count);
	$c_res = $db->getResult();
	$total = !empty($c_res) ? (int) $c_res[0]['total'] : 0;

	$sql = "SELECT t.*, u.name as user_name, u.mobile as user_mobile, u.email as user_email,
				ro.razorpay_order_id, ro.status as rp_status, ro.notes as rp_notes,
				(SELECT COUNT(*) FROM carts c WHERE c.user_id = t.user_id) as cart_item_count
				FROM transactions t
				LEFT JOIN users u ON u.id = t.user_id
				LEFT JOIN razorpay_orders ro ON (ro.payment_id = t.txn_id OR ro.razorpay_order_id = t.txn_id)
				" . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$rows = $db->getResult();

	$data_rows = array();
	if (!empty($rows)) {
		foreach ($rows as $r) {
			$temp = array();
			$temp['id'] = $r['id'];
			$temp['txn_id'] = $r['txn_id'];
			$temp['user_id'] = $r['user_id'];
			$temp['user_name'] = !empty($r['user_name']) ? $r['user_name'] : 'Guest / Unmatched';
			$temp['user_mobile'] = !empty($r['user_mobile']) ? $r['user_mobile'] : '-';
			if (!empty($r['rp_notes'])) {
				$rp_n = json_decode($r['rp_notes'], true);
				if (!empty($rp_n) && is_array($rp_n)) {
					if (($temp['user_mobile'] === '-' || empty($temp['user_mobile'])) && !empty($rp_n['contact'])) {
						$temp['user_mobile'] = $rp_n['contact'];
					}
					if (($temp['user_name'] === 'Guest / Unmatched' || empty($temp['user_name'])) && !empty($rp_n['email'])) {
						$temp['user_name'] = $rp_n['email'];
					}
				}
			}
			$temp['amount'] = $r['amount'];
			$temp['status'] = '<span class="label label-warning">' . $r['status'] . '</span>';
			$temp['message'] = $r['message'];
			$temp['transaction_date'] = date('d-m-Y H:i', strtotime($r['transaction_date']));
			$cart_count = (int) $r['cart_item_count'];
			$temp['cart_item_count'] = $cart_count > 0 ? '<span class="label label-info">' . $cart_count . ' items in cart</span>' : '<span class="text-muted">Empty</span>';

			$actions = '';
			if ($cart_count > 0 && (int) $r['user_id'] > 0) {
				$actions .= '<button class="btn btn-xs btn-success btn-create-order-cart" data-txn-id="' . $r['txn_id'] . '" data-user-id="' . $r['user_id'] . '" title="Create order from user cart"><i class="fa fa-shopping-cart"></i> Create Order</button> ';
			}
			$actions .= '<button class="btn btn-xs btn-primary btn-link-order-manual" data-txn-id="' . $r['txn_id'] . '" title="Link to existing Order ID"><i class="fa fa-link"></i> Link Order</button> ';
			$temp['operate'] = $actions;
			$data_rows[] = $temp;
		}
	}

	$bulkData['total'] = $total;
	$bulkData['rows'] = $data_rows;
	echo json_encode($bulkData);
	return true;
}


// data of 'CATEGORY' table goes here
if (isset($_GET['table']) && $_GET['table'] === 'category') {

	// Default values
	$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;
	$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 10;
	$order = (isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC') ? 'ASC' : 'DESC';

	// Whitelist / mapping for sortable columns
	$sortMap = [
		'id' => 'c.id',
		'name' => 'c.name',
		'subtitle' => 'c.subtitle',
		'main_category_name' => 'm.name',
		'c.id' => 'c.id',
		'c.name' => 'c.name',
		'c.subtitle' => 'c.subtitle',
		'image' => 'c.image'
	];
	$sortParam = $_GET['sort'] ?? 'id';
	$sort = $sortMap[$sortParam] ?? 'c.id';

	// Build WHERE clauses
	$where_clauses = [];

	if (isset($_GET['search']) && !empty($_GET['search'])) {
		$search = $db->escapeString($_GET['search']);
		$where_clauses[] = "(`c`.`id` LIKE '%$search%' OR `c`.`name` LIKE '%$search%' OR `c`.`subtitle` LIKE '%$search%' OR `m`.`name` LIKE '%$search%')";
	}

	// Filter by main category if provided
	$filter_main_cat = '';
	if (isset($_GET['main_cat_id']) && $_GET['main_cat_id'] !== '') {
		$filter_main_cat = $_GET['main_cat_id'];
	} elseif (isset($_GET['main_cat']) && $_GET['main_cat'] !== '') {
		$filter_main_cat = $_GET['main_cat'];
	}

	if ($filter_main_cat !== '') {
		$filter_main_cat = $db->escapeString($filter_main_cat);
		$where_clauses[] = "`c`.`main_cat` = '$filter_main_cat'";
	} elseif (isset($_SESSION['role']) && $_SESSION['role'] == 'seller' && !empty($_SESSION['main_cat_id'])) {
		$seller_main_cat = $db->escapeString($_SESSION['main_cat_id']);
		$where_clauses[] = "`c`.`main_cat` = '$seller_main_cat'";
	}

	$where = '';
	if (!empty($where_clauses)) {
		$where = " WHERE " . implode(" AND ", $where_clauses);
	}

	// Get total count
	$sql = "SELECT COUNT(*) as total FROM `category` c LEFT JOIN `main_category` m ON m.id = c.main_cat $where";
	$db->sql($sql);
	$res = $db->getResult();
	$total = $res[0]['total'] ?? 0;

	// Get category data
	$sql = "SELECT c.*, m.name AS main_category_name 
				FROM `category` c 
				LEFT JOIN `main_category` m ON m.id = c.main_cat 
				$where 
				ORDER BY $sort $order 
				LIMIT $offset, $limit";
	$db->sql($sql);
	$res = $db->getResult();

	// Build response
	$bulkData = [];
	$bulkData['total'] = $total;
	$rows = [];

	foreach ($res as $row) {
		$id = htmlspecialchars($row['id'] ?? '');
		$name = htmlspecialchars($row['name'] ?? '');
		$subtitle = htmlspecialchars($row['subtitle'] ?? '');
		$imageUrl = htmlspecialchars($row['image'] ?? '');
		$main_category_name = !empty($row['main_category_name']) ? htmlspecialchars($row['main_category_name']) : '-';

		$operate = '';
		$operate .= '<a href="edit-category.php?id=' . $id . '"><i class="fa fa-edit"></i>Edit</a> ';
		$operate .= '<a class="btn-xs btn-danger" href="delete-category.php?id=' . $id . '"><i class="fa fa-trash-o"></i>Delete</a>';

		$rows[] = [
			'id' => $id,
			'main_category_name' => $main_category_name,
			'name' => $name,
			'subtitle' => $subtitle,
			'image' => "<a data-lightbox='category' href='$imageUrl' data-caption='$name'><img src='$imageUrl' title='$name' style='height:50px !important' /></a>",
			'operate' => $operate
		];
	}

	$bulkData['rows'] = $rows;
	echo json_encode($bulkData);
}


// data of 'CATEGORY' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'main_category') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR  `image` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `main_category` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `main_category` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = '';
		$operate .= ' <a href="edit-main-category.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		// $operate .= ' <a class="btn-xs btn-danger" href="main_categories.php?id='.$row['id'].'&delete=yes"><i class="fa fa-trash-o"></i>Delete</a>';

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		if ($row['status'] == 1) {
			$tempRow['status'] = "<label class='label label-success'>Active</label> <a class='btn btn-xs btn-danger' href='update-main-category-status.php?id=" . $row['id'] . "&status=0' title='Disable'><i class='fa fa-ban'></i>Disable</a>";
		} else {
			$tempRow['status'] = "<label class='label label-danger'>Disabled</label> <a class='btn btn-xs btn-success' href='update-main-category-status.php?id=" . $row['id'] . "&status=1' title='Enable'><i class='fa fa-check'></i>Enable</a>";
		}
		$tempRow['image'] = "<a data-lightbox='category' href='" . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'BRAND' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'brand') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `name` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `brand` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `brand` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {

		$operate = ' <a href="edit-brand.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$operate .= ' <a class="btn-xs btn-danger" href="delete-brand.php?id=' . $row['id'] . '"><i class="fa fa-trash-o"></i>Delete</a>';

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['image'] = "<a data-lightbox='brand' href='" . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'product_rating' table goes here  
if (isset($_GET['table']) && $_GET['table'] == 'product_rating') {

	$offset = 0;
	$limit = 10;
	$sort = 'pr.id';
	$order = 'DESC';

	$where = "WHERE p.seller_id = $seller_id";

	if (isset($_GET['offset'])) {
		$offset = $_GET['offset'];
	}
	if (isset($_GET['limit'])) {
		$limit = $_GET['limit'];
	}
	if (isset($_GET['sort'])) {
		$sort = $_GET['sort'];
	}
	if (isset($_GET['order'])) {
		$order = $_GET['order'];
	}

	// Handle search
	if (isset($_GET['search'])) {
		$search = $db->escapeString($_GET['search']); // sanitize input
		$where .= " AND (pr.id LIKE '%$search%' OR pr.product_id LIKE '%$search%' OR pr.user_id LIKE '%$search%')";
	}

	// Get total count
	$sql = "SELECT COUNT(*) as total 
					FROM product_rating pr 
					INNER JOIN products p ON pr.product_id = p.id 
					$where";
	$db->sql($sql);
	$res = $db->getResult();
	$total = isset($res[0]['total']) ? $res[0]['total'] : 0;

	// Get data
	$sql = "SELECT pr.* 
					FROM product_rating pr 
					INNER JOIN products p ON pr.product_id = p.id 
					$where 
					ORDER BY $sort $order 
					LIMIT $offset, $limit";
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		// Get product name
		$sql = "SELECT name FROM products WHERE id='" . $row['product_id'] . "'";
		$db->sql($sql);
		$res1 = $db->getResult();

		// Get user name
		$sql = "SELECT name FROM users WHERE id='" . $row['user_id'] . "'";
		$db->sql($sql);
		$res2 = $db->getResult();

		$tempRow['id'] = $row['id'];
		$tempRow['product_id'] = $row['product_id'];
		$tempRow['name'] = isset($res1[0]['name']) ? $res1[0]['name'] : '';
		$tempRow['username'] = isset($res2[0]['name']) ? $res2[0]['name'] : '';
		$tempRow['user_id'] = $row['user_id'];
		$tempRow['order_id'] = $row['order_id'];
		$tempRow['rating'] = $row['rating'];
		$tempRow['rating_desc'] = $row['rating_desc'];
		$tempRow['created_at'] = $row['created_at'];

		$rows[] = $tempRow;
	}

	$bulkData['rows'] = $rows;
	echo json_encode($bulkData);
}

// data of 'SUBCATEGORY' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'subcategory') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where s.`id` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR `subtitle` like '%" . $search . "%' OR `image` like '%" . $search . "%'";
	}

	// 		$sql = "SELECT COUNT(*) as total FROM `subcategory` ".$where;
	$sql = "SELECT COUNT(*) as total FROM `subcategory` s" . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT s.*,(SELECT name FROM category c WHERE c.id=s.category_id) as category_name FROM `subcategory` s" . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {

		$operate = '<a href="view-subcategory-product.php?id=' . $row['id'] . '"><i class="fa fa-folder-open-o"></i>View Products</a>';
		$operate .= ' <a href="edit-subcategory.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$operate .= ' <a class="btn-xs btn-danger" href="delete-subcategory.php?id=' . $row['id'] . '"><i class="fa fa-trash-o"></i>Delete</a>';
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['category_name'] = $row['category_name'];
		$tempRow['subtitle'] = $row['subtitle'];
		$tempRow['image'] = "<a data-lightbox='category' href='" . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'PRODUCTS' table goes here

if (isset($_GET['table']) && $_GET['table'] == 'min-stock-products') {
	// 		print_r($_GET);

	$offset = 0;
	$limit = 10000;
	$sort = 'id';
	$order = 'ASC';
	$where = "WHERE p.`seller_id` = $seller_id AND p.`is_active` = 1";

	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		if ($_GET['sort'] == 'id') {
			$sort = "id";
		} else {
			$sort = $_GET['sort'];
		}
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) AND $_GET['search'] != '') {
		$search = $_GET['search'];
		$where .= " AND (p.`id` like '%" . $search . "%' OR p.`name` like '%" . $search . "%' OR pv.`measurement` like '%" . $search . "%' OR u.`short_code` like '%" . $search . "%' )";
	}

	if (isset($_GET['category_id']) && $_GET['category_id'] != '') {
		$category_id = $_GET['category_id'];
		if (isset($_GET['search']) AND $_GET['search'] != '')
			$where .= ' AND p.`category_id`=' . $category_id;
		else
			$where .= ' AND p.`category_id`=' . $category_id;
	}

	$join = "JOIN `product_variant` pv ON pv.product_id = p.id
            LEFT JOIN `unit` u ON u.id = pv.measurement_unit_id";

	$sql = "SELECT COUNT(p.id) as `total` FROM `products` p $join " . $where . "";
	// 		echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	$total = $res[0]['total'];

	// 		$sql = "SELECT * FROM products ".$where." ORDER BY ".$sort." ".$order." LIMIT ".$offset.", ".$limit;
	$sql = "SELECT p.id AS id, p.name, p.image, pv.price, pv.discounted_price, pv.measurement, pv.serve_for, pv.stock,pv.barcode_data,p.min_stock, u.short_code 
            FROM `products` p
            $join 
            $where ORDER BY $sort $order LIMIT $offset, $limit";
	// echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	$currency = $fn->get_settings('currency', false);

	foreach ($res as $row) {

		$operate = '<a href="view-product-variants.php?id=' . $row['id'] . '"><i class="fa fa-folder-open"></i>View</a>';
		$operate .= ' <a href="edit-product.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$operate .= ' <a class="btn-xs btn-danger" href="delete-product.php?id=' . $row['id'] . '"><i class="fa fa-trash-o"></i>Delete</a>';

		$tempRow['id'] = $row['id'];
		if ($row['barcode_data'] != '') {
			//$tempRow['barcode_data'] = "<div style='text-align:center'><img alt='' src='barcode/barcode.php?codetype=Code39&size=40&text=".$row['barcode_data']."&print=true'/><a href='javascript:void(0)' onclick=print_barcode('".$row['barcode_data']."')>print</a></div>";
			$tempRow['barcode_data'] = "<div style='text-align:center'><svg class='barcode'  jsbarcode-value='" . $row['barcode_data'] . "'  jsbarcode-textmargin='0' jsbarcode-height='50'  jsbarcode-fontoptions='bold'></svg></div><div style='text-align:center'><a href='javascript:void(0)' onclick=print_barcode('" . $row['barcode_data'] . "')>print</a></div><script>JsBarcode('.barcode').init();</script>";

		} else {

			$tempRow['barcode_data'] = "No Barcode";
		}
		$tempRow['name'] = $row['name'];
		$tempRow['measurement'] = $row['measurement'] . " " . $row['short_code'];
		$tempRow['price'] = $currency . " " . $row['price'];
		$tempRow['discounted_price'] = $currency . " " . $row['discounted_price'];
		$tempRow['serve_for'] = $row['serve_for'];
		$tempRow['stock'] = $row['stock'];
		$tempRow['min_stock'] = $row['min_stock'];
		$tempRow['image'] = "<a data-lightbox='product' href='" . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		if ($row['stock'] <= $row['min_stock']) {
			$rows[] = $tempRow;
		}
	}
	$bulkData['total'] = count($rows);
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'products') {
	// 		print_r($_GET);
	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'ASC';

	$is_seller = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller');
	$target_seller_id = !empty($seller_id) ? (int) $seller_id : 0;
	if (isset($_SESSION['seller_id']) && !empty($_SESSION['seller_id'])) {
		$target_seller_id = (int) $_SESSION['seller_id'];
	}
	if (isset($_GET['seller_id']) && !empty($_GET['seller_id'])) {
		$target_seller_id = (int) $_GET['seller_id'];
	}
	$where = "WHERE p.`is_active` = 1";
	if ($target_seller_id > 0) {
		$where .= " AND p.`seller_id` = " . $target_seller_id;
	}

	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];

	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];

	if (isset($_GET['sort'])) {
		if ($_GET['sort'] == 'id') {
			$sort = 'id';
		} elseif ($_GET['sort'] == 'price') {
			$sort = $is_seller ? 'pv.vendor_price' : 'pv.price';
		} else {
			$sort = $_GET['sort'];
		}
	}

	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where .= " AND (p.`id` LIKE '%$search%' OR p.`name` LIKE '%$search%' OR pv.`measurement` LIKE '%$search%' OR u.`short_code` LIKE '%$search%' OR pv.`vendor_price` LIKE '%$search%' OR pv.`price` LIKE '%$search%')";
	}

	if (isset($_GET['category_id']) && $_GET['category_id'] != '') {
		$category_id = (int) $_GET['category_id'];
		$where .= " AND p.`category_id` = $category_id";
	}

	$join = "JOIN `product_variant` pv ON pv.product_id = p.id
				LEFT JOIN `unit` u ON u.id = pv.measurement_unit_id";

	$sql = "SELECT COUNT(p.id) as `total` FROM `products` p $join " . $where . "";
	// 		echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	// 		$sql = "SELECT * FROM products ".$where." ORDER BY ".$sort." ".$order." LIMIT ".$offset.", ".$limit;
	$sql = "SELECT p.id AS id, p.name, p.image, pv.is_offer as variant_is_offer, pv.offer_price as variant_offer_price, pv.offer_limit_per_user as variant_offer_limit, pv.price, pv.vendor_price, pv.discounted_price, pv.measurement, pv.serve_for, pv.stock,pv.barcode_data, u.short_code ,p.is_active, p.available_time
            FROM `products` p
            $join 
            $where ORDER BY $sort $order LIMIT $offset, $limit";
	// echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	$currency = $fn->get_settings('currency', false);

	foreach ($res as $row) {

		$operate = '<a href="view-product-variants.php?id=' . $row['id'] . '"><i class="fa fa-folder-open"></i>View</a>';
		$operate .= ' <a href="edit-product.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$operate .= ' <a class="btn-xs btn-danger" href="delete-product.php?id=' . $row['id'] . '"><i class="fa fa-trash-o"></i>Delete</a>';

		$tempRow['id'] = $row['id'];
		if ($row['barcode_data'] != '') {
			//$tempRow['barcode_data'] = "<div style='text-align:center'><img alt='' src='barcode/barcode.php?codetype=Code39&size=40&text=".$row['barcode_data']."&print=true'/><a href='javascript:void(0)' onclick=print_barcode('".$row['barcode_data']."')>print</a></div>";
			$tempRow['barcode_data'] = "<div style='text-align:center'><svg class='barcode'  jsbarcode-value='" . $row['barcode_data'] . "'  jsbarcode-textmargin='0' jsbarcode-height='50'  jsbarcode-fontoptions='bold'></svg></div><div style='text-align:center'><a href='javascript:void(0)' onclick=print_barcode('" . $row['barcode_data'] . "')>print</a></div><script>JsBarcode('.barcode').init();</script>";

		} else {

			$tempRow['barcode_data'] = "No Barcode";
		}
		$tempRow['name'] = $row['name'];
		$tempRow['measurement'] = $row['measurement'] . " " . $row['short_code'];
		if ($is_seller) {
			$v_price = (isset($row['vendor_price']) && $row['vendor_price'] !== '') ? $row['vendor_price'] : '0';
			$tempRow['price'] = $currency . " " . $v_price;
		} else {
			$tempRow['price'] = $currency . " " . $row['price'];
		}
		$tempRow['discounted_price'] = $currency . " " . $row['discounted_price'];
		$tempRow['offer'] = ($row['variant_is_offer'] == 1)
			? "<span class='label label-success'>₹" . $row['variant_offer_price'] . " (Limit: " . ($row['variant_offer_limit'] > 0 ? $row['variant_offer_limit'] : 'No limit') . ")</span>"
			: "<span class='label label-default'>No</span>";
		$tempRow['serve_for'] = $row['serve_for'];
		$tempRow['stock'] = $row['stock'];
		$tempRow['available_time'] = !empty($row['available_time']) ? $row['available_time'] : 'n/a';
		$tempRow['is_active'] = ($row['is_active'] == 1)
			? '<span style="color: green;">Active</span>'
			: '<span style="color: red;">Inactive</span>';

		$tempRow['image'] = "<a data-lightbox='product' href='" . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'seller_products') {
	$offset = 0;
	$limit = 20;
	$sort = 'p.id';
	$order = 'DESC';

	$target_seller_id = !empty($seller_id) ? (int) $seller_id : (isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0);
	if (isset($_SESSION['seller_id']) && !empty($_SESSION['seller_id'])) {
		$target_seller_id = (int) $_SESSION['seller_id'];
	}
	if (isset($_GET['seller_id']) && !empty($_GET['seller_id'])) {
		$target_seller_id = (int) $_GET['seller_id'];
	}
	$where = "WHERE p.`seller_id` = " . $target_seller_id . " AND p.`is_active` = 1";

	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];

	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];

	if (isset($_GET['sort'])) {
		if ($_GET['sort'] == 'id')
			$sort = 'p.id';
		else if ($_GET['sort'] == 'name')
			$sort = 'p.name';
		else if ($_GET['sort'] == 'vendor_price')
			$sort = 'pv.vendor_price';
		else
			$sort = 'p.id';
	}

	if (isset($_GET['order']))
		$order = strtoupper($_GET['order']) === 'ASC' ? 'ASC' : 'DESC';

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where .= " AND (p.`id` LIKE '%$search%' OR p.`name` LIKE '%$search%' OR pv.`vendor_price` LIKE '%$search%')";
	}

	$join = "JOIN `product_variant` pv ON pv.product_id = p.id
				LEFT JOIN `unit` u ON u.id = pv.measurement_unit_id";

	$sql = "SELECT COUNT(pv.id) as `total` FROM `products` p $join " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = isset($res[0]['total']) ? (int) $res[0]['total'] : 0;

	$sql = "SELECT p.id AS id, pv.id AS variant_id, p.name, pv.vendor_price, pv.measurement, pv.serve_for, u.short_code, p.status
            FROM `products` p
            $join 
            $where ORDER BY $sort $order LIMIT $offset, $limit";
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();

	$currency = $fn->get_settings('currency', false);
	if (empty($currency))
		$currency = '₹';

	if (!empty($res)) {
		foreach ($res as $row) {
			$tempRow = array();
			$tempRow['id'] = $row['id'];
			$m_text = !empty($row['measurement']) ? trim($row['measurement'] . ' ' . $row['short_code']) : '';
			$tempRow['name'] = htmlspecialchars($row['name']) . (!empty($m_text) ? ' <small class="text-muted">(' . htmlspecialchars($m_text) . ')</small>' : '');

			$v_price = (float) $row['vendor_price'];
			$tempRow['vendor_price'] = $currency . ' ' . number_format($v_price, 2);

			$serve_for = trim((string) $row['serve_for']);
			$is_avail = (strcasecmp($serve_for, 'Sold Out') !== 0 && strcasecmp($serve_for, 'Sold') !== 0 && (int) $row['status'] == 1);

			$action = '<div class="btn-group btn-group-xs">';
			$action .= '<button type="button" class="btn btn-xs btn-avail ' . ($is_avail ? 'btn-success active' : 'btn-default') . ' btn-set-avail" data-id="' . $row['id'] . '" data-variant-id="' . $row['variant_id'] . '" data-status="Available" title="Mark as Available"><i class="fa fa-check"></i> Available</button>';
			$action .= '<button type="button" class="btn btn-xs btn-sold ' . (!$is_avail ? 'btn-danger active' : 'btn-default') . ' btn-set-avail" data-id="' . $row['id'] . '" data-variant-id="' . $row['variant_id'] . '" data-status="Sold Out" title="Mark as Sold"><i class="fa fa-times"></i> Sold</button>';
			$action .= '</div>';

			$tempRow['action'] = $action;
			$rows[] = $tempRow;
		}
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'products_unlisted') {
	// 		print_r($_GET);
	$offset = 0;
	$limit = 10;
	$sort = 'p.id';
	$order = 'ASC';

	$where = "WHERE p.`is_active` = 0 AND s.`status` = 1";

	if (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') {
		$where .= " AND p.`seller_id` = " . (int) $_SESSION['id'];
	}

	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];

	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];

	if (isset($_GET['sort'])) {
		$sort = ($_GET['sort'] == 'id') ? 'p.id' : $_GET['sort'];
	}

	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where .= " AND (p.`id` LIKE '%$search%' OR p.`name` LIKE '%$search%' OR pv.`measurement` LIKE '%$search%' OR u.`short_code` LIKE '%$search%' OR s.`name` LIKE '%$search%' OR s.`company_name` LIKE '%$search%')";
	}

	if (isset($_GET['category_id']) && $_GET['category_id'] != '') {
		$category_id = (int) $_GET['category_id'];
		$where .= " AND p.`category_id` = $category_id";
	}

	$join = "JOIN `product_variant` pv ON pv.product_id = p.id
				LEFT JOIN `unit` u ON u.id = pv.measurement_unit_id
				JOIN `seller` s ON s.id = p.seller_id";

	$sql = "SELECT COUNT(p.id) as `total` FROM `products` p $join " . $where . "";
	// 		echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	// 		$sql = "SELECT * FROM products ".$where." ORDER BY ".$sort." ".$order." LIMIT ".$offset.", ".$limit;
	$sql = "SELECT p.id AS id, p.name, p.image, pv.price, pv.discounted_price, pv.measurement, pv.serve_for, pv.stock,pv.barcode_data, u.short_code, p.is_active, p.available_time, s.name as seller_name, s.company_name 
            FROM `products` p
            $join 
            $where ORDER BY $sort $order LIMIT $offset, $limit";
	// echo $sql;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	$currency = $fn->get_settings('currency', false);

	foreach ($res as $row) {

		$operate = '<a href="view-product-variants.php?id=' . $row['id'] . '"><i class="fa fa-folder-open"></i>View</a>';
		$operate .= ' <a href="edit-product.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$operate .= ' <a class="btn-xs btn-danger" href="delete-product.php?id=' . $row['id'] . '"><i class="fa fa-trash-o"></i>Delete</a>';

		$tempRow['id'] = $row['id'];
		$tempRow['seller_name'] = !empty($row['company_name']) ? $row['company_name'] : $row['seller_name'];
		if ($row['barcode_data'] != '') {
			//$tempRow['barcode_data'] = "<div style='text-align:center'><img alt='' src='barcode/barcode.php?codetype=Code39&size=40&text=".$row['barcode_data']."&print=true'/><a href='javascript:void(0)' onclick=print_barcode('".$row['barcode_data']."')>print</a></div>";
			$tempRow['barcode_data'] = "<div style='text-align:center'><svg class='barcode'  jsbarcode-value='" . $row['barcode_data'] . "'  jsbarcode-textmargin='0' jsbarcode-height='50'  jsbarcode-fontoptions='bold'></svg></div><div style='text-align:center'><a href='javascript:void(0)' onclick=print_barcode('" . $row['barcode_data'] . "')>print</a></div><script>JsBarcode('.barcode').init();</script>";

		} else {

			$tempRow['barcode_data'] = "No Barcode";
		}
		$tempRow['name'] = $row['name'];
		$tempRow['measurement'] = $row['measurement'] . " " . $row['short_code'];
		$tempRow['price'] = $currency . " " . $row['price'];
		$tempRow['discounted_price'] = $currency . " " . $row['discounted_price'];
		$tempRow['serve_for'] = $row['serve_for'];
		$tempRow['stock'] = $row['stock'];
		$tempRow['available_time'] = !empty($row['available_time']) ? $row['available_time'] : 'n/a';
		$tempRow['is_active'] = ($row['is_active'] == 1)
			? '<span style="color: green;">Active</span>'
			: '<span style="color: red;">Inactive</span>';
		$tempRow['image'] = "<a data-lightbox='product' href='" . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'USERS' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'users') {

	$fn->ensure_users_device_columns($db);

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];

	$allowed_sorts = ['id', 'name', 'email', 'mobile', 'balance', 'orders_count', 'referral_code', 'friends_code', 'fcm_id', 'app_version', 'device_model', 'os_version', 'street', 'area', 'city', 'status', 'created_at'];
	if (isset($_GET['sort']) && in_array($_GET['sort'], $allowed_sorts)) {
		$sort = $_GET['sort'];
	}
	if (isset($_GET['order']) && strtoupper($_GET['order']) === 'ASC') {
		$order = 'ASC';
	} else {
		$order = 'DESC';
	}

	$conditions = [];
	if (isset($_GET['search']) && trim($_GET['search']) != '') {
		$search = $db->escapeString(trim($_GET['search']));
		$conditions[] = "(u.`id` like '%" . $search . "%' OR u.`name` like '%" . $search . "%' OR u.`email` like '%" . $search . "%' OR u.`mobile` like '%" . $search . "%' OR u.`fcm_id` like '%" . $search . "%' OR u.`app_version` like '%" . $search . "%' OR u.`device_model` like '%" . $search . "%' OR u.`os_version` like '%" . $search . "%' OR u.`city` like '%" . $search . "%' OR u.`area` like '%" . $search . "%' OR u.`street` like '%" . $search . "%' OR u.`status` like '%" . $search . "%' OR u.`created_at` like '%" . $search . "%')";
	}
	if (isset($_GET['filter_order_status']) && $_GET['filter_order_status'] != '') {
		$filter_order = $db->escapeString($_GET['filter_order_status']);
		$conditions[] = "u.`status`='" . $filter_order . "'";
	}
	if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
		$start_date = $db->escapeString(trim($_GET['start_date']));
		$end_date = $db->escapeString(trim($_GET['end_date']));
		$conditions[] = "DATE(u.created_at) >= '" . $start_date . "' AND DATE(u.created_at) <= '" . $end_date . "'";
	} elseif (!empty($_GET['start_date'])) {
		$start_date = $db->escapeString(trim($_GET['start_date']));
		$conditions[] = "DATE(u.created_at) = '" . $start_date . "'";
	} elseif (!empty($_GET['end_date'])) {
		$end_date = $db->escapeString(trim($_GET['end_date']));
		$conditions[] = "DATE(u.created_at) <= '" . $end_date . "'";
	}

	if (!empty($conditions)) {
		$where = " WHERE " . implode(" AND ", $conditions);
	}

	$sql = "SELECT COUNT(*) as total FROM `users` u " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	$total = !empty($res) ? (int) $res[0]['total'] : 0;

	$sql = "SELECT u.*,
			(SELECT COUNT(o.id) FROM orders o WHERE o.user_id = u.id) as orders_count,
			CASE WHEN u.area REGEXP '^[0-9]+$' THEN (SELECT name FROM area a WHERE a.id=u.area) ELSE u.area END as area_name,
			CASE WHEN u.city REGEXP '^[0-9]+$' THEN (SELECT name FROM city c WHERE c.id=u.city) ELSE u.city END as city_name
			FROM `users` u " . $where . " ORDER BY `" . $sort . "` " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	// 		print_r($res);

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$orders_count = isset($row['orders_count']) ? (int) $row['orders_count'] : 0;
		$safe_name = htmlspecialchars($row['name'] ?? '', ENT_QUOTES);
		$operate = '<a class="btn btn-xs btn-info btn-view-orders" href="edit-customer.php?id=' . $row['id'] . '#customer-orders" data-id="' . $row['id'] . '" data-name="' . $safe_name . '" title="View Customer Orders"><i class="fa fa-eye"></i> View</a> ';
		$operate .= '<a class="btn btn-xs btn-primary" href="edit-customer.php?id=' . $row['id'] . '" title="Edit Customer"><i class="fa fa-edit"></i> Edit</a>';
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['email'] = $row['email'];
		$tempRow['mobile'] = $row['mobile'];
		$fcm_raw = trim($row['fcm_id'] ?? '');
		if (!empty($fcm_raw)) {
			$short_fcm = htmlspecialchars(substr($fcm_raw, 0, 14) . '...', ENT_QUOTES);
			$full_fcm_esc = htmlspecialchars($fcm_raw, ENT_QUOTES);
			$tempRow['fcm_id'] = '<span class="label label-success" style="font-size:11px;" title="FCM ID is registered"><i class="fa fa-check-circle"></i> Added</span><br><code class="copy-fcm-btn" data-fcm="' . $full_fcm_esc . '" title="Click to copy: ' . $full_fcm_esc . '" style="cursor:pointer; font-size:11px; display:inline-block; margin-top:3px;">' . $short_fcm . ' <i class="fa fa-copy text-primary"></i></code>';
		} else {
			$tempRow['fcm_id'] = '<span class="label label-danger" style="font-size:11px;"><i class="fa fa-times-circle"></i> Not Added</span>';
		}
		$app_ver = trim($row['app_version'] ?? '');
		if (!empty($app_ver)) {
			$tempRow['app_version'] = '<span class="label label-primary" style="font-size:11px;" title="User App Version"><i class="fa fa-android"></i> ' . htmlspecialchars($app_ver, ENT_QUOTES) . '</span>';
		} else {
			$tempRow['app_version'] = '<span class="text-muted" style="font-size:11px;">Not Recorded</span>';
		}
		$device_model = trim($row['device_model'] ?? '');
		if (!empty($device_model)) {
			$tempRow['device_model'] = '<span class="label label-info" style="font-size:11px;" title="User Device Model"><i class="fa fa-mobile"></i> ' . htmlspecialchars($device_model, ENT_QUOTES) . '</span>';
		} else {
			$tempRow['device_model'] = '<span class="text-muted" style="font-size:11px;">Not Recorded</span>';
		}
		$os_version = trim($row['os_version'] ?? '');
		if (!empty($os_version)) {
			$tempRow['os_version'] = '<span class="label label-default" style="font-size:11px;" title="User OS Version"><i class="fa fa-cog"></i> ' . htmlspecialchars($os_version, ENT_QUOTES) . '</span>';
		} else {
			$tempRow['os_version'] = '<span class="text-muted" style="font-size:11px;">Not Recorded</span>';
		}
		$tempRow['balance'] = $row['balance'];
		$tempRow['orders_count'] = '<a href="edit-customer.php?id=' . $row['id'] . '#customer-orders" class="badge btn-view-orders" data-id="' . $row['id'] . '" data-name="' . $safe_name . '" style="background:#3F51B5; color:#fff; font-size:12px; padding:4px 8px; text-decoration:none; cursor:pointer;" title="View Customer Orders">' . $orders_count . '</a>';
		$tempRow['referral_code'] = $row['referral_code'];
		$tempRow['friends_code'] = !empty($row['friends_code']) ? $row['friends_code'] : '-';
		$tempRow['city_id'] = $row['city'];
		$tempRow['city'] = !empty($row['city_name']) ? $row['city_name'] : $row['city'];
		$tempRow['area_id'] = $row['area'];
		$tempRow['area'] = !empty($row['area_name']) ? $row['area_name'] : $row['area'];
		$tempRow['street'] = $row['street'];
		$tempRow['apikey'] = $row['apikey'];
		$tempRow['status'] = $row['status'];
		$tempRow['created_at'] = $row['created_at'];
		$tempRow['operate'] = $operate;
		// $tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'sellers') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	$open_calc_sql = "(u.store_status = 'true' AND ((u.opening_time IS NULL OR u.closing_time IS NULL OR u.opening_time = '' OR u.closing_time = '' OR u.opening_time = u.closing_time) OR (u.opening_time < u.closing_time AND CURTIME() >= u.opening_time AND CURTIME() < u.closing_time) OR (u.opening_time > u.closing_time AND (CURTIME() >= u.opening_time OR CURTIME() < u.closing_time))))";

	$where_conditions = array();
	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where_conditions[] = "(u.`id` like '%" . $search . "%' OR u.`name` like '%" . $search . "%' OR u.`email` like '%" . $search . "%' OR u.`mobile` like '%" . $search . "%' OR u.`company_name` like '%" . $search . "%' OR u.`commission` like '%" . $search . "%')";
	}
	if (isset($_GET['filter_order_status']) && $_GET['filter_order_status'] != '') {
		$filter_order = $db->escapeString($_GET['filter_order_status']);
		$where_conditions[] = "active_status = '" . $filter_order . "'";
	}
	if (isset($_GET['filter_zone']) && $_GET['filter_zone'] != '') {
		$filter_zone = (int) $_GET['filter_zone'];
		$where_conditions[] = "u.zone_id = " . $filter_zone;
	}
	if (isset($_GET['filter_store_status']) && $_GET['filter_store_status'] != '') {
		$f_store = trim(strtolower($_GET['filter_store_status']));
		if ($f_store === 'open' || $f_store === 'opened') {
			$where_conditions[] = $open_calc_sql;
		} elseif ($f_store === 'closed' || $f_store === 'close') {
			$where_conditions[] = "NOT " . $open_calc_sql;
		}
	}

	$where = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : "";

	if ($sort === 'store_status') {
		$sort_col = $open_calc_sql;
	} elseif ($sort === 'zone_name') {
		$sort_col = "z.name";
	} else {
		$sort_col = "u.`" . $db->escapeString($sort) . "`";
	}
	$order_sql = (strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';

	$sql = "SELECT COUNT(*) as total FROM `seller` u LEFT JOIN `zone` z ON z.id = u.zone_id " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	$total = 0;
	if (!empty($res)) {
		foreach ($res as $row)
			$total = $row['total'];
	}

	$sql = "SELECT u.*, IFNULL(z.name,'-') as zone_name FROM `seller` u LEFT JOIN `zone` z ON z.id = u.zone_id " . $where . " ORDER BY " . $sort_col . " " . $order_sql . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	// 		print_r($res);

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();
	$sellers_sys_config = $fn->get_configurations();
	$global_seller_comm = isset($sellers_sys_config['seller_commission']) && $sellers_sys_config['seller_commission'] !== '' ? floatval($sellers_sys_config['seller_commission']) : 0.0;

	foreach ($res as $row) {
		$operate = ' <a href="edit-seller.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$operate .= ' <a href="manage-category.php?seller_id=' . $row['id'] . '">&nbsp;&nbsp;&nbsp;<i class="fa fa-tags text-primary"></i>Categories</a>';
		if ($row['status'] == 0)
			$operate .= ' <a href="javascript:void(0);" onClick="alert(\'Please Active Before Login!\')">&nbsp;&nbsp;&nbsp;<i class="fa fa-sign-in"></i>Login</a>';
		else
			$operate .= ' <a href="login_as_seller.php?id=' . $row['id'] . '">&nbsp;&nbsp;&nbsp;<i class="fa fa-sign-in"></i>Login</a>';
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['email'] = $row['email'];
		$tempRow['company_name'] = $row['company_name'];
		$tempRow['zone_name'] = $row['zone_name'];
		$seller_comm = (isset($row['commission']) && $row['commission'] !== '' && floatval($row['commission']) > 0)
			? floatval($row['commission'])
			: $global_seller_comm;
		$tempRow['commission'] = $seller_comm . '%';
		$is_open = $fn->is_seller_open_now($row);
		$manual_status = isset($row['store_status']) ? $row['store_status'] : 'true';

		if ($is_open) {
			$store_html = "<span class='label label-success' style='font-size:12px;'><i class='fa fa-circle'></i> Opened</span>";
		} else {
			$store_html = "<span class='label label-danger' style='font-size:12px;'><i class='fa fa-circle'></i> Closed</span>";
		}

		if (!empty($row['opening_time']) && !empty($row['closing_time'])) {
			$time_str = date('h:i A', strtotime($row['opening_time'])) . ' - ' . date('h:i A', strtotime($row['closing_time']));
			$sub = $time_str;
			if ($manual_status === 'false') {
				$sub .= ' (Off)';
			}
			$store_html .= "<br><small class='text-muted' style='font-size:11px;'><i class='fa fa-clock-o'></i> " . htmlspecialchars($sub) . "</small>";
		} elseif ($manual_status === 'false') {
			$store_html .= "<br><small class='text-muted' style='font-size:11px;'>Manual Off</small>";
		} else {
			$store_html .= "<br><small class='text-muted' style='font-size:11px;'>24 Hours</small>";
		}

		if ($manual_status === 'true') {
			$store_html .= "<br><a href='javascript:void(0);' class='btn btn-xs btn-default toggle-store-status' data-id='" . $row['id'] . "' data-status='false' title='Click to Close Store' style='margin-top:4px;'><i class='fa fa-power-off text-danger'></i> Set Closed</a>";
		} else {
			$store_html .= "<br><a href='javascript:void(0);' class='btn btn-xs btn-default toggle-store-status' data-id='" . $row['id'] . "' data-status='true' title='Click to Open Store' style='margin-top:4px;'><i class='fa fa-power-off text-success'></i> Set Open</a>";
		}

		$tempRow['store_status'] = $store_html;
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-danger'>Inactive</label>";
		else
			$tempRow['status'] = "<label class='label label-success'>Active</label>";
		$tempRow['date_created'] = $row['date_created'];
		$tempRow['operate'] = $operate;
		// $tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'referral_users') {
	$sort = 'id';
	$order = 'DESC';
	$offset = 0;
	$limit = 10;
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];



	if (!empty($_GET['search'])) {
		$search = $_GET['search'];
		$where .= " Where `id` like '%" . $search . "%' OR `name` like '%" . $search . "%' ";
	}


	$sql = "SELECT COUNT(*) as total FROM `users` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT
        u.id,
        u.name,
        u.mobile,
        u.referral_code,
        COUNT(r.referral_code) AS referred_count
    FROM
        users u
    LEFT JOIN
        users r ON u.referral_code = r.friends_code";
	if (!empty($search)) {
		$sql .= " WHERE `u.id` like '%" . $search . "%' OR `u.name` like '%" . $search . "%' ";
	}

	$sql .= " GROUP BY
        u.id, u.name
    ORDER BY
        u.id DESC LIMIT " . $offset . ", " . $limit;

	$db->sql($sql);
	$res = $db->getResult();
	// 		print_r($res);

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$referral_code = $row['referral_code'];
		$tempRow['id'] = $row['id'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['name'] = $row['name'];
		$tempRow['referred_count'] = !empty($row['referred_count']) ? "<a href='referred_users.php?code=$referral_code'>" . $row['referred_count'] . "</a>" : 0;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}


if (isset($_GET['table']) && $_GET['table'] == 'referred_users') {
	$code = $_GET['code'];
	//echo $code;die;
	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = "WHERE `friends_code`='" . $code . "'";
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (!empty($_GET['search'])) {
		$search = $_GET['search'];
		$where .= "  and (`id` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR `email` like '%" . $search . "%' OR `mobile` like '%" . $search . "%' OR `friends_code` like '%" . $search . "%' OR `city` like '%" . $search . "%' OR `area` like '%" . $search . "%' OR `street` like '%" . $search . "%' OR `status` like '%" . $search . "%' OR `created_at` like '%" . $search . "%')";
	}

	$sql = "SELECT COUNT(*) as total FROM `users` " . $where;
	//echo $sql;die();
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT *,
			CASE WHEN u.area REGEXP '^[0-9]+$' THEN (SELECT name FROM area a WHERE a.id=u.area) ELSE u.area END as area_name,
			CASE WHEN u.city REGEXP '^[0-9]+$' THEN (SELECT name FROM city c WHERE c.id=u.city) ELSE u.city END as city_name
			FROM `users` u " . $where . " ORDER BY `" . $sort . "` " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;die;

	$db->sql($sql);
	$res = $db->getResult();
	// 		print_r($res);

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		//var_dump($row);die();
		$friends_code = !empty($row['friends_code']) ? $row['friends_code'] : '';
		$sql = "SELECT name as fname FROM `users` where friends_code=" . $friends_code;
		$db->sql($sql);
		$ress = $db->getResult();
		$referred_by = $ress[0]['fname'];

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['email'] = $row['email'];
		$tempRow['mobile'] = $row['mobile'];
		//$tempRow['balance'] = $row['balance'];
		$tempRow['referral_code'] = $row['referral_code'];
		$tempRow['friends_code'] = $friends_code;
		//$tempRow['referred_by'] = !empty($referred_by)?$referred_by:'';
		$tempRow['city_id'] = $row['city'];
		$tempRow['city'] = !empty($row['city_name']) ? $row['city_name'] : $row['city'];
		$tempRow['area_id'] = $row['area'];
		$tempRow['area'] = !empty($row['area_name']) ? $row['area_name'] : $row['area'];
		$tempRow['street'] = $row['street'];
		$tempRow['apikey'] = $row['apikey'];
		$tempRow['status'] = !empty($row['status']) ? 'Active' : '';
		$tempRow['created_at'] = $row['created_at'];
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'notification' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'notifications') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `title` like '%" . $search . "%' OR `message` like '%" . $search . "%' OR `image` like '%" . $search . "%' OR `date_sent` like '%" . $search . "%' ";
	}

	$sql = "SELECT COUNT(*) as total FROM `notifications` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `notifications` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {


		$operate = " <a class='btn btn-xs btn-danger delete-notification' data-id='" . $row['id'] . "' data-image='" . $row['image'] . "' title='Delete'><i class='fa fa-trash-o'></i>Delete</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['title'];
		$tempRow['subtitle'] = $row['message'];
		$tempRow['type'] = $row['type'];
		$tempRow['type_id'] = $row['type_id'];
		$tempRow['image'] = (!empty($row['image'])) ? "<a data-lightbox='slider' href='" . $row['image'] . "' data-caption='" . $row['title'] . "'><img src='" . $row['image'] . "' title='" . $row['title'] . "' width='50' /></a>" : "No Image";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'stores') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `sname` like '%" . $search . "%' OR `address` like '%" . $search . "%' OR `cmobile` like '%" . $search . "%' OR `cemail` like '%" . $search . "%' ";
	}

	$sql = "SELECT COUNT(*) as total FROM `stores` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `stores` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {


		$operate = " <a class='btn btn-xs btn-success edit-store' data-id='" . $row['id'] . "' onclick='edit_store(" . $row['id'] . ")' title='Edit'><i class='fa fa-pen-o'></i>Edit</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['sname'];
		$tempRow['area'] = $row['area'];
		$tempRow['pincode'] = $row['pincode'];
		$tempRow['mobile'] = $row['cmobile'];
		$tempRow['email'] = $row['cemail'];
		$tempRow['uname'] = $row['username'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'slider') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	// Joining zone made the bare `id` in the search clause ambiguous
	// (both slider and zone have one), which MySQL rejects with
	// "Column 'id' in where clause is ambiguous" and which broke the
	// admin table whenever bootstrap-table sent its search param. Qualify
	// every column, and whitelist the sort field so it can no longer carry
	// raw SQL.
	$sortable = array(
		'id' => 's.id',
		'image' => 's.image',
		'type' => 's.type',
		'type_id' => 's.type_id',
		'slider' => 's.slider',
		'section_type' => 's.section_type',
		'date_added' => 's.date_added',
		'zone_id' => 's.zone_id',
		'zone_name' => 'z.name',
		'status' => 's.status',
	);
	$sort_sql = isset($sortable[$sort]) ? $sortable[$sort] : 's.id';
	$order_sql = (strtoupper($order) === 'ASC') ? 'ASC' : 'DESC';

	if (isset($_GET['search']) && $_GET['search'] !== '') {
		$search = $db->escapeString($_GET['search']);
		$where = " Where `s`.`id` like '%" . $search . "%' OR `s`.`image` like '%" . $search . "%' OR `s`.`date_added` like '%" . $search . "%' ";
	}

	$sql = "SELECT COUNT(*) as total FROM `slider` s LEFT JOIN `zone` z ON z.id = s.zone_id " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT s.*, z.name AS zone_name FROM `slider` s LEFT JOIN `zone` z ON z.id = s.zone_id " . $where . " ORDER BY " . $sort_sql . " " . $order_sql . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$curr_status = isset($row['status']) ? (int) $row['status'] : 1;
		if ($curr_status == 1) {
			$status_badge = "<span class='label label-success'>Enabled</span>";
			$status_btn = "<a class='btn btn-xs btn-warning toggle-slider-status' data-id='" . $row['id'] . "' data-status='0' title='Disable Slider'><i class='fa fa-ban'></i> Disable</a>";
		} else {
			$status_badge = "<span class='label label-danger'>Disabled</span>";
			$status_btn = "<a class='btn btn-xs btn-success toggle-slider-status' data-id='" . $row['id'] . "' data-status='1' title='Enable Slider'><i class='fa fa-check'></i> Enable</a>";
		}

		$operate = $status_btn . " <a class='btn btn-xs btn-danger delete-slider' data-id='" . $row['id'] . "' data-image='" . $row['image'] . "' title='Delete'><i class='fa fa-trash-o'></i> Delete</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['type'] = $row['type'];
		$tempRow['type_id'] = $row['type_id'];
		$tempRow['slider'] = $row['slider'];
		$tempRow['image'] = (!empty($row['image'])) ? "<a data-lightbox='slider' href='" . $row['image'] . "'><img src='" . $row['image'] . "' width='40'/></a>" : "No Image";
		// NULL zone_id = the slider is global and shows in every zone.
		$tempRow['zone_name'] = (!empty($row['zone_id']) && !empty($row['zone_name']))
			? "<label class='label label-primary'>" . $row['zone_name'] . "</label>"
			: "<label class='label label-default'>All Zones</label>";
		$tempRow['status'] = $status_badge;
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
if (isset($_GET['table']) && $_GET['table'] == 'offers') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `date_added` like '%" . $search . "%' ";
	}

	$sql = "SELECT COUNT(id) as total FROM `offers` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `offers` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();
	foreach ($res as $row) {
		$operate = " <a class='btn btn-xs btn-danger delete-offer' data-id='" . $row['id'] . "' data-image='" . $row['image'] . "' title='Delete'><i class='fa fa-trash-o'></i>Delete</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['image'] = (!empty($row['image'])) ? "<a data-lightbox='offer' href='" . $row['image'] . "'><img src='" . $row['image'] . "' width='40'/></a>" : "No Image";
		$tempRow['date_created'] = date('d-m-Y h:i:sa', strtotime($row['date_added']));
		$tempRow['operate'] = $operate;

		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
if (isset($_GET['table']) && $_GET['table'] == 'sections') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `title` like '%" . $search . "%' OR `date_added` like '%" . $search . "%' ";
	}

	$sql = "SELECT COUNT(*) as total FROM `sections` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `sections` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = "<a class='btn btn-xs btn-primary edit-section' data-id='" . $row['id'] . "' title='Edit'><i class='fa fa-pencil-square-o'></i></a>";

		$operate .= " <a class='btn btn-xs btn-danger delete-section' data-id='" . $row['id'] . "' title='Delete'><i class='fa fa-trash-o'></i></a>";

		$tempRow['id'] = $row['id'];
		$tempRow['title'] = $row['title'];
		$tempRow['short_description'] = $row['short_description'];
		$tempRow['style'] = $row['style'];
		$tempRow['product_ids'] = $row['product_ids'];
		$tempRow['place'] = $row['place'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}


if (isset($_GET['table']) && $_GET['table'] == 'seller_request') {
	// 		print_r($_GET);
	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = ' where status=' . $_GET['status'];
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where .= "  and (`id` like '%" . $search . "%' OR `name` like '%" . $search . "%')";
	}

	$sql = "SELECT COUNT(*) as total FROM `seller` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `seller` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	// 		echo $sql;
// 		print_r($res);
	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = ' <a href="edit-request.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['email'] = $row['email'];
		$tempRow['company'] = $row['company_name'];
		$tempRow['address'] = $row['company_address'];
		$tempRow['gst_no'] = $row['gst_no'];
		$tempRow['pan_no'] = $row['pan_no'];
		if ($row['status'] == 0) {
			$tempRow['status'] = "<span class='label label-warning'>Pending</span>";
		} elseif ($row['status'] == 1) {
			$tempRow['status'] = "<span class='label label-success'>Accepted</span>";
		} else {
			$tempRow['status'] = "<span class='label label-danger'>Denied</span>";
		}
		$tempRow['date_created'] = $row['date_created'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Delivery Boy' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'delivery-boys') {
	$role = isset($_SESSION['role']) ? (string) $_SESSION['role'] : '';

	if ($role === '' || $role === 'seller') {
		http_response_code(403);
		echo json_encode(array(
			'error' => true,
			'message' => 'Access denied.'
		));
		exit;
	}

	$permissions = $fn->get_permissions(
		isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0
	);

	if (
		$role !== 'super admin' &&
		(
			!isset($permissions['delivery_boys']['read']) ||
			(int) $permissions['delivery_boys']['read'] !== 1
		)
	) {
		http_response_code(403);
		echo json_encode(array(
			'error' => true,
			'message' => 'You do not have permission to view delivery boys.'
		));
		exit;
	}


	$offset = isset($_GET['offset']) ? max(0, (int) $_GET['offset']) : 0;
	$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 10;
	$limit = max(1, min(200, $limit));
	$where = '';

	$allowed_sort_columns = array(
		'id',
		'name',
		'mobile',
		'store_id',
		'address',
		'bonus',
		'balance',
		'active_status',
		'status',
		'zone_id',
		'zone_name',
		'service_type',
		'vehicle_type',
		'vehicle_number'
	);

	$requested_sort = isset($_GET['sort']) ? (string) $_GET['sort'] : 'id';
	$sort = in_array($requested_sort, $allowed_sort_columns, true)
		? $requested_sort : 'id';

	$requested_order = isset($_GET['order'])
		? strtoupper((string) $_GET['order']) : 'DESC';
	$order = in_array($requested_order, array('ASC', 'DESC'), true)
		? $requested_order : 'DESC';


	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where = " Where (d.`id` like '%" . $search . "%' OR d.`name` like '%" . $search . "%' OR d.`mobile` like '%" . $search . "%' OR d.`address` like '%" . $search . "%' OR z.`name` like '%" . $search . "%')";
	}

	// Online/offline filter. active_status is an enum('true','false') set by
	// the delivery boy app, so "online" is exactly 'true'. A blank value (the
	// default "All") leaves the list untouched. The condition is merged into
	// the search clause so both filters apply together.
	if (isset($_GET['online']) && $_GET['online'] != '') {
		$online_filter = strtolower(trim($db->escapeString($_GET['online'])));
		if ($online_filter === 'online') {
			$online_cond = "d.`active_status` = 'true'";
		} elseif ($online_filter === 'offline') {
			$online_cond = "d.`active_status` = 'false'";
		} else {
			$online_cond = '';
		}
		if ($online_cond !== '') {
			if ($where === '') {
				$where = " Where " . $online_cond;
			} else {
				$where .= " AND " . $online_cond;
			}
		}
	}

	// Zone filter
	$filter_zone_id = '';
	if (isset($_GET['zone_id']) && $_GET['zone_id'] !== '') {
		$filter_zone_id = trim($_GET['zone_id']);
	} elseif (isset($_GET['filter_zone']) && $_GET['filter_zone'] !== '') {
		$filter_zone_id = trim($_GET['filter_zone']);
	}
	if ($filter_zone_id !== '') {
		$fz = (int) $filter_zone_id;
		$zone_cond = ($fz === 0) ? "(d.`zone_id` IS NULL OR d.`zone_id` = 0)" : "d.`zone_id` = " . $fz;
		if ($where === '') {
			$where = " Where " . $zone_cond;
		} else {
			$where .= " AND " . $zone_cond;
		}
	}

	if ($role === 'sub admin') {
		$zone_ids = array();

		if (is_array($my_zone_scope)) {
			foreach ($my_zone_scope as $zone_id) {
				$zone_id = (int) $zone_id;
				if ($zone_id > 0) {
					$zone_ids[] = $zone_id;
				}
			}
		}

		$zone_ids = array_values(array_unique($zone_ids));

		$zone_condition = empty($zone_ids)
			? '1 = 0'
			: 'd.`zone_id` IN (' . implode(',', $zone_ids) . ')';

		if ($where === '') {
			$where = ' WHERE ' . $zone_condition;
		} else {
			$where .= ' AND ' . $zone_condition;
		}
	}


	$sql = "SELECT COUNT(*) as total FROM `delivery_boys` d LEFT JOIN `zone` z ON z.id = d.zone_id " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sort_col = ($sort === 'zone_name') ? 'z.name' : 'd.`' . $sort . '`';
	$sql = "SELECT d.*, IFNULL(z.name, 'All Zones') as zone_name FROM `delivery_boys` d LEFT JOIN `zone` z ON z.id = d.zone_id " . $where . " ORDER BY " . $sort_col . " " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();
	$db_sys_config = $fn->get_configurations();
	$global_db_comm = isset($db_sys_config['delivery_boy_commission']) && $db_sys_config['delivery_boy_commission'] !== '' ? floatval($db_sys_config['delivery_boy_commission']) : (isset($db_sys_config['delivery-boy-bonus-percentage']) ? floatval($db_sys_config['delivery-boy-bonus-percentage']) : 0.0);

	foreach ($res as $row) {
		$sql = "SELECT sname FROM `stores` WHERE id=" . $row['store_id'];
		//echo $sql;
		$db->sql($sql);
		$res1 = $db->getResult();
		$esc = function ($v) {
			return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
		$doc_thumb = function ($path, $label, $rounded) use ($esc) {
			if (empty($path))
				return '<span class="text-muted" style="font-size:12px;">Not uploaded</span>';
			$url = DOMAIN_URL . $path;
			$shape = $rounded ? 'width:40px;height:40px;border-radius:50%;' : 'height:40px;width:40px;';
			$style = $shape . 'object-fit:cover;border:1px solid #ddd;cursor:pointer;';
			return '<a class="view-doc" data-doc="' . $esc($label) . '" data-src="' . $esc($url) . '" title="Click to view ' . $esc($label) . '">'
				. '<img src="' . $esc($url) . '" style="' . $style . '"></a>';
		};
		$profile_url = (!empty($row['profile'])) ? DOMAIN_URL . $row['profile'] : '';
		$aadhaar_url = (!empty($row['aadhaar_image'])) ? DOMAIN_URL . $row['aadhaar_image'] : '';
		$licence_url = (!empty($row['driving_license_image'])) ? DOMAIN_URL . $row['driving_license_image'] : '';
		//$operate = '<a href="view-subcategory.php?id='.$row['id'].'"><i class="fa fa-folder-open-o"></i>View Subcategories</a>';
		$operate = "<a class='btn btn-xs btn-primary edit-delivery-boy' data-id='" . $row['id'] . "' data-toggle='modal' data-target='#editDeliveryBoyModal' title='Edit'><i class='fa fa-pencil-square-o'></i></a>";

		$operate .= " <a class='btn btn-xs btn-danger delete-delivery-boy' data-id='" . $row['id'] . "' title='Delete'><i class='fa fa-trash-o'></i></a>";

		$operate .= " <a class='btn btn-xs btn-primary transfer-fund' data-id='" . $row['id'] . "' data-name='" . $row['name'] . "' data-mobile='" . $row['mobile'] . "' data-address='" . $row['address'] . "' data-balance='" . $row['balance'] . "' data-toggle='modal' data-target='#fundTransferModal' title='Fund Transfer'><i class='fa fa-chevron-circle-right'></i></a>";

		$operate .= " <a class='btn btn-xs btn-info view-all-docs' data-id='" . $row['id'] . "' data-name='" . $esc($row['name']) . "' data-profile='" . $esc($profile_url) . "' data-aadhaar='" . $esc($aadhaar_url) . "' data-licence='" . $esc($licence_url) . "' title='View Documents'><i class='fa fa-file-text-o'></i></a>";

		$operate .= " <a class='btn btn-xs btn-success' href='delivery-boy-report.php?delivery_boy_id=" . (int) $row['id'] . "' title='Assigned Order Details (Food, Parcel, Shipping, Ride)'><i class='fa fa-list-alt'></i></a>";
		// $operate .= "<a class='btn btn-xs btn-danger delete-district' data-id='".$row['id']."' title='Delete'><i class='fas fa-trash'></i></a>";

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['store_id'] = $row['store_id'];
		$tempRow['store'] = (!empty($res1)) ? $res1[0]['sname'] : '';
		$tempRow['address'] = $row['address'];
		$tempRow['zone_id'] = $row['zone_id'];
		$tempRow['zone_name'] = (!empty($row['zone_id']) && !empty($row['zone_name']) && $row['zone_name'] !== 'All Zones')
			? "<label class='label label-info'>" . htmlspecialchars($row['zone_name'], ENT_QUOTES, 'UTF-8') . "</label>"
			: "<label class='label label-default'>All Zones</label>";
		$tempRow['bonus_raw'] = $row['bonus'];
		$tempRow['bonus'] = (isset($row['bonus']) && $row['bonus'] !== '') ? $row['bonus'] . '%' : '0%';
		$boy_comm = (isset($row['commission']) && $row['commission'] !== '' && floatval($row['commission']) > 0) ? floatval($row['commission']) : $global_db_comm;
		$tempRow['commission_raw'] = $boy_comm;
		$tempRow['commission'] = '₹' . number_format($boy_comm, 2);
		$tempRow['balance'] = $row['balance'];
		$tempRow['aadhaar'] = $row['aadhaar'];
		$tempRow['driving_license'] = $row['driving_license'];
		$tempRow['profile'] = $doc_thumb($row['profile'], 'Photo', true);
		$tempRow['aadhaar_image'] = $doc_thumb($row['aadhaar_image'], 'Aadhaar Card', false);
		$tempRow['driving_license_image'] = $doc_thumb($row['driving_license_image'], 'Driving License', false);
		$service_map = array(
			'food' => array('label' => 'Food', 'class' => 'label-info'),
			'parcel' => array('label' => 'Parcel', 'class' => 'label-primary'),
			'passenger' => array('label' => 'Passenger', 'class' => 'label-warning'),
			'shipping' => array('label' => 'Shipping', 'class' => 'label-success'),
		);
		$raw_st = (!empty($row['service_type'])) ? $row['service_type'] : 'food,parcel';
		if ($raw_st == 'both')
			$raw_st = 'food,parcel';
		$st_list = explode(',', $raw_st);
		$badge_html = '';
		foreach ($st_list as $st_item) {
			$st_item = trim($st_item);
			if (isset($service_map[$st_item])) {
				$badge_html .= "<span class='label " . $service_map[$st_item]['class'] . "' style='margin-right:3px; display:inline-block; margin-bottom:2px;'>" . $service_map[$st_item]['label'] . "</span>";
			} else {
				$badge_html .= "<span class='label label-default' style='margin-right:3px; display:inline-block; margin-bottom:2px;'>" . ucfirst($st_item) . "</span>";
			}
		}
		$tempRow['service_type'] = $badge_html;
		$tempRow['service_type_value'] = $raw_st;
		$vt = (!empty($row['vehicle_type'])) ? strtolower(trim($row['vehicle_type'])) : 'bike';
		$vt_map = array(
			'bike' => "<span class='label label-primary' style='font-size:11px;'><i class='fa fa-motorcycle'></i> Bike</span>",
			'auto' => "<span class='label label-warning' style='font-size:11px;'>🛺 Auto</span>",
			'cab' => "<span class='label label-success' style='font-size:11px;'><i class='fa fa-car'></i> Cab</span>",
		);
		$tempRow['vehicle_type'] = isset($vt_map[$vt]) ? $vt_map[$vt] : "<span class='label label-default'>" . ucfirst($vt) . "</span>";
		$tempRow['vehicle_type_value'] = $vt;
		$tempRow['vehicle_number'] = !empty($row['vehicle_number']) ? htmlspecialchars($row['vehicle_number'], ENT_QUOTES, 'UTF-8') : '-';
		$tempRow['vehicle_number_value'] = !empty($row['vehicle_number']) ? $row['vehicle_number'] : '';
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-danger'>Deactive</label>";
		else
			$tempRow['status'] = "<label class='label label-success'>Active</label>";
		// Online/offline is toggled from the delivery boy app itself: the
		// delivery_boy_status flag in delivery-boy/api/api-v1.php flips
		// delivery_boys.active_status between 'true' and 'false'.
		$is_online = (isset($row['active_status']) && $row['active_status'] == 'true');
		$tempRow['online_status'] = $is_online
			? "<label class='label label-success'>Online</label>"
			: "<label class='label label-default'>Offline</label>";
		$tempRow['online_status_value'] = $is_online ? 'true' : 'false';
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Payment Request' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'payment-requests') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where = " Where p.`id` like '%" . $search . "%' OR `user_id` like '%" . $search . "%' OR `payment_type` like '%" . $search . "%' OR `amount_requested` like '%" . $search . "%' OR `remarks` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR `email` like '%" . $search . "%' OR `date_created` like '%" . $search . "%' OR `payment_address` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `payment_requests` p JOIN users u ON p.user_id=u.id" . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT p.*,u.name,u.email FROM payment_requests p JOIN users u ON u.id=p.user_id" . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {


		//$operate = '<a href="view-subcategory.php?id='.$row['id'].'"><i class="fa fa-folder-open-o"></i>View Subcategories</a>';
		$operate = "<a class='btn btn-xs btn-primary edit-payment-request' data-id='" . $row['id'] . "' data-toggle='modal' data-target='#editPaymentRequestModal' title='Edit'><i class='fa fa-pencil-square-o'></i></a>";
		// $operate .= "<a class='btn btn-xs btn-danger delete-district' data-id='".$row['id']."' title='Delete'><i class='fas fa-trash'></i></a>";

		$tempRow['id'] = $row['id'];
		$tempRow['user_id'] = $row['user_id'];
		$tempRow['payment_type'] = $row['payment_type'];
		if ($row['payment_type'] == 'bank') {
			$payment_address = json_decode($row['payment_address'], true);
			$tempRow['payment_address'] = '<b>A/C Holder</b><br>' . $payment_address[0][1] . '<br>' . '<b>A/C Number</b><br>' . $payment_address[1][1] . '<br>' . '<b>IFSC Code</b><br>' . $payment_address[2][1] . '<br>' . '<b>Bank Name</b><br>' . $payment_address[3][1];
		} else {
			$tempRow['payment_address'] = $row['payment_address'];
		}
		$tempRow['amount_requested'] = $row['amount_requested'];
		$tempRow['remarks'] = $row['remarks'];
		$tempRow['name'] = $row['name'];
		$tempRow['email'] = $row['email'];
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-warning'>Pending</label>";
		if ($row['status'] == 1)
			$tempRow['status'] = "<label class='label label-primary'>Success</label>";
		if ($row['status'] == 2)
			$tempRow['status'] = "<label class='label label-danger'>Cancelled</label>";
		$tempRow['operate'] = $operate;
		$tempRow['date_created'] = $row['date_created'];
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Fund Transfer' table goes here

if (isset($_GET['table']) && $_GET['table'] == 'fund-transfers') {

	$offset = 0;
	$limit = 10;

	$sort = 'id';
	$order = 'DESC';

	$where = " WHERE 1 ";

	// ================= PAGINATION =================

	if (isset($_GET['offset'])) {
		$offset = $_GET['offset'];
	}

	if (isset($_GET['limit'])) {
		$limit = $_GET['limit'];
	}

	// ================= SORT =================

	if (isset($_GET['sort'])) {
		$sort = $_GET['sort'];
	}

	if (isset($_GET['order'])) {
		$order = $_GET['order'];
	}

	// ================= SEARCH =================

	if (isset($_GET['search']) && $_GET['search'] != '') {

		$search = $_GET['search'];

		$where .= "
            AND (
                f.id LIKE '%" . $search . "%'
                OR d.name LIKE '%" . $search . "%'
                OR d.mobile LIKE '%" . $search . "%'
                OR d.address LIKE '%" . $search . "%'
            )";
	}

	// ================= DELIVERY BOY FILTER =================

	if (
		isset($_GET['delivery_boy_id'])
		&& $_GET['delivery_boy_id'] != ''
	) {

		$delivery_boy_id = $_GET['delivery_boy_id'];

		$where .= "
            AND f.delivery_boy_id = '" . $delivery_boy_id . "'";
	}

	// ================= TOTAL =================

	$sql = "
        SELECT COUNT(*) as total
    
        FROM fund_transfers f
    
        JOIN delivery_boys d
            ON f.delivery_boy_id = d.id
    
        $where
        ";

	$db->sql($sql);

	$res = $db->getResult();

	$total = 0;

	foreach ($res as $row) {

		$total = $row['total'];
	}

	// ================= DATA QUERY =================

	$sql = "
        SELECT 
            f.*,
            d.name,
            d.mobile,
            d.address
    
        FROM fund_transfers f
    
        JOIN delivery_boys d
            ON f.delivery_boy_id = d.id
    
        $where
    
        ORDER BY " . $sort . " " . $order . "
    
        LIMIT " . $offset . ", " . $limit;

	// echo $sql;

	$db->sql($sql);

	$res = $db->getResult();

	// ================= RESPONSE =================

	$bulkData = array();

	$bulkData['total'] = $total;

	$rows = array();

	foreach ($res as $row) {

		$tempRow = array();

		$tempRow['id'] = $row['id'];

		$tempRow['name'] = $row['name'];

		$tempRow['mobile'] = $row['mobile'];

		$tempRow['address'] = $row['address'];

		$tempRow['delivery_boy_id'] = $row['delivery_boy_id'];

		$tempRow['opening_balance'] = $row['opening_balance'];

		$tempRow['closing_balance'] = $row['closing_balance'];

		$tempRow['status'] = $row['status'];

		$tempRow['message'] = $row['message'];

		$tempRow['date_created'] = $row['date_created'];

		$rows[] = $tempRow;
	}

	$bulkData['rows'] = $rows;

	echo json_encode($bulkData);
}
// 	if(isset($_GET['table']) && $_GET['table'] == 'fund-transfers'){

// 		$offset = 0; $limit = 10;
// 		$sort = 'id'; $order = 'DESC';
// 		$where = '';
// 		if(isset($_GET['offset']))
// 			$offset = $_GET['offset'];
// 		if(isset($_GET['limit']))
// 			$limit = $_GET['limit'];

// 		if(isset($_GET['sort']))
// 			$sort = $_GET['sort'];
// 		if(isset($_GET['order']))
// 			$order = $_GET['order'];

// 		if(isset($_GET['search']) && $_GET['search'] !=''){
// 			$search = $_GET['search'];
// 			$where = " Where `id` like '%".$search."%' OR `name` like '%".$search."%' OR `mobile` like '%".$search."%' OR `address` like '%".$search."%'";
// 		}

// 		$sql = "SELECT COUNT(*) as total FROM `fund_transfers` f JOIN `delivery_boys` d ON f.delivery_boy_id=d.id".$where;
// 		$db->sql($sql);
// 		$res = $db->getResult();
// 		foreach($res as $row)
// 			$total = $row['total'];

// 		$sql = "SELECT f.*,d.name,d.mobile,d.address FROM `fund_transfers` f JOIN `delivery_boys` d ON f.delivery_boy_id=d.id ".$where." ORDER BY ".$sort." ".$order." LIMIT ".$offset.", ".$limit;
// 		//echo $sql;
// 		$db->sql($sql);
// 		$res = $db->getResult();

// 		$bulkData = array();
// 		$bulkData['total'] = $total;
// 		$rows = array();
// 		$tempRow = array();

// 		foreach($res as $row){


// 			$tempRow['id'] = $row['id'];
// 			$tempRow['name'] = $row['name'];
// 			$tempRow['mobile'] = $row['mobile'];
// 			$tempRow['address'] = $row['address'];
// 			$tempRow['delivery_boy_id'] = $row['delivery_boy_id'];
// 			$tempRow['opening_balance'] = $row['opening_balance'];
// 			$tempRow['closing_balance'] = $row['closing_balance'];
// 			$tempRow['status'] = $row['status'];
// 			$tempRow['message'] = $row['message'];
// 			$tempRow['date_created'] = $row['date_created'];


// 			$rows[] = $tempRow;
// 		}
// 		$bulkData['rows'] = $rows;
// 		print_r(json_encode($bulkData));
// 	}
// data of 'Promo Codes' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'promo-codes') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `promo_code` like '%" . $search . "%' OR `message` like '%" . $search . "%' OR `start_date` like '%" . $search . "%' OR `end_date` like '%" . $search . "%'";
	}


	$sql = "SELECT COUNT(id) as total FROM `promo_codes`" . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `promo_codes`" . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {

		$operate = "<a class='btn btn-xs btn-primary edit-promo-code' data-id='" . $row['id'] . "' data-toggle='modal' data-target='#editPromoCodeModal' title='Edit'><i class='fa fa-pencil-square-o'></i></a>";
		$operate .= " <a class='btn btn-xs btn-danger delete-promo-code' data-id='" . $row['id'] . "' title='Delete'><i class='fa fa-trash-o'></i></a>";

		$seller_ids = array_map('trim', explode(',', $row['seller_ids']));
		$is_checked = in_array($seller_id, $seller_ids) ? 'checked' : '';

		$active = "<input type='checkbox' data-id='" . $row['id'] . "' data-sellerids='" . $row['seller_ids'] . "' id='cod_payment_method_btn_" . $row['id'] . "' class='custom-switch update-seller' " . $is_checked . ">";


		$tempRow['id'] = $row['id'];
		$tempRow['promo_code'] = $row['promo_code'];
		$tempRow['message'] = $row['message'];
		$tempRow['start_date'] = $row['start_date'];
		$tempRow['end_date'] = $row['end_date'];
		$tempRow['no_of_users'] = $row['no_of_users'];
		$tempRow['minimum_order_amount'] = $row['minimum_order_amount'];
		$tempRow['discount'] = $row['discount'];
		$tempRow['discount_type'] = $row['discount_type'];
		$tempRow['max_discount_amount'] = $row['max_discount_amount'];
		$tempRow['repeat_usage'] = $row['repeat_usage'] == 1 ? 'Allowed' : 'Not Allowed';
		$tempRow['no_of_repeat_usage'] = $row['no_of_repeat_usage'];
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-danger'>Deactive</label>";
		else
			$tempRow['status'] = "<label class='label label-success'>Active</label>";
		$tempRow['date_created'] = date('d-m-Y h:i:sa', strtotime($row['date_created']));
		$tempRow['image'] = "<a data-lightbox='product' href='" . $row['image'] . "' ><img src='" . $row['image'] . "' style='height:50px !important' /></a>";
		$tempRow['operate'] = $operate;
		$tempRow['active'] = $active;

		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
if (isset($_GET['table']) && $_GET['table'] == 'time-slots') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `title` like '%" . $search . "%' OR `from_time` like '%" . $search . "%' OR `to_time` like '%" . $search . "%' OR `last_order_time` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `time_slots` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `time_slots` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {

		//$operate = '<a href="view-subcategory.php?id='.$row['id'].'"><i class="fa fa-folder-open-o"></i>View Subcategories</a>';
		$operate = "<a class='btn btn-xs btn-primary edit-time-slot' data-id='" . $row['id'] . "' data-toggle='modal' data-target='#editTimeSlotModal' title='Edit'><i class='fa fa-pencil-square-o'></i></a>";

		$operate .= " <a class='btn btn-xs btn-danger delete-time-slot' data-id='" . $row['id'] . "' title='Delete'><i class='fa fa-trash-o'></i></a>";
		// $operate .= "<a class='btn btn-xs btn-danger delete-district' data-id='".$row['id']."' title='Delete'><i class='fas fa-trash'></i></a>";

		$tempRow['id'] = $row['id'];
		$tempRow['title'] = $row['title'];
		$tempRow['from_time'] = $row['from_time'];
		$tempRow['to_time'] = $row['to_time'];
		$tempRow['last_order_time'] = $row['last_order_time'];
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-danger'>Deactive</label>";
		else
			$tempRow['status'] = "<label class='label label-success'>Active</label>";
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Parcel Item Types' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'parcel_item_types') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `name` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `parcel_item_types` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `parcel_item_types` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = "<a href='edit-parcel-item-type.php?id=" . $row['id'] . "'><i class='fa fa-edit'></i>Edit</a>";
		$operate .= "&nbsp;<a class='btn-xs btn-danger' href='delete-parcel-item-type.php?id=" . $row['id'] . "'><i class='fa fa-trash-o'></i>Delete</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['image'] = "<a data-lightbox='parcel_item_types' href='" . DOMAIN_URL . $row['image'] . "' data-caption='" . $row['name'] . "'><img src='" . DOMAIN_URL . $row['image'] . "' title='" . $row['name'] . "' style='height:50px !important' /></a>";
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-danger'>Deactive</label>";
		else
			$tempRow['status'] = "<label class='label label-success'>Active</label>";
		$tempRow['created_at'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Shipping Goods Types' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'shipping_goods_types') {
	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'ASC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];
	if (isset($_GET['sort']) && !empty($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];
	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where = " WHERE `id` LIKE '%" . $search . "%' OR `name` LIKE '%" . $search . "%'";
	}
	$sql = "SELECT COUNT(*) as total FROM `shipping_goods_types` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = !empty($res) ? $res[0]['total'] : 0;

	$sql = "SELECT * FROM `shipping_goods_types` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = "<a class='btn btn-xs btn-primary' href='edit-shipping-goods-type.php?id=" . $row['id'] . "' title='Edit'><i class='fa fa-pencil-square-o'></i> Edit</a>";
		$operate .= "&nbsp;<a class='btn btn-xs btn-danger' href='delete-shipping-goods-type.php?id=" . $row['id'] . "' onclick='return confirm(\"Are you sure you want to delete this cargo type?\")' title='Delete'><i class='fa fa-trash-o'></i> Delete</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['status'] = ($row['status'] == 1) ? "<label class='label label-success'>Active</label>" : "<label class='label label-danger'>Inactive</label>";
		$tempRow['created_at'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Shipping Vehicles' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'shipping_vehicles') {
	$offset = 0;
	$limit = 10;
	$sort = 'sort_order';
	$order = 'ASC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];
	if (isset($_GET['sort']) && !empty($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];
	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where = " WHERE `id` LIKE '%" . $search . "%' OR `name` LIKE '%" . $search . "%' OR `vehicle_type` LIKE '%" . $search . "%' OR `capacity_label` LIKE '%" . $search . "%'";
	}
	$sql = "SELECT COUNT(*) as total FROM `shipping_vehicles` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = !empty($res) ? $res[0]['total'] : 0;

	$sql = "SELECT * FROM `shipping_vehicles` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	foreach ($res as $row) {
		$operate = "<a class='btn btn-xs btn-primary' href='edit-shipping-vehicle.php?id=" . $row['id'] . "' title='Edit Vehicle'><i class='fa fa-edit'></i> Edit</a> ";
		$operate .= "<a class='btn btn-xs btn-danger' href='delete-shipping-vehicle.php?id=" . $row['id'] . "' onclick=\"return confirm('Are you sure you want to delete this shipping vehicle?');\" title='Delete'><i class='fa fa-trash-o'></i> Delete</a>";

		$tempRow = array();
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = '<strong>' . htmlspecialchars($row['name']) . '</strong><br/><small class="text-muted">Type: ' . $row['vehicle_type'] . '</small>';
		$tempRow['image'] = (!empty($row['image'])) ? "<img src='" . ((strpos($row['image'], 'http') === 0) ? $row['image'] : DOMAIN_URL . ltrim($row['image'], '/')) . "' style='height:45px;max-width:80px;object-fit:contain;' />" : '<span class="text-muted">No Image</span>';
		$tempRow['capacity'] = '<span class="label label-info">' . $row['capacity_label'] . '</span><br/><small>' . $row['size_dimensions'] . '</small>';
		$tempRow['base_price'] = '&#8377; ' . number_format((float) $row['base_price'], 2) . '<br/><small class="text-muted">Incl. ' . $row['base_km'] . ' km</small>';
		$tempRow['per_km_price'] = '&#8377; ' . number_format((float) $row['per_km_price'], 2) . '/km';
		$tempRow['helper_price'] = '&#8377; ' . number_format((float) $row['helper_price'], 2) . '/helper';
		$tempRow['sort_order'] = $row['sort_order'];
		$tempRow['status'] = ($row['status'] == 1) ? "<label class='label label-success'>Active</label>" : "<label class='label label-danger'>Inactive</label>";
		$tempRow['created_at'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'Shipping Requests' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'shipping_requests') {
	$offset = 0;
	$limit = 10;
	$sort = 'pr.id';
	$order = 'DESC';
	$where = " WHERE pr.service_type = 'shipping'";
	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];
	if (isset($_GET['sort']) && !empty($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];
	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where .= " AND (`pr`.`id` LIKE '%" . $search . "%' OR `pr`.`shipping_vehicle_name` LIKE '%" . $search . "%' OR `pr`.`goods_type` LIKE '%" . $search . "%' OR `pr`.`pickup_location` LIKE '%" . $search . "%' OR `pr`.`drop_location` LIKE '%" . $search . "%' OR `pr`.`sender_name` LIKE '%" . $search . "%' OR `pr`.`recipient_name` LIKE '%" . $search . "%' OR `pr`.`status` LIKE '%" . $search . "%')";
	}
	if (!empty($_GET['status'])) {
		$ship_status_filter = $db->escapeString(trim($_GET['status']));
		if ($ship_status_filter === 'accepted') {
			$where .= " AND pr.`status` IN ('accepted','confirmed')";
		} else {
			$where .= " AND pr.`status` = '$ship_status_filter'";
		}
	}
	if (!empty($zone_scope_sql)) {
		$where .= " AND pr.`zone_id`" . $zone_scope_sql;
	}

	$sql = "SELECT COUNT(*) as total FROM `parcel_requests` pr " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = !empty($res) ? $res[0]['total'] : 0;

	$sql = "SELECT pr.*, (SELECT name FROM users u WHERE u.id = pr.user_id) AS user_name, (SELECT mobile FROM users u WHERE u.id = pr.user_id) AS user_mobile, (SELECT name FROM delivery_boys db WHERE db.id = pr.delivery_boy_id) AS delivery_boy_name FROM `parcel_requests` pr " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();

	foreach ($res as $row) {
		$s_st_raw = strtolower(trim((string) $row['status']));
		if ($s_st_raw === 'confirmed') {
			$s_st_raw = 'accepted';
		}
		$operate = "<button type='button' class='btn btn-xs btn-info btn-change-parcel-status' data-id='" . (int) $row['id'] . "' data-service='shipping' data-status='" . htmlspecialchars($s_st_raw) . "' data-boy='" . (int) $row['delivery_boy_id'] . "' data-otp='" . htmlspecialchars((string) $row['otp']) . "' title='Assign Driver / Change Status'><i class='fa fa-pencil'></i> Status</button> ";
		$operate .= "<a class='btn btn-xs btn-warning' href='parcel-request-status-update.php?id=" . $row['id'] . "&type=shipping' title='Details &amp; Update'><i class='fa fa-eye'></i> View</a> ";
		$operate .= "<a class='btn btn-xs btn-danger' href='delete-parcel-request.php?id=" . $row['id'] . "&type=shipping' onclick=\"return confirm('Are you sure want to delete this shipping request?');\" title='Delete'><i class='fa fa-trash-o'></i> Delete</a>";

		$tempRow = array();
		$tempRow['id'] = 'S#' . $row['id'];
		$tempRow['vehicle_name'] = '<strong class="text-primary"><i class="fa fa-truck"></i> ' . (!empty($row['shipping_vehicle_name']) ? htmlspecialchars($row['shipping_vehicle_name']) : 'Vehicle #' . $row['shipping_vehicle_id']) . '</strong>';
		$tempRow['goods_type'] = !empty($row['goods_type']) ? htmlspecialchars($row['goods_type']) : (!empty($row['item_type_name']) ? htmlspecialchars($row['item_type_name']) : '-');
		if (!empty($row['weight_kg']) && $row['weight_kg'] > 0) {
			$tempRow['goods_type'] .= '<br/><small class="text-muted">Weight: ' . $row['weight_kg'] . ' kg</small>';
		}
		$tempRow['parcel_image'] = '-';
		if (!empty($row['parcel_image'])) {
			$images = explode(',', $row['parcel_image']);
			$image_html = '';
			foreach ($images as $img) {
				$img = trim($img);
				if ($img != '') {
					$image_html .= '<a href="' . DOMAIN_URL . '' . $img . '" target="_blank" style="display:inline-block;margin-right:3px;"><img src="' . DOMAIN_URL . '' . $img . '" style="width:45px;height:45px;object-fit:cover;border-radius:4px;border:1px solid #ddd;cursor:pointer;"></a>';
				}
			}
			if ($image_html != '') {
				$tempRow['parcel_image'] = $image_html;
			}
		}
		$tempRow['helpers'] = ($row['helper_count'] > 0) ? '<span class="label label-info"><i class="fa fa-users"></i> ' . $row['helper_count'] . ' Helper(s)</span><br/><small>&#8377; ' . number_format((float) $row['helper_charge'], 2) . '</small>' : '<span class="text-muted">No Helper</span>';
		$tempRow['distance_km'] = !empty($row['distance_km']) ? $row['distance_km'] . ' km' : '-';
		$walletUsed = isset($row['wallet_balance']) ? (float)$row['wallet_balance'] : 0;
		$tempRow['total_price'] = '<strong>&#8377; ' . number_format((float) $row['grand_total'], 2) . '</strong><br/><small class="text-muted">Net: &#8377; ' . $row['total_price'] . '</small>';
		if ($walletUsed > 0) { $tempRow['total_price'] .= "<br><small class='text-success'>Wallet: &#8377; " . number_format($walletUsed,2) . "</small>"; }

		$tempRow['payment_method'] = format_parcel_payment_mode($row);

		$payment_status = strtolower(trim((string)$row['payment_status']));
		$row_status_chk = strtolower(trim((string)$row['status']));
		$row_pm_chk = strtolower(trim((string)$row['payment_method']));
		if ($row_status_chk === 'delivered' && in_array($row_pm_chk, array('cod', 'cash', 'cash on delivery', ''), true) && $payment_status !== 'failed') {
			$payment_status = 'paid';
		}
		$pm_badge_suffix = !empty($row['payment_method']) ? ' (' . htmlspecialchars(strtoupper($row['payment_method'])) . ')' : '';
		if ($payment_status == 'paid') {
			$tempRow['payment_status'] = "<label class='label label-success'>Paid" . $pm_badge_suffix . "</label>";
		} else if ($payment_status == 'failed') {
			$tempRow['payment_status'] = "<label class='label label-danger'>Failed</label>";
		} else {
			$tempRow['payment_status'] = "<label class='label label-warning'>Pending" . $pm_badge_suffix . "</label>";
		}

		$tempRow['user_name'] = (!empty($row['user_name'])) ? $row['user_name'] . '<br/><small>' . $row['user_mobile'] . '</small>' : 'User #' . $row['user_id'];
		$tempRow['pickup_location'] = '<strong>Pickup:</strong> ' . $row['pickup_location'] . '<br/><small class="text-muted">Contact: ' . $row['sender_name'] . ' (' . $row['sender_phone'] . ')</small><br/><small><i class="fa fa-clock-o"></i> ' . $row['pickup_time'] . '</small>';
		$tempRow['drop_location'] = '<strong>Drop:</strong> ' . $row['drop_location'] . '<br/><small class="text-muted">Recipient: ' . $row['recipient_name'] . ' (' . $row['recipient_phone'] . ')</small>';
		$tempRow['driver_name'] = !empty($row['delivery_boy_name']) ? '<span class="label label-primary"><i class="fa fa-id-card"></i> ' . htmlspecialchars($row['delivery_boy_name']) . '</span>' : '<span class="text-muted">Unassigned</span>';

		$tempRow['status'] = get_parcel_service_status_badge('shipping', $row['status']);
		$tempRow['created_at'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';
		$tempRow['order_date'] = $tempRow['created_at'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'Parcel Requests' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'parcel_requests') {

	$offset = 0;
	$limit = 10;
	$sort = 'pr.id';
	$order = 'DESC';
	$where = " WHERE (pr.service_type = 'parcel' OR pr.service_type IS NULL OR pr.service_type = '')";
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']) && !empty($_GET['sort'])) {
		$sort = $_GET['sort'];
	}
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where .= " AND (`pr`.`id` like '%" . $search . "%' OR `pr`.`item_type_name` like '%" . $search . "%' OR `pr`.`pickup_location` like '%" . $search . "%' OR `pr`.`drop_location` like '%" . $search . "%' OR `pr`.`sender_name` like '%" . $search . "%' OR `pr`.`recipient_name` like '%" . $search . "%' OR `pr`.`sender_phone` like '%" . $search . "%' OR `pr`.`recipient_phone` like '%" . $search . "%' OR `pr`.`status` like '%" . $search . "%' OR `pr`.`payment_status` like '%" . $search . "%' OR `pr`.`otp` like '%" . $search . "%')";
	}
	if (!empty($_GET['status'])) {
		$parcel_status_filter = $db->escapeString(trim($_GET['status']));
		if ($parcel_status_filter === 'accepted') {
			$where .= " AND pr.`status` IN ('accepted','confirmed')";
		} else {
			$where .= " AND pr.`status` = '$parcel_status_filter'";
		}
	}
	if (!empty($zone_scope_sql)) {
		$where .= " AND pr.`zone_id`" . $zone_scope_sql;
	}

	$sql = "SELECT COUNT(*) as total FROM `parcel_requests` pr " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT pr.*, (SELECT name FROM users u WHERE u.id = pr.user_id) AS user_name, (SELECT mobile FROM users u WHERE u.id = pr.user_id) AS user_mobile, (SELECT name FROM delivery_boys db WHERE db.id = pr.delivery_boy_id) AS delivery_boy_name FROM `parcel_requests` pr " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	//echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$p_st_raw = strtolower(trim((string) $row['status']));
		if ($p_st_raw === 'confirmed') {
			$p_st_raw = 'accepted';
		}
		$operate = "<button type='button' class='btn btn-xs btn-info btn-change-parcel-status' data-id='" . (int) $row['id'] . "' data-service='parcel' data-status='" . htmlspecialchars($p_st_raw) . "' data-boy='" . (int) $row['delivery_boy_id'] . "' data-otp='" . htmlspecialchars((string) $row['otp']) . "' title='Assign Driver / Change Status'><i class='fa fa-pencil'></i> Status</button> ";
		$operate .= "<a class='btn btn-xs btn-warning' href='parcel-request-status-update.php?id=" . $row['id'] . "' title='Details &amp; Update'><i class='fa fa-eye'></i> View</a> ";
		$operate .= "<a class='btn btn-xs btn-danger' href='delete-parcel-request.php?id=" . $row['id'] . "' title='Delete'><i class='fa fa-trash-o'></i> Delete</a>";

		$tempRow['id'] = $row['id'];
		$tempRow['item_type_name'] = $row['item_type_name'];
		$tempRow['parcel_image'] = '-';
		if (!empty($row['parcel_image'])) {
			$images = explode(',', $row['parcel_image']);
			$image_html = '';
			foreach ($images as $img) {
				$img = trim($img);
				if ($img != '') {
					$image_html .= '<a href="' . DOMAIN_URL . '' . $img . '" target="_blank" style="display:inline-block;margin-right:3px;"><img src="' . DOMAIN_URL . '' . $img . '" style="width:45px;height:45px;object-fit:cover;border-radius:4px;border:1px solid #ddd;cursor:pointer;"></a>';
				}
			}
			if ($image_html != '') {
				$tempRow['parcel_image'] = $image_html;
			}
		}
		$tempRow['weight_kg'] = !empty($row['weight_kg']) ? $row['weight_kg'] : '-';
		$tempRow['distance_km'] = !empty($row['distance_km']) ? $row['distance_km'] : '-';
		$tempRow['base_price'] = '&#8377; ' . ($row['base_price'] > 0 ? $row['base_price'] : '0.00');
		$tempRow['per_km_price'] = '&#8377; ' . ($row['per_km_price'] > 0 ? $row['per_km_price'] : '0.00');
		$walletUsed = isset($row['wallet_balance']) ? (float)$row['wallet_balance'] : 0;
		$tempRow['total_price'] = '&#8377; ' . ($row['grand_total'] > 0 ? $row['grand_total'] : ($row['total_price'] > 0 ? $row['total_price'] : '0.00'));
		if ($walletUsed > 0) { $tempRow['total_price'] .= "<br><small class='text-success'>Wallet: &#8377; " . number_format($walletUsed,2) . "</small>"; }
		$tempRow['payment_method'] = format_parcel_payment_mode($row);
		$payment_status = strtolower(trim((string)$row['payment_status']));
		$row_status_chk = strtolower(trim((string)$row['status']));
		$row_pm_chk = strtolower(trim((string)$row['payment_method']));
		if ($row_status_chk === 'delivered' && in_array($row_pm_chk, array('cod', 'cash', 'cash on delivery', ''), true) && $payment_status !== 'failed') {
			$payment_status = 'paid';
		}
		if ($payment_status == 'paid') {
			$tempRow['payment_status'] = "<label class='label label-success'>Paid</label>";
		} else if ($payment_status == 'failed') {
			$tempRow['payment_status'] = "<label class='label label-danger'>Failed</label>";
		} else {
			$tempRow['payment_status'] = "<label class='label label-warning'>Pending</label>";
		}
		$tempRow['user_name'] = (!empty($row['user_name'])) ? $row['user_name'] . ' (' . $row['user_id'] . ')' : 'User #' . $row['user_id'];
		$tempRow['pickup_location'] = $row['pickup_location'] . ($row['pickup_lat'] != '' ? '<br/><small>Lat: ' . $row['pickup_lat'] . ', Lng: ' . $row['pickup_lng'] . '</small>' : '');
		$tempRow['drop_location'] = $row['drop_location'] . ($row['drop_lat'] != '' ? '<br/><small>Lat: ' . $row['drop_lat'] . ', Lng: ' . $row['drop_lng'] . '</small>' : '');
		$tempRow['sender_name'] = $row['sender_name'] . '<br/><small>' . $row['sender_phone'] . '</small>';
		$tempRow['recipient_name'] = $row['recipient_name'] . '<br/><small>' . $row['recipient_phone'] . '</small>';
		$tempRow['pickup_time'] = $row['pickup_time'];
		$tempRow['driver_name'] = !empty($row['delivery_boy_name']) ? '<span class="label label-primary"><i class="fa fa-motorcycle"></i> ' . htmlspecialchars($row['delivery_boy_name']) . '</span>' : '<span class="text-muted">Unassigned</span>';
		$tempRow['status'] = get_parcel_service_status_badge('parcel', $row['status']);
		$tempRow['created_at'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';
		$tempRow['order_date'] = $tempRow['created_at'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'Passenger Rides' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'passenger_rides') {
	$offset = 0;
	$limit = 10;
	$sort = 'pr.id';
	$order = 'DESC';
	$where = " WHERE pr.service_type = 'passenger'";
	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];
	if (isset($_GET['sort']) && !empty($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];
	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where .= " AND (`pr`.`id` LIKE '%" . $search . "%' OR `pr`.`passenger_vehicle` LIKE '%" . $search . "%' OR `pr`.`pickup_location` LIKE '%" . $search . "%' OR `pr`.`drop_location` LIKE '%" . $search . "%' OR `pr`.`sender_name` LIKE '%" . $search . "%' OR `pr`.`recipient_name` LIKE '%" . $search . "%' OR `pr`.`status` LIKE '%" . $search . "%' OR `pr`.`otp` LIKE '%" . $search . "%')";
	}
	if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
		$start_date = $db->escapeString(trim($_GET['start_date']));
		$end_date = $db->escapeString(trim($_GET['end_date']));
		$where .= " AND DATE(pr.created_at) >= '$start_date' AND DATE(pr.created_at) <= '$end_date'";
	}
	if (!empty($_GET['status'])) {
		$status_filter = $db->escapeString(trim($_GET['status']));
		$where .= " AND pr.status = '$status_filter'";
	}
	$vehicle_filter = !empty($_GET['vehicle_type']) ? $_GET['vehicle_type'] : (!empty($_GET['vehicle']) ? $_GET['vehicle'] : '');
	if (!empty($vehicle_filter)) {
		$v_type = strtolower($db->escapeString(trim($vehicle_filter)));
		if ($v_type == 'auto') {
			$where .= " AND (LOWER(pr.passenger_vehicle) = 'auto' OR pr.passenger_vehicle IS NULL OR pr.passenger_vehicle = '')";
		} else {
			$where .= " AND LOWER(pr.passenger_vehicle) = '$v_type'";
		}
	}
	if (!empty($_GET['filter_zone'])) {
		$zone_filter = (int) $_GET['filter_zone'];
		$where .= " AND pr.zone_id = '$zone_filter'";
	}
	if (!empty($_GET['delivery_boy_id'])) {
		$boy_filter = (int) $_GET['delivery_boy_id'];
		$where .= " AND pr.delivery_boy_id = '$boy_filter'";
	}
	if (!empty($_GET['payment_method'])) {
		$pay_method = strtolower(trim($_GET['payment_method']));
		if ($pay_method == 'cash') {
			$where .= " AND (LOWER(pr.payment_method) = 'cash' OR pr.payment_method = 'Cash on Delivery' OR pr.payment_method IS NULL OR pr.payment_method = '')";
		} else if ($pay_method == 'online') {
			$where .= " AND (LOWER(pr.payment_method) = 'online' OR pr.payment_method = 'Razorpay' OR pr.payment_status = 'paid')";
		} else {
			$where .= " AND LOWER(pr.payment_method) = '" . $db->escapeString($pay_method) . "'";
		}
	}
	if (!empty($zone_scope_sql)) {
		$where .= " AND pr.`zone_id`" . $zone_scope_sql;
	}

	$sql = "SELECT COUNT(*) as total FROM `parcel_requests` pr " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = !empty($res) ? $res[0]['total'] : 0;
	if ($limit <= 0) {
		$limit = ($total > 0) ? $total : 10;
	}

	// Fetch global delivery boy commission rate
	$global_comm = 5.0;
	$sql_set = "SELECT value FROM settings WHERE variable = 'system_timezone'";
	$db->sql($sql_set);
	$sres = $db->getResult();
	if (!empty($sres)) {
		$sys_cfg = json_decode($sres[0]['value'], true);
		if (isset($sys_cfg['delivery_boy_commission']) && $sys_cfg['delivery_boy_commission'] !== '') {
			$global_comm = floatval($sys_cfg['delivery_boy_commission']);
		}
	}

	$sql = "SELECT pr.*, 
				(SELECT name FROM users u WHERE u.id = pr.user_id) AS user_name, 
				(SELECT mobile FROM users u WHERE u.id = pr.user_id) AS user_mobile, 
				(SELECT name FROM delivery_boys db WHERE db.id = pr.delivery_boy_id) AS delivery_boy_name, 
				(SELECT mobile FROM delivery_boys db WHERE db.id = pr.delivery_boy_id) AS delivery_boy_mobile, 
				(SELECT commission FROM delivery_boys db WHERE db.id = pr.delivery_boy_id) AS delivery_boy_commission_rate, 
				(SELECT name FROM zone z WHERE z.id = pr.zone_id) AS zone_name 
				FROM `parcel_requests` pr " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();

	foreach ($res as $row) {
		$tempRow = array();
		$tempRow['id'] = 'RIDE#' . $row['id'];
		$vehicle = !empty($row['passenger_vehicle']) ? strtoupper($row['passenger_vehicle']) : 'AUTO';
		$tempRow['vehicle'] = '<span class="label label-info"><i class="fa fa-car"></i> ' . $vehicle . '</span>';
		$tempRow['passenger_count'] = !empty($row['passenger_count']) ? $row['passenger_count'] . ' passenger(s)' : '1 passenger';
		$tempRow['passenger_name'] = !empty($row['user_name']) ? '<strong>' . $row['user_name'] . '</strong><br/><small class="text-muted">' . $row['user_mobile'] . '</small>' : 'User #' . $row['user_id'];
		$tempRow['pickup_location'] = '<strong>Pickup:</strong> ' . $row['pickup_location'] . '<br/><small class="text-muted">Contact: ' . $row['sender_phone'] . '</small>';
		$tempRow['drop_location'] = '<strong>Drop:</strong> ' . $row['drop_location'];
		$tempRow['distance_km'] = !empty($row['distance_km']) ? $row['distance_km'] . ' km' : '-';
		$tempRow['zone_name'] = !empty($row['zone_name']) ? htmlspecialchars($row['zone_name']) : '<span class="text-muted">-</span>';

		// Fare distribution
		$trip_fare = floatval($row['total_price']);
		$plat_fee = floatval($row['platform_fee']);
		$conv_fee = floatval($row['convenience_fee']);
		$gst_fee = floatval($row['gst']);
		$grand_tot = (!empty($row['grand_total']) && floatval($row['grand_total']) > 0) ? floatval($row['grand_total']) : ($trip_fare + $plat_fee + $conv_fee + $gst_fee);

		$comm_rate = (!empty($row['delivery_boy_commission']) && floatval($row['delivery_boy_commission']) > 0)
			? floatval($row['delivery_boy_commission'])
			: ((!empty($row['delivery_boy_commission_rate']) && floatval($row['delivery_boy_commission_rate']) > 0)
				? floatval($row['delivery_boy_commission_rate'])
				: $global_comm);

		$tempRow['trip_fare'] = '&#8377; ' . number_format($trip_fare, 2);
		$tempRow['platform_fee'] = '<span class="text-primary" style="font-weight:600;">&#8377; ' . number_format($plat_fee, 2) . '</span>';
		$tempRow['convenience_fee'] = '<span class="text-info" style="font-weight:600;">&#8377; ' . number_format($conv_fee, 2) . '</span>';
		$tempRow['driver_commission'] = ($row['delivery_boy_id'] > 0)
			? '<span class="text-success" style="font-weight:600;">&#8377; ' . number_format($comm_rate, 2) . '</span>'
			: '<span class="text-muted">-</span>';
		$walletUsed = isset($row['wallet_balance']) ? (float)$row['wallet_balance'] : 0;
		$tempRow['total_price'] = '<strong>&#8377; ' . number_format($grand_tot, 2) . '</strong><br/><small class="text-muted">Trip: &#8377;' . number_format($trip_fare, 2) . '</small>' . ($walletUsed>0 ? "<br><small class='text-success'>Wallet: &#8377; " . number_format($walletUsed,2) . "</small>" : "");
		$tempRow['grand_total'] = '<strong>&#8377; ' . number_format($grand_tot, 2) . '</strong>' . ($walletUsed>0 ? "<br><small class='text-success'>Wallet: &#8377; " . number_format($walletUsed,2) . "</small>" : "");

		$tempRow['otp'] = !empty($row['otp']) ? '<span class="label label-warning" style="font-size:13px;letter-spacing:1px;font-weight:bold;">' . $row['otp'] . '</span>' : '-';
		$tempRow['driver_name'] = !empty($row['delivery_boy_name']) ? '<span class="label label-primary"><i class="fa fa-user"></i> ' . $row['delivery_boy_name'] . '</span><br/><small class="text-muted">' . $row['delivery_boy_mobile'] . '</small>' : '<span class="label label-default">Unassigned</span>';

		$status = strtolower($row['status']);
		if ($status == 'completed') {
			$tempRow['status'] = "<label class='label label-success'>Completed</label>";
		} else if ($status == 'started') {
			$tempRow['status'] = "<label class='label label-info'>In Progress</label>";
		} else if ($status == 'arrived') {
			$tempRow['status'] = "<label class='label label-warning'>Driver Arrived</label>";
		} else if ($status == 'accepted') {
			$tempRow['status'] = "<label class='label label-primary'>Driver On Way</label>";
		} else if ($status == 'searching') {
			$tempRow['status'] = "<label class='label label-default'>Searching Driver</label>";
		} else if ($status == 'cancelled') {
			$tempRow['status'] = "<label class='label label-danger'>Cancelled</label>";
		} else {
			$tempRow['status'] = "<label class='label label-default'>" . $row['status'] . "</label>";
		}

		$tempRow['payment_method'] = format_parcel_payment_mode($row);
		$pay_status = strtolower(trim((string)$row['payment_status']));
		$pay_method = !empty($row['payment_method']) ? strtoupper($row['payment_method']) : ($pay_status === 'paid' ? 'ONLINE' : ($pay_status === 'pending_cash' ? 'CASH' : ''));
		$pm_suffix = ($pay_method !== '') ? ' (' . htmlspecialchars($pay_method) . ')' : '';
		if ($pay_status == 'paid') {
			$tempRow['payment'] = "<span class='label label-success'>PAID" . $pm_suffix . "</span>";
		} else {
			$tempRow['payment'] = "<span class='label label-warning'>PENDING" . $pm_suffix . "</span>";
		}

		$tempRow['created_at'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';
		$tempRow['order_date'] = $tempRow['created_at'];
		$r_st_raw = strtolower(trim((string) $row['status']));
		if ($r_st_raw === 'pending' || $r_st_raw === '') {
			$r_st_raw = 'searching';
		}
		$r_operate = "<button type='button' class='btn btn-xs btn-info btn-change-parcel-status' data-id='" . (int) $row['id'] . "' data-service='passenger' data-status='" . htmlspecialchars($r_st_raw) . "' data-boy='" . (int) $row['delivery_boy_id'] . "' data-otp='" . htmlspecialchars((string) $row['otp']) . "' title='Assign Driver / Change Status'><i class='fa fa-pencil'></i> Status</button> ";
		$r_operate .= "<a class='btn btn-xs btn-warning' href='parcel-request-status-update.php?id=" . $row['id'] . "&type=passenger' title='Details &amp; Update'><i class='fa fa-eye'></i> View</a>";
		$tempRow['operate'] = $r_operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Parcel Transactions' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'parcel_transactions') {

	$offset = 0;
	$limit = 10;
	$sort = 't.id';
	$order = 'DESC';
	$where = "WHERE (t.message = 'Parcel Payment Success' OR t.message LIKE 'Parcel Refund%' OR t.message LIKE 'Parcel Already%')";
	if (isset($_GET['offset']))
		$offset = (int) $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = (int) $_GET['limit'];
	if (isset($_GET['client_all']) && $_GET['client_all'] == '1') {
		// client side pagination: return every matching row in one shot
		$offset = 0;
		$limit = 0;
	}

	if (isset($_GET['sort']) && !empty($_GET['sort'])) {
		$sort = $_GET['sort'];
	}
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $db->escapeString($_GET['search']);
		$where .= " AND (t.`id` like '%" . $search . "%' OR t.`order_id` like '%" . $search . "%' OR t.`txn_id` like '%" . $search . "%' OR t.`type` like '%" . $search . "%' OR t.`status` like '%" . $search . "%' OR t.`transaction_date` like '%" . $search . "%' OR u.`name` like '%" . $search . "%' OR u.`mobile` like '%" . $search . "%')";
	}
	if (!empty($_GET['start_date']) && !empty($_GET['end_date'])) {
		$start_date = $_GET['start_date'];
		$end_date = $_GET['end_date'];
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
			$where .= " AND DATE(t.`transaction_date`) >= '" . $start_date . "' AND DATE(t.`transaction_date`) <= '" . $end_date . "'";
		}
	}
	if (isset($_GET['filter_zone']) && $_GET['filter_zone'] != '') {
		$where .= " AND t.`order_id` IN (SELECT id FROM parcel_requests WHERE zone_id='" . (int) $_GET['filter_zone'] . "')";
	}
	if (!empty($zone_scope_sql)) {
		$where .= " AND t.`order_id` IN (SELECT id FROM parcel_requests WHERE zone_id" . $zone_scope_sql . ")";
	}

	$sql = "SELECT COUNT(*) as total FROM `transactions` t INNER JOIN `users` u ON u.id = t.user_id " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = (isset($res[0]['total'])) ? $res[0]['total'] : 0;

	$sql = "SELECT t.*, u.name AS user_name, u.mobile AS user_mobile,
			pr.distance_km, pr.per_km_price, pr.base_price, pr.weight_kg,
			pr.total_price, pr.platform_fee AS parcel_platform_fee,
			pr.convenience_fee AS parcel_convenience_fee, pr.gst AS parcel_gst,
			pr.grand_total AS parcel_grand_total
			FROM `transactions` t
			INNER JOIN `users` u ON u.id = t.user_id
			LEFT JOIN `parcel_requests` pr ON pr.id = t.order_id
			" . $where . " ORDER BY " . $sort . " " . $order . (($limit > 0) ? " LIMIT " . $offset . ", " . $limit : "");
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = "<a class='btn btn-xs btn-warning' href='../parcel-request-status-update.php?id=" . $row['order_id'] . "' title='View Parcel Request'><i class='fa fa-eye'></i> View</a>";
		$operate .= " <button type='button' class='btn btn-xs btn-info parcel-fee-breakdown' data-toggle='modal' data-target='#parcelFeeModal' data-amount='" . $row['amount'] . "' data-delivery='" . (!empty($row['total_price']) ? $row['total_price'] : 0) . "' data-platform='" . (!empty($row['parcel_platform_fee']) ? $row['parcel_platform_fee'] : 0) . "' data-convenience='" . (!empty($row['parcel_convenience_fee']) ? $row['parcel_convenience_fee'] : 0) . "' data-gst='" . (!empty($row['parcel_gst']) ? $row['parcel_gst'] : 0) . "' data-grand='" . (!empty($row['parcel_grand_total']) ? $row['parcel_grand_total'] : $row['amount']) . "' data-distance='" . (!empty($row['distance_km']) ? $row['distance_km'] : 0) . "' data-perkm='" . (!empty($row['per_km_price']) ? $row['per_km_price'] : 0) . "' data-base='" . (!empty($row['base_price']) ? $row['base_price'] : 0) . "' data-weight='" . (!empty($row['weight_kg']) ? $row['weight_kg'] : 0) . "' title='Fee Breakdown'><i class='fa fa-calculator'></i> Fees</button>";

		$tempRow['id'] = $row['id'];
		$tempRow['user_name'] = $row['user_name'] . ' (' . $row['user_id'] . ')';
		$tempRow['user_mobile'] = $row['user_mobile'];
		$tempRow['order_id'] = "<a href='../parcel-request-status-update.php?id=" . $row['order_id'] . "'>#" . $row['order_id'] . "</a>";
		$tempRow['type'] = $row['type'];
		$tempRow['txn_id'] = !empty($row['txn_id']) ? $row['txn_id'] : '&mdash;';
		$tempRow['delivery_charge'] = '&#8377; ' . number_format((float) (!empty($row['total_price']) ? $row['total_price'] : 0), 2);
		$tempRow['platform_fee'] = '&#8377; ' . number_format((float) (!empty($row['parcel_platform_fee']) ? $row['parcel_platform_fee'] : 0), 2);
		$tempRow['convenience_fee'] = '&#8377; ' . number_format((float) (!empty($row['parcel_convenience_fee']) ? $row['parcel_convenience_fee'] : 0), 2);
		$tempRow['gst'] = '&#8377; ' . number_format((float) (!empty($row['parcel_gst']) ? $row['parcel_gst'] : 0), 2);
		$tempRow['amount'] = '&#8377; ' . $row['amount'];
		$status = strtolower($row['status']);
		if ($status == 'success') {
			$tempRow['status'] = "<label class='label label-success'>Success</label>";
		} else if ($status == 'failed') {
			$tempRow['status'] = "<label class='label label-danger'>Failed</label>";
		} else {
			$tempRow['status'] = "<label class='label label-warning'>" . $row['status'] . "</label>";
		}
		$tempRow['message'] = $row['message'];
		$tempRow['transaction_date'] = !empty($row['transaction_date']) ? date('d-m-Y H:i', strtotime($row['transaction_date'])) : (!empty($row['date_created']) ? date('d-m-Y H:i', strtotime($row['date_created'])) : '-');
		$tempRow['order_date'] = $tempRow['transaction_date'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Return Request' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'return-requests') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = "WHERE p.seller_id ='$seller_id' ";
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where .= " AND r.`id` like '%" . $search . "%' OR r.`user_id` like '%" . $search . "%' OR r.`order_id` like '%" . $search . "%' OR p.`name` like '%" . $search . "%' OR u.`name` like '%" . $search . "%' OR r.`status` like '%" . $search . "%' OR r.`date_created` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `return_requests` r LEFT JOIN users u ON r.user_id=u.id LEFT JOIN products p ON p.id = r.product_id" . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT r.*,u.name,oi.product_variant_id,oi.quantity,p.id as product_id,p.name as product_name,pv.price,pv.discounted_price FROM return_requests r LEFT JOIN users u ON u.id=r.user_id LEFT JOIN order_items oi ON oi.id=r.order_item_id LEFT JOIN products p ON p.id = r.product_id LEFT JOIN product_variant pv ON pv.id=r.product_variant_id" . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	// 		echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {


		//$operate = '<a href="view-subcategory.php?id='.$row['id'].'"><i class="fa fa-folder-open-o"></i>View Subcategories</a>';
		$operate = "<a class='btn btn-xs btn-primary edit-return-request' data-id='" . $row['id'] . "' data-toggle='modal' data-target='#editReturnRequestModal' title='Edit'><i class='fa fa-pencil-square-o'></i></a>";
		$operate .= " <a class='btn btn-xs btn-danger delete-return-request' data-id='" . $row['id'] . "' title='Delete'><i class='fa fa-trash'></i></a>";

		$tempRow['id'] = $row['id'];
		$tempRow['user_id'] = $row['user_id'];
		$tempRow['order_id'] = $row['order_id'];
		$tempRow['order_item_id'] = $row['order_item_id'];
		$tempRow['product_id'] = $row['product_id'];
		$tempRow['price'] = $row['price'];
		$tempRow['discounted_price'] = $row['discounted_price'];

		$tempRow['name'] = $row['name'];
		$tempRow['product_name'] = $row['product_name'];
		$tempRow['product_variant_id'] = $row['product_variant_id'];
		$tempRow['quantity'] = $row['quantity'];
		$tempRow['total'] = $row['discounted_price'] == 0 ? $row['price'] * $row['quantity'] : $row['discounted_price'] * $row['quantity'];

		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-warning'>Pending</label>";
		if ($row['status'] == 1)
			$tempRow['status'] = "<label class='label label-primary'>Approved</label>";
		if ($row['status'] == 2)
			$tempRow['status'] = "<label class='label label-danger'>Cancelled</label>";
		$tempRow['operate'] = $operate;
		// $tempRow['date_created'] = date('d-M-Y h:i A',strtotime($row['date_created']));
		$tempRow['date_created'] = $row['date_created'];
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
// data of 'Promo Codes' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'system-users') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'ASC';
	$where = '';
	$condition = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `username` like '%" . $search . "%' OR `email` like '%" . $search . "%' OR `role` like '%" . $search . "%' OR `date_created` like '%" . $search . "%'";
	}
	if ($_SESSION['role'] != 'super admin') {
		if (empty($where)) {
			$condition .= ' where created_by=' . $_SESSION['id'] . 'AND role IN ("sub admin","editor")';

		} else {
			$condition .= ' and created_by=' . $_SESSION['id'] . 'AND role IN ("sub admin","editor")';
		}
	} else {
		if (empty($where)) {
			$condition .= ' where role IN ("sub admin","editor")';

		} else {
			$condition .= ' AND role IN ("sub admin","editor")';
		}
	}

	$sql = "SELECT COUNT(id) as total FROM `admin`" . $where . "" . $condition;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT * FROM `admin`" . $where . "" . $condition . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();
	$i = 1;
	foreach ($res as $row) {
		$created_by = '';
		if ($row['created_by'] != 0) {
			$sql = "SELECT username FROM admin WHERE id=" . $row['created_by'];
			$db->sql($sql);
			$created_by = $db->getResult();
		}

		// print_r($city_names);


		if ($row['role'] != 'super admin') {
			$operate = " <a class='btn btn-xs btn-primary edit-system-user1' data-id='" . $row['id'] . "' data-name='" . $row['username'] . "' title='Edit'><i class='fa fa-pencil-square-o'></i></a> <a class='btn btn-xs btn-danger delete-system-user' data-id='" . $row['id'] . "' title='Delete'><i class='fa fa-trash-o'></i></a>";
		} else {
			$operate = '';
		}
		if ($row['role'] == 'super admin') {
			$role = '<span class="label label-success">Super Admin</span>';
		}
		if ($row['role'] == 'admin') {
			$role = '<span class="label label-primary">Admin</span>';
		}
		if ($row['role'] == 'editor') {
			$role = '<span class="label label-warning">Editor</span>';
		}
		if ($row['role'] == 'sub admin') {
			$role = '<span class="label label-primary">Sub Admin</span>';
		}
		$tempRow['id'] = $i;
		$tempRow['system_user_id'] = $row['id'];
		$tempRow['username'] = $row['username'];
		$tempRow['email'] = $row['email'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['permissions'] = $row['permissions'];
		$tempRow['zone_ids'] = $row['zone_ids'];
		$tempRow['role'] = $role;
		$tempRow['created_by_id'] = $row['created_by'] != 0 ? $row['created_by'] : '-';
		$tempRow['created_by'] = ($row['created_by'] != 0 && !empty($created_by[0]['username'])) ? $created_by[0]['username'] : '-';
		$tempRow['date_created'] = date('d-m-Y h:i:sa', strtotime($row['date_created']));
		$tempRow['operate'] = $operate;

		$rows[] = $tempRow;
		$i++;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'Wallet Transactions' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'wallet-transactions') {

	$offset = 0;
	$limit = 10;
	$sort = 'w.id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search']) && $_GET['search'] != '') {
		$search = $_GET['search'];
		$where = " Where w.`id` like '%" . $search . "%' OR `user_id` like '%" . $search . "%' OR `message` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR `date_created` like '%" . $search . "%'";
	}

	$sql = "SELECT COUNT(*) as total FROM `wallet_transactions` w JOIN `users` u ON u.id=w.user_id " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT w.*,u.name FROM `wallet_transactions` w JOIN `users` u ON u.id=w.user_id " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	// echo $sql;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {

		//$operate = '<a href="view-subcategory.php?id='.$row['id'].'"><i class="fa fa-folder-open-o"></i>View Subcategories</a>';
		// $operate .= "<a class='btn btn-xs btn-danger delete-district' data-id='".$row['id']."' title='Delete'><i class='fas fa-trash'></i></a>";

		$tempRow['id'] = $row['id'];
		$tempRow['user_id'] = $row['user_id'];
		$tempRow['name'] = $row['name'];
		$tempRow['type'] = $row['type'];
		$tempRow['amount'] = $row['amount'];
		$tempRow['message'] = $row['message'];
		$tempRow['date_created'] = $row['date_created'];
		$tempRow['las_updated'] = $row['last_updated'];
		if ($row['status'] == 0)
			$tempRow['status'] = "<label class='label label-danger'>Deactive</label>";
		else
			$tempRow['status'] = "<label class='label label-success'>Active</label>";
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}



if (isset($_GET['table']) && $_GET['table'] == 'delivery_boy_report') {

	$offset = 0;
	$limit = 1000;

	if (isset($_GET['offset'])) {
		$offset = max(0, (int) $_GET['offset']);
	}

	if (isset($_GET['limit'])) {
		$limit = max(1, (int) $_GET['limit']);
	}

	$sort_key = isset($_GET['sort']) ? trim((string) $_GET['sort']) : 'order_date';
	$valid_sort_keys = array(
		'id',
		'order_date',
		'delivery_boy_name',
		'delivery_boy_mobile',
		'zone_name',
		'delivery_boy_zone_name',
		'delivery_charge',
		'distance',
		'final_total',
		'platform_fee',
		'convenience_fee',
		'payment_method',
		'active_status',
	);
	if (!in_array($sort_key, $valid_sort_keys, true)) {
		$sort_key = 'order_date';
	}

	$order = isset($_GET['order']) ? strtoupper((string) $_GET['order']) : 'DESC';
	if (!in_array($order, array('ASC', 'DESC'), true)) {
		$order = 'DESC';
	}

	$keyword = !empty($_GET['search']) ? trim((string) $_GET['search']) : "";
	$kw_esc = ($keyword !== '') ? $db->escapeString($keyword) : "";

	// ================= Payment method filter =================
	$valid_payment_methods = array('Cash on Delivery', 'Online Payment', 'Paid to Admin');
	$payment_method_filter = (!empty($_GET['payment_method']) && in_array($_GET['payment_method'], $valid_payment_methods, true))
		? $_GET['payment_method']
		: "";

	// ================= Delivery boy filter =================
	$delivery_boy_filter_id = !empty($_GET['delivery_boy_id']) ? (int) $_GET['delivery_boy_id'] : 0;

	// ================= Service type filter =================
	$service_type_raw = isset($_GET['service_type']) ? strtolower(trim((string) $_GET['service_type'])) : '';
	if ($service_type_raw === 'ride') {
		$service_type_raw = 'passenger';
	}
	$valid_service_types = array('food', 'parcel', 'shipping', 'passenger');
	$service_type_filter = in_array($service_type_raw, $valid_service_types, true) ? $service_type_raw : '';

	// ================= Zone filter =================
	$zone_filter_raw = isset($_GET['zone_id']) ? trim((string) $_GET['zone_id']) : '';
	$zone_filter_id = -1;
	if ($zone_filter_raw !== '' && ctype_digit($zone_filter_raw)) {
		$zone_filter_id = (int) $zone_filter_raw;
	}

	// ================= Order status filter =================
	$order_status_raw = isset($_GET['order_status']) ? strtolower(trim((string) $_GET['order_status'])) : '';

	// ================= Date range filter =================
	$normalize_report_date = function ($d) {
		$d = trim((string) $d);
		if ($d === '') {
			return '';
		}
		if (strpos($d, '/') !== false) {
			$parts = explode('/', $d);
			if (count($parts) === 3) {
				$d = trim($parts[2]) . '-' . trim($parts[1]) . '-' . trim($parts[0]);
			}
		}
		return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : '';
	};
	$start_date = $normalize_report_date(isset($_GET['start_date']) ? $_GET['start_date'] : '');
	$end_date = $normalize_report_date(isset($_GET['end_date']) ? $_GET['end_date'] : '');

	$status_labels = array(
		'pending' => 'Pending',
		'searching' => 'Searching',
		'received' => 'Received',
		'processing' => 'Processing',
		'processed' => 'Processed',
		'accepted' => 'Accepted',
		'arrived' => 'Driver Arrived',
		'shipped' => 'Shipped',
		'picked' => 'Picked',
		'started' => 'In Progress',
		'completed' => 'Delivered',
		'delivered' => 'Delivered',
		'cancelled' => 'Cancelled',
		'canceled' => 'Cancelled',
		'rejected' => 'Cancelled',
		'returned' => 'Returned',
	);

	$db_report_sys_config = $fn->get_configurations();
	$global_db_comm = isset($db_report_sys_config['delivery_boy_commission']) && $db_report_sys_config['delivery_boy_commission'] !== '' ? floatval($db_report_sys_config['delivery_boy_commission']) : (isset($db_report_sys_config['delivery-boy-bonus-percentage']) ? floatval($db_report_sys_config['delivery-boy-bonus-percentage']) : 0.0);

	$sortable_items = array();
	$pick_sort_val = function ($key, $meta) {
		return isset($meta[$key]) ? $meta[$key] : '';
	};

	// =========================================================
	// 1. FOOD ORDERS (orders table)
	// =========================================================
	if ($service_type_filter === '' || $service_type_filter === 'food') {
		$food_where = " WHERE 1=1 ";
		if ($start_date !== '' && $end_date !== '') {
			$food_where .= " AND DATE(o.date_added) >= '" . $db->escapeString($start_date) . "' AND DATE(o.date_added) <= '" . $db->escapeString($end_date) . "' ";
		} elseif ($start_date !== '') {
			$food_where .= " AND DATE(o.date_added) >= '" . $db->escapeString($start_date) . "' ";
		} elseif ($end_date !== '') {
			$food_where .= " AND DATE(o.date_added) <= '" . $db->escapeString($end_date) . "' ";
		}

		if ($payment_method_filter === 'Cash on Delivery') {
			$food_where .= " AND LOWER(COALESCE(o.payment_method, '')) IN ('cod', 'cash', 'cash on delivery') ";
		} elseif ($payment_method_filter === 'Paid to Admin') {
			$food_where .= " AND LOWER(COALESCE(o.payment_method, '')) = 'paid to admin' ";
		} elseif ($payment_method_filter === 'Online Payment') {
			$food_where .= " AND LOWER(COALESCE(o.payment_method, '')) NOT IN ('cod', 'cash', 'cash on delivery', 'paid to admin', '') ";
		}

		if ($delivery_boy_filter_id > 0) {
			$food_where .= " AND o.delivery_boy_id = '" . $delivery_boy_filter_id . "' ";
		}
		if (!empty($zone_scope_sql)) {
			$food_where .= " AND o.zone_id" . $zone_scope_sql;
		}
		if ($zone_filter_id === 0) {
			$food_where .= " AND (o.zone_id IS NULL OR o.zone_id = 0) ";
		} elseif ($zone_filter_id > 0) {
			$food_where .= " AND o.zone_id = '" . $zone_filter_id . "' ";
		}

		if ($order_status_raw !== '') {
			if ($order_status_raw === 'delivered' || $order_status_raw === 'completed') {
				$food_where .= " AND LOWER(o.active_status) IN ('delivered', 'completed') ";
			} elseif ($order_status_raw === 'cancelled' || $order_status_raw === 'canceled') {
				$food_where .= " AND LOWER(o.active_status) IN ('cancelled', 'canceled') ";
			} elseif ($order_status_raw === 'received' || $order_status_raw === 'pending') {
				$food_where .= " AND LOWER(o.active_status) IN ('received', 'pending') ";
			} elseif ($order_status_raw === 'processed' || $order_status_raw === 'processing') {
				$food_where .= " AND LOWER(o.active_status) IN ('processed', 'processing') ";
			} elseif ($order_status_raw === 'shipped') {
				$food_where .= " AND LOWER(o.active_status) = 'shipped' ";
			} elseif ($order_status_raw === 'accepted' || $order_status_raw === 'picked') {
				$food_where .= " AND 1=0 ";
			} elseif ($order_status_raw === 'returned') {
				$food_where .= " AND LOWER(o.active_status) = 'returned' ";
			} else {
				$food_where .= " AND LOWER(o.active_status) = '" . $db->escapeString($order_status_raw) . "' ";
			}
		}

		if ($kw_esc !== '') {
			$food_where .= " AND (
				db.name LIKE '%" . $kw_esc . "%'
				OR db.mobile LIKE '%" . $kw_esc . "%'
				OR p.name LIKE '%" . $kw_esc . "%'
				OR CAST(o.id AS CHAR) LIKE '%" . $kw_esc . "%'
			) ";
		}

		$sql_food = "
			SELECT
				o.id,
				o.latitude,
				o.longitude,
				s.latitude          AS seller_lat,
				s.longitude         AS seller_lng,
				db.name             AS delivery_boy_name,
				db.mobile           AS delivery_boy_mobile,
				db.bonus            AS delivery_boy_bonus,
				COALESCE(o.delivery_boy_commission, db.commission) AS delivery_boy_commission,
				db.zone_id          AS delivery_boy_zone_id,
				dz.name             AS delivery_boy_zone_name,
				o.zone_id,
				z.name              AS zone_name,
				o.date_added,
				o.final_total,
				o.delivery_charge,
				o.platform_fee,
				o.convenience_fee,
				o.payment_method,
				o.active_status,
				GROUP_CONCAT(
					CONCAT(
						COALESCE(p.name, '-'),
						' - ',
						COALESCE(oi.quantity, 0),
						' ',
						COALESCE(un.name, '')
					)
					ORDER BY oi.id SEPARATOR '||'
				) AS product_details,
				GROUP_CONCAT(
					ROUND(COALESCE(NULLIF(oi.sub_total, 0), (COALESCE(NULLIF(oi.discounted_price, 0), oi.price, pv.discounted_price, 0) * COALESCE(oi.quantity, 1))), 2)
					ORDER BY oi.id SEPARATOR '||'
				) AS discounted_price_list
			FROM orders o
			LEFT JOIN seller s ON s.id = o.seller_id
			LEFT JOIN order_items oi ON oi.order_id = o.id
			LEFT JOIN product_variant pv ON pv.id = oi.product_variant_id
			LEFT JOIN products p ON p.id = pv.product_id
			LEFT JOIN unit un ON un.id = pv.measurement_unit_id
			LEFT JOIN delivery_boys db ON db.id = o.delivery_boy_id
			LEFT JOIN zone z ON z.id = o.zone_id
			LEFT JOIN zone dz ON dz.id = db.zone_id
			" . $food_where . "
			GROUP BY o.id
			ORDER BY o.id DESC
			LIMIT " . ($offset + $limit);

		$db->sql($sql_food);
		$food_res = $db->getResult();
		if (!is_array($food_res)) {
			$food_res = array();
		}

		foreach ($food_res as $row) {
			if (!is_array($row)) {
				continue;
			}
			$tempRow = array();
			$tempRow['id'] = "<span class='label label-success' style='margin-right:4px;'>Food</span>#" . (int) $row['id'];
			$tempRow['delivery_boy_name'] = !empty($row['delivery_boy_name']) ? $row['delivery_boy_name'] : '-';
			$tempRow['delivery_boy_mobile'] = !empty($row['delivery_boy_mobile']) ? $row['delivery_boy_mobile'] : '-';
			$tempRow['zone_name'] = !empty($row['zone_name']) ? $row['zone_name'] : 'Unassigned';
			$tempRow['delivery_boy_zone_name'] = !empty($row['delivery_boy_zone_name']) ? $row['delivery_boy_zone_name'] : '-';
			$tempRow['order_date'] = !empty($row['date_added']) ? date('d-m-Y H:i', strtotime($row['date_added'])) : '-';
			$tempRow['product_details'] = !empty($row['product_details']) ? explode('||', $row['product_details']) : array('-');
			$tempRow['discounted_price'] = !empty($row['discounted_price_list']) ? explode('||', $row['discounted_price_list']) : array('0');

			$u_lat = (float) (!empty($row['latitude']) ? $row['latitude'] : 0);
			$u_lng = (float) (!empty($row['longitude']) ? $row['longitude'] : 0);
			$s_lat = (float) (!empty($row['seller_lat']) ? $row['seller_lat'] : 0);
			$s_lng = (float) (!empty($row['seller_lng']) ? $row['seller_lng'] : 0);
			if ($s_lat == 0 && isset($db_report_sys_config['store_lattitude'])) {
				$s_lat = (float) $db_report_sys_config['store_lattitude'];
			}
			if ($s_lng == 0 && isset($db_report_sys_config['store_longitude'])) {
				$s_lng = (float) $db_report_sys_config['store_longitude'];
			}
			$dist_val = 0.0;
			if ($u_lat != 0 && $u_lng != 0 && $s_lat != 0 && $s_lng != 0) {
				$dist_val = round($fn->GetDeliveryDistance($s_lat, $u_lat, $s_lng, $u_lng), 2);
			}
			$tempRow['distance'] = ($dist_val > 0) ? $dist_val . ' km' : '-';

			$plat_fee = !empty($row['platform_fee']) ? (float) $row['platform_fee'] : 0.0;
			$conv_fee = !empty($row['convenience_fee']) ? (float) $row['convenience_fee'] : 0.0;
			$final_tot = !empty($row['final_total']) ? (float) $row['final_total'] : 0.0;
			$tempRow['final_total'] = $row['final_total'];
			$tempRow['platform_fee'] = !empty($row['platform_fee']) ? $row['platform_fee'] : '0';
			$tempRow['convenience_fee'] = !empty($row['convenience_fee']) ? $row['convenience_fee'] : '0';

			$db_comm_amt = (isset($row['delivery_boy_commission']) && $row['delivery_boy_commission'] !== '' && floatval($row['delivery_boy_commission']) > 0)
				? floatval($row['delivery_boy_commission'])
				: $global_db_comm;
			$del_charge = !empty($row['delivery_charge']) ? floatval($row['delivery_charge']) : 0.0;
			if ($del_charge <= 0 && $dist_val > 0) {
				if (!isset($db_report_cached_tariff)) {
					$db->sql("SELECT in_persion_data FROM delivery_method WHERE id=1");
					$dmt_res = $db->getResult();
					$db_report_cached_tariff = isset($dmt_res[0]['in_persion_data']) ? $dmt_res[0]['in_persion_data'] : '';
				}
				$calc_chg = (float) $fn->food_delivery_tariff_charge($dist_val, $db_report_cached_tariff);
				if ($calc_chg > 0) {
					$del_charge = $calc_chg;
					$db->sql("UPDATE orders SET delivery_charge = '" . $del_charge . "' WHERE id = '" . (int) $row['id'] . "' AND (delivery_charge = 0 OR delivery_charge = '' OR delivery_charge IS NULL)");
				}
			}

			$tempRow['delivery_charge'] = number_format($del_charge, 2, '.', '');
			$db_received = round($del_charge - $db_comm_amt, 2);
			if ($db_received < 0) {
				$db_received = 0.0;
			}

			$tempRow['commission_percent'] = '₹' . number_format($db_comm_amt, 2);
			$tempRow['commission_amount'] = number_format($db_comm_amt, 2, '.', '');
			$tempRow['delivery_boy_received'] = number_format($db_received, 2, '.', '');
			$tempRow['payment_method'] = $row['payment_method'];

			$status_key = strtolower(trim((string) $row['active_status']));
			$status_text = isset($status_labels[$status_key]) ? $status_labels[$status_key] : ucfirst($status_key);
			$tempRow['active_status'] = $status_text;

			$sortable_items[] = array(
				'row' => $tempRow,
				'sort_val' => $pick_sort_val($sort_key, array(
					'id' => (int) $row['id'],
					'order_date' => !empty($row['date_added']) ? strtotime($row['date_added']) : 0,
					'delivery_boy_name' => strtolower($tempRow['delivery_boy_name']),
					'delivery_boy_mobile' => $tempRow['delivery_boy_mobile'],
					'zone_name' => strtolower($tempRow['zone_name']),
					'delivery_boy_zone_name' => strtolower($tempRow['delivery_boy_zone_name']),
					'delivery_charge' => $del_charge,
					'distance' => $dist_val,
					'final_total' => $final_tot,
					'platform_fee' => $plat_fee,
					'convenience_fee' => $conv_fee,
					'payment_method' => strtolower((string) $row['payment_method']),
					'active_status' => strtolower($status_text),
				)),
			);
		}
	}

	// =========================================================
	// 2. PARCEL, SHIPPING & RIDE ORDERS (parcel_requests table)
	// =========================================================
	if ($service_type_filter === '' || in_array($service_type_filter, array('parcel', 'shipping', 'passenger'), true)) {
		$pr_where = " WHERE pr.delivery_boy_id > 0 ";
		if ($delivery_boy_filter_id > 0) {
			$pr_where .= " AND pr.delivery_boy_id = '" . $delivery_boy_filter_id . "' ";
		}

		if ($service_type_filter === 'parcel') {
			$pr_where .= " AND (pr.service_type = 'parcel' OR pr.service_type IS NULL OR pr.service_type = '') ";
		} elseif ($service_type_filter === 'shipping') {
			$pr_where .= " AND pr.service_type = 'shipping' ";
		} elseif ($service_type_filter === 'passenger') {
			$pr_where .= " AND pr.service_type = 'passenger' ";
		}

		if ($start_date !== '' && $end_date !== '') {
			$pr_where .= " AND DATE(pr.created_at) >= '" . $db->escapeString($start_date) . "' AND DATE(pr.created_at) <= '" . $db->escapeString($end_date) . "' ";
		} elseif ($start_date !== '') {
			$pr_where .= " AND DATE(pr.created_at) >= '" . $db->escapeString($start_date) . "' ";
		} elseif ($end_date !== '') {
			$pr_where .= " AND DATE(pr.created_at) <= '" . $db->escapeString($end_date) . "' ";
		}

		if ($payment_method_filter === 'Cash on Delivery') {
			$pr_where .= " AND (LOWER(COALESCE(pr.payment_method, '')) IN ('cod', 'cash', 'cash on delivery') OR (LOWER(COALESCE(pr.payment_method, '')) = '' AND COALESCE(pr.payment_status, '') != 'paid')) ";
		} elseif ($payment_method_filter === 'Paid to Admin') {
			$pr_where .= " AND LOWER(COALESCE(pr.payment_method, '')) = 'paid to admin' ";
		} elseif ($payment_method_filter === 'Online Payment') {
			$pr_where .= " AND (LOWER(COALESCE(pr.payment_method, '')) NOT IN ('cod', 'cash', 'cash on delivery', 'paid to admin', '') OR (LOWER(COALESCE(pr.payment_method, '')) = '' AND pr.payment_status = 'paid')) ";
		}

		if (!empty($zone_scope_sql)) {
			$pr_where .= " AND pr.zone_id" . $zone_scope_sql;
		}
		if ($zone_filter_id === 0) {
			$pr_where .= " AND (pr.zone_id IS NULL OR pr.zone_id = 0) ";
		} elseif ($zone_filter_id > 0) {
			$pr_where .= " AND pr.zone_id = '" . $zone_filter_id . "' ";
		}

		if ($order_status_raw !== '') {
			if ($order_status_raw === 'delivered' || $order_status_raw === 'completed') {
				$pr_where .= " AND LOWER(pr.status) IN ('delivered', 'completed') ";
			} elseif ($order_status_raw === 'cancelled' || $order_status_raw === 'canceled') {
				$pr_where .= " AND LOWER(pr.status) IN ('cancelled', 'canceled', 'rejected') ";
			} elseif ($order_status_raw === 'received' || $order_status_raw === 'pending') {
				$pr_where .= " AND LOWER(pr.status) IN ('received', 'pending', 'searching') ";
			} elseif ($order_status_raw === 'processed' || $order_status_raw === 'processing') {
				$pr_where .= " AND LOWER(pr.status) IN ('processed', 'processing', 'accepted', 'arrived') ";
			} elseif ($order_status_raw === 'shipped') {
				$pr_where .= " AND LOWER(pr.status) IN ('shipped', 'picked', 'started') ";
			} elseif ($order_status_raw === 'accepted') {
				$pr_where .= " AND LOWER(pr.status) IN ('accepted', 'arrived') ";
			} elseif ($order_status_raw === 'picked') {
				$pr_where .= " AND LOWER(pr.status) IN ('picked', 'started') ";
			} elseif ($order_status_raw === 'returned') {
				$pr_where .= " AND LOWER(pr.status) = 'returned' ";
			} else {
				$pr_where .= " AND LOWER(pr.status) = '" . $db->escapeString($order_status_raw) . "' ";
			}
		}

		if ($kw_esc !== '') {
			$pr_where .= " AND (
				db.name LIKE '%" . $kw_esc . "%'
				OR db.mobile LIKE '%" . $kw_esc . "%'
				OR pr.item_type_name LIKE '%" . $kw_esc . "%'
				OR pr.shipping_vehicle_name LIKE '%" . $kw_esc . "%'
				OR pr.goods_type LIKE '%" . $kw_esc . "%'
				OR pr.passenger_vehicle LIKE '%" . $kw_esc . "%'
				OR pr.recipient_name LIKE '%" . $kw_esc . "%'
				OR pr.service_type LIKE '%" . $kw_esc . "%'
				OR CAST(pr.id AS CHAR) LIKE '%" . $kw_esc . "%'
			) ";
		}

		$sql_pr = "
			SELECT
				pr.*,
				db.name             AS delivery_boy_name,
				db.mobile           AS delivery_boy_mobile,
				db.commission       AS db_default_commission,
				db.zone_id          AS delivery_boy_zone_id,
				dz.name             AS delivery_boy_zone_name,
				z.name              AS zone_name
			FROM parcel_requests pr
			LEFT JOIN delivery_boys db ON db.id = pr.delivery_boy_id
			LEFT JOIN zone z ON z.id = pr.zone_id
			LEFT JOIN zone dz ON dz.id = db.zone_id
			" . $pr_where . "
			ORDER BY pr.id DESC
			LIMIT " . ($offset + $limit);

		$db->sql($sql_pr);
		$pr_res = $db->getResult();
		if (!is_array($pr_res)) {
			$pr_res = array();
		}

		foreach ($pr_res as $row) {
			if (!is_array($row)) {
				continue;
			}
			$svc = !empty($row['service_type']) ? strtolower(trim((string) $row['service_type'])) : 'parcel';
			if ($svc === 'shipping') {
				$id_badge = "<span class='label label-warning' style='margin-right:4px;'>Shipping</span>#" . (int) $row['id'];
			} elseif ($svc === 'passenger') {
				$id_badge = "<span class='label label-info' style='margin-right:4px;'>Ride</span>#" . (int) $row['id'];
			} else {
				$svc = 'parcel';
				$id_badge = "<span class='label label-primary' style='margin-right:4px;'>Parcel</span>#" . (int) $row['id'];
			}

			$tempRow = array();
			$tempRow['id'] = $id_badge;
			$tempRow['delivery_boy_name'] = !empty($row['delivery_boy_name']) ? $row['delivery_boy_name'] : '-';
			$tempRow['delivery_boy_mobile'] = !empty($row['delivery_boy_mobile']) ? $row['delivery_boy_mobile'] : '-';
			$tempRow['zone_name'] = !empty($row['zone_name']) ? $row['zone_name'] : 'Unassigned';
			$tempRow['delivery_boy_zone_name'] = !empty($row['delivery_boy_zone_name']) ? $row['delivery_boy_zone_name'] : '-';
			$tempRow['order_date'] = !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : '-';

			$trip_fare = isset($row['total_price']) ? (float) $row['total_price'] : 0.0;
			$helper_fee = isset($row['helper_charge']) ? (float) $row['helper_charge'] : 0.0;
			$plat_fee = isset($row['platform_fee']) ? (float) $row['platform_fee'] : 0.0;
			$conv_fee = isset($row['convenience_fee']) ? (float) $row['convenience_fee'] : 0.0;
			$gst_fee = isset($row['gst']) ? (float) $row['gst'] : 0.0;
			$final_tot = (!empty($row['grand_total']) && (float) $row['grand_total'] > 0)
				? (float) $row['grand_total']
				: ($trip_fare + $helper_fee + $plat_fee + $conv_fee + $gst_fee);

			$details = array();
			$prices = array();
			if ($svc === 'shipping') {
				$label = !empty($row['shipping_vehicle_name']) ? $row['shipping_vehicle_name'] : 'Shipping';
				if (!empty($row['goods_type'])) {
					$label .= ' - ' . $row['goods_type'];
				}
				$details[] = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
				$prices[] = number_format($trip_fare, 2, '.', '');
				if ($helper_fee > 0) {
					$details[] = 'Helper Charge';
					$prices[] = number_format($helper_fee, 2, '.', '');
				}
			} elseif ($svc === 'passenger') {
				$veh = !empty($row['passenger_vehicle']) ? ucfirst((string) $row['passenger_vehicle']) : 'Ride';
				$details[] = htmlspecialchars($veh . ' Ride', ENT_QUOTES, 'UTF-8');
				$prices[] = number_format($trip_fare, 2, '.', '');
			} else {
				$item = !empty($row['item_type_name']) ? $row['item_type_name'] : 'Parcel Delivery';
				if (!empty($row['recipient_name'])) {
					$item .= ' (To: ' . $row['recipient_name'] . ')';
				}
				$details[] = htmlspecialchars($item, ENT_QUOTES, 'UTF-8');
				$prices[] = number_format($trip_fare, 2, '.', '');
			}

			$tempRow['product_details'] = $details;
			$tempRow['discounted_price'] = $prices;

			$dist_val = isset($row['distance_km']) ? round((float) $row['distance_km'], 2) : 0.0;
			$tempRow['distance'] = ($dist_val > 0) ? $dist_val . ' km' : '-';

			$tempRow['platform_fee'] = number_format($plat_fee, 2, '.', '');
			$tempRow['convenience_fee'] = number_format($conv_fee, 2, '.', '');
			$del_charge = $trip_fare + $helper_fee;
			$tempRow['delivery_charge'] = number_format($del_charge, 2, '.', '');
			$tempRow['final_total'] = number_format($final_tot, 2, '.', '');

			$db_comm_amt = (isset($row['delivery_boy_commission']) && $row['delivery_boy_commission'] !== '' && floatval($row['delivery_boy_commission']) > 0)
				? floatval($row['delivery_boy_commission'])
				: ((isset($row['db_default_commission']) && floatval($row['db_default_commission']) > 0) ? floatval($row['db_default_commission']) : $global_db_comm);

			$db_received = round($del_charge - $db_comm_amt, 2);
			if ($db_received < 0) {
				$db_received = 0.0;
			}
			$tempRow['commission_percent'] = '₹' . number_format($db_comm_amt, 2);
			$tempRow['commission_amount'] = number_format($db_comm_amt, 2, '.', '');
			$tempRow['delivery_boy_received'] = number_format($db_received, 2, '.', '');

			$tempRow['payment_method'] = format_parcel_payment_mode($row);

			$status_key = strtolower(trim((string) $row['status']));
			$status_text = isset($status_labels[$status_key]) ? $status_labels[$status_key] : ucfirst($status_key);
			$tempRow['active_status'] = $status_text;

			$pm_sort = !empty($row['payment_method']) ? strtolower(trim((string) $row['payment_method'])) : ((isset($row['payment_status']) && $row['payment_status'] === 'paid') ? 'online' : 'cod');

			$sortable_items[] = array(
				'row' => $tempRow,
				'sort_val' => $pick_sort_val($sort_key, array(
					'id' => (int) $row['id'],
					'order_date' => !empty($row['created_at']) ? strtotime($row['created_at']) : 0,
					'delivery_boy_name' => strtolower($tempRow['delivery_boy_name']),
					'delivery_boy_mobile' => $tempRow['delivery_boy_mobile'],
					'zone_name' => strtolower($tempRow['zone_name']),
					'delivery_boy_zone_name' => strtolower($tempRow['delivery_boy_zone_name']),
					'delivery_charge' => $del_charge,
					'distance' => $dist_val,
					'final_total' => $final_tot,
					'platform_fee' => $plat_fee,
					'convenience_fee' => $conv_fee,
					'payment_method' => $pm_sort,
					'active_status' => strtolower($status_text),
				)),
			);
		}
	}

	usort($sortable_items, function ($a, $b) use ($order) {
		$va = $a['sort_val'];
		$vb = $b['sort_val'];
		if ($va == $vb) {
			return 0;
		}
		if (is_numeric($va) && is_numeric($vb)) {
			$cmp = ($va < $vb) ? -1 : 1;
		} else {
			$cmp = strcmp((string) $va, (string) $vb);
		}
		return ($order === 'ASC') ? $cmp : -$cmp;
	});

	$total = count($sortable_items);
	$paged_items = array_slice($sortable_items, $offset, $limit);
	$rows = array();
	foreach ($paged_items as $item) {
		$rows[] = $item['row'];
	}

	$bulkData = array();
	$bulkData['total'] = $total;
	$bulkData['rows'] = $rows;

	echo json_encode($bulkData);
}


// data of 'Sales Report' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'sales_products') {

	$rows = array();

	$offset = 0;
	$limit = 1000;

	if (isset($_GET['offset'])) {
		$offset = (int) $_GET['offset'];
	}

	if (isset($_GET['limit'])) {
		$limit = (int) $_GET['limit'];
	}

	// Whitelist sortable fields -> real columns (avoids raw $_GET['sort']
	// being concatenated straight into ORDER BY).
	$sort_map = array(
		'id' => 'o.id',
		'seller_name' => 'COALESCE(NULLIF(se.company_name, ""), se.name)',
		'seller_mobile' => 'se.mobile',
		'user_name' => 'us.name',
		'user_mobile' => 'us.mobile',
		'address' => 'o.address',
		'order_date' => 'o.date_added',
		'zone_name' => 'z.name',
		'final_total' => 'o.final_total',
		'platform_fee' => 'o.platform_fee',
		'convenience_fee' => 'o.convenience_fee',
		'tax_amount' => 'o.tax_amount',
		'payment_method' => 'o.payment_method',
		'active_status' => 'o.active_status',
	);
	$sort_key = isset($_GET['sort']) ? $_GET['sort'] : 'id';
	$sort = isset($sort_map[$sort_key]) ? $sort_map[$sort_key] : 'o.id';

	$order = isset($_GET['order']) ? strtoupper($_GET['order']) : 'DESC';
	if (!in_array($order, array('ASC', 'DESC'))) {
		$order = 'DESC';
	}

	$keyword = !empty($_GET['search']) ? trim($_GET['search']) : "";

	// ================= Payment method filter =================
	// Whitelist approach (same pattern as $sort_map above) so we never
	// concatenate a raw $_GET value straight into SQL. Values match
	// exactly what's stored/displayed for orders.payment_method.
	$valid_payment_methods = array('Cash on Delivery', 'Online Payment', 'Paid to Admin');
	$payment_method_filter = (!empty($_GET['payment_method']) && in_array($_GET['payment_method'], $valid_payment_methods, true))
		? $_GET['payment_method']
		: "";

	// ================= Seller filter =================
	// Only meaningful for non-seller roles; a seller session is already
	// hard-scoped to their own seller_id below.
	$seller_filter_id = !empty($_GET['seller_id']) ? (int) $_GET['seller_id'] : 0;

	// ================= Zone filter =================
	// 0 is a meaningful selection ("orders with no zone recorded"), so it
	// cannot be used as the "no filter" sentinel. Test the raw string
	// first: (int)"abc" is also 0, which would silently turn junk into
	// an unassigned-only report instead of ignoring the filter.
	$zone_filter_raw = isset($_GET['zone_id']) ? trim((string) $_GET['zone_id']) : '';
	$zone_filter_id = -1;
	if ($zone_filter_raw !== '' && ctype_digit($zone_filter_raw)) {
		$zone_filter_id = (int) $zone_filter_raw;
	}

	$is_seller = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller');
	if ($is_seller) {
		if (!empty($_SESSION['seller_id'])) {
			$seller_id = (int) $_SESSION['seller_id'];
		} elseif (!empty($_SESSION['id'])) {
			$seller_id = (int) $_SESSION['id'];
		}
	}

	// ================= Build extra filters once, appended to whichever WHERE branch runs =================
	$extra_filters = "";
	if (!empty($payment_method_filter)) {
		if ($payment_method_filter === 'Cash on Delivery') {
			$extra_filters .= " AND LOWER(o.payment_method) IN ('cod', 'cash on delivery') ";
		} elseif ($payment_method_filter === 'Paid to Admin') {
			$extra_filters .= " AND LOWER(o.payment_method) = 'paid to admin' ";
		} elseif ($payment_method_filter === 'Online Payment') {
			$extra_filters .= " AND LOWER(o.payment_method) NOT IN ('cod', 'cash on delivery', 'paid to admin') ";
		} else {
			$extra_filters .= " AND o.payment_method = '" . $db->escapeString($payment_method_filter) . "' ";
		}
	}
	if (!$is_seller && $seller_filter_id > 0) {
		$extra_filters .= " AND o.seller_id = '" . $seller_filter_id . "' ";
	}
	if (!$is_seller) {
		if ($zone_filter_id === 0) {
			$extra_filters .= " AND o.zone_id IS NULL ";
		} elseif ($zone_filter_id > 0) {
			$extra_filters .= " AND o.zone_id = '" . $zone_filter_id . "' ";
		}
	}

	// Ensure orders.cancelled_by column exists
	static $sales_orders_col_checked = false;
	if (!$sales_orders_col_checked) {
		$db->sql("SHOW COLUMNS FROM `orders` LIKE 'cancelled_by'");
		$has_cb = $db->getResult();
		if (empty($has_cb)) {
			$db->sql("ALTER TABLE `orders` ADD COLUMN `cancelled_by` VARCHAR(50) DEFAULT NULL");
		}
		$sales_orders_col_checked = true;
	}

	// ================= Order status filter =================
	$order_status_raw = isset($_GET['order_status']) ? strtolower(trim($_GET['order_status'])) : '';
	if (!empty($order_status_raw)) {
		if ($order_status_raw === 'delivered' || $order_status_raw === 'completed') {
			$extra_filters .= " AND o.active_status IN ('delivered', 'completed') ";
		} elseif ($order_status_raw === 'cancelled' || $order_status_raw === 'canceled') {
			$extra_filters .= " AND o.active_status IN ('cancelled', 'canceled') ";
		} elseif ($order_status_raw === 'customer_cancelled' || $order_status_raw === 'customer') {
			$extra_filters .= " AND o.active_status IN ('cancelled', 'canceled') AND (o.cancelled_by = 'Customer' OR (o.cancelled_by IS NULL AND o.status NOT LIKE '%processed%')) ";
		} elseif ($order_status_raw === 'seller_cancelled' || $order_status_raw === 'seller') {
			$extra_filters .= " AND o.active_status IN ('cancelled', 'canceled') AND (o.cancelled_by = 'Seller' OR (o.cancelled_by IS NULL AND o.status LIKE '%processed%')) ";
		} elseif ($order_status_raw === 'admin_cancelled' || $order_status_raw === 'admin') {
			$extra_filters .= " AND o.active_status IN ('cancelled', 'canceled') AND o.cancelled_by = 'Admin' ";
		} elseif ($order_status_raw === 'received' || $order_status_raw === 'pending') {
			$extra_filters .= " AND o.active_status IN ('received', 'pending') ";
		} elseif ($order_status_raw === 'processed' || $order_status_raw === 'processing') {
			$extra_filters .= " AND o.active_status IN ('processed', 'processing') ";
		} elseif ($order_status_raw === 'shipped') {
			$extra_filters .= " AND o.active_status = 'shipped' ";
		} elseif ($order_status_raw === 'returned') {
			$extra_filters .= " AND o.active_status = 'returned' ";
		} else {
			$extra_filters .= " AND o.active_status = '" . $db->escapeString($order_status_raw) . "' ";
		}
	}

	// ================= COMMON SELECT / JOIN BLOCK =================

	$select_block = "
            SELECT
                o.id,
                o.status           AS order_status_history,
                o.cancelled_by,
                COALESCE(NULLIF(se.company_name, ''), se.name) AS seller_name,
                se.company_name,
                se.mobile          AS seller_mobile,
                COALESCE(o.seller_commission, se.commission) AS seller_commission,
                COALESCE(NULLIF(o.name, ''), us.name, '-') AS user_name,
                COALESCE(NULLIF(o.mobile, ''), us.mobile, '-') AS user_mobile,
                o.address,
                o.zone_id,
                z.name              AS zone_name,
                o.date_added,
                o.final_total,
                o.platform_fee,
                o.convenience_fee,
                o.tax_amount,
                o.tax_percentage,
                o.payment_method,
                o.active_status,
     
                -- product name + quantity + unit combined into ONE string
                -- per item BEFORE aggregating, so they can never drift apart.
                GROUP_CONCAT(
                    CONCAT(
                        COALESCE(NULLIF(oi.product_name, ''), p.name, '-'),
                        ' (',
                        TRIM(CONCAT(COALESCE(NULLIF(oi.measurement, ''), pv.measurement, ''), ' ', COALESCE(NULLIF(oi.unit, ''), un.short_code, un.name, ''))),
                        ')',
                        ' - x ',
                        COALESCE(oi.quantity, 0)
                    )
                    ORDER BY oi.id SEPARATOR '||'
                ) AS product_details,
     
                -- No DISTINCT here, and same ORDER BY oi.id as above, so this
                -- list stays the same length/order as product_details.
                GROUP_CONCAT(
                    ROUND(COALESCE(NULLIF(oi.vendor_price, ''), NULLIF(pv.vendor_price, ''), oi.price, 0) * COALESCE(oi.quantity, 1), 2)
                    ORDER BY oi.id SEPARATOR '||'
                ) AS vendor_price_list,
     
                GROUP_CONCAT(
                    ROUND(COALESCE(NULLIF(oi.sub_total, 0), (COALESCE(NULLIF(oi.discounted_price, 0), oi.price, pv.discounted_price, 0) * COALESCE(oi.quantity, 1))), 2)
                    ORDER BY oi.id SEPARATOR '||'
                ) AS discounted_price_list,

                GROUP_CONCAT(
                    COALESCE(oi.active_status, 'received')
                    ORDER BY oi.id SEPARATOR '||'
                ) AS item_active_status_list,

                GROUP_CONCAT(
                    COALESCE(oi.sub_total, 0)
                    ORDER BY oi.id SEPARATOR '||'
                ) AS item_subtotal_list
     
            FROM orders o

            LEFT JOIN seller s
                ON s.id = o.seller_id
     
            LEFT JOIN order_items oi
                ON oi.order_id = o.id
     
            LEFT JOIN product_variant pv
                ON pv.id = oi.product_variant_id
     
            LEFT JOIN products p
                ON p.id = pv.product_id
     
            LEFT JOIN unit un
                ON un.id = pv.measurement_unit_id
     
            LEFT JOIN seller se
                ON se.id = o.seller_id
     
            LEFT JOIN users us
                ON us.id = o.user_id

            LEFT JOIN zone z
                ON z.id = o.zone_id
        ";

	// ================= DATE & EXTRA FILTERS =================
	$where = " WHERE (LOWER(o.payment_method) IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') OR o.payment_status=1) ";

	$start_date = !empty($_GET['start_date']) ? trim($_GET['start_date']) : '';
	$end_date = !empty($_GET['end_date']) ? trim($_GET['end_date']) : '';

	if (!empty($start_date) && !empty($end_date)) {
		$where .= " AND DATE(o.date_added) >= '" . $db->escapeString($start_date) . "' AND DATE(o.date_added) <= '" . $db->escapeString($end_date) . "' ";
	} elseif (!empty($start_date)) {
		$where .= " AND DATE(o.date_added) >= '" . $db->escapeString($start_date) . "' ";
	} elseif (!empty($end_date)) {
		$where .= " AND DATE(o.date_added) <= '" . $db->escapeString($end_date) . "' ";
	}

	if (!empty($zone_scope_sql)) {
		$where .= " AND o.`zone_id`" . $zone_scope_sql;
	}

	if ($is_seller) {
		$where .= " AND o.seller_id = '" . (int) $seller_id . "' ";
	}

	if (!empty($keyword)) {
		$kw = $db->escapeString($keyword);
		$where .= "
                AND (
                    o.mobile LIKE '%" . $kw . "%'
                    OR p.name LIKE '%" . $kw . "%'
                    OR us.name LIKE '%" . $kw . "%'
                    OR se.name LIKE '%" . $kw . "%'
                    OR se.company_name LIKE '%" . $kw . "%'
                )
            ";
	}

	$where .= $extra_filters;

	$sql_query = $select_block . $where . "
            GROUP BY o.id
            ORDER BY " . $sort . " " . $order . "
            LIMIT " . $offset . ", " . $limit;

	$db->sql($sql_query);

	$res = $db->getResult();

	if (!is_array($res)) {
		$res = array();
	}

	// Maps o.active_status -> a friendly label. Adjust the left-hand
	// values if your active_status column uses different codes.
	$status_labels = array(
		'pending' => 'Pending',
		'received' => 'Received',
		'processing' => 'Processing',
		'processed' => 'Processed',
		'shipped' => 'Shipped',
		'completed' => 'Delivered',
		'delivered' => 'Delivered',
		'cancelled' => 'Cancelled',
		'canceled' => 'Cancelled',
		'returned' => 'Returned',
	);

	$sales_sys_config = $fn->get_configurations();
	$global_seller_comm = isset($sales_sys_config['seller_commission']) && $sales_sys_config['seller_commission'] !== '' ? floatval($sales_sys_config['seller_commission']) : 0.0;

	// Batch load transactions for all orders on the current page to resolve refund statuses
	$order_ids = array();
	foreach ($res as $r) {
		if (!empty($r['id'])) {
			$order_ids[] = (int) $r['id'];
		}
	}
	$order_txns = array();
	if (!empty($order_ids)) {
		$order_ids_str = implode(',', $order_ids);
		$db->sql("SELECT order_id, type, txn_id, payu_txn_id, amount, status, message, transaction_date FROM transactions WHERE order_id IN ($order_ids_str) ORDER BY id DESC");
		$raw_txns = $db->getResult();
		if (is_array($raw_txns)) {
			foreach ($raw_txns as $t) {
				$oid = (string) $t['order_id'];
				if (!isset($order_txns[$oid])) {
					$order_txns[$oid] = array();
				}
				$order_txns[$oid][] = $t;
			}
		}
	}

	foreach ($res as $row) {

		if (!is_array($row)) {
			continue;
		}

		$tempRow = array();

		$tempRow['id'] = $row['id'];
		$tempRow['user_name'] = !empty($row['user_name']) ? $row['user_name'] : '-';
		$tempRow['user_mobile'] = !empty($row['user_mobile']) ? $row['user_mobile'] : '-';
		$tempRow['address'] = $row['address'];
		// Zone the order was delivered to, i.e. the zone its fees were
		// charged from. NULL on orders placed before zones existed.
		$tempRow['zone_name'] = !empty($row['zone_name']) ? $row['zone_name'] : 'Unassigned';

		// Split the combined strings back into arrays - one bullet per
		// item. Because they were built with the same ORDER BY and no
		// DISTINCT, index N in each array always refers to the same item.
		$tempRow['product_details'] = !empty($row['product_details'])
			? explode('||', $row['product_details'])
			: array('-');

		$tempRow['order_date'] = !empty($row['date_added']) ? date('d-m-Y H:i', strtotime($row['date_added'])) : '-';
		$is_admin_mode_sales = (isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes') || (isset($_SESSION['role']) && in_array($_SESSION['role'], array('admin', 'super admin')));
		$is_restricted_seller_sales = ($is_seller && !$is_admin_mode_sales);
		if ($is_restricted_seller_sales) {
			$vp_items = !empty($row['vendor_price_list']) ? explode('||', $row['vendor_price_list']) : array();
			$order_vendor_total = array_sum(array_map('floatval', $vp_items));
			$tempRow['final_total'] = number_format($order_vendor_total, 2, '.', '');
		} else {
			$tempRow['final_total'] = $row['final_total'];
		}
		// Read from the order instead of a hardcoded 2, so a zone that
		// overrides the platform fee reports what was actually charged.
		$tempRow['platform_fee'] = !empty($row['platform_fee']) ? $row['platform_fee'] : '0';
		$tempRow['convenience_fee'] = !empty($row['convenience_fee']) ? $row['convenience_fee'] : '0';
		$tempRow['tax_amount'] = number_format(!empty($row['tax_amount']) ? floatval($row['tax_amount']) : 0, 2, '.', '');

		// NOTE: payment_method is used as-is (assumed to already be
		// stored/displayed as "Cash on Delivery" / "Online Payment").
		// ucfirst() was removed since it would not correctly reformat
		// a differently-cased or coded raw value (e.g. "cod").
		$tempRow['payment_method'] = $row['payment_method'];

		$status_key = strtolower(trim((string) $row['active_status']));
		$tempRow['active_status'] = isset($status_labels[$status_key])
			? $status_labels[$status_key]
			: ucfirst($status_key);

		// Determine who cancelled the order (e.g. Customer, Seller, Admin)
		$cancelled_by = !empty($row['cancelled_by']) ? trim((string) $row['cancelled_by']) : '';
		if (empty($cancelled_by) && in_array($status_key, array('cancelled', 'canceled'))) {
			if (!empty($row['order_status_history'])) {
				$hist = @json_decode($row['order_status_history'], true);
				if (is_array($hist)) {
					foreach ($hist as $h) {
						if (isset($h[0]) && in_array(strtolower(trim($h[0])), array('cancelled', 'canceled'))) {
							if (!empty($h[2])) {
								$cancelled_by = trim($h[2]);
								break;
							}
						}
					}
					if (empty($cancelled_by)) {
						// If order reached processed/shipped before being cancelled, customers were blocked from cancelling by policy
						$was_processed = false;
						foreach ($hist as $h) {
							if (isset($h[0]) && in_array(strtolower(trim($h[0])), array('processed', 'processing', 'shipped', 'delivered'))) {
								$was_processed = true;
								break;
							}
						}
						$cancelled_by = $was_processed ? 'Seller' : 'Customer';
					}
				}
			}
			if (empty($cancelled_by)) {
				$cancelled_by = 'Customer';
			}
		}
		$tempRow['cancelled_by'] = $cancelled_by;

		// ================= Compute Refund Status per Product Item =================
		$oid = (string) $row['id'];
		$txns = isset($order_txns[$oid]) ? $order_txns[$oid] : array();

		$successful_refund = null;
		$processing_refund = null;
		$failed_refund = null;
		foreach ($txns as $t) {
			$t_type = strtolower(trim((string) $t['type']));
			$t_status = strtolower(trim((string) $t['status']));
			$t_msg = strtolower(trim((string) $t['message']));
			if ($t_type === 'refund') {
				if ($t_status === 'process' || stripos($t_msg, 'processing') !== false) {
					if ($processing_refund === null) {
						$processing_refund = $t;
					}
				} elseif ($t_status === 'success') {
					if ($successful_refund === null) {
						$successful_refund = $t;
					}
				} elseif ($failed_refund === null) {
					$failed_refund = $t;
				}
			}
		}

		$is_order_cancelled = in_array($status_key, array('cancelled', 'canceled'));
		$pm_lower = strtolower(trim((string) $row['payment_method']));
		$is_cod = ($pm_lower === 'cod' || $pm_lower === 'cash on delivery');
		$is_wallet = ($pm_lower === 'wallet');
		$is_paid_to_admin = (strpos($pm_lower, 'paid to admin') !== false || strpos($pm_lower, 'admin') !== false);
		$is_online = (!$is_cod && !$is_wallet && !$is_paid_to_admin);

		$item_details = !empty($row['product_details']) ? explode('||', $row['product_details']) : array('-');
		$item_statuses = !empty($row['item_active_status_list']) ? explode('||', $row['item_active_status_list']) : array();

		$refund_list = array();
		$has_unrefunded_cancel = false;

		for ($i = 0; $i < count($item_details); $i++) {
			$item_status = isset($item_statuses[$i]) ? strtolower(trim((string) $item_statuses[$i])) : $status_key;
			$is_item_cancelled = ($is_order_cancelled || in_array($item_status, array('cancelled', 'canceled')));

			if ($is_item_cancelled) {
				if ($is_cod) {
					$refund_list[] = 'COD (No Refund)';
				} elseif ($is_wallet) {
					$refund_list[] = 'Refunded to Wallet';
				} elseif ($is_paid_to_admin) {
					$refund_list[] = 'Paid to Admin (Manual)';
				} else {
					// Online payment (Razorpay / etc.)
					if ($successful_refund !== null) {
						$ref_amt = (!empty($successful_refund['amount']) && (float) $successful_refund['amount'] > 0)
							? ' (Rs. ' . number_format($successful_refund['amount'], 2) . ')'
							: '';
						$refund_list[] = 'Refunded' . $ref_amt;
					} elseif ($processing_refund !== null) {
						$ref_amt = (!empty($processing_refund['amount']) && (float) $processing_refund['amount'] > 0)
							? ' (Rs. ' . number_format($processing_refund['amount'], 2) . ')'
							: '';
						$refund_list[] = 'Refund Processing' . $ref_amt;
					} elseif ($failed_refund !== null) {
						$refund_list[] = 'Refund Failed';
						$has_unrefunded_cancel = true;
					} else {
						$refund_list[] = 'Not Refunded';
						$has_unrefunded_cancel = true;
					}
				}
			} else {
				$refund_list[] = '-';
			}
		}

		$tempRow['refund_status'] = $refund_list;
		if ($has_unrefunded_cancel && $is_online) {
			$tempRow['can_retry_refund'] = true;
			$tempRow['refund_action'] = '<button type="button" class="btn btn-xs btn-danger btn-retry-refund" data-order-id="' . $row['id'] . '" title="Process / Retry Razorpay Refund for Order #' . $row['id'] . '"><i class="fa fa-refresh"></i> Process Refund</button>';
		} else {
			$tempRow['can_retry_refund'] = false;
			$tempRow['refund_action'] = '';
		}

		// Vendor price, Commission (%) to the seller, Commission amount per product, and what seller received
		$tempRow['vendor_price'] = !empty($row['vendor_price_list'])
			? explode('||', $row['vendor_price_list'])
			: array('0.00');

		$comm_pct = (isset($row['seller_commission']) && $row['seller_commission'] !== '' && floatval($row['seller_commission']) > 0)
			? floatval($row['seller_commission'])
			: $global_seller_comm;

		$vp_list = !empty($row['vendor_price_list']) ? explode('||', $row['vendor_price_list']) : array();
		$seller_received_list = array();
		$commission_amount_list = array();
		$total_comm_amt = 0.0;
		$total_seller_recv = 0.0;

		foreach ($vp_list as $vp_val) {
			$vp_num = floatval($vp_val);
			$comm_for_item = round(($vp_num * $comm_pct) / 100, 2);
			$seller_recv = round($vp_num - $comm_for_item, 2);
			if ($seller_recv < 0) {
				$seller_recv = 0.0;
			}
			$seller_received_list[] = number_format($seller_recv, 2, '.', '');
			$commission_amount_list[] = number_format($comm_for_item, 2, '.', '');
			$total_comm_amt += $comm_for_item;
			$total_seller_recv += $seller_recv;
		}
		if (empty($seller_received_list)) {
			$seller_received_list = array('0.00');
		}
		if (empty($commission_amount_list)) {
			$commission_amount_list = array('0.00');
		}

		$tempRow['commission_percent'] = $comm_pct . '%';
		$tempRow['commission_amount'] = $commission_amount_list;
		$tempRow['seller_received'] = $seller_received_list;
		$tempRow['total_seller_received'] = number_format($total_seller_recv, 2, '.', '');

		if (!$is_seller) {
			$tempRow['seller_name'] = !empty($row['seller_name']) ? $row['seller_name'] : '-';
			$tempRow['seller_mobile'] = !empty($row['seller_mobile']) ? $row['seller_mobile'] : '-';
			$tempRow['discounted_price'] = !empty($row['discounted_price_list'])
				? explode('||', $row['discounted_price_list'])
				: array('0');
		}

		$rows[] = $tempRow;
	}

	$sql_count = "SELECT COUNT(DISTINCT o.id) as total FROM orders o 
                  LEFT JOIN seller se ON se.id = o.seller_id 
                  LEFT JOIN users us ON us.id = o.user_id 
                  LEFT JOIN order_items oi ON oi.order_id = o.id 
                  LEFT JOIN product_variant pv ON pv.id = oi.product_variant_id 
                  LEFT JOIN products p ON p.id = pv.product_id " . $where;
	$db->sql($sql_count);
	$cnt_res = $db->getResult();
	$total_sales_count = (!empty($cnt_res) && isset($cnt_res[0]['total'])) ? (int) $cnt_res[0]['total'] : count($rows);

	$bulkData = array();
	$bulkData['total'] = $total_sales_count;
	$bulkData['rows'] = $rows;

	echo json_encode($bulkData);
}

// 	if(isset($_GET['table']) && $_GET['table'] == 'sales_products'){

//         $rows = array();

//         $offset = 0;
//         $limit = 1000;

//         $sort = 'id';
//         $order = 'DESC';

//         if(isset($_GET['offset'])){
//             $offset = $_GET['offset'];
//         }

//         if(isset($_GET['limit'])){
//             $limit = $_GET['limit'];
//         }

//         if(isset($_GET['sort'])){

//             if($_GET['sort'] == 'id'){
//                 $sort = "o.id";
//             }else{
//                 $sort = $_GET['sort'];
//             }
//         }

//         if (!empty($_GET['search'])) {
//             $keyword = trim($_GET['search']);
//         } else {
//             $keyword = "";
//         }

//         // ================= DATE FILTER =================

//         if(!empty($_GET['start_date']) && !empty($_GET['end_date'])) {

//             $month = $_GET['start_date'];
//             $daysago = $_GET['end_date'];

//             if(empty($keyword)) {

//                 $sql_query = "
//                 SELECT 
//                     o.id,
//                     o.mobile,
//                     o.address,
//                     o.date_added,
//                     o.final_total,
//                     o.payment_method,

//                     GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS product_name,

//                     SUM(oi.quantity) AS qty

//                 FROM orders o

//                 LEFT JOIN order_items oi 
//                     ON oi.order_id = o.id

//                 LEFT JOIN product_variant pv 
//                     ON pv.id = oi.product_variant_id

//                 LEFT JOIN products p 
//                     ON p.id = pv.product_id

//                 WHERE DATE(o.date_added) <= '".$daysago."'
//                 AND DATE(o.date_added) >= '".$month."'
//                 AND o.seller_id = '".$seller_id."'

//                 GROUP BY o.id

//                 ORDER BY ".$sort." DESC

//                 LIMIT ".$offset.", ".$limit;

//             } else {

//                 $sql_query = "
//                 SELECT 
//                     o.id,
//                     o.mobile,
//                     o.address,
//                     o.date_added,
//                     o.final_total,
//                     o.payment_method,

//                     GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS product_name,

//                     SUM(oi.quantity) AS qty

//                 FROM orders o

//                 LEFT JOIN order_items oi 
//                     ON oi.order_id = o.id

//                 LEFT JOIN product_variant pv 
//                     ON pv.id = oi.product_variant_id

//                 LEFT JOIN products p 
//                     ON p.id = pv.product_id

//                 WHERE DATE(o.date_added) <= '".$daysago."'
//                 AND DATE(o.date_added) >= '".$month."'

//                 AND (
//                     o.mobile LIKE '%".$keyword."%'
//                     OR p.name LIKE '%".$keyword."%'
//                 )

//                 AND o.seller_id = '".$seller_id."'

//                 GROUP BY o.id

//                 ORDER BY ".$sort." DESC

//                 LIMIT ".$offset.", ".$limit;
//             }

//         } else {

//             // ================= DEFAULT LAST 1 MONTH =================

//             if(empty($keyword)) {

//                 $sql_query = "
//                 SELECT 
//                     o.id,
//                     o.mobile,
//                     o.address,
//                     o.date_added,
//                     o.final_total,
//                     o.payment_method,

//                     GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS product_name,

//                     SUM(oi.quantity) AS qty

//                 FROM orders o

//                 LEFT JOIN order_items oi 
//                     ON oi.order_id = o.id

//                 LEFT JOIN product_variant pv 
//                     ON pv.id = oi.product_variant_id

//                 LEFT JOIN products p 
//                     ON p.id = pv.product_id

//                 WHERE o.date_added > DATE_SUB(NOW(), INTERVAL 1 MONTH)

//                 AND o.seller_id = '".$seller_id."'

//                 GROUP BY o.id

//                 ORDER BY ".$sort." DESC

//                 LIMIT ".$offset.", ".$limit;

//             } else {

//                 $sql_query = "
//                 SELECT 
//                     o.id,
//                     o.mobile,
//                     o.address,
//                     o.date_added,
//                     o.final_total,
//                     o.payment_method,

//                     GROUP_CONCAT(DISTINCT p.name SEPARATOR ', ') AS product_name,

//                     SUM(oi.quantity) AS qty

//                 FROM orders o

//                 LEFT JOIN order_items oi 
//                     ON oi.order_id = o.id

//                 LEFT JOIN product_variant pv 
//                     ON pv.id = oi.product_variant_id

//                 LEFT JOIN products p 
//                     ON p.id = pv.product_id

//                 WHERE o.date_added > DATE_SUB(NOW(), INTERVAL 1 MONTH)

//                 AND (
//                     o.mobile LIKE '%".$keyword."%'
//                     OR p.name LIKE '%".$keyword."%'
//                 )

//                 AND o.seller_id = '".$seller_id."'

//                 GROUP BY o.id

//                 ORDER BY ".$sort." DESC

//                 LIMIT ".$offset.", ".$limit;
//             }
//         }

//         $db->sql($sql_query);

//         $res = $db->getResult();

//         if(!is_array($res)){
//             $res = array();
//         }

//         foreach($res as $row){

//             if(!is_array($row)){
//                 continue;
//             }

//             $tempRow = array();

//             $tempRow['id'] = $row['id'];

//             $tempRow['mobile'] = $row['mobile'];

//             $tempRow['address'] = $row['address'];

//             $tempRow['product_name'] = !empty($row['product_name']) 
//                 ? $row['product_name'] 
//                 : '-';

//             $tempRow['qty'] = !empty($row['qty']) 
//                 ? $row['qty'] 
//                 : '0';

//             $tempRow['order_date'] = $row['date_added'];

//             $tempRow['final_total'] = $row['final_total'];

//             $tempRow['payment_method'] = ucfirst($row['payment_method']);

//             $rows[] = $tempRow;
//         }

//         $bulkData = array();

//         $bulkData['total'] = count($rows);

//         $bulkData['rows'] = $rows;

//         echo json_encode($bulkData);
//     }

//     if(isset($_GET['table']) && $_GET['table'] == 'sales_products'){

//         //print_r($_GET);

//         $rows = array();

// 		$offset = 0; $limit = 1000;

// 		$sort = 'id'; $order = 'ASC';

// 		$where = '';

// 		if(isset($_GET['offset']))
// 			$offset = $_GET['offset'];

// 		if(isset($_GET['limit']))
// 			$limit = $_GET['limit'];

// 		if(isset($_GET['sort']))
// 		if($_GET['sort']=='id'){
// 		    $sort="id";
// 		}else{
// 			$sort = $_GET['sort'];
// 		}


// 		if(!empty($_GET) && !empty($_GET['start_date']) && !empty($_GET['end_date'])) {

//             $month =  $_GET['start_date'];

//             $daysago = $_GET['end_date'];

//             if (!empty($_GET['search'])) {

//                 $keyword = $_GET['search'];

//             } else {

//                 $keyword = "";

//             }

//             if(empty($keyword)) {

//                 $sql_query = "SELECT id, mobile,address,date_added,final_total,payment_method FROM orders WHERE DATE(date_added) < '" . $daysago . "' and DATE(date_added) > '" . $month . "' and seller_id = '".$seller_id."' ORDER BY id DESC ";


//             } else {

//               $sql_query = "SELECT id, mobile, address,date_added,final_total,payment_method  FROM orders WHERE DATE(date_added) < '" . $daysago . "' and DATE(date_added) > '" . $month . "'  AND  mobile LIKE '%".$keyword."%'  AND seller_id = '".$seller_id."'  ORDER BY id DESC ";


//             }

//             $db->sql($sql_query);

//             $res=$db->getResult();

//             //echo $sql_query; die;

//             //print_r($res);


// 		}else{

// 		     if (!empty($_GET['search'])) {
//                 $keyword = $_GET['search'];
//             } else {
//                 $keyword = "";
//             }

//             if (empty($keyword)) {

//                 $sql_query = "SELECT id, mobile,address,date_added,final_total,payment_method FROM orders WHERE date_added > DATE_SUB(NOW(), INTERVAL 1 MONTH)  AND seller_id = '".$seller_id."' ORDER BY id DESC";


//             } else {

//                 $sql_query = "SELECT id, mobile,address,date_added,final_total,payment_method FROM orders WHERE date_added > DATE_SUB(NOW(), INTERVAL 1 MONTH)  AND mobile LIKE '%".$keyword."%'  AND seller_id = '".$seller_id."' ORDER BY id DESC";
//             }


//             $db->sql($sql_query);

//             $res=$db->getResult();

// 		}

// 		foreach($res as $row){

// 			$tempRow['id'] = $row['id'];
// 			$tempRow['mobile'] = $row['mobile'];
// 			$tempRow['address'] = $row['address'];
// 			$tempRow['order_date'] = $row['date_added'];
// 			$tempRow['final_total'] = $row['final_total'];
// 			$tempRow['payment_method'] = ucfirst($row['payment_method']);

// 		    $rows[] = $tempRow;
// 		}

// 		$bulkData['total'] = count($rows);

// 		$bulkData['rows'] = $rows;

// 		print_r(json_encode($bulkData));
// 	}


// data of 'Sales Report' table goes here

//     if(isset($_GET['table']) && $_GET['table'] == 'sales_products'){

//         //print_r($_GET);

//         $rows = array();

// 		$offset = 0; $limit = 1000;

// 		$sort = 'id'; $order = 'ASC';

// 		$where = '';

// 		if(isset($_GET['offset']))
// 			$offset = $_GET['offset'];

// 		if(isset($_GET['limit']))
// 			$limit = $_GET['limit'];

// 		if(isset($_GET['sort']))
// 		if($_GET['sort']=='id'){
// 		    $sort="id";
// 		}else{
// 			$sort = $_GET['sort'];
// 		}


// 		if(!empty($_GET) && !empty($_GET['start_date']) && !empty($_GET['end_date'])) {

//             $month =  $_GET['start_date'];

//             $daysago = $_GET['end_date'];

//             if (!empty($_GET['search'])) {

//                 $keyword = $_GET['search'];

//             } else {

//                 $keyword = "";

//             }

//             if(empty($keyword)) {

//                 $sql_query = "SELECT id, mobile,address,date_added,final_total,payment_method FROM orders WHERE DATE(date_added) < '" . $daysago . "' and DATE(date_added) > '" . $month . "' ORDER BY id DESC ";


//             } else {

//               $sql_query = "SELECT id, mobile, address,date_added,final_total,payment_method  FROM orders WHERE DATE(date_added) < '" . $daysago . "' and DATE(date_added) > '" . $month . "'  AND  mobile LIKE '%".$keyword."%'   ORDER BY id DESC ";


//             }

//             $db->sql($sql_query);

//             $res=$db->getResult();

//             //echo $sql_query; die;

//             //print_r($res);


// 		}else{

// 		     if (!empty($_GET['search'])) {
//                 $keyword = $_GET['search'];
//             } else {
//                 $keyword = "";
//             }

//             if (empty($keyword)) {

//                 $sql_query = "SELECT id, mobile,address,date_added,final_total,payment_method FROM orders WHERE date_added > DATE_SUB(NOW(), INTERVAL 1 MONTH) ORDER BY id DESC";


//             } else {

//                 $sql_query = "SELECT id, mobile,address,date_added,final_total,payment_method FROM orders WHERE date_added > DATE_SUB(NOW(), INTERVAL 1 MONTH)  AND mobile LIKE '%".$keyword."%' ORDER BY id DESC";
//             }


//             $db->sql($sql_query);

//             $res=$db->getResult();

// 		}

// 		foreach($res as $row){

// 			$tempRow['id'] = $row['id'];
// 			$tempRow['mobile'] = $row['mobile'];
// 			$tempRow['address'] = $row['address'];
// 			$tempRow['order_date'] = $row['date_added'];
// 			$tempRow['final_total'] = $row['final_total'];
// 			$tempRow['payment_method'] = ucfirst($row['payment_method']);

// 		    $rows[] = $tempRow;
// 		}

// 		$bulkData['total'] = count($rows);

// 		$bulkData['rows'] = $rows;

// 		print_r(json_encode($bulkData));
// 	}


// data of 'Invoice Report' table goes here

if (isset($_GET['table']) && $_GET['table'] == 'invoice_report') {

	//print_r($_GET);

	$rows = array();

	$offset = 0;
	$limit = 1000;

	$sort = 'id';
	$order = 'ASC';

	$where = '';

	if (isset($_GET['offset']))
		$offset = $_GET['offset'];

	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		if ($_GET['sort'] == 'id') {
			$sort = "id";
		} else {
			$sort = $_GET['sort'];
		}


	if (!empty($_GET) && !empty($_GET['start_date']) && !empty($_GET['end_date'])) {

		$month = $_GET['start_date'];

		$daysago = $_GET['end_date'];

		if (!empty($_GET['search'])) {

			$keyword = $_GET['search'];

		} else {

			$keyword = "";

		}

		if (empty($keyword)) {

			$sql_query = "SELECT id, invoice_date,order_id, name, address, order_date, phone_number, order_list, email, discount, total_sale,shipping_charge, payment 
				FROM invoice WHERE DATE(invoice_date) <= '" . $daysago . "' and DATE(invoice_date) >= '" . $month . "' ORDER BY id DESC ";


		} else {

			$sql_query = "SELECT id, invoice_date,order_id, name, address, order_date, phone_number, order_list, email, discount, total_sale,shipping_charge, payment 
				FROM invoice WHERE DATE(invoice_date) <= '" . $daysago . "' and DATE(invoice_date) >= '" . $month . "'  AND  name LIKE '%" . $keyword . "%'   ORDER BY id DESC ";


		}

		$db->sql($sql_query);

		$res = $db->getResult();

		// echo $sql_query; die;

		//print_r($res);


	} else {

		if (!empty($_GET['search'])) {
			$keyword = $_GET['search'];
		} else {
			$keyword = "";
		}

		if (empty($keyword)) {

			$sql_query = "SELECT id, invoice_date,order_id, name, address, order_date, phone_number, order_list, email, discount, total_sale,shipping_charge, payment 
				FROM invoice WHERE invoice_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH) ORDER BY id DESC";


		} else {

			$sql_query = "SELECT id, invoice_date,order_id, name, address, order_date, phone_number, order_list, email, discount, total_sale,shipping_charge, payment 
				FROM invoice WHERE invoice_date >= DATE_SUB(NOW(), INTERVAL 1 MONTH)  AND name LIKE '%" . $keyword . "%' ORDER BY id DESC";
		}


		$db->sql($sql_query);

		$res = $db->getResult();

	}

	foreach ($res as $row) {

		$tempRow['id'] = $row['id'];
		$tempRow['invoice_date'] = $row['invoice_date'];
		$tempRow['order_id'] = $row['order_id'];
		$tempRow['name'] = ucfirst($row['name']);
		$tempRow['address'] = $row['address'];
		$tempRow['order_date'] = $row['order_date'];
		$tempRow['email'] = $row['email'];
		$tempRow['total_amount'] = $row['total_sale'];
		$tempRow['action'] = "<a href='order-detail.php?id=" . $row['order_id'] . "'><i class='fa fa-eye'></i>View Order</a>
	                        <br><a href='invoice.php?id=" . $row['order_id'] . "'><i class='fa fa-eye'></i>View Invoice</a>";
		$rows[] = $tempRow;
	}

	$bulkData['total'] = count($rows);

	$bulkData['rows'] = $rows;

	print_r(json_encode($bulkData));
}

// data of 'Customers Report' table goes here

if (isset($_GET['table']) && $_GET['table'] == 'customers_report') {

	//print_r($_GET);

	$rows = array();

	$offset = 0;
	$limit = 1000;

	$sort = 'id';
	$order = 'ASC';

	$where = '';

	if (isset($_GET['offset']))
		$offset = $_GET['offset'];

	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		if ($_GET['sort'] == 'id') {
			$sort = "id";
		} else {
			$sort = $_GET['sort'];
		}


	if (!empty($_GET) && !empty($_GET['start_date']) && !empty($_GET['end_date'])) {

		$month = $_GET['start_date'];

		$daysago = $_GET['end_date'];

		if (!empty($_GET['search'])) {

			$keyword = $_GET['search'];

		} else {

			$keyword = "";

		}

		if (empty($keyword)) {

			$sql_query = "SELECT
    	users.`name`, 
    	users.email, 
    	users.id, 
    	users.country_code, 
    	users.mobile, 
    	COUNT(orders.id) AS orders_count,
    	SUM(orders.final_total) as amount
    FROM
    	users
    	INNER JOIN
    	orders
    	ON 
    		users.id = orders.user_id
    		WHERE orders.date_added < '" . $daysago . "' and orders.date_added > '" . $month . "' and orders.seller_id = '" . $seller_id . "' GROUP BY orders.user_id
    		ORDER BY orders_count DESC";


		} else {

			$sql_query = "SELECT
    	users.`name`, 
    	users.email, 
    	users.id, 
    	users.country_code, 
    	users.mobile, 
    	COUNT(orders.id) AS orders_count,
    	SUM(orders.final_total) as amount
    FROM
    	users
    	INNER JOIN
    	orders
    	ON 
    		users.id = orders.user_id
    		WHERE orders.date_added < '" . $daysago . "' and orders.date_added > '" . $month . "' AND  name LIKE '%" . $keyword . "%'  AND orders.seller_id = '" . $seller_id . "' GROUP BY orders.user_id
    		ORDER BY orders_count DESC";


		}

		$db->sql($sql_query);

		$res = $db->getResult();

		// echo $sql_query; die;

		//print_r($res);


	} else {

		if (!empty($_GET['search'])) {
			$keyword = $_GET['search'];
		} else {
			$keyword = "";
		}

		if (empty($keyword)) {

			$sql_query = "SELECT
	users.`name`, 
	users.email, 
	users.id, 
	users.country_code, 
	users.mobile, 
	COUNT(orders.id) AS orders_count,
	SUM(orders.final_total) as amount
FROM
	users
	INNER JOIN
	orders
	ON 
		users.id = orders.user_id
		WHERE  orders.seller_id = '" . $seller_id . "'
		GROUP BY orders.user_id
		ORDER BY orders_count DESC";


		} else {

			$sql_query = "SELECT
	users.`name`, 
	users.email, 
	users.id, 
	users.country_code, 
	users.mobile, 
	COUNT(orders.id) AS orders_count,
	SUM(orders.final_total) as amount
FROM
	users
	INNER JOIN
	orders
	ON 
		users.id = orders.user_id
		WHERE name LIKE '%" . $keyword . "%'  AND orders.seller_id = '" . $seller_id . "'
		GROUP BY orders.user_id
		ORDER BY orders_count DESC";
		}


		$db->sql($sql_query);

		$res = $db->getResult();

	}

	foreach ($res as $row) {

		$tempRow['name'] = $row['name'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['email'] = $row['email'];
		$tempRow['orders_count'] = ucfirst($row['orders_count']);
		$tempRow['amount'] = number_format($row['amount'], 2);
		$tempRow['order_date'] = $row['order_date'];
		$tempRow['action'] = "<a class='btn btn-xs' href='get-orders-by-user.php?id=" . $row['id'] . "'> Last 3 Months Orders</a>";
		$rows[] = $tempRow;
	}

	$bulkData['total'] = count($rows);

	$bulkData['rows'] = $rows;

	print_r(json_encode($bulkData));
}

// data of 'Products Report' table goes here
// data of 'LOYALTY POINTS' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'loyalty') {

	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR `email` like '%" . $search . "%' OR `mobile` like '%" . $search . "%' OR `city` like '%" . $search . "%' OR `area` like '%" . $search . "%' OR `street` like '%" . $search . "%' OR `status` like '%" . $search . "%' OR `created_at` like '%" . $search . "%'";
	}
	if (isset($_GET['filter_order_status']) && $_GET['filter_order_status'] != '') {
		$filter_order = $_GET['filter_order'];
		if (isset($_GET['search']) AND $_GET['search'] != '')
			$where .= ' and active_status=' . $filter_order;
		else
			$where = ' where active_status=' . $filter_order;
	}

	$sql = "SELECT COUNT(*) as total FROM `users` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT *,(SELECT name FROM area a WHERE a.id=u.area) as area_name,(SELECT name FROM city c WHERE c.id=u.city) as city_name FROM `users` u " . $where . " ORDER BY `" . $sort . "` " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	// 		print_r($res);

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = ' <a href="view-loyaltypoints.php?id=' . $row['id'] . '"><i class="fa fa-view"></i>View</a>';
		$sql = "SELECT count(orders.id),sum(orders.final_total) FROM `orders` where user_id=" . $row['id'];
		$db->sql($sql);
		$res = $db->getResult();
		// 		print_r($res);
		$total_order_amount = "";
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['email'] = $row['email'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['balance'] = $row['balance'];
		$tempRow['referral_code'] = $row['referral_code'];
		$tempRow['friends_code'] = !empty($row['friends_code']) ? $row['friends_code'] : '-';
		$tempRow['city_id'] = $row['city'];
		$tempRow['city'] = $row['city_name'];
		$tempRow['area_id'] = $row['area'];
		$tempRow['area'] = $row['area_name'];
		$tempRow['street'] = $row['street'];
		$tempRow['apikey'] = $row['apikey'];
		$tempRow['status'] = $row['status'];
		$tempRow['Totalorder'] = $res[0]['count(orders.id)'];
		$tempRow['Totalorderamount'] = $res[0]['sum(orders.final_total)'];
		$tempRow['total_earned'] = $row['earned_loyalty_points'];
		$tempRow['total_redeem'] = $row['redeem_loyalty_points'];
		$tempRow['balance_points'] = $row['balance_loyalty_points'];
		$tempRow['created_at'] = $row['created_at'];
		$tempRow['operate'] = $operate;
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

// data of 'Each Order LOYALTY POINTS' table goes here
if (isset($_GET['table']) && $_GET['table'] == 'viewloyalty') {

	// 		print_r($_GET['id']);
	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where `id` like '%" . $search . "%' OR `name` like '%" . $search . "%' OR `email` like '%" . $search . "%' OR `mobile` like '%" . $search . "%' OR `city` like '%" . $search . "%' OR `area` like '%" . $search . "%' OR `street` like '%" . $search . "%' OR `status` like '%" . $search . "%' OR `created_at` like '%" . $search . "%'";
	}
	if (isset($_GET['filter_order_status']) && $_GET['filter_order_status'] != '') {
		$filter_order = $_GET['filter_order'];
		if (isset($_GET['search']) AND $_GET['search'] != '')
			$where .= ' and active_status=' . $filter_order;
		else
			$where = ' where active_status=' . $filter_order;
	}

	$sql = "SELECT COUNT(*) as total FROM `users` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	// print_r($res);
	foreach ($res as $row)
		$total = $row['total'];

	$sql = "SELECT *,(SELECT name FROM area a WHERE a.id=u.area) as area_name,(SELECT name FROM city c WHERE c.id=u.city) as city_name FROM `users` u " . $where . " ORDER BY `" . $sort . "` " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();
	// 		print_r($res);

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	foreach ($res as $row) {
		$operate = ' <a href="view-loyaltypoints.php?id=' . $row['id'] . '"><i class="fa fa-view"></i>View</a>';
		$sql = "SELECT count(orders.id),sum(orders.final_total) FROM `orders` where user_id=" . $row['id'];
		$db->sql($sql);
		$res = $db->getResult();
		// 		print_r($res);
		$total_order_amount = "";
		$tempRow['id'] = $row['id'];
		$tempRow['name'] = $row['name'];
		$tempRow['email'] = $row['email'];
		$tempRow['mobile'] = $row['mobile'];
		$tempRow['balance'] = $row['balance'];
		$tempRow['referral_code'] = $row['referral_code'];
		$tempRow['friends_code'] = !empty($row['friends_code']) ? $row['friends_code'] : '-';
		$tempRow['city_id'] = $row['city'];
		$tempRow['city'] = $row['city_name'];
		$tempRow['area_id'] = $row['area'];
		$tempRow['area'] = $row['area_name'];
		$tempRow['street'] = $row['street'];
		$tempRow['apikey'] = $row['apikey'];
		$tempRow['status'] = $row['status'];
		$tempRow['Totalorder'] = $res[0]['count(orders.id)'];
		$tempRow['Totalorderamount'] = $res[0]['sum(orders.final_total)'];
		$tempRow['total_earned'] = $row['earned_loyalty_points'];
		$tempRow['total_redeem'] = $row['redeem_loyalty_points'];
		$tempRow['balance_points'] = $row['balance_loyalty_points'];
		$tempRow['created_at'] = $row['created_at'];
		$tempRow['operate'] = $_GET['id'];
		$rows[] = $tempRow;
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}
if (isset($_GET['table']) && $_GET['table'] == 'products_report') {

	//print_r($_GET);

	$rows = array();



	$sort = 'id';
	$order = 'ASC';

	$where = '';

	if (isset($_GET['limit'])) {
		$limit = $_GET['limit'];
	} else {
		$limit = 0;
	}


	if (isset($_GET['offset'])) {
		$offset = $_GET['offset'];
	} else {
		$offset = 1000;
	}

	if (isset($_GET['sort']))
		if ($_GET['sort'] == 'id') {
			$sort = "id";
		} else {
			$sort = $_GET['sort'];
		}


	if (!empty($_GET) && !empty($_GET['start_date']) && !empty($_GET['end_date'])) {

		$month = $_GET['start_date'];

		$daysago = $_GET['end_date'];

		if (!empty($_GET['search'])) {

			$keyword = $_GET['search'];

		} else {

			$keyword = "";

		}

		if (empty($keyword)) {

			$sql_query = "SELECT
	p.name,
	v.product_id,
	sum(oi.quantity) AS qty,
	v.measurement,
	count(o.id) AS order_count,
	p.NAME AS pname,(
	SELECT
		short_code 
	FROM
		unit un 
	WHERE
		un.id = v.measurement_unit_id 
	) AS mesurement_unit_name 
FROM
	`order_items` oi
	JOIN orders o ON o.id = oi.order_id
	JOIN product_variant v ON oi.product_variant_id = v.id
	JOIN products p ON p.id = v.product_id
	WHERE oi.active_status!='cancelled' AND oi.date_added< '" . $daysago . "' and oi.date_added > '" . $month . "'  and o.seller_id = '" . $seller_id . "'	GROUP BY v.id
	ORDER BY qty DESC
                LIMIT " . $limit . ", " . $offset;


		} else {

			$sql_query = "SELECT
	p.name,
	v.product_id,
	sum(oi.quantity) AS qty,
	v.measurement,
	count(o.id) AS order_count,
	p.NAME AS pname,(
	SELECT
		short_code 
	FROM
		unit un 
	WHERE
		un.id = v.measurement_unit_id 
	) AS mesurement_unit_name 
FROM
	`order_items` oi
	JOIN orders o ON o.id = oi.order_id
	JOIN product_variant v ON oi.product_variant_id = v.id
	JOIN products p ON p.id = v.product_id
	WHERE oi.active_status!='cancelled' AND oi.date_added< '" . $daysago . "' and oi.date_added > '" . $month . "' AND  p.name LIKE '%" . $keyword . "%'  AND o.seller_id = '" . $seller_id . "' GROUP BY v.id
	ORDER BY qty DESC
                LIMIT " . $limit . ", " . $offset;


		}

		$db->sql($sql_query);

		$res = $db->getResult();

		// echo $sql_query; die;

		//print_r($res);


	} else {

		if (!empty($_GET['search'])) {
			$keyword = $_GET['search'];
		} else {
			$keyword = "";
		}

		if (empty($keyword)) {

			$sql_query = "SELECT
	p.name,
	v.product_id,
	sum(oi.quantity) AS qty,
	v.measurement,
	count(o.id) AS order_count,
	p.NAME AS pname,(
	SELECT
		short_code 
	FROM
		unit un 
	WHERE
		un.id = v.measurement_unit_id 
	) AS mesurement_unit_name 
FROM
	`order_items` oi
	JOIN orders o ON o.id = oi.order_id
	JOIN product_variant v ON oi.product_variant_id = v.id
	JOIN products p ON p.id = v.product_id
	WHERE oi.active_status!='cancelled'  AND o.seller_id = '" . $seller_id . "' GROUP BY v.id
	ORDER BY qty DESC
                LIMIT " . $limit . ", " . $offset;


		} else {

			$sql_query = "SELECT
	p.name,
	v.product_id,
	sum(oi.quantity) AS qty,
	v.measurement,
	count(o.id) AS order_count,
	p.NAME AS pname,(
	SELECT
		short_code 
	FROM
		unit un 
	WHERE
		un.id = v.measurement_unit_id 
	) AS mesurement_unit_name 
FROM
	`order_items` oi
	JOIN orders o ON o.id = oi.order_id
	JOIN product_variant v ON oi.product_variant_id = v.id
	JOIN products p ON p.id = v.product_id
	WHERE oi.active_status!='cancelled' AND  p.name LIKE '%" . $keyword . "%'  AND o.seller_id = '" . $seller_id . "' GROUP BY v.id
	ORDER BY qty DESC
                LIMIT " . $limit . ", " . $offset;
		}
		//  print_r($sql_query);

		$db->sql($sql_query);

		$res = $db->getResult();

	}

	foreach ($res as $row) {

		$tempRow['name'] = $row['name'];
		$tempRow['unit'] = $row['measurement'] . " " . $row['mesurement_unit_name'];
		$tempRow['qty'] = $row['qty'];
		$tempRow['orders_count'] = $row['order_count'];
		$rows[] = $tempRow;
	}

	$bulkData['total'] = count($rows);

	$bulkData['rows'] = $rows;

	print_r(json_encode($bulkData));
}

if (isset($_GET['table']) && $_GET['table'] == 'zone') {
	$offset = 0;
	$limit = 10;
	$sort = 'id';
	$order = 'DESC';
	$where = '';
	if (isset($_GET['offset']))
		$offset = $_GET['offset'];
	if (isset($_GET['limit']))
		$limit = $_GET['limit'];

	if (isset($_GET['sort']))
		$sort = $_GET['sort'];
	if (isset($_GET['order']))
		$order = $_GET['order'];

	if (isset($_GET['search'])) {
		$search = $_GET['search'];
		$where = " Where (`id` like '%" . $search . "%' OR `name` like '%" . $search . "%')";
	}
	if (!empty($zone_scope_sql)) {
		if (empty($where)) {
			$where = " Where `id`" . $zone_scope_sql;
		} else {
			$where .= " AND `id`" . $zone_scope_sql;
		}
	}

	$sql = "SELECT COUNT(*) as total FROM `zone` " . $where;
	$db->sql($sql);
	$res = $db->getResult();
	$total = (isset($res) && count($res) > 0) ? $res[0]['total'] : 0;

	$sql = "SELECT * FROM `zone` " . $where . " ORDER BY " . $sort . " " . $order . " LIMIT " . $offset . ", " . $limit;
	$db->sql($sql);
	$res = $db->getResult();

	$bulkData = array();
	$bulkData['total'] = $total;
	$rows = array();
	$tempRow = array();

	if (is_array($res)) {
		foreach ($res as $row) {
			if (isset($_GET['source']) && $_GET['source'] == 'zone_settings') {
				$operate = ' <a href="javascript:void(0)" class="btn-xs btn-info" onclick="editZoneSettings(' . (int) $row['id'] . ')"><i class="fa fa-edit"></i>Edit Settings</a>';
			} else {
				$operate = ' <a href="edit-zone.php?id=' . $row['id'] . '"><i class="fa fa-edit"></i>Edit</a>';
				$operate .= ' <a class="btn-xs btn-danger" href="javascript:void(0)" onclick="if(confirm(\'Are you sure you want to delete this zone?\')){ $.get(\'public/db-operation.php?delete_zone=1&id=' . $row['id'] . '\', function(data){ if(data==0){ $(\'#zones\').bootstrapTable(\'refresh\'); } else { alert(\'Failed to delete zone\'); } }); }"><i class="fa fa-trash-o"></i>Delete</a>';
			}

			$tempRow['id'] = $row['id'];
			$tempRow['name'] = $row['name'];
			$poly = @json_decode($row['polygon'], true);
			$tempRow['no_of_points'] = is_array($poly) ? count($poly) : 0;

			if ($row['status'] == 1) {
				$tempRow['status'] = '<span class="label label-success">Enabled</span>';
			} else {
				$tempRow['status'] = '<span class="label label-danger">Disabled</span>';
			}
			if (!empty($row['announcement_text']) && trim($row['announcement_text']) !== '') {
				$tempRow['announcement'] = ($row['announcement_enabled'] == 1)
					? '<span class="label label-success">Enabled</span>'
					: '<span class="label label-default">Text set (off)</span>';
				$tempRow['auto_weather'] = ($row['announcement_auto_weather'] == 1)
					? '<span class="label label-info">On</span>'
					: '<span class="label label-default">Off</span>';
			} else {
				$tempRow['announcement'] = '<span class="label label-default">Not set</span>';
				$tempRow['auto_weather'] = '<span class="label label-default">Off</span>';
			}
			if ($row['platform_fee'] === null || $row['platform_fee'] === '') {
				$tempRow['platform_fee'] = '<span class="label label-default">Global</span>';
			} else {
				$tempRow['platform_fee'] = '<span class="label label-info">&#8377;' . number_format((float) $row['platform_fee'], 2) . '</span>';
			}
			if ($row['convenience_fee'] === null || $row['convenience_fee'] === '') {
				$tempRow['convenience_fee'] = '<span class="label label-default">Global</span>';
			} else {
				$tempRow['convenience_fee'] = '<span class="label label-info">' . rtrim(rtrim(number_format((float) $row['convenience_fee'], 2), '0'), '.') . '%</span>';
			}
			$nearby_radius = isset($row['nearby_radius_km']) ? $row['nearby_radius_km'] : null;
			if ($nearby_radius === null || $nearby_radius === '') {
				$tempRow['nearby_radius'] = '<span class="label label-default">Global</span>';
			} else {
				$tempRow['nearby_radius'] = '<span class="label label-info">' . rtrim(rtrim(number_format((float) $nearby_radius, 2), '0'), '.') . ' km</span>';
			}
			// Daily service window: shown to customers as the "we are closed"
			// popup when the current time is outside it.
			$svc_open = isset($row['service_open_time']) ? $row['service_open_time'] : null;
			$svc_close = isset($row['service_close_time']) ? $row['service_close_time'] : null;
			if ($svc_open === null || $svc_open === '' || $svc_close === null || $svc_close === '') {
				$tempRow['service_time'] = '<span class="label label-default">Not set</span>';
			} else {
				$tempRow['service_time'] = '<span class="label label-info">' . substr($svc_open, 0, 5) . ' - ' . substr($svc_close, 0, 5) . '</span>';
			}
			$tempRow['operate'] = $operate;
			// Raw values used to prefill the zone settings edit modal.
			$tempRow['zone_platform_fee'] = ($row['platform_fee'] === null || $row['platform_fee'] === '') ? '' : $row['platform_fee'];
			$tempRow['zone_convenience_fee'] = ($row['convenience_fee'] === null || $row['convenience_fee'] === '') ? '' : $row['convenience_fee'];
			$tempRow['zone_nearby_radius_km'] = ($nearby_radius === null || $nearby_radius === '') ? '' : $nearby_radius;
			$tempRow['zone_announcement_text'] = $row['announcement_text'] === null ? '' : $row['announcement_text'];
			$tempRow['zone_announcement_enabled'] = (int) $row['announcement_enabled'];
			$tempRow['zone_announcement_auto_weather'] = (int) $row['announcement_auto_weather'];
			$tempRow['zone_service_open_time'] = ($svc_open === null || $svc_open === '') ? '' : substr($svc_open, 0, 5);
			$tempRow['zone_service_close_time'] = ($svc_close === null || $svc_close === '') ? '' : substr($svc_close, 0, 5);
			$rows[] = $tempRow;
		}
	}
	$bulkData['rows'] = $rows;
	print_r(json_encode($bulkData));
}

$db->disconnect();
?>