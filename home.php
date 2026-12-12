<?php 
$page="Home";
include"header.php";

$is_seller = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller');
$is_admin_mode = (isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes') || (isset($_SESSION['role']) && in_array($_SESSION['role'], array('admin', 'super admin')));
$is_restricted_seller = ($is_seller && !$is_admin_mode);

/* ---------- Zone filter + zone wise data ---------- */
$my_zone_scope = $fn->get_zone_scope($_SESSION['id']);
$selected_zone = (!$is_seller && isset($_GET['zone_id'])) ? (int)$_GET['zone_id'] : 0;
if(!empty($my_zone_scope) && !in_array($selected_zone, $my_zone_scope)){
    $selected_zone = 0;
}
$scope_sql = !empty($my_zone_scope) ? " IN (".implode(',',$my_zone_scope).")" : "";
if($selected_zone > 0){
    $zone_where = " AND zone_id='".$selected_zone."'";
} else if(!empty($my_zone_scope)){
    $zone_where = " AND zone_id".$scope_sql;
} else {
    $zone_where = "";
}

$zones_list = array();
$zone_orders = array();
$zone_sellers = array();
$zone_boys = array();
$zone_parcels = array();
$zone_shipping = array();
$zone_passenger = array();

if(!$is_seller){
	$db->sql("SELECT id, name, status FROM zone ORDER BY name ASC");
	$zones_list = $db->getResult();
	if(empty($zones_list)) $zones_list = array();
	if(!empty($my_zone_scope)){
	    $zones_list = array_values(array_filter($zones_list, function($z) use ($my_zone_scope){ return in_array((int)$z['id'], $my_zone_scope); }));
	}

	/* Orders aggregated per zone */
	$sql_zone_orders = "SELECT zone_id, COUNT(*) AS total_orders,
			SUM(active_status='delivered') AS delivered_orders,
			SUM(active_status='cancelled') AS cancelled_orders,
			SUM(CASE WHEN active_status='delivered' THEN final_total ELSE 0 END) AS sales
			FROM orders WHERE 1=1 ".$zone_where." GROUP BY zone_id";
	$db->sql($sql_zone_orders);
	$res_zone_orders = $db->getResult();
	if($res_zone_orders){
		foreach($res_zone_orders as $row){
			$zone_orders[$row['zone_id']] = $row;
		}
	}

	/* Sellers aggregated per zone */
	$sql_zone_sellers = "SELECT zone_id, COUNT(*) AS total_sellers FROM seller WHERE 1=1 ".$zone_where." GROUP BY zone_id";
	$db->sql($sql_zone_sellers);
	$res_zone_sellers = $db->getResult();
	if($res_zone_sellers){
		foreach($res_zone_sellers as $row){
			$zone_sellers[$row['zone_id']] = $row['total_sellers'];
		}
	}

	/* Delivery boys aggregated per zone */
	$sql_zone_dbs = "SELECT zone_id, COUNT(*) AS total_dbs FROM delivery_boys WHERE 1=1 ".$zone_where." GROUP BY zone_id";
	$db->sql($sql_zone_dbs);
	$res_zone_dbs = $db->getResult();
	if($res_zone_dbs){
		foreach($res_zone_dbs as $row){
			$zone_boys[$row['zone_id']] = $row['total_dbs'];
		}
	}

	/* Parcel, Shipping and Passenger requests aggregated per zone */
	$sql_zone_services = "SELECT zone_id, 
			SUM(CASE WHEN (service_type = 'parcel' OR service_type IS NULL OR service_type = '') THEN 1 ELSE 0 END) AS total_parcels,
			SUM(CASE WHEN service_type = 'shipping' THEN 1 ELSE 0 END) AS total_shipping,
			SUM(CASE WHEN service_type = 'passenger' THEN 1 ELSE 0 END) AS total_passenger
			FROM parcel_requests WHERE 1=1 ".$zone_where." GROUP BY zone_id";
	$db->sql($sql_zone_services);
	$res_zone_services = $db->getResult();
	if($res_zone_services){
		foreach($res_zone_services as $row){
			$zone_parcels[$row['zone_id']] = (int)$row['total_parcels'];
			$zone_shipping[$row['zone_id']] = (int)$row['total_shipping'];
			$zone_passenger[$row['zone_id']] = (int)$row['total_passenger'];
		}
	}
}

/* Current server day filter (today only) */
$today_orders_where = "date_added >= CURDATE() AND date_added < CURDATE() + INTERVAL 1 DAY";
$today_parcels_where = "created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY";
$active_orders_where = "(LOWER(payment_method) IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') OR payment_status = 1)";

/* Food orders KPI - orders table (today only, zone filtered when a zone is selected) */
if($is_seller){
	$seller_id_safe = (int)$seller_id;
	$food_today_kpi = $function->orders_count();
	$food_total_kpi = (int)$function->rows_count('orders', '*', "seller_id = '$seller_id_safe' AND ".$active_orders_where);
} else if($selected_zone > 0){
	$food_today_kpi = (int)$function->rows_count('orders', '*', "zone_id='".$selected_zone."' AND ".$active_orders_where." AND ".$today_orders_where);
	$food_total_kpi = (int)$function->rows_count('orders', '*', "zone_id='".$selected_zone."' AND ".$active_orders_where);
} else if(!empty($my_zone_scope)){
	$food_today_kpi = (int)$function->rows_count('orders', '*', "zone_id".$scope_sql." AND ".$active_orders_where." AND ".$today_orders_where);
	$food_total_kpi = (int)$function->rows_count('orders', '*', "zone_id".$scope_sql." AND ".$active_orders_where);
} else {
	$food_today_kpi = (int)$function->rows_count('orders', '*', $active_orders_where." AND ".$today_orders_where);
	$food_total_kpi = (int)$function->rows_count('orders', '*', $active_orders_where);
}
$food_kpi = $food_today_kpi;

/* Products KPI - filtered through seller.zone_id */
if($is_seller){
	$products_kpi = $function->rows_count('products', '*', "seller_id = '".(int)$seller_id."'");
} else if($selected_zone > 0){
	$products_kpi = $function->rows_count('products', '*', "seller_id IN (SELECT id FROM seller WHERE zone_id='".$selected_zone."')");
} else if(!empty($my_zone_scope)){
	$products_kpi = $function->rows_count('products', '*', "seller_id IN (SELECT id FROM seller WHERE zone_id".$scope_sql.")");
} else {
	$products_kpi = $function->rows_count('products');
}

/* Customers KPI - distinct users having an address in the zone */
$customers_kpi = 0;
if(!$is_seller){
	if($selected_zone > 0){
		$db->sql("SELECT COUNT(DISTINCT user_id) AS total FROM user_address WHERE zone_id='".$selected_zone."'");
		$res_cus = $db->getResult();
		$customers_kpi = isset($res_cus[0]['total']) ? $res_cus[0]['total'] : 0;
	} else if(!empty($my_zone_scope)){
		$db->sql("SELECT COUNT(DISTINCT user_id) AS total FROM user_address WHERE zone_id".$scope_sql);
		$res_cus = $db->getResult();
		$customers_kpi = isset($res_cus[0]['total']) ? $res_cus[0]['total'] : 0;
	} else {
		$customers_kpi = $function->rows_count('users');
	}
}

/* Parcel, Shipping, and Passenger KPIs apply to admin/sub-admin only (not sellers) */
$parcel_total_kpi = $parcel_today_kpi = 0;
$shipping_total_kpi = $shipping_today_kpi = 0;
$passenger_total_kpi = $passenger_today_kpi = 0;
if(!$is_seller){
	/* Parcel Orders KPI - zone filtered */
	$parcel_service_cond = "(service_type = 'parcel' OR service_type IS NULL OR service_type = '')";
	if($selected_zone > 0){
		$parcel_total_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id='".$selected_zone."' AND ".$parcel_service_cond);
		$parcel_today_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id='".$selected_zone."' AND ".$parcel_service_cond." AND ".$today_parcels_where);
	} else if(!empty($my_zone_scope)){
		$parcel_total_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id".$scope_sql." AND ".$parcel_service_cond);
		$parcel_today_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id".$scope_sql." AND ".$parcel_service_cond." AND ".$today_parcels_where);
	} else {
		$parcel_total_kpi = (int)$function->rows_count('parcel_requests', '*', $parcel_service_cond);
		$parcel_today_kpi = (int)$function->rows_count('parcel_requests', '*', $parcel_service_cond." AND ".$today_parcels_where);
	}

	/* Shipping Requests KPI - zone filtered */
	$shipping_service_cond = "service_type = 'shipping'";
	if($selected_zone > 0){
		$shipping_total_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id='".$selected_zone."' AND ".$shipping_service_cond);
		$shipping_today_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id='".$selected_zone."' AND ".$shipping_service_cond." AND ".$today_parcels_where);
	} else if(!empty($my_zone_scope)){
		$shipping_total_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id".$scope_sql." AND ".$shipping_service_cond);
		$shipping_today_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id".$scope_sql." AND ".$shipping_service_cond." AND ".$today_parcels_where);
	} else {
		$shipping_total_kpi = (int)$function->rows_count('parcel_requests', '*', $shipping_service_cond);
		$shipping_today_kpi = (int)$function->rows_count('parcel_requests', '*', $shipping_service_cond." AND ".$today_parcels_where);
	}

	/* Passenger Rides KPI - zone filtered */
	$passenger_service_cond = "service_type = 'passenger'";
	if($selected_zone > 0){
		$passenger_total_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id='".$selected_zone."' AND ".$passenger_service_cond);
		$passenger_today_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id='".$selected_zone."' AND ".$passenger_service_cond." AND ".$today_parcels_where);
	} else if(!empty($my_zone_scope)){
		$passenger_total_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id".$scope_sql." AND ".$passenger_service_cond);
		$passenger_today_kpi = (int)$function->rows_count('parcel_requests', '*', "zone_id".$scope_sql." AND ".$passenger_service_cond." AND ".$today_parcels_where);
	} else {
		$passenger_total_kpi = (int)$function->rows_count('parcel_requests', '*', $passenger_service_cond);
		$passenger_today_kpi = (int)$function->rows_count('parcel_requests', '*', $passenger_service_cond." AND ".$today_parcels_where);
	}
}
$parcel_kpi = $parcel_today_kpi;
$shipping_kpi = $shipping_today_kpi;
$passenger_kpi = $passenger_today_kpi;

/* Total Orders = Food orders + Parcel orders + Shipping + Passenger (for sellers, only their food orders) */
$orders_today_kpi = $food_today_kpi + $parcel_today_kpi + $shipping_today_kpi + $passenger_today_kpi;
$orders_total_kpi = $food_total_kpi + $parcel_total_kpi + $shipping_total_kpi + $passenger_total_kpi;
$orders_kpi = $orders_today_kpi;

/* Delivery Boys KPI - total / online / offline (zone filtered)
   Source of truth: delivery_boys.active_status, set by the delivery boy app
   via delivery-boy/api/api-v1.php (accesskey=90336&id=<id>&delivery_boy_status=1) */
$boys_total_kpi = $boys_online_kpi = $boys_offline_kpi = 0;
if(!$is_seller){
	$db->sql("SELECT COUNT(*) AS total_boys_kpi, COALESCE(SUM(active_status='true'),0) AS online_boys_kpi, COALESCE(SUM(active_status='false'),0) AS offline_boys_kpi FROM delivery_boys WHERE 1=1 ".$zone_where);
	$res_db_kpi = $db->getResult();
	$boys_total_kpi = isset($res_db_kpi[0]['total_boys_kpi']) ? (int)$res_db_kpi[0]['total_boys_kpi'] : 0;
	$boys_online_kpi = isset($res_db_kpi[0]['online_boys_kpi']) ? (int)$res_db_kpi[0]['online_boys_kpi'] : 0;
	$boys_offline_kpi = isset($res_db_kpi[0]['offline_boys_kpi']) ? (int)$res_db_kpi[0]['offline_boys_kpi'] : 0;
}
?>
<style>
.row.storeswitch {
    display: none;
}
.dashboard-kpi-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    grid-auto-rows: 1fr;
    gap: 12px;
    margin-left: 0;
    margin-right: 0;
    margin-bottom: 20px;
}
.dashboard-kpi-grid::before,
.dashboard-kpi-grid::after {
    content: none !important;
    display: none !important;
}
.dashboard-kpi-grid.seller-kpi-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}
@media (max-width: 767px) {
    .dashboard-kpi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .dashboard-kpi-grid.seller-kpi-grid {
        grid-template-columns: 1fr;
    }
}
.dashboard-kpi-grid .kpi-card-item {
    width: 100%;
    min-width: 0;
    padding: 0;
    margin: 0;
    height: 100%;
}
.dashboard-kpi-grid .kpi-card-item > a {
    display: block;
    height: 100%;
    text-decoration: none;
}
.dashboard-kpi-grid .kpi-card-box {
    height: 100%;
    min-height: 104px;
    margin-bottom: 0 !important;
    padding: 14px 14px !important;
    border-radius: 10px;
    color: #ffffff !important;
    display: flex;
    align-items: stretch;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.10);
    transition: transform 0.15s ease, box-shadow 0.15s ease;
}
.dashboard-kpi-grid .kpi-card-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(0, 0, 0, 0.16);
}
.dashboard-kpi-grid .kpi-card-box .statistics-box.with-icon {
    width: 100%;
    padding: 0 !important;
    min-height: 0 !important;
    display: grid;
    grid-template-columns: 1fr auto;
    grid-template-rows: auto 1fr;
    grid-template-areas:
        "count icon"
        "label label";
    column-gap: 8px;
    row-gap: 8px;
    align-items: center;
    text-align: left !important;
}
.dashboard-kpi-grid .kpi-card-box .statistics-box .ico {
    grid-area: icon;
    position: static !important;
    width: 36px !important;
    height: 36px !important;
    line-height: 36px !important;
    font-size: 18px !important;
    border-radius: 8px;
    background: rgba(255, 255, 255, 0.18);
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 !important;
    color: #ffffff !important;
    flex-shrink: 0;
}
.dashboard-kpi-grid .kpi-card-box .statistics-box .counter {
    grid-area: count;
    color: #ffffff !important;
    font-size: 26px !important;
    font-weight: 700;
    line-height: 1.1;
    margin: 0 !important;
}
.dashboard-kpi-grid .kpi-card-box .statistics-box .text {
    grid-area: label;
    align-self: end;
    color: rgba(255, 255, 255, 0.96) !important;
    font-size: 13px !important;
    line-height: 1.3;
    margin: 0 !important;
    font-weight: 600;
    width: 100%;
}
.dashboard-kpi-grid .kpi-card-box .statistics-box .text small {
    color: rgba(255, 255, 255, 0.85) !important;
    font-size: 11px !important;
    font-weight: 400;
    margin-top: 2px !important;
}
.kpi-bg-orders    { background: linear-gradient(135deg, #3949ab, #5c6bc0) !important; }
.kpi-bg-food      { background: linear-gradient(135deg, #e65100, #fb8c00) !important; }
.kpi-bg-products  { background: linear-gradient(135deg, #1b8e3e, #2eb85c) !important; }
.kpi-bg-customers { background: linear-gradient(135deg, #6a1b9a, #8e24aa) !important; }
.kpi-bg-parcel    { background: linear-gradient(135deg, #00838f, #00acc1) !important; }
.kpi-bg-shipping  { background: linear-gradient(135deg, #0277bd, #039be5) !important; }
.kpi-bg-rides     { background: linear-gradient(135deg, #c62828, #e53935) !important; }
</style>

<div class="row storeswitch">
               <span class="ss">Store Switch</span>
               <span>
               <label class="switch">
                 
               </label>
               </span>
         </div>
		<?php if($_SESSION['role'] != 'seller'){ ?>
		<div class="row small-spacing">
			<div class="col-xs-12">
				<div class="box box-default">
					<div class="box-header with-border">
						<h3 class="box-title">Zone Filter <span class="label label-primary" style="font-size:12px;margin-left:10px;font-weight:normal;"><i class="fa fa-calendar"></i> Server Date: <?=date('d M Y')?></span></h3>
						<form method="get" action="home.php" id="zone_filter_form" class="pull-right" style="margin-bottom:0;">
							<select name="zone_id" id="zone_id" class="form-control" style="width: 260px;" onchange="document.getElementById('zone_filter_form').submit();">
								<option value="">All Zones</option>
								<?php foreach($zones_list as $z){ ?>
									<option value="<?=$z['id']?>" <?=($selected_zone==$z['id']) ? 'selected' : ''?>><?=htmlspecialchars($z['name'])?></option>
								<?php } ?>
							</select>
							<noscript><button type="submit" class="btn btn-primary">Filter</button></noscript>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php } ?>
		<div class="row small-spacing dashboard-kpi-grid<?=($_SESSION['role'] == 'seller' ? ' seller-kpi-grid' : '')?>">
			<div class="kpi-card-item">
				<a href="orders.php"><div class="box-content kpi-card-box kpi-bg-orders">
					<div class="statistics-box with-icon">
						<i class="ico ti-notepad"></i>
						<h2 class="counter"><?=$orders_today_kpi;?></h2>
						<p class="text">Orders<small style="display:block;font-size:11px;margin-top:2px;">Total: <?=$orders_total_kpi;?></small></p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<?php if($_SESSION['role'] != 'seller'){ ?>
			<div class="kpi-card-item">
				<a href="orders.php"><div class="box-content kpi-card-box kpi-bg-food">
					<div class="statistics-box with-icon">
						<i class="ico ti-shopping-cart"></i>
						<h2 class="counter"><?=$food_today_kpi;?></h2>
						<p class="text">Food Orders<small style="display:block;font-size:11px;margin-top:2px;">Total: <?=$food_total_kpi;?></small></p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<?php } ?>
			<div class="kpi-card-item">
				<a href="products.php"><div class="box-content kpi-card-box kpi-bg-products">
					<div class="statistics-box with-icon">
						<i class="ico ti-dropbox"></i>
						<h2 class="counter"><?=$products_kpi;?></h2>
						<p class="text">Products</p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<?php if($_SESSION['role'] != 'seller'){ ?>
			<div class="kpi-card-item">
				<a href="customers.php"><div class="box-content kpi-card-box kpi-bg-customers">
					<div class="statistics-box with-icon">
						<i class="ico ti-user"></i>
						<h2 class="counter"><?=$customers_kpi;?></h2>
						<p class="text">Customers</p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<div class="kpi-card-item">
				<a href="parcel-requests.php"><div class="box-content kpi-card-box kpi-bg-parcel">
					<div class="statistics-box with-icon">
						<i class="ico ti-package"></i>
						<h2 class="counter"><?=$parcel_today_kpi;?></h2>
						<p class="text">Parcel Orders<small style="display:block;font-size:11px;margin-top:2px;">Total: <?=$parcel_total_kpi;?></small></p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<div class="kpi-card-item">
				<a href="shipping-requests.php"><div class="box-content kpi-card-box kpi-bg-shipping">
					<div class="statistics-box with-icon">
						<i class="ico fa fa-truck"></i>
						<h2 class="counter"><?=$shipping_today_kpi;?></h2>
						<p class="text">Shipping Orders<small style="display:block;font-size:11px;margin-top:2px;">Total: <?=$shipping_total_kpi;?></small></p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<div class="kpi-card-item">
				<a href="passenger-rides.php"><div class="box-content kpi-card-box kpi-bg-rides">
					<div class="statistics-box with-icon">
						<i class="ico fa fa-car"></i>
						<h2 class="counter"><?=$passenger_today_kpi;?></h2>
						<p class="text">Passenger Rides<small style="display:block;font-size:11px;margin-top:2px;">Total: <?=$passenger_total_kpi;?></small></p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<?php } ?>
		</div>
		<!-- /.row small-spacing (KPI Cards) -->

		<?php if($_SESSION['role'] != 'seller'){ ?>
		<div class="row small-spacing" style="display:flex;flex-wrap:wrap;">
			<div class="col-xs-6" style="flex:1 1 0;min-width:190px;">
				<a href="delivery-boys.php"><div class="box-content">
					<div class="statistics-box with-icon">
						<i class="ico ti-user text-primary"></i>
						<h2 class="counter text-primary"><?=$boys_total_kpi;?></h2>
						<p class="text">Total Delivery Boys</p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<div class="col-xs-6" style="flex:1 1 0;min-width:190px;">
				<a href="delivery-boys.php"><div class="box-content">
					<div class="statistics-box with-icon">
						<i class="ico ti-thumb-up text-success"></i>
						<h2 class="counter text-success"><?=$boys_online_kpi;?></h2>
						<p class="text">Online Delivery Boys</p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
			<div class="col-xs-6" style="flex:1 1 0;min-width:190px;">
				<a href="delivery-boys.php"><div class="box-content">
					<div class="statistics-box with-icon">
						<i class="ico ti-thumb-down text-danger"></i>
						<h2 class="counter text-danger"><?=$boys_offline_kpi;?></h2>
						<p class="text">Offline Delivery Boys</p>
					</div>
					<!-- .statistics-box .with-icon -->
				</div></a>
				<!-- /.box-content -->
			</div>
		</div>
		<!-- /.row small-spacing (Delivery Boys KPI Cards) -->
		<?php } ?>

		<div class="row small-spacing">

			<div class="col-lg-6 col-md-6 col-sm-12 col-xs-12">
				<div class="box box-info">
						<div class="box-header with-border">
							<h3 class="box-title"><?=($is_seller ? 'Weekly Earnings' : 'Weekly Sales')?></h3>
				
							</div>
					 <?php 
					 $chart_where = '';
					 $graph_where = '';
					 $year = date("Y");
					 $curdate = date('Y-m-d');
					if($_SESSION['role'] == 'seller'){
						$chart_where = "WHERE c.main_cat='$main_cat_id'";
						$s_comm = 0.0;
						$db->sql("SELECT commission FROM seller WHERE id = '$seller_id'");
						$s_res = $db->getResult();
						if(!empty($s_res) && isset($s_res[0]['commission']) && $s_res[0]['commission'] !== ''){
							$s_comm = floatval($s_res[0]['commission']);
						}
						$sql = "SELECT 
							DATE(o.date_added) AS order_date,
							ROUND(SUM(
								(COALESCE(NULLIF(oi.vendor_price, ''), NULLIF(pv.vendor_price, ''), oi.price, 0) * oi.quantity) * 
								(1 - (COALESCE(o.seller_commission, $s_comm) / 100))
							), 2) AS total_sale
							FROM orders o
							JOIN order_items oi ON oi.order_id = o.id
							LEFT JOIN product_variant pv ON pv.id = oi.product_variant_id
							WHERE o.active_status = 'delivered' 
							  AND o.seller_id = '$seller_id' 
							  AND YEAR(o.date_added) = '$year' 
							  AND DATE(o.date_added) <= '$curdate'
							GROUP BY DATE(o.date_added) 
							ORDER BY DATE(o.date_added) DESC 
							LIMIT 0, 7";
					} else {
						if($selected_zone > 0){
							$graph_where .= " AND zone_id='".$selected_zone."'";
						} else if(!empty($my_zone_scope)){
							$graph_where .= " AND zone_id".$scope_sql;
						}
						$sql = "SELECT SUM(final_total) AS total_sale,DATE(date_added) AS order_date FROM orders WHERE active_status = 'delivered' AND YEAR(date_added) = '$year' AND DATE(date_added)<='$curdate' $graph_where GROUP BY DATE(date_added) ORDER BY DATE(date_added) DESC LIMIT 0,7";
					}
					$db->sql($sql);
					$result_order = $db->getResult();
					if(!empty($result_order)){
						$result_order = array_reverse($result_order);
					} ?>
						<div class="tile-stats" style="padding:10px;">
							<div id="earning_chart" style="width:100%;height:350px;"></div>
						</div>
				</div>
				
			</div>
			<div class="col-lg-6 col-md-6 col-sm-12 col-xs-12">
				<div class="box box-danger">
				<div class="box-header with-border">
								<h3 class="box-title">Category wise Product Count</h3>
				
							</div>
					<?php
					
					 $product_sub_where = '';
					 if($selected_zone > 0){
						$product_sub_where = "AND s.zone_id='".$selected_zone."'";
					 } else if(!empty($my_zone_scope)){
						$product_sub_where = "AND s.zone_id".$scope_sql;
					 }
					 $sql="SELECT `name`,(SELECT count(p.id) from `products` p LEFT JOIN seller s ON s.id=p.seller_id WHERE p.category_id = c.id ".$product_sub_where." ) as `product_count` FROM `category` c $chart_where";
						$db->sql($sql);
						$result_products = $db->getResult(); ?>
						<div class="tile-stats" style="padding:10px;">
							<div id="piechart" style="width:100%;height:350px;"></div>
						</div>
				</div>
				
			</div>
		</div>
		<!-- /.row small-spacing -->

		<?php if($_SESSION['role'] != 'seller'){ ?>
		<div class="row small-spacing">
			<div class="col-lg-12 col-xs-12">
				<div class="box box-success">
					<div class="box-header with-border">
						<h3 class="box-title"><?=($selected_zone > 0) ? 'Zone Wise Data - '.htmlspecialchars($zones_list[0]['name'] ?? '') : 'Zone Wise Data' ?></h3>
						<a href="zones.php" class="btn btn-sm btn-default btn-flat pull-right">Manage Zones</a>
					</div>
					<div class="box-body table-responsive">
						<?php
						$zone_stat = array();
						$col_zones = ($selected_zone > 0)
							? array_filter($zones_list, function($z) use ($selected_zone){ return $z['id'] == $selected_zone; })
							: $zones_list;
						$total_orders = $total_food = $total_delivered = $total_cancelled = $total_processing = $total_sales = $total_sellers = $total_boys = $total_parcels = $total_shipping = $total_passenger = 0;

						if($selected_zone > 0){
							$z = $col_zones ? array_values($col_zones)[0] : null;
							if($z){
								$o = isset($zone_orders[$z['id']]) ? $zone_orders[$z['id']] : array('total_orders'=>0,'delivered_orders'=>0,'cancelled_orders'=>0,'sales'=>0);
								$par = isset($zone_parcels[$z['id']]) ? $zone_parcels[$z['id']] : 0;
								$ship = isset($zone_shipping[$z['id']]) ? $zone_shipping[$z['id']] : 0;
								$pass = isset($zone_passenger[$z['id']]) ? $zone_passenger[$z['id']] : 0;
								$zone_stat[] = array(
									'name' => $z['name'],
									'status' => $z['status'],
									'orders_total' => $o['total_orders']+$par+$ship+$pass,
									'order' => $o['total_orders'],
									'delivered' => $o['delivered_orders'],
									'cancelled' => $o['cancelled_orders'],
									'processing' => $o['total_orders']-$o['delivered_orders']-$o['cancelled_orders'],
									'sales' => $o['sales'],
									'sellers' => isset($zone_sellers[$z['id']]) ? $zone_sellers[$z['id']] : 0,
									'boys' => isset($zone_boys[$z['id']]) ? $zone_boys[$z['id']] : 0,
									'parcels' => $par,
									'shipping' => $ship,
									'passenger' => $pass,
								);
							}
						} else {
							foreach($col_zones as $z){
								$oid = $z['id'];
								$o = isset($zone_orders[$oid]) ? $zone_orders[$oid] : array('total_orders'=>0,'delivered_orders'=>0,'cancelled_orders'=>0,'sales'=>0);
								$par = isset($zone_parcels[$oid]) ? $zone_parcels[$oid] : 0;
								$ship = isset($zone_shipping[$oid]) ? $zone_shipping[$oid] : 0;
								$pass = isset($zone_passenger[$oid]) ? $zone_passenger[$oid] : 0;
								$zone_stat[] = array(
									'name' => $z['name'],
									'status' => $z['status'],
									'orders_total' => $o['total_orders']+$par+$ship+$pass,
									'order' => $o['total_orders'],
									'delivered' => $o['delivered_orders'],
									'cancelled' => $o['cancelled_orders'],
									'processing' => $o['total_orders']-$o['delivered_orders']-$o['cancelled_orders'],
									'sales' => $o['sales'],
									'sellers' => isset($zone_sellers[$oid]) ? $zone_sellers[$oid] : 0,
									'boys' => isset($zone_boys[$oid]) ? $zone_boys[$oid] : 0,
									'parcels' => $par,
									'shipping' => $ship,
									'passenger' => $pass,
								);
							}
						}
						if(empty($zone_stat)) $zone_stat = array();
						?>
						<table class="table table-bordered table-hover table-striped">
							<thead>
								<tr>
									<th>#</th>
									<th>Zone</th>
									<th>Status</th>
									<th>Orders</th>
									<th>Food Orders</th>
									<th>Parcel</th>
									<th>Shipping</th>
									<th>Passenger Rides</th>
									<th>Delivered</th>
									<th>Processing</th>
									<th>Cancelled</th>
									<th>Sales (<?=htmlspecialchars($settings['currency'])?>)</th>
									<th>Sellers</th>
									<th>Delivery Boys</th>
								</tr>
							</thead>
							<tbody>
								<?php if(empty($zone_stat)){ ?>
									<tr><td colspan="14" class="text-center">No data found.</td></tr>
								<?php } else { $sn = 1; foreach($zone_stat as $st){
									$total_orders += $st['orders_total'];
									$total_food += $st['order'];
									$total_parcels += $st['parcels'];
									$total_shipping += $st['shipping'];
									$total_passenger += $st['passenger'];
									$total_delivered += $st['delivered'];
									$total_cancelled += $st['cancelled'];
									$total_processing += $st['processing'];
									$total_sales += $st['sales'];
									$total_sellers += $st['sellers'];
									$total_boys += $st['boys'];
								?>
									<tr>
										<td><?=$sn++;?></td>
										<td><?=htmlspecialchars($st['name'])?></td>
										<td><?=($st['status']==1)?'<span class="label label-success">Active</span>':'<span class="label label-default">Disabled</span>'?></td>
										<td><?=$st['orders_total']?></td>
										<td><?=$st['order']?></td>
										<td><?=$st['parcels']?></td>
										<td><?=$st['shipping']?></td>
										<td><?=$st['passenger']?></td>
										<td><?=$st['delivered']?></td>
										<td><?=$st['processing']?></td>
										<td><?=$st['cancelled']?></td>
										<td><?=number_format($st['sales'],2)?></td>
										<td><?=$st['sellers']?></td>
										<td><?=$st['boys']?></td>
									</tr>
								<?php } } ?>
							</tbody>
							<?php if(!empty($zone_stat)){ ?>
							<tfoot>
								<tr>
									<th colspan="3">Total</th>
									<th><?=$total_orders?></th>
									<th><?=$total_food?></th>
									<th><?=$total_parcels?></th>
									<th><?=$total_shipping?></th>
									<th><?=$total_passenger?></th>
									<th><?=$total_delivered?></th>
									<th><?=$total_processing?></th>
									<th><?=$total_cancelled?></th>
									<th><?=number_format($total_sales,2)?></th>
									<th><?=$total_sellers?></th>
									<th><?=$total_boys?></th>
								</tr>
							</tfoot>
							<?php } ?>
						</table>
					</div>
				</div>
			</div>
		</div>
		<?php } ?>

		<div class="row small-spacing">
			<div <?php if($_SESSION['role'] != 'seller'){?> style="display:none;" <?php }?> id="seller-orders" class="col-lg-12 col-xs-12">
				<div class="box box-info">
							<div class="box-header with-border">
								<h3 class="box-title">Latest Orders</h3>
				<form method="POST" id="filter_form" name="filter_form">
    
                <div class="form-group pull-right">
                    <!--<h3 class="box-title">Filter by status</h4>-->
                        <select id="filter_order" name="filter_order" placeholder="Select Status" required class="form-control" style="width: 300px;">
                            <option value="">All Orders</option>
                            <option value='received'>Received</option>
                            <option value='processed'>Processed</option>
                            <option value='shipped'>Shipped</option>
                            <option value='delivered'>Delivered</option>
                            <option value='cancelled'>Cancelled</option>
                        </select>
                        
                    <!-- <input type="submit" name="filter_btn" id="filter_btn" value="Filter" class="btn btn-primary btn-md"> -->
                </div>
                </form>
							</div>
							<div class="box-body">
								<div id="toolbar">
									<form method="post">
										<select class='form-control' id="category_id" name="category_id" placeholder="Select Category" required style="display: none;">
											<?php
												$Query="select name, id from category";
												$db->sql($Query);
                                                $result=$db->getResult();
												if($result)
												{
												?>
											<option value="">All Products</option>
                                            <?php foreach($result as $row){?>
                                                 <option value='<?=$row['id']?>'><?=$row['name']?></option>
                                                <?php }} 
                                                    ?>
											
										</select>
									</form>
								</div>
								<div class="table-responsive">
									<table class="table no-margin" id='orders_table' data-toggle="table" 
										data-url="api-firebase/get-bootstrap-table-data.php?table=orders"
										data-page-list="[5, 10, 20, 50, 100, 200]"
										data-show-refresh="true" data-show-columns="true"
										data-side-pagination="server" data-pagination="true"
										data-search="true" data-trim-on-search="false"
										data-sort-name="id" data-sort-order="desc"
										data-toolbar="#toolbar" data-query-params="queryParams"
										>
										<thead>
											<tr>
												<?php if($is_restricted_seller){ ?>
												<th data-field="id" data-sortable='true'>O.ID</th>
												<th data-field="date_added" data-sortable='true' data-visible="true">Order Date</th>
												<th data-field="name" data-sortable='true'>Customer</th>
												<th data-field="mobile" data-sortable='true' data-visible="true">Mobile</th>
												<th data-field="items" data-sortable='true' data-visible="true">Items</th>
												<th data-field="vendor_total" data-sortable='true' data-visible="true">Vendor Total(<?=$settings['currency']?>)</th>
												<th data-field="seller_received" data-sortable='true' data-visible="true">Seller Received(<?=$settings['currency']?>)</th>
												<th data-field="active_status" data-sortable='true' data-visible='true'>Status</th>
												<th data-field="operate">Action</th>
												<?php } else { ?>
												<th data-field="id" data-sortable='true'>O.ID</th>
												<th data-field="date_added" data-sortable='true' data-visible="true">Order Date</th>
												<th data-field="user_id" data-sortable='true' data-visible="false">User ID</th>
												<th data-field="qty" data-sortable='true' data-visible="false">Qty</th>
												<?php if(isset($_SESSION['role']) && $_SESSION['role'] != 'seller'){ ?>
												<th data-field="sname" data-sortable='true'>Restaurant</th>
												<?php } ?>
												<th data-field="name" data-sortable='true'>U.Name</th>
												<th data-field="mobile" data-sortable='true' data-visible="true">Mob.</th>
												<th data-field="items" data-sortable='true' data-visible="true">Items</th>
												<th data-field="total" data-sortable='true' data-visible="true">Total(<?=$settings['currency']?>)</th>
												<th data-field="delivery_charge" data-sortable='true'>D.Chrg</th>
												<th data-field="tax" data-sortable='false'>Tax <?=$settings['currency']?>(%)</th>
												<th data-field="discount" data-sortable='true' data-visible="true">Disc.<?=$settings['currency']?>(%)</th>
												<th data-field="promo_code" data-sortable='true' data-visible="false">Promo Code</th>
												<th data-field="promo_discount" data-sortable='true' data-visible="true">Promo Disc.(<?=$settings['currency']?>)</th>
												<th data-field="wallet_balance" data-sortable='true' data-visible="true">Wallet Used(<?=$settings['currency']?>)</th>
												<th data-field="final_total" data-sortable='true'>F.Total(<?=$settings['currency']?>)</th>
												<th data-field="vendor_total" data-sortable='true' data-visible="true">Vendor Total(<?=$settings['currency']?>)</th>
												<th data-field="seller_received" data-sortable='true' data-visible="true">Seller Received(<?=$settings['currency']?>)</th>
												<th data-field="payment_method" data-sortable='true' data-visible="true">P.Method</th>
												<th data-field="deliver_by" data-sortable='true' data-visible='false'>Deliver By</th>
												<th data-field="address" data-sortable='true' data-visible="false">Address</th>
												<th data-field="delivery_time" data-sortable='true' data-visible='false'>D.Time</th>
												<th data-field="status" data-sortable='true' data-visible='false'>Status</th>
												<th data-field="active_status" data-sortable='true' data-visible='true'>A.Status</th>
												<th data-field="operate">Action</th>
												<?php } ?>
											</tr>
										</thead>
									</table>
								</div>
							</div>
							<div class="box-footer clearfix">
								<a href="orders.php" class="btn btn-sm btn-default btn-flat pull-right">View All Orders</a>
							</div>
						</div>
			</div>
			<!-- /.col-lg-6 col-xs-12 -->
		</div>
		<!-- /.row -->		
		<script>
	$('#filter_order').on('change',function(){
    $('#orders_table').bootstrapTable('refresh');
    });
</script>
<script>
function queryParams(p){
	return {
		"filter_order": $('#filter_order').val(),
		"filter_zone": <?=($selected_zone > 0) ? "'".$selected_zone."'" : "''"?>,
		limit:p.limit,
		sort:p.sort,
		order:p.order,
		offset:p.offset,
		search:p.search
	};
}
</script>
<script type="text/javascript" src="dist/scripts/chart.js"></script>
<script>
    google.charts.load('current', {'packages':['corechart']});
    google.charts.setOnLoadCallback(drawPieChart);

    function drawPieChart() {

        var data1 = google.visualization.arrayToDataTable([
            ['Product', 'Count'],
            <?php
                foreach($result_products as $row){ echo "['".$row['name']."',".$row['product_count']."],";}
            ?>
        ]);
    
        var options1 = {
          title: 'Category Wise Product\'s Count',
          fontName: 'Poppins',
          fontSize: 14,
          color: '#333',
          bold: false,
          is3D: true
        };
       
    
        var chart1 = new google.visualization.PieChart(document.getElementById('piechart'));
       
        chart1.draw(data1, {fontName:'Poppins'});
    }
</script>

<script>
    google.charts.load('current', {'packages':['bar']});
    google.charts.setOnLoadCallback(drawChart);
    function drawChart() {
        var rows = [];
        <?php foreach($result_order as $row){
            $date = date('d-M', strtotime($row['order_date']));
            echo "rows.push(['".$date."',".$row['total_sale']."]);";
        } ?>
        if (rows.length === 0) {
            document.getElementById('earning_chart').innerHTML = '<div style="text-align:center;padding-top:120px;color:#999;">No delivered sales data for the selected filter.</div>';
            return;
        }
        var data = google.visualization.arrayToDataTable([
            ['Date', '<?=($is_seller ? 'Net Earnings In ' : 'Total Sale In ')?><?=$settings['currency']?>']
        ].concat(rows));
        var options = {
            chart: {
                title: '<?=($is_seller ? 'Weekly Earnings (Seller Received)' : 'Weekly Sale')?>',
                subtitle: '<?=($is_seller ? 'Delivered Net Earnings In Last Week (Month: '.date("M").')' : 'Total Sale In Last Week (Month: '.date("M").')')?>',
				fontName: 'Poppins'
            }
        };
    var chart = new google.charts.Bar(document.getElementById('earning_chart'));
    chart.draw(data,{fontName:'Poppins'});
    }
</script>
<script>

$("body").on('click', '#ch', function(){
    var checkBox = document.getElementById("ch");
   if (checkBox.checked == true){
    var storeswitch=1;
  } else {
    var storeswitch=0;
  }
  var date_time="";

  if(storeswitch == 0){
    var todayDate = new Date();
    var getTodayDate = todayDate.getDate();
    var getTodayMonth =  todayDate.getMonth()+1;
    var getTodayFullYear = todayDate.getFullYear();
    var getCurrentHours = todayDate.getHours();
    var getCurrentMinutes = todayDate.getMinutes();
    var getCurrentAmPm = getCurrentHours >= 12 ? 'PM' : 'AM';
    getCurrentHours = getCurrentHours % 12;
    getCurrentHours = getCurrentHours ? getCurrentHours : 12; 
    getCurrentMinutes = getCurrentMinutes < 10 ? '0'+getCurrentMinutes : getCurrentMinutes;
    var getCurrentDateTime = getTodayDate + '-' + getTodayMonth + '-' + getTodayFullYear + ' ' + getCurrentHours + ':' + getCurrentMinutes + ' ' + getCurrentAmPm;


      var userInput = prompt("Shop reopen date and time:", getCurrentDateTime);
      if(userInput == ""){
          alert('Enter reopen date and time');return false;
      }
      date_time = userInput;
  }
//   alert(storeswitch);
  $.ajax({
    url:'getstorecondition.php',
    type: 'POST',
      dataType: 'json',
      data: {'storeswitch':storeswitch,'date_time':date_time},
      success: function(result){
   }});
  });
  

$(document).ready(function(){ 
    // alert("ram");
    $.ajax({
    url:'getstorecondition.php',
    type: 'POST',
      dataType: 'json',
    //   data: {'storeswitch':storeswitch},
      success: function(result){
        //   var res=JSON.parse(result);
          console.log(result.storecondition);
          if(result.storecondition==0){
            //   alert("ram")
            $('.switch').html('<input type="checkbox" id="ch"><span class="slider round"></span>');
            $('#ch').prop('unchecked', true);
          }else{
            //   alert("prasath");
            $('.switch').html('<input type="checkbox" id="ch" checked><span class="slider round"></span>');
          }
   }});
});
</script>
		<?php include"footer.php";?>