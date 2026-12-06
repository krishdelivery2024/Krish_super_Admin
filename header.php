<?php 
ob_start();
session_start();
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
// print_r($_SESSION);
	include_once('includes/crud.php');
    $db = new Database();
    $db->connect();
    $db->sql("SET NAMES 'utf8'");
    include_once ('includes/custom-functions.php');
    include_once ('includes/functions.php');
    $function = new custom_functions;
    // set time for session timeout
    $currentTime = time() + 25200;
    $expired = 3600;
    if (isset($_SESSION['id']) && "super admin" == $_SESSION['role'] ) {
        $secretkey = $_SESSION['secretkey'] ?? '';
        $isValidSession = $function->validate_admin_session($_SESSION['id'], $secretkey);
        if (!$isValidSession) {
            echo "<script>alert('This login is accessed in Another place. Please Re-login');</script>";
            session_destroy();
            header("location:index.php");
            exit;
        }
    }
    
    // if session not set go to login page
    if (!isset($_SESSION['user'])) {
        header("location:index.php");
    }
   
		if ($currentTime > $_SESSION['timeout']) {
			if($_SESSION['role'] == 'seller'){
			$redirect ='seller-login.php';
			}else{
			$redirect ='index.php';
			}	
			session_destroy();
			header("location:$redirect");
		}
    // destroy previous session timeout and create new one
    unset($_SESSION['timeout']);
    $_SESSION['timeout'] = $currentTime + $expired;
    $permissions = $function->get_permissions($_SESSION['id']);
    
	include('includes/variables.php');
    include_once('includes/custom-functions.php');
    $fn = new custom_functions;
    $permissions = $fn->get_permissions($_SESSION['id']);
    // print_r($permissions);
    $config = $fn->get_configurations();
    if(isset($config['system_timezone']) && isset($config['system_timezone_gmt'])){
        date_default_timezone_set($config['system_timezone']);
        $db->sql("SET `time_zone` = '".$config['system_timezone_gmt']."'");
    }else{
        date_default_timezone_set('Asia/Kolkata');
        $db->sql("SET `time_zone` = '+05:30'");
    }
    
    $settings['app_name'] = $config['app_name'];
    $store_state = $config['store_state'];
    $words = explode(" ", $settings['app_name']);
    $acronym = "";
    foreach ($words as $w) {
      //  $acronym .= $w[0];
    }
    $currency = $fn->get_settings('currency');
    $settings['currency'] = $currency;
    $role = $fn->get_role($_SESSION['id']);
    $is_sub_admin = (isset($_SESSION['role']) && $_SESSION['role'] == 'sub admin');
    
    $sql_logo="select value from `settings` where variable='Logo' OR variable='logo'";
    $db->sql($sql_logo);
    $res_logo=$db->getResult();
// Seller Details
	if($_SESSION['role'] == 'seller'){
		$main_cat_id = $_SESSION['main_cat_id'];
		$seller_id = $_SESSION['id'];
		if(empty($_SESSION['company_name'])){
			$db->sql("SELECT company_name, name FROM seller WHERE id = '$seller_id'");
			$res_seller_info = $db->getResult();
			if(!empty($res_seller_info)){
				$_SESSION['company_name'] = !empty($res_seller_info[0]['company_name']) ? $res_seller_info[0]['company_name'] : $res_seller_info[0]['name'];
			}
		}
		$seller_restaurant_name = !empty($_SESSION['company_name']) ? $_SESSION['company_name'] : (isset($_SESSION['user']) ? $_SESSION['user'] : '');
	}else{
		$main_cat_id = 0;
		$seller_id = 0;
		$seller_restaurant_name = '';
	}

		$cur_date = date('Y-m-d');
	$cur_date = $cur_date . " 00:00:00";
	$seller_condition = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') ? "AND o.seller_id = '$seller_id'" : "";

	$sql222 = "
		SELECT
			SUM(
				CASE 
					WHEN (LOWER(o.payment_method) IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') OR o.payment_status = 1)
					THEN 1 
					ELSE 0 
				END
			) AS active_orders_count,
			SUM(
				CASE 
					WHEN (LOWER(o.payment_method) NOT IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') AND o.payment_status = 0)
					THEN 1 
					ELSE 0 
				END
			) AS inactive_orders_count
		FROM `orders` o
		WHERE o.date_added >= '$cur_date' $seller_condition 
	";

	$db->sql($sql222);
	$res11 = $db->getResult();

	$res_parcel_counts = array(array(
		'parcel_orders_count' => 0,
		'shipping_orders_count' => 0,
		'ride_orders_count' => 0
	));
	if ($_SESSION['role'] != 'seller') {
		$header_zone_scope = $fn->get_zone_scope(isset($_SESSION['id']) ? $_SESSION['id'] : 0);
		$parcel_zone_cond = !empty($header_zone_scope) ? " AND zone_id IN (" . implode(',', $header_zone_scope) . ")" : "";
		$sql_parcel_counts = "
			SELECT
				SUM(CASE WHEN (service_type = 'parcel' OR service_type IS NULL OR service_type = '') THEN 1 ELSE 0 END) AS parcel_orders_count,
				SUM(CASE WHEN service_type = 'shipping' THEN 1 ELSE 0 END) AS shipping_orders_count,
				SUM(CASE WHEN service_type = 'passenger' THEN 1 ELSE 0 END) AS ride_orders_count
			FROM `parcel_requests`
			WHERE created_at >= '$cur_date' $parcel_zone_cond
		";
		$db->sql($sql_parcel_counts);
		$tmp_parcel_counts = $db->getResult();
		if (!empty($tmp_parcel_counts)) {
			$res_parcel_counts = $tmp_parcel_counts;
		}
	}

?>

<!DOCTYPE html>
<html lang="en">
<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
	<meta name="description" content="">
	<meta name="author" content="">
	<title><?=$settings['app_name']?></title>

	<!-- Main Styles -->
	<link rel="stylesheet" href="dist/styles/style.min.css">
	<link rel="stylesheet" href="dist/fonts/themify-icons/themify-icons.css">
	<link rel="stylesheet" href="dist/plugin/mCustomScrollbar/jquery.mCustomScrollbar.min.css">
	<link rel="stylesheet" href="dist/plugin/waves/waves.min.css">
	<link rel="stylesheet" href="dist/plugin/sweet-alert/sweetalert.css">
	<link rel="stylesheet" href="dist/plugin/percircle/css/percircle.css">
	<link rel="stylesheet" href="dist/plugin/chart/chartist/chartist.min.css">
	<link rel="stylesheet" href="dist/plugin/fullcalendar/fullcalendar.min.css">
	<link rel="stylesheet" href="dist/plugin/fullcalendar/fullcalendar.print.css" media='print'>
	<link rel="stylesheet" href="dist/plugin/bootstrap-table/bootstrap-table.css">
	<link rel="stylesheet" href="https://maxcdn.bootstrapcdn.com/font-awesome/4.4.0/css/font-awesome.min.css">
	<link rel="stylesheet" href="dist/plugin/datepicker/css/bootstrap-datepicker.min.css">
	<link rel="stylesheet" href="dist/plugin/daterangepicker/daterangepicker.css">
	<link rel="stylesheet" href="dist/plugin/switchery/switchery.css">
	<link rel="stylesheet" href="dist/plugin/select2/css/select2.min.css">
	<script src="dist/scripts/jquery.min.js"></script>
	<script src="dist/plugin/jquery-ui/jquery-ui.min.js"></script>
	<script src="dist/scripts/jquery.validate.min.js"></script>
	<script src="dist/plugin/switchery/switchery.js"></script>	
	<script src="JsBarcode.all.min.js"></script>
	<link rel="stylesheet" href="dist/styles/mystyle.css">

	<script>
    $(document).ready(function () {
        var $activeMenuItem = $('.navigation .current, .navigation .active');
        if ($activeMenuItem.length > 0) {
            var $container = $('.navigation');
            var scrollTop = $activeMenuItem.offset().top - $container.offset().top + $container.scrollTop() - 100;
            $container.animate({ scrollTop: scrollTop }, 400);
			}
		});
	</script>
<?php if($page=="Store Settings"){ ?>
    <script type="module" src="map.js"></script>
<?php } ?>
<?php if($_SESSION['role'] =='seller'){ ?>
<style>
	.fixed-navbar, .navigation .menu>li.current>a, .header .logo {background: #fb8b40;}
	.menu-mobile-button{background: #e55c00; }
	.navigation .menu a.active, .navigation .menu a.current {
    background: #fb8b40;
    color: white;
	}
	.seller-title {
	margin-left: 200px; 
	}
	@media (max-width: 768px) {
		.seller-title {
			margin-left: 15px;
			display: block;
			font-size: 16px;
		}
	}
	@media (max-width: 768px) {
		.seller-title {
			margin-left: 15px;
			display: block;
			font-size: 16px;
		}
	}
</style>
<?php } ?>

<!-- ==================== New Order Notification (styles) ==================== -->
<style>
.new-order-popup-stack {
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 99999;
    width: 340px;
    max-width: calc(100% - 40px);
    display: flex;
    flex-direction: column;
    gap: 12px;
    pointer-events: none;
}
.new-order-popup {
    display: none;
    width: 100%;
    background: #fff5eb;
    border: 2px solid #fb8b40;
    border-radius: 10px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.22);
    animation: newOrderSlideIn 0.35s ease;
    pointer-events: auto;
}
.new-order-popup.show { display: block; }
@keyframes newOrderSlideIn {
    from { transform: translateX(120%); opacity: 0; }
    to   { transform: translateX(0); opacity: 1; }
}
.new-order-popup__inner { padding: 18px 20px; position: relative; text-align: center; }
.new-order-popup__close {
    position: absolute; top: 6px; right: 10px; border: none; background: none;
    font-size: 22px; line-height: 1; cursor: pointer; color: #777;
}
.new-order-popup__close:hover { color: #222; }
.new-order-popup__icon { font-size: 36px; margin-bottom: 4px; }
.new-order-popup__title { margin: 0 0 4px; font-size: 16px; font-weight: 700; color: #b85300; }
.new-order-popup__list {
    list-style: none; padding: 0; margin: 10px 0; max-height: 160px; overflow-y: auto;
    text-align: left; background: rgba(255,255,255,0.75); border-radius: 6px;
}
.new-order-popup__list li { padding: 8px 10px; border-bottom: 1px solid rgba(0,0,0,0.06); font-size: 13px; color: #222; }
.new-order-popup__list li:last-child { border-bottom: none; }
.new-order-popup__meta { display: block; font-size: 11px; color: #555; margin-top: 2px; }
.new-order-popup__btn {
    display: inline-block; margin-top: 6px; padding: 8px 20px; border: none;
    border-radius: 6px; background: #fb8b40; color: #fff; font-weight: 600;
    cursor: pointer; font-size: 13px;
}
.new-order-popup__btn:hover { background: #e55c00; }

/* Distinct background & accent colors per service type */
.new-order-popup--food {
    background: #fff5eb;
    border-color: #fb8b40;
}
.new-order-popup--food .new-order-popup__title { color: #b85300; }
.new-order-popup--food .new-order-popup__btn { background: #fb8b40; }
.new-order-popup--food .new-order-popup__btn:hover { background: #e55c00; }

.new-order-popup--parcel {
    background: #e8f4ff;
    border-color: #1e88e5;
}
.new-order-popup--parcel .new-order-popup__title { color: #0d47a1; }
.new-order-popup--parcel .new-order-popup__btn { background: #1e88e5; }
.new-order-popup--parcel .new-order-popup__btn:hover { background: #1565c0; }

.new-order-popup--shipping {
    background: #e8f8f0;
    border-color: #0f9d58;
}
.new-order-popup--shipping .new-order-popup__title { color: #0b6b3a; }
.new-order-popup--shipping .new-order-popup__btn { background: #0f9d58; }
.new-order-popup--shipping .new-order-popup__btn:hover { background: #0b8043; }

.new-order-popup--ride {
    background: #f3ecff;
    border-color: #7e3af2;
}
.new-order-popup--ride .new-order-popup__title { color: #5521b5; }
.new-order-popup--ride .new-order-popup__btn { background: #7e3af2; }
.new-order-popup--ride .new-order-popup__btn:hover { background: #6c2bd9; }

/* ---- Sound-enable banner (shown only if browser blocks autoplay) ---- */
.sound-enable-banner {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 999999;
    background: #fb8b40;
    color: #fff;
    text-align: center;
    padding: 10px 16px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
}
.sound-enable-banner.show { display: block; }
.sound-enable-banner span { text-decoration: underline; }
</style>
</head>

<body>

<!-- Sound enable banner: shown only if the browser blocks autoplay -->
<div id="soundEnableBanner" class="sound-enable-banner">
    🔔 Click here to enable order notification sound <span>Enable Sound</span>
</div>

<div class="main-menu">
	<header class="header">
		<a href="home.php" class="logo"><i class="ico ti-shopping-cart"></i><?=$settings['app_name']?></a>
		<button type="button" class="button-close fa fa-times js__menu_close"></button>
	</header>
	<!-- /.header -->
	<div class="content">

		<div class="navigation">
			<h5 class="title">Navigation</h5>
			<!-- /.title -->
			<ul class="menu js__accordion">
			
				<li <?php if($page=="Home"){?> class="current" <?php } ?>>			
					<a class="waves-effect" href="home.php"><i class="menu-icon ti-dashboard"></i><span>Dashboard</span></a>
				</li>

				<?php if(!$is_sub_admin || !empty($permissions['orders']['read'])): ?>
				<li <?php if($page=="Orders"){?> class="current" <?php } ?>>		
					<a class="waves-effect" href="orders.php"><i class="menu-icon ti-shopping-cart"></i><span>Order</span><span class="notice notice-blue"><?php if(empty($res11[0]['active_orders_count'])){echo '0';}else{ echo $res11[0]['active_orders_count']; }?></span></a>
				</li>
				<?php if($_SESSION['role'] != 'seller'){ ?>
				<li <?php if($page=="Incomplete Orders" || $page=="Incomplete Orders & Payment Recovery"){?> class="current" <?php } ?>>
					<a class="waves-effect" href="incomplete-orders.php"><i class="menu-icon ti-alert"></i><span>Incomplete Order</span><span class="notice notice-blue"><?php if(empty($res11[0]['inactive_orders_count'])){echo '0';}else{ echo $res11[0]['inactive_orders_count']; }?></span></a>
				</li>
				<?php } ?>
			<?php endif; ?>
				<?php if($_SESSION['role'] != 'seller' && (!$is_sub_admin || !empty($permissions['delivery_boys']['read']))): ?>
				<li <?php if($page=="Parcel Requests" || $page=="Delete Parcel Request"){?> class="current" <?php } ?>>
					<a class="waves-effect" href="parcel-requests.php"><i class="menu-icon ti-package"></i><span>Parcel Orders</span><span class="notice notice-blue"><?php echo !empty($res_parcel_counts[0]['parcel_orders_count']) ? (int)$res_parcel_counts[0]['parcel_orders_count'] : 0; ?></span></a>
				</li>
				<li <?php if($page=="Shipping Requests"){?> class="current" <?php } ?>>
					<a class="waves-effect" href="shipping-requests.php"><i class="menu-icon ti-truck"></i><span>Shipping Orders</span><span class="notice notice-blue"><?php echo !empty($res_parcel_counts[0]['shipping_orders_count']) ? (int)$res_parcel_counts[0]['shipping_orders_count'] : 0; ?></span></a>
				</li>
				<li <?php if($page=="Passenger Rides"){?> class="current" <?php } ?>>
					<a class="waves-effect" href="passenger-rides.php"><i class="menu-icon fa fa-car"></i><span>Ride Orders</span><span class="notice notice-blue"><?php echo !empty($res_parcel_counts[0]['ride_orders_count']) ? (int)$res_parcel_counts[0]['ride_orders_count'] : 0; ?></span></a>
				</li>
				<?php endif; ?>
				<!-- Seller links -->
	<?php if($_SESSION['role'] =='seller'){ ?>
		<?php 
		$is_admin_mode_menu = (isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes');
		if($is_admin_mode_menu){ 
		?>
				<li <?php if($page=="Manage Category"){?> class="current" <?php } ?>>
					<a class="waves-effect" href="manage-category.php"><i class="menu-icon ti-view-list-alt"></i><span>Manage Category</span></a>
				</li>

				<li <?php if($page=="Add Product" || $page=="Products" || $page=="Product Order" || $page=="Min. Stock Products" || $page=="Bulk Upload Products"){?> class="active" <?php } ?>>
				<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-package"></i><span>Products</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Add Product" || $page=="Products" || $page=="Product Order" || $page=="Min. Stock Products" || $page=="Bulk Upload Products"){?> style="display: block;" <?php }?>>
						<li <?php if($page=="Add Product"){?> class="current"<?php } ?>>				
							<a href="add-product.php" <?php if($page=="Add Product"){?>class="active"<?php } ?>>Add Product</a>
						</li>
						<li <?php if($page=="Products"){?>class="current" <?php }?>>
							<a href="products.php" <?php if($page=="Products"){?>class="active"<?php }?>>Manage Products</a>
						</li>			
						<li <?php if($page=="Min. Stock Products"){?>class="current"<?php } ?>>
							<a href="min-stock-products.php" <?php if($page=="Min. Stock Products"){?>class="active"<?php } ?>>Min. Stock Products</a>
						</li>	
						<li <?php if($page=="Product Order"){?>class="current"<?php } ?>>
							<a href="products-order.php" <?php if($page=="Product Order"){?>class="active"<?php } ?>>Products Order</a>
						</li>
						<li <?php if($page=="Bulk Upload Products"){?>class="current"<?php } ?>>
							<a href="bulk-edit-product.php" <?php if($page=="Bulk Upload Products"){?>class="active"<?php } ?>>Bulk Edit Products</a>
						</li>
					</ul>
				</li>
		<?php } else { ?>
				<li <?php if($page=="Products"){?> class="current" <?php } ?>>
					<a class="waves-effect" href="products.php"><i class="menu-icon ti-package"></i><span>Products</span></a>
				</li>
		<?php } ?>
	<?php }else{ ?>

				<?php if(!$is_sub_admin || !empty($permissions['categories']['read'])): ?>
				<li <?php if($page=="Main Categories Order" || $page=="Main Category" || $page=="Add Main Category" || $page=="Edit Main Category"){?> class="active" <?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-view-list-alt"></i><span>Main Categories</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Main Categories Order" || $page=="Main Category" || $page=="Add Main Category"  || $page=="Edit Main Category"){?> style="display: block;" <?php } ?>>				
						<li <?php if($page=="Main Category" || $page=="Add Main Category"  || $page=="Edit Main Category"){?> class="current" <?php }?>>
							<a class="waves-effect" href="main_categories.php"><i class="menu-icon ti-direction"></i><span>Manage Categories</span></a>
						</li>
						
						<li <?php if($page=="Main Categories Order"){?>class="current" <?php } ?>>
							<a class="waves-effect" href="maincategoriesorder.php"><i class="menu-icon ti-direction"></i><span>Main Categories Order</span></a>
						</li>
					</ul>
				</li>
				<?php endif; ?>

				<?php if(!$is_sub_admin || !empty($permissions['categories']['read'])): ?>
				<li <?php if($page=="Categories" || $page=="Categories Order"){?>class="active" <?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-view-list-alt"></i><span>Categories</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content"  <?php if($page=="Categories" || $page=="Categories Order"){?>style="display: block;"<?php } ?>>					
						<li <?php if($page=="Categories"){?> class="current" <?php } ?>>
							<a class="waves-effect" href="categories.php"><i class="menu-icon ti-direction"></i><span>Manage Categories</span></a>
						</li>				
						<li <?php if($page=="Categories Order"){?>class="current" <?php } ?>>
							<a class="waves-effect" href="categoriesorder.php"><i class="menu-icon ti-direction"></i><span>Categories Order</span></a>
						</li>
					</ul>
				</li>
				<?php endif; ?>

				<?php if(!$is_sub_admin || !empty($permissions['categories']['read'])): ?>
					<li <?php if($page=="Brands"){?> class="current" <?php } ?>>     			
						<a class="waves-effect" href="brands.php"><i class="menu-icon ti-apple"></i><span>Brands</span></a>
					</li>
				<?php endif; ?>
				
				<?php if(!$is_sub_admin || !empty($permissions['settings']['read'])): ?>
				<li <?php if($page=="Delivery Method"){?>class="current" <?php } ?>>    			
					<a class="waves-effect" href="delivery_method.php"><i class="menu-icon ti-truck"></i><span>Delivery Method</span></a>
				</li>
				<?php endif; ?>

				<?php if(!$is_sub_admin || !empty($permissions['customers']['read'])): ?>
				<li <?php if($page=="Customers" || $page=="Manage Customer Wallet" || $page=="Customer Referral Report" || $page=="Loyalty Points" || $page=="Create Order"){?>class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-user"></i><span>Customers</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Customers" || $page=="Manage Customer Wallet" || $page=="Customer Referral Report"  || $page=="Loyalty Points" || $page=="Create Order"){?>style="display: block;"<?php } ?>>				
						<li <?php if($page=="Create Order"){?>class="current"<?php } ?>>
							<a <?php if($page=="Create Order"){?>class="active" <?php } ?> href="create-order.php"><i class="menu-icon ti-shopping-cart-full"></i><span>Create Order</span></a>
						</li>
						<li <?php if($page=="Customers" || $page=="Edit Customer"){?>class="current"<?php } ?>>
							<a  <?php if($page=="Customers" || $page=="Edit Customer"){?>class="active" <?php } ?> href="customers.php">Customers</a>
						</li>					
						<li <?php if($page=="Manage Customer Wallet"){?>class="current"<?php } ?>>
							<a <?php if($page=="Manage Customer Wallet"){?>class="active"<?php } ?> href="manage-customer-wallet.php">Manage Customer Wallet</a>
						</li>
						<li <?php if($page=="Loyalty Points"){?>class="current"<?php } ?>>
							<a <?php if($page=="Loyalty Points"){?>class="active"<?php } ?> href="loyaltypoint.php">Loyalty Points</a>
						</li>					
						<li <?php if($page=="Customer Referral Report"){?>class="current"<?php } ?>>
							<a <?php if($page=="Customer Referral Report"){?>class="active"<?php } ?> href="customer_refferal_report.php">Customer Referral Report</a>
						</li>
					</ul>
				</li>
				<?php endif; ?>

				<?php if(!$is_sub_admin || !empty($permissions['products']['read'])): ?>
				<li <?php if($page=="Products Unlisted"){?> class="current" <?php } ?>>     			
						<a class="waves-effect" href="products_unlisted.php"><i class="menu-icon ti-view-list-alt"></i><span>Unlisted Products</span></a>
					</li>
				<?php endif; ?>
				
	<?php }?>
			</ul>

	<?php if($_SESSION['role'] !='seller'){ ?>
			<h5 class="title">User Interface</h5>
			<ul class="menu js__accordion">
				
				<?php if(!$is_sub_admin || !empty($permissions['home_sliders']['read'])): ?>
				<li <?php if($page=="Main Slider Images"){?>class="current" <?php } ?>>			
					<a class="waves-effect" href="main-slider.php"><i class="menu-icon ti-image"></i><span>Home Slider Images</span></a>
				</li>
			<?php endif; ?>
			<?php if(!$is_sub_admin || !empty($permissions['promo_codes']['read'])): ?>
				<li <?php if($page=="Promo Code"){?>class="current" <?php } ?>>
					<a class="waves-effect" href="promo-code.php"><i class="menu-icon ti-wand"></i><span>Promo code</span></a>
				</li>
			<?php endif; ?>				
			<?php if(!$is_sub_admin || !empty($permissions['delivery_boys']['read'])): ?>
				<li <?php if($page=="Sellers" || $page=="Edit Seller" || $page=="Seller Order"){?> class="active" <?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-user"></i><span>Sellers</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Sellers" || $page=="Edit Seller" || $page=="Seller Order"){?> style="display: block;" <?php } ?>>
					<li <?php if($page=="Sellers" || $page=="Edit Seller"){?> class="current" <?php } ?>>
						<a class="waves-effect" <?php if($page=="Sellers" || $page=="Edit Seller"){?> class="active" <?php } ?> href="sellers.php"><i class="menu-icon ti-direction"></i><span>Manage Sellers</span></a>
					</li>
					<li <?php if($page=="Seller Order"){?> class="current" <?php } ?>>
						<a class="waves-effect" <?php if($page=="Seller Order"){?> class="active" <?php } ?> href="seller-order.php"><i class="menu-icon ti-bar-chart-alt"></i><span>Seller Order</span></a>
					</li>
				</ul>
				<?php endif; ?>
				
				<?php if(!$is_sub_admin || !empty($permissions['delivery_boys']['read'])): ?>
				<li <?php if($page=="Delivery Boys" || $page=="Fund Transfer"){?> class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-user"></i><span>Delivery Boys</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Delivery Boys" || $page=="Fund Transfer"){?>style="display: block;"<?php } ?>>
						<li <?php if($page=="Delivery Boys"){?>class="current"<?php } ?>><a <?php if($page=="Delivery Boys"){?>class="active"<?php } ?> href="delivery-boys.php">Manage Delivery Boys</a></li>
						<li <?php if($page=="Fund Transfer"){?>class="current"<?php } ?>><a  <?php if($page=="Fund Transfer"){?>class="active"<?php } ?> href="fund-transfers.php">Fund Transfers</a></li>
					</ul>
				</li>
				<?php endif; ?>

				<?php if(!$is_sub_admin || !empty($permissions['delivery_boys']['read'])): ?>
				<li <?php if($page=="Parcel Pickup" || $page=="Add Parcel Item Type" || $page=="Edit Parcel Item Type" || $page=="Shipping Vehicles" || $page=="Add Shipping Vehicle" || $page=="Edit Shipping Vehicle" || $page=="Shipping Cargo Types" || $page=="Parcel Settings" || $page=="Edit Parcel Settings" || $page=="Parcel Transactions" || $page=="Parcel Payment Methods Settings" || $page=="Passenger Ride Pricing"){?> class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-package"></i><span>Pickup &amp; Shipping</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Parcel Pickup" || $page=="Add Parcel Item Type" || $page=="Edit Parcel Item Type" || $page=="Shipping Vehicles" || $page=="Add Shipping Vehicle" || $page=="Edit Shipping Vehicle" || $page=="Shipping Cargo Types" || $page=="Parcel Settings" || $page=="Edit Parcel Settings" || $page=="Parcel Transactions" || $page=="Parcel Payment Methods Settings" || $page=="Passenger Ride Pricing"){?>style="display: block;"<?php } ?>>
						<li <?php if($page=="Shipping Vehicles" || $page=="Add Shipping Vehicle" || $page=="Edit Shipping Vehicle"){?>class="current"<?php } ?>><a <?php if($page=="Shipping Vehicles" || $page=="Add Shipping Vehicle" || $page=="Edit Shipping Vehicle"){?>class="active"<?php } ?> href="shipping-vehicles.php">Shipping Vehicles</a></li>
						<li <?php if($page=="Shipping Cargo Types"){?>class="current"<?php } ?>><a <?php if($page=="Shipping Cargo Types"){?>class="active"<?php } ?> href="shipping-goods-types.php">Shipping Cargo Types</a></li>
						<li <?php if($page=="Parcel Pickup" || $page=="Add Parcel Item Type" || $page=="Edit Parcel Item Type"){?>class="current"<?php } ?>><a <?php if($page=="Parcel Pickup" || $page=="Add Parcel Item Type" || $page=="Edit Parcel Item Type"){?>class="active"<?php } ?> href="parcel-item-types.php">Parcel Item Types</a></li>
						<li <?php if($page=="Parcel Transactions"){?>class="current"<?php } ?>><a <?php if($page=="Parcel Transactions"){?>class="active"<?php } ?> href="parcel-transactions.php">Transactions</a></li>
						<li <?php if($page=="Parcel Settings" || $page=="Edit Parcel Settings"){?>class="current"<?php } ?>><a <?php if($page=="Parcel Settings" || $page=="Edit Parcel Settings"){?>class="active"<?php } ?> href="parcel-settings.php">Settings</a></li>
						<li <?php if($page=="Parcel Payment Methods Settings"){?>class="current"<?php } ?>><a <?php if($page=="Parcel Payment Methods Settings"){?>class="active"<?php } ?> href="parcel-payment-methods.php">Payment Methods</a></li>
						<li <?php if($page=="Passenger Ride Pricing"){?>class="current"<?php } ?>><a <?php if($page=="Passenger Ride Pricing"){?>class="active"<?php } ?> href="service-pricing.php"><i class="fa fa-car"></i> Passenger Ride Pricing</a></li>
					</ul>
				</li>
				<?php endif; ?>
				
				<?php if(!$is_sub_admin || !empty($permissions['notifications']['read'])): ?>
				<li <?php if($page=="Fire Base Notifications"){?>class="current"<?php } ?>>
					<a class="waves-effect" href="notification.php"><i class="menu-icon ti-bell"></i><span>Send notification</span></a>
				</li>
			<?php endif; ?>
			<?php if(!$is_sub_admin || !empty($permissions['transactions']['read'])): ?>
				<li <?php if($page=="Transactions"){?>class="current"<?php } ?>>
					<a class="waves-effect" href="transaction.php"><i class="menu-icon ti-list"></i><span>Transaction</span></a>
				</li>
				<li <?php if($page=="Wallet Transactions"){?>class="current"<?php } ?>>
					<a class="waves-effect" href="wallet-transactions.php"><i class="menu-icon ti-gift"></i><span>Wallet Transactions</span></a>
				</li>
			<?php endif; ?>				
				
				<?php if(!$is_sub_admin || !empty($permissions['settings']['read'])): ?>
				<li <?php if($page=="Store Settings" || $page=="Landing Page Settings" || $page=="Payment Methods Settings" || $page=="Time Slots" || $page=="Notification Settings" || $page=="Contact Us" || $page=="Privacy Policy" || $page=="About US" || $page=="Zone Settings"){?>class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-settings"></i><span>System</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Store Settings" || $page=="Landing Page Settings" || $page=="Payment Methods Settings" || $page=="Time Slots" || $page=="Notification Settings" || $page=="Contact Us" || $page=="Privacy Policy" || $page=="About US" || $page=="Zone Settings"){?>style="display: block;"<?php } ?>>
						<li <?php if($page=="Store Settings"){?>class="current"<?php } ?>><a <?php if($page=="Store Settings"){?>class="active"<?php } ?> href="settings.php">Store Settings</a></li>
						<li <?php if($page=="Landing Page Settings"){?>class="current"<?php } ?>><a <?php if($page=="Landing Page Settings"){?>class="active"<?php } ?> href="landing-settings.php">Landing Page Settings</a></li>
						<li <?php if($page=="Payment Methods Settings"){?>class="current"<?php } ?>><a <?php if($page=="Payment Methods Settings"){?>class="active"<?php } ?> href="payment-methods-setting.php">Food Payment Methods</a></li>
						<li <?php if($page=="Time Slots"){?>class="current"<?php } ?>><a <?php if($page=="Time Slots"){?>class="active"<?php } ?> href="time-slots.php">Time slots</a></li>
						<li <?php if($page=="Notification Settings"){?>class="current"<?php } ?>><a <?php if($page=="Notification Settings"){?>class="active"<?php } ?> href="notification-settings.php">Notification Settings</a></li>
						<li <?php if($page=="Contact Us"){?>class="current"<?php } ?>><a <?php if($page=="Contact Us"){?>class="active"<?php } ?> href="contact-us.php">Contact Us</a></li>
						<li <?php if($page=="Privacy Policy"){?>class="current"<?php } ?>><a <?php if($page=="Privacy Policy"){?>class="active"<?php } ?> href="privacy-policy.php">Privacy Policy</a></li>
<li <?php if($page=="About US"){?>class="current"<?php } ?>><a <?php if($page=="About US"){?>class="active"<?php } ?> href="about-us.php">About Us</a></li>
						<?php if(!$is_sub_admin || !empty($permissions['zones']['read'])): ?>
						<li <?php if($page=="Zone Settings"){?>class="current"<?php } ?>><a <?php if($page=="Zone Settings"){?>class="active"<?php } ?> href="zone-settings.php">Zone Settings</a></li>
						<?php endif; ?>
					</ul>
				</li>
				<?php endif; ?>				
				<?php if(!$is_sub_admin || !empty($permissions['locations']['read']) || !empty($permissions['zones']['read'])): ?>
				<li <?php if($page=="Cities" || $page=="Areas" || $page=="State" || $page=="Routes" || $page=="Zones"){?>class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-location-pin"></i><span>Location</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Cities" || $page=="Areas" || $page=="State" || $page=="Routes" || $page=="Zones"){?>style="display: block;"<?php } ?>>
						<li <?php if($page=="State"){?>class="current"<?php } ?>><a <?php if($page=="State"){?>class="active"<?php } ?> href="state.php">States</a></li>				
						<li <?php if($page=="Cities"){?>class="current"<?php } ?>><a <?php if($page=="Cities"){?>class="active"<?php } ?> href="city.php">Cities</a></li>
					    <li <?php if($page=="Areas"){?>class="current"<?php } ?>><a <?php if($page=="Areas"){?>class="active"<?php } ?> href="areas.php">Area</a></li>
					    <li <?php if($page=="Zones"){?>class="current"<?php } ?>><a <?php if($page=="Zones"){?>class="active"<?php } ?> href="zones.php">Zones</a></li>
					</ul>
				</li>
				<?php endif; ?>
				
				<?php if(!$is_sub_admin || !empty($permissions['reports']['read'])): ?>
				<li <?php if($page=="Sales Report" || $page=="Delivery Boy Report"){?>class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-agenda"></i><span>Reports</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Sales Report" || $page=="Delivery Boy Report" || $page=="Invoice Reports" || $page=="High Buying Customers Report" || $page=="Highest Selling Products Report" || $page=="Month wise Product Sales Report"){?>style="display: block;"<?php } ?>>
						<li <?php if($page=="Sales Report"){?>class="current"<?php }?>><a <?php if($page=="Sales Report"){?>class="active"<?php }?> href="sales-report.php">Sales Report</a></li>
						<li <?php if($page=="Delivery Boy Report"){?>class="current"<?php }?>><a <?php if($page=="Delivery Boy Report"){?>class="active"<?php }?> href="delivery-boy-report.php">Delivery Boy Report</a></li>
					</ul>
				</li>
				<?php endif; ?>
				
			<?php if(!$is_sub_admin || !empty($permissions['faqs']['read'])): ?>
			<li <?php if($page=="Frequently Asked Questions"){?>class="current" <?php } ?>>
				<a class="waves-effect" href="faq.php"><i class="menu-icon ti-info"></i><span>FAQs</span>
				<?php 
                            $query="select * from faq where status=1 ";
                            $db->sql($query);
                            $result=$db->getResult();
                            $count=$db->numRows($result);
                            if($count)
                            { ?>
                        <span class="notice notice-blue"><?php echo $count; ?></span>
                        <?php	} ?>
						</a>
			</li>
			<?php endif; ?>
		</ul>
	<?php } ?>
	<?php if($_SESSION['role'] == 'super admin'){ ?>
			<h5 class="title">Admin Management</h5>
			<ul class="menu js__accordion">
				<li <?php if($page=="Admin Management"){?>class="current" <?php } ?>>
					<a class="waves-effect" href="users.php"><i class="menu-icon ti-user"></i><span>Manage Sub Admins</span></a>
				</li>
			</ul>
	<?php } ?>
	<?php if($_SESSION['role'] =='seller'){ ?>
			<h5 class="title">Additions</h5>
			<ul class="menu js__accordion">		
				<li <?php if($page=="Product Rating"){?> class="current" <?php } ?>>    			
					<a class="waves-effect" href="product_rating.php"><i class="menu-icon ti-star"></i><span>Product Rating</span></a>
				</li>	
				<li <?php if($page=="Seller Store Setting"){?>class="current"<?php } ?>>
					<a class="waves-effect" href="seller-store-settings.php"><i class="menu-icon ti-settings"></i><span>Settings</span></a>
				</li>						
				<li <?php if($page=="Sales Report" || $page=="Invoice Reports" || $page=="High Buying Customers Report" || $page=="Highest Selling Products Report" || $page=="Month wise Product Sales Report"){?>class="active"<?php } ?>>
					<a class="waves-effect parent-item js__control" href="#"><i class="menu-icon ti-agenda"></i><span>Reports</span><span class="menu-arrow fa fa-angle-down"></span></a>
					<ul class="sub-menu js__content" <?php if($page=="Sales Report" || $page=="Delivery Boy Report" || $page=="Invoice Reports" || $page=="High Buying Customers Report" || $page=="Highest Selling Products Report" || $page=="Month wise Product Sales Report"){?>style="display: block;"<?php } ?>>
						<li <?php if($page=="Sales Report"){?>class="current"<?php }?>><a <?php if($page=="Sales Report"){?>class="active"<?php }?> href="sales-report.php">Sales Report</a></li>
						<?php if(isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes'){ ?>
						<li <?php if($page=="Invoice Reports"){?>class="current"<?php }?>><a <?php if($page=="Invoice Reports"){?>class="active"<?php }?> href="invoices.php">Invoice Report</a></li>
						<?php } ?>
						<li <?php if($page=="High Buying Customers Report"){?>class="current"<?php }?>><a <?php if($page=="High Buying Customers Report"){?>class="active"<?php }?> href="high-buying-customer.php">High Buying Customers</a></li>
						<li <?php if($page=="Highest Selling Products Report"){?>class="current"<?php }?>><a  <?php if($page=="Highest Selling Products Report"){?>class="active"<?php } ?> href="high-sell-products.php">Highest Selling Products</a></li>
					</ul>
				</li>
			</ul>
	<?php } ?>
		</div>
		<!-- /.navigation -->
	</div>
	<!-- /.content -->
</div>
<!-- /.main-menu -->
<div class="fixed-navbar">
	<div class="pull-left">
		<button type="button" class="menu-mobile-button glyphicon glyphicon-menu-hamburger js__menu_mobile"></button>
		<h1 class="page-title"><?=$page?> <span class="seller-title"><?php if($_SESSION['role'] =='seller'){ echo htmlspecialchars($seller_restaurant_name); } ?></span></h1>
	</div>
	<div class="pull-right">
		<div class="ico-item">
			<?=$_SESSION['role'];?> <i class="ti-user"></i>
			<ul class="sub-ico-item">
				<?php if($_SESSION['role'] !='seller'){ ?>
				<li><a class="" href="admin-profile.php">Edit Profile</a></li>
				<li><a href="settings.php">Settings</a></li>
				<?php }?>
				<?php if($_SESSION['role'] =='seller' && $_SESSION['secretlogin'] =='yes'){ ?>
				<li><a href="login_as_seller.php?id=<?php echo $_SESSION['id']; ?>">Back To Admin</a></li>
				<?php }?>
				<li><a href="logout.php">Log Out</a></li>
			</ul>
		</div>
	</div>
</div>

<!-- ==================== New Order Notification (markup) ==================== -->
<!-- SIMPLE MP3 METHOD: just point src at your mp3 file -->
<audio id="newOrderSound" preload="auto">
    <source src="assets/sounds/notification.mp3" type="audio/mpeg">
</audio>

<div id="newOrderPopupStack" class="new-order-popup-stack">
    <div id="newOrderPopup_food" class="new-order-popup new-order-popup--food">
        <div class="new-order-popup__inner">
            <button type="button" class="new-order-popup__close" onclick="closeNewOrderPopup('food')">&times;</button>
            <div class="new-order-popup__icon">🛒</div>
            <h3 class="new-order-popup__title">New Food Order Received!</h3>
            <ul id="newOrderList_food" class="new-order-popup__list"></ul>
            <button type="button" class="new-order-popup__btn" onclick="goToNewOrders('food')">View Food Orders</button>
        </div>
    </div>

    <div id="newOrderPopup_parcel" class="new-order-popup new-order-popup--parcel">
        <div class="new-order-popup__inner">
            <button type="button" class="new-order-popup__close" onclick="closeNewOrderPopup('parcel')">&times;</button>
            <div class="new-order-popup__icon">📦</div>
            <h3 class="new-order-popup__title">New Parcel Order Received!</h3>
            <ul id="newOrderList_parcel" class="new-order-popup__list"></ul>
            <button type="button" class="new-order-popup__btn" onclick="goToNewOrders('parcel')">View Parcel Requests</button>
        </div>
    </div>

    <div id="newOrderPopup_shipping" class="new-order-popup new-order-popup--shipping">
        <div class="new-order-popup__inner">
            <button type="button" class="new-order-popup__close" onclick="closeNewOrderPopup('shipping')">&times;</button>
            <div class="new-order-popup__icon">🚚</div>
            <h3 class="new-order-popup__title">New Shipping Order Received!</h3>
            <ul id="newOrderList_shipping" class="new-order-popup__list"></ul>
            <button type="button" class="new-order-popup__btn" onclick="goToNewOrders('shipping')">View Shipping Requests</button>
        </div>
    </div>

    <div id="newOrderPopup_ride" class="new-order-popup new-order-popup--ride">
        <div class="new-order-popup__inner">
            <button type="button" class="new-order-popup__close" onclick="closeNewOrderPopup('ride')">&times;</button>
            <div class="new-order-popup__icon">🚗</div>
            <h3 class="new-order-popup__title">New Ride Request Received!</h3>
            <ul id="newOrderList_ride" class="new-order-popup__list"></ul>
            <button type="button" class="new-order-popup__btn" onclick="goToNewOrders('ride')">View Passenger Rides</button>
        </div>
    </div>
</div>

<script>
(function () {
    // Unique per logged-in user so multiple accounts on the same
    // browser don't clash with each other's "last seen" order id.
    var USER_SUFFIX        = <?php echo json_encode((int) $_SESSION['id'] . '_' . (isset($_SESSION['role']) ? $_SESSION['role'] : '')); ?>;
    var STORAGE_KEY        = 'lastOrderId_' + USER_SUFFIX;
    var PARCEL_STORAGE_KEY = 'lastParcelId_' + USER_SUFFIX;
    var SOUND_UNLOCKED_KEY = 'soundUnlocked_<?php echo (int) $_SESSION['id']; ?>';
    var CURRENCY_SYMBOL    = <?php echo json_encode(!empty($settings['currency']) ? $settings['currency'] : '₹'); ?>;
    var CHECK_INTERVAL     = 5000; // 5 seconds
    var initialized        = false;
    var soundUnlocked      = sessionStorage.getItem(SOUND_UNLOCKED_KEY) === '1';

    var SERVICE_CONFIG = {
        food:     { popupId: 'newOrderPopup_food',     listId: 'newOrderList_food',     url: 'orders.php',            label: 'New Food Order' },
        parcel:   { popupId: 'newOrderPopup_parcel',   listId: 'newOrderList_parcel',   url: 'parcel-requests.php',   label: 'New Parcel Order' },
        shipping: { popupId: 'newOrderPopup_shipping', listId: 'newOrderList_shipping', url: 'shipping-requests.php', label: 'New Shipping Order' },
        ride:     { popupId: 'newOrderPopup_ride',     listId: 'newOrderList_ride',     url: 'passenger-rides.php',   label: 'New Ride Request' }
    };

    function getLastId() {
        var v = localStorage.getItem(STORAGE_KEY);
        return v ? parseInt(v, 10) : 0;
    }
    function setLastId(id) {
        localStorage.setItem(STORAGE_KEY, id);
    }
    function getLastParcelId() {
        var v = localStorage.getItem(PARCEL_STORAGE_KEY);
        return v ? parseInt(v, 10) : 0;
    }
    function setLastParcelId(id) {
        localStorage.setItem(PARCEL_STORAGE_KEY, id);
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function playSound() {
        var audio = document.getElementById('newOrderSound');
        if (!audio) return;

        audio.currentTime = 0;
        var playPromise = audio.play();

        if (playPromise !== undefined) {
            playPromise.then(function () {
                soundUnlocked = true;
                sessionStorage.setItem(SOUND_UNLOCKED_KEY, '1');
            }).catch(function (err) {
                console.warn('Notification sound blocked by browser:', err);
                showSoundBanner();
            });
        }
    }

    function showSoundBanner() {
        if (soundUnlocked) return;
        document.getElementById('soundEnableBanner').classList.add('show');
    }

    function unlockSound() {
        var audio = document.getElementById('newOrderSound');
        if (!audio) return;
        audio.play().then(function () {
            audio.pause();
            audio.currentTime = 0;
            soundUnlocked = true;
            sessionStorage.setItem(SOUND_UNLOCKED_KEY, '1');
            document.getElementById('soundEnableBanner').classList.remove('show');
        }).catch(function (err) {
            console.warn('Still could not unlock sound:', err);
        });
    }

    // Clicking the banner unlocks + tests sound immediately
    document.getElementById('soundEnableBanner').addEventListener('click', unlockSound);

    // Any click anywhere on the page also unlocks it (extra safety net)
    document.addEventListener('click', function once() {
        unlockSound();
        document.removeEventListener('click', once);
    }, { once: true });

    function showPopupForType(type, orders) {
        var cfg = SERVICE_CONFIG[type];
        if (!cfg || !orders || !orders.length) return;
        var list = document.getElementById(cfg.listId);
        var popup = document.getElementById(cfg.popupId);
        if (!list || !popup) return;

        list.innerHTML = '';
        orders.forEach(function (o) {
            var li = document.createElement('li');
            var line = '<strong>Order #' + escapeHtml(o.order_number) + '</strong>';
            if (o.customer_name) { line += '<br>' + escapeHtml(o.customer_name); }
            if (o.amount !== '' && o.amount !== null && o.amount !== undefined) {
                line += ' &mdash; ' + escapeHtml(CURRENCY_SYMBOL) + escapeHtml(o.amount);
            }
            if (o.detail) {
                line += '<span class="new-order-popup__meta">' + escapeHtml(o.detail) + '</span>';
            }
            li.innerHTML = line;
            list.appendChild(li);
        });
        popup.classList.add('show');

        if (typeof Notification !== 'undefined' && Notification.permission === 'granted') {
            try {
                var first = orders[0];
                var body = orders.length === 1
                    ? ('Order #' + first.order_number + (first.customer_name ? ' - ' + first.customer_name : ''))
                    : (orders.length + ' new orders received');
                new Notification(cfg.label, { body: body });
            } catch (e) {}
        }
    }

    window.closeNewOrderPopup = function (type) {
        if (type && SERVICE_CONFIG[type]) {
            var el = document.getElementById(SERVICE_CONFIG[type].popupId);
            if (el) el.classList.remove('show');
            return;
        }
        Object.keys(SERVICE_CONFIG).forEach(function (k) {
            var el = document.getElementById(SERVICE_CONFIG[k].popupId);
            if (el) el.classList.remove('show');
        });
    };

    window.goToNewOrders = function (type) {
        var cfg = (type && SERVICE_CONFIG[type]) ? SERVICE_CONFIG[type] : SERVICE_CONFIG.food;
        window.location.href = cfg.url;
    };

    function checkNewOrders() {
        $.ajax({
            url: 'check-new-order.php',
            method: 'GET',
            data: {
                last_id: getLastId(),
                last_parcel_id: getLastParcelId()
            },
            dataType: 'json',
            success: function (res) {
                if (!res) return;

                var serverLastId = parseInt(res.last_id || 0, 10);
                var serverLastParcelId = parseInt(res.last_parcel_id || 0, 10);

                // First run on this page load: just record the current
                // baselines so we don't alert for orders already known.
                if (!initialized) {
                    initialized = true;
                    setLastId(serverLastId);
                    setLastParcelId(serverLastParcelId);
                    return;
                }

                var hasAnyNew = false;

                if (res.count > 0 && res.new_orders && res.new_orders.length) {
                    hasAnyNew = true;
                    showPopupForType('food', res.new_orders);

                    // Bump the sidebar badge(s) next to Order / Incomplete Order
                    $('.navigation a[href="orders.php"] .notice, .navigation a[href="incomplete-orders.php"] .notice')
                        .each(function () {
                            var current = parseInt($(this).text(), 10) || 0;
                            $(this).text(current + res.count);
                        });
                }

                if (res.parcel_count > 0 && res.new_parcel_orders && res.new_parcel_orders.length) {
                    hasAnyNew = true;
                    showPopupForType('parcel', res.new_parcel_orders);
                    $('.navigation a[href="parcel-requests.php"] .notice').each(function () {
                        var current = parseInt($(this).text(), 10) || 0;
                        $(this).text(current + res.parcel_count);
                    });
                }

                if (res.shipping_count > 0 && res.new_shipping_orders && res.new_shipping_orders.length) {
                    hasAnyNew = true;
                    showPopupForType('shipping', res.new_shipping_orders);
                    $('.navigation a[href="shipping-requests.php"] .notice').each(function () {
                        var current = parseInt($(this).text(), 10) || 0;
                        $(this).text(current + res.shipping_count);
                    });
                }

                if (res.ride_count > 0 && res.new_ride_orders && res.new_ride_orders.length) {
                    hasAnyNew = true;
                    showPopupForType('ride', res.new_ride_orders);
                    $('.navigation a[href="passenger-rides.php"] .notice').each(function () {
                        var current = parseInt($(this).text(), 10) || 0;
                        $(this).text(current + res.ride_count);
                    });
                }

                if (hasAnyNew) {
                    playSound();
                }

                setLastId(Math.max(getLastId(), serverLastId));
                setLastParcelId(Math.max(getLastParcelId(), serverLastParcelId));
            }
        });
    }

    $(document).ready(function () {
        checkNewOrders(); // establish baselines immediately
        setInterval(checkNewOrders, CHECK_INTERVAL);
    });
})();
</script>

<div id="wrapper">
	<div class="main-content">