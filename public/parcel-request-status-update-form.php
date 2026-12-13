<style>
    .parcel-detail-card{margin-bottom:16px;}
    .parcel-detail-card .box-body{display:flex;flex-wrap:wrap;}
    .parcel-detail-card .kv{padding:6px 18px 6px 0;min-width:140px;}
    .parcel-detail-card .kv b{display:block;font-size:11px;text-transform:uppercase;color:#888;}
    .parcel-detail-card .kv span{font-size:14px;color:#333;}
    body.dark .parcel-detail-card .kv span{color:#eee;}
</style>
<div id="content" class="container col-md-12">
	<?php
		include_once('includes/custom-functions.php');
		include_once('includes/parcel-order-helper.php');
		$fn = new custom_functions;

		$flash_success = "";
		$flash_error = "";

		if(isset($_GET['id'])){
			$ID = (int)$_GET['id'];
		}else{
			$ID = 0;
		}

		if($ID > 0){
			$sql_query = "SELECT pr.*, (SELECT name FROM users u WHERE u.id = pr.user_id) AS user_name, (SELECT mobile FROM users u WHERE u.id = pr.user_id) AS user_mobile, (SELECT name FROM delivery_boys b WHERE b.id = pr.delivery_boy_id) AS delivery_boy_name, (SELECT mobile FROM delivery_boys b WHERE b.id = pr.delivery_boy_id) AS delivery_boy_mobile FROM `parcel_requests` pr WHERE pr.id = ".$ID;
			$db->sql($sql_query);
			$res = $db->getResult();
			if(count($res) == 0){
				echo '<div class="alert alert-danger">Request not found.</div>';
				$db->disconnect();
				return false;
			}
			$order = $res[0];
		}else{
			echo '<div class="alert alert-danger">Request id is required.</div>';
			$db->disconnect();
			return false;
		}

		$service_type = normalize_parcel_service_type(isset($order['service_type']) ? $order['service_type'] : (isset($_GET['type']) ? $_GET['type'] : 'parcel'));
		$back_url = ($service_type === 'passenger') ? 'passenger-rides.php' : (($service_type === 'shipping') ? 'shipping-requests.php' : 'parcel-requests.php');
		$service_title = ($service_type === 'passenger') ? 'Passenger Ride' : (($service_type === 'shipping') ? 'Shipping Request' : 'Parcel Request');

		if(isset($_POST['update_parcel_status'])){
			$new_status = (isset($_POST['parcel_status'])) ? $fn->xss_clean($_POST['parcel_status']) : "";
			$otp = (isset($_POST['delivery_otp'])) ? trim($fn->xss_clean($_POST['delivery_otp'])) : "";
			$assigned_boy = (isset($_POST['delivery_boy_id']) && $_POST['delivery_boy_id'] !== '') ? (int)$_POST['delivery_boy_id'] : 0;

			$update_res = admin_update_parcel_service_order($db, $fn, $ID, $new_status, $assigned_boy, array(
				'require_otp' => false,
				'otp' => $otp,
			));
			if (!empty($update_res['error'])) {
				$flash_error = $update_res['message'];
			} else {
				$flash_success = $update_res['message'];
			}

			// reload fresh data
			$sql_query = "SELECT pr.*, (SELECT name FROM users u WHERE u.id = pr.user_id) AS user_name, (SELECT mobile FROM users u WHERE u.id = pr.user_id) AS user_mobile, (SELECT name FROM delivery_boys b WHERE b.id = pr.delivery_boy_id) AS delivery_boy_name, (SELECT mobile FROM delivery_boys b WHERE b.id = pr.delivery_boy_id) AS delivery_boy_mobile FROM `parcel_requests` pr WHERE pr.id = ".$ID;
			$db->sql($sql_query);
			$res = $db->getResult();
			$order = $res[0];
		}

		$status_labels = get_parcel_service_statuses($service_type);
		$current_status = strtolower(trim((string)$order['status']));
		if ($current_status === 'confirmed') $current_status = 'accepted';
		if ($service_type === 'passenger' && ($current_status === 'pending' || $current_status === '')) $current_status = 'searching';
		$status_label = isset($status_labels[$current_status]) ? $status_labels[$current_status] : ucwords($current_status);

		$db->sql("SELECT id, name, mobile, service_type, vehicle_type, active_status FROM delivery_boys WHERE status = 1 AND name <> 'dunzo' ORDER BY name ASC");
		$active_boys = $db->getResult();
		if (empty($active_boys)) $active_boys = array();
	?>

	<?php if($flash_success != ''): ?>
		<div class="alert alert-success"><?php echo $flash_success; ?></div>
	<?php endif; ?>
	<?php if($flash_error != ''): ?>
		<div class="alert alert-danger"><?php echo $flash_error; ?></div>
	<?php endif; ?>

	<div class="row">
		<div class="col-xs-12">
			<div class="box parcel-detail-card">
				<div class="box-header">
					<h3 class="box-title"><?php echo htmlspecialchars($service_title); ?> #<?php echo $order['id']; ?></h3>
					<h4 class="box-subtitle">Status: <b><?php echo htmlspecialchars($status_label); ?></b></h4>
				</div>
				<div class="box-body">
					<?php if($service_type == 'shipping'): ?>
						<div class="kv"><b>Service</b><span><label class="label label-primary"><i class="fa fa-truck"></i> Shipping</label></span></div>
						<div class="kv"><b>Vehicle</b><span><strong><?php echo htmlspecialchars($order['shipping_vehicle_name'] ?: 'Vehicle #'.$order['shipping_vehicle_id']); ?></strong></span></div>
						<div class="kv"><b>Goods Type</b><span><?php echo htmlspecialchars($order['goods_type'] ?: '-'); ?></span></div>
						<div class="kv"><b>Helpers</b><span><?php echo ($order['helper_count'] > 0) ? $order['helper_count'].' (&#8377;'.$order['helper_charge'].')' : 'None'; ?></span></div>
					<?php elseif($service_type == 'passenger'): ?>
						<div class="kv"><b>Service</b><span><label class="label label-danger"><i class="fa fa-car"></i> Passenger Ride</label></span></div>
						<div class="kv"><b>Vehicle</b><span><strong><?php echo htmlspecialchars(strtoupper($order['passenger_vehicle'] ?: 'AUTO')); ?></strong></span></div>
						<div class="kv"><b>Passengers</b><span><?php echo !empty($order['passenger_count']) ? (int)$order['passenger_count'] : 1; ?></span></div>
					<?php else: ?>
						<div class="kv"><b>Service</b><span><label class="label label-info">Parcel</label></span></div>
						<div class="kv"><b>Item Type</b><span><?php echo $order['item_type_name'] ?: '-'; ?></span></div>
					<?php endif; ?>
					<div class="kv"><b>Weight (kg)</b><span><?php echo $order['weight_kg'] != '' ? $order['weight_kg'] : '-'; ?></span></div>
					<div class="kv"><b>Distance (km)</b><span><?php echo $order['distance_km'] != '' ? $order['distance_km'] : '-'; ?></span></div>
					<div class="kv"><b>Total Fare</b><span>&#8377;<?php echo $order['total_price'] ?: '0.00'; ?></span></div>
					<?php
						$disp_pay_status = strtolower(trim((string)$order['payment_status']));
						$disp_pay_method = strtolower(trim((string)$order['payment_method']));
						if ($current_status == 'delivered' && in_array($disp_pay_method, array('cod', 'cash', 'cash on delivery', ''), true) && $disp_pay_status !== 'failed') {
							$disp_pay_status = 'paid';
						}
						if ($disp_pay_method === 'cod' || $disp_pay_method === 'cash on delivery') {
							$disp_pay_mode = 'COD (Cash on Delivery)';
						} elseif ($disp_pay_method === 'cash') {
							$disp_pay_mode = 'Cash';
						} elseif ($disp_pay_method === 'razorpay') {
							$disp_pay_mode = 'Online (Razorpay)';
						} elseif ($disp_pay_method !== '') {
							$disp_pay_mode = ucwords($disp_pay_method);
						} else {
							$disp_pay_mode = ($disp_pay_status === 'paid' && !empty($order['payment_id'])) ? 'Online (Razorpay)' : 'COD';
						}
					?>
					<div class="kv"><b>Payment Mode</b><span><?php echo htmlspecialchars($disp_pay_mode); ?></span></div>
					<div class="kv"><b>Payment</b><span><?php echo ucwords($disp_pay_status ?: 'pending'); ?></span></div>
					<div class="kv"><b>Pickup Time</b><span><?php echo $order['pickup_time'] ?: '-'; ?></span></div>
					<div class="kv"><b>Placed On</b><span><?php echo $order['created_at']; ?></span></div>
					<div class="kv"><b>User</b><span><?php echo (!empty($order['user_name']))?$order['user_name'].' ('.$order['user_mobile'].')':'User #'.$order['user_id']; ?></span></div>
					<?php if(!empty($order['delivery_boy_id']) && !empty($order['delivery_boy_name'])): ?>
						<div class="kv"><b>Delivery Boy</b><span><?php echo $order['delivery_boy_name'].' ('.$order['delivery_boy_mobile'].')'; ?></span></div>
					<?php endif; ?>
					<?php if($order['parcel_image'] != ''): ?>
						<?php foreach(explode(',', $order['parcel_image']) as $img): ?>
							<?php $img = trim($img); if($img != ''): ?>
								<a href="<?php echo DOMAIN_URL . $img; ?>" target="_blank" style="display:inline-block;margin:2px;"><img src="<?php echo DOMAIN_URL . $img; ?>" style="width:60px;height:60px;object-fit:cover;border-radius:4px;border:1px solid #ddd;"></a>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<?php
			$refund_details = $fn->get_order_refund_details($ID, 'parcel');
			$show_refund_card = ($refund_details['is_cancelled'] || $refund_details['refund_state'] !== 'none');
			if($show_refund_card){
			?>
			<div class="box box-warning" id="parcel_refund_tracking_box" style="margin-bottom:16px;border-top:3px solid #f39c12;">
				<div class="box-header with-border">
					<h3 class="box-title"><i class="fa fa-refresh"></i> Razorpay Refund & Cancellation Tracking</h3>
					<div class="box-tools pull-right">
						<?php if(!empty($refund_details['can_sync'])){ ?>
							<button type="button" class="btn btn-sm btn-info btn-sync-refund-parcel" data-order-id="<?=$ID?>" data-query-id="<?=!empty($refund_details['refund_id']) ? $refund_details['refund_id'] : $refund_details['payment_id']?>"><i class="fa fa-refresh"></i> Check Live Razorpay Status</button>
						<?php } ?>
					</div>
				</div>
				<div class="box-body">
					<div class="row">
						<div class="col-md-6">
							<table class="table table-bordered">
								<tr>
									<th style="width: 35%;">Parcel Status</th>
									<td><span class="label label-danger">Cancelled</span></td>
								</tr>
								<tr>
									<th>Payment Method</th>
									<td><strong><?=htmlspecialchars($refund_details['payment_method'])?></strong></td>
								</tr>
								<tr>
									<th>Razorpay Payment ID</th>
									<td>
										<?php if(!empty($refund_details['payment_id'])){ ?>
											<code><?=htmlspecialchars($refund_details['payment_id'])?></code>
										<?php } else { ?>
											<span class="text-muted">Not detected</span>
										<?php } ?>
									</td>
								</tr>
								<tr>
									<th>Refund ID</th>
									<td>
										<?php if(!empty($refund_details['refund_id'])){ ?>
											<strong><?=htmlspecialchars($refund_details['refund_id'])?></strong>
										<?php } else { ?>
											<span class="text-muted">-</span>
										<?php } ?>
									</td>
								</tr>
								<tr>
									<th>Refund Amount</th>
									<td><strong>Rs. <?=number_format((float)$refund_details['refund_amount'], 2)?></strong></td>
								</tr>
								<?php if(!empty($refund_details['rrn'])){ ?>
								<tr>
									<th>Bank RRN (Tracking #)</th>
									<td><code style="font-weight:bold;color:#0073b7;"><?=htmlspecialchars($refund_details['rrn'])?></code> <small class="text-muted">(Customer bank reference)</small></td>
								</tr>
								<?php } ?>
								<?php if(!empty($refund_details['refund_date'])){ ?>
								<tr>
									<th>Recorded Date</th>
									<td><?=htmlspecialchars($refund_details['refund_date'])?></td>
								</tr>
								<?php } ?>
							</table>
						</div>
						<div class="col-md-6">
							<div style="padding:15px; background:#f9f9f9; border-radius:4px; border:1px solid #e3e3e3;">
								<h4>Refund Status</h4>
								<div style="margin-bottom:12px;">
									<?php if($refund_details['refund_state'] === 'processing'){ ?>
										<span class="label label-warning" style="font-size:14px;padding:6px 12px;display:inline-block;"><i class="fa fa-clock-o"></i> Razorpay: Refund Processing</span>
										<div class="alert alert-warning" style="margin-top:12px;margin-bottom:0;padding:10px;">
											<strong>Bank Settlement In Progress:</strong> Razorpay has accepted the refund request. Customer's bank typically takes <strong>5 to 7 business days</strong> to credit the customer's account statement.
											<br><small>Status in local database: <code>process</code></small>
										</div>
									<?php } elseif($refund_details['refund_state'] === 'processed'){ ?>
										<span class="label label-success" style="font-size:14px;padding:6px 12px;display:inline-block;"><i class="fa fa-check"></i> Razorpay: Refund Settled / Completed</span>
										<div class="alert alert-success" style="margin-top:12px;margin-bottom:0;padding:10px;">
											<strong>Completed:</strong> The refund has been settled to the customer's payment account.
										</div>
									<?php } elseif($refund_details['refund_state'] === 'wallet_refunded'){ ?>
										<span class="label label-info" style="font-size:14px;padding:6px 12px;display:inline-block;"><i class="fa fa-credit-card"></i> Refunded to User Wallet</span>
										<p class="text-muted" style="margin-top:8px;">Amount was credited back to user's app wallet balance.</p>
									<?php } elseif($refund_details['refund_state'] === 'cod_skipped'){ ?>
										<span class="label label-default" style="font-size:14px;padding:6px 12px;display:inline-block;">COD (Cash on Delivery)</span>
										<p class="text-muted" style="margin-top:8px;">No online payment was collected, so no refund is required.</p>
									<?php } else { ?>
										<span class="label label-danger" style="font-size:14px;padding:6px 12px;display:inline-block;"><i class="fa fa-exclamation-triangle"></i> Not Refunded / Refund Failed</span>
										<div class="alert alert-danger" style="margin-top:12px;margin-bottom:0;padding:10px;">
											<?=!empty($refund_details['refund_message']) ? htmlspecialchars($refund_details['refund_message']) : 'Parcel order was cancelled, but online refund was not processed yet.'?>
										</div>
									<?php } ?>
								</div>

								<?php if($refund_details['can_retry']){ ?>
									<div style="margin-top:15px;padding-top:12px;border-top:1px dashed #ccc;">
										<label><i class="fa fa-paper-plane"></i> Initiate / Retry Refund Manually</label>
										<div class="input-group">
											<input type="text" id="manual_parcel_payment_id" class="form-control" placeholder="Razorpay Payment ID (pay_...)" value="<?=$refund_details['payment_id']?>">
											<span class="input-group-btn">
												<button class="btn btn-warning btn-manual-refund-parcel" type="button" data-order-id="<?=$ID?>"><i class="fa fa-undo"></i> Initiate Refund Now</button>
											</span>
										</div>
										<p class="help-block" style="margin-top:5px;font-size:11px;">If the payment ID was not captured automatically, copy the <code>pay_...</code> ID from your Razorpay Dashboard and paste it here.</p>
									</div>
								<?php } ?>
							</div>
						</div>
					</div>
				</div>
			</div>
			<?php } ?>

		<?php if(!empty($order['otp']) && !in_array($current_status, array('delivered','cancelled'))): ?>
			<div class="alert alert-warning" style="margin-top:12px;">
				<b>Delivery OTP: <?php echo $order['otp']; ?></b><br>
				Useful when the customer's device is switched off at delivery time &mdash; the assigned delivery boy may be given this OTP by you, so he can complete the delivery in his app. Only share it with the assigned delivery boy. You can also mark the parcel as delivered here using the same OTP.
			</div>
		<?php endif; ?>

		<div class="box">
				<div class="box-header">
					<h3 class="box-title">Update Status</h3>
				</div>
				<div class="box-body">
					<form method="post">
						<div class="row">
							<div class="col-md-6">
								<div class="form-group">
									<label for="parcel_status">Status</label>
									<select class="form-control" name="parcel_status" id="parcel_status">
										<?php foreach($status_labels as $st_val => $st_text): ?>
											<option value="<?php echo htmlspecialchars($st_val); ?>" <?php echo ($current_status == $st_val) ? 'selected' : ''; ?>><?php echo htmlspecialchars($st_text); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="form-group">
									<label for="delivery_boy_id">Assign Delivery Boy / Driver</label>
									<select class="form-control" name="delivery_boy_id" id="delivery_boy_id">
										<option value="">Unassigned</option>
										<?php foreach($active_boys as $ab): ?>
											<?php
												$ab_label = $ab['name'];
												if (!empty($ab['mobile'])) $ab_label .= ' (' . $ab['mobile'] . ')';
												$ab_meta = array();
												if (!empty($ab['service_type'])) $ab_meta[] = $ab['service_type'];
												if (!empty($ab['vehicle_type'])) $ab_meta[] = $ab['vehicle_type'];
												$ab_meta[] = ($ab['active_status'] === 'true') ? 'Online' : 'Offline';
												$ab_label .= ' - ' . implode(' | ', $ab_meta);
											?>
											<option value="<?php echo (int)$ab['id']; ?>" <?php echo ((int)$order['delivery_boy_id'] === (int)$ab['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($ab_label); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="help-block">Assign or reassign a delivery partner/driver manually.</p>
								</div>
								<?php if($service_type !== 'passenger'): ?>
								<div class="form-group" id="otp_wrap">
									<label for="delivery_otp">Delivery OTP (Optional for Admin)</label>
									<input type="text" class="form-control" name="delivery_otp" id="delivery_otp" maxlength="6" placeholder="Leave blank for admin override or enter customer OTP">
									<p class="help-block">If entered, it will be verified against the customer's OTP.</p>
								</div>
								<?php endif; ?>
							</div>
							<div class="col-md-6">
								<h4 style="margin-top:12px;">Pickup</h4>
								<p style="margin:0 0 2px 0;"><?php echo $order['sender_name'].' ('.$order['sender_phone'].')'; ?></p>
								<p style="margin:0 0 12px 0;"><?php echo $order['pickup_location']; ?></p>
								<h4 style="margin-top:6px;">Drop</h4>
								<p style="margin:0 0 2px 0;"><?php echo $order['recipient_name'].' ('.$order['recipient_phone'].')'; ?></p>
								<p style="margin:0 0 12px 0;"><?php echo $order['drop_location']; ?></p>
							</div>
						</div>
						<button type="submit" name="update_parcel_status" id="submit_btn" class="btn btn-primary">
							<i class="fa fa-check"></i> Update Status
						</button>
						<a href="<?php echo htmlspecialchars($back_url); ?>" class="btn btn-default">Back</a>
					</form>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
	$(document).ready(function(){
		function toggleOtp(){
			if($('#parcel_status').val() === 'delivered'){
				$('#otp_wrap').show();
			} else {
				$('#otp_wrap').hide();
			}
		}
		toggleOtp();
		$('#parcel_status').on('change', toggleOtp);
	});

	// Live Razorpay sync for parcel orders
	$(document).on('click', '.btn-sync-refund-parcel', function(e){
		e.preventDefault();
		var $btn = $(this);
		var orderId = $btn.data('order-id');
		var queryId = $btn.data('query-id');
		$btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Checking Razorpay...');

		$.ajax({
			url: 'api-firebase/order-process.php',
			type: 'POST',
			data: {
				sync_refund_status: 1,
				order_id: orderId,
				order_type: 'parcel',
				query_id: queryId
			},
			dataType: 'json',
			success: function(resp){
				$btn.prop('disabled', false).html('<i class="fa fa-refresh"></i> Check Live Razorpay Status');
				if(!resp.error && resp.data){
					alert(resp.message);
					location.reload();
				} else {
					alert('Razorpay Check: ' + (resp.message || 'Unable to fetch status.'));
				}
			},
			error: function(){
				$btn.prop('disabled', false).html('<i class="fa fa-refresh"></i> Check Live Razorpay Status');
				alert('Server error occurred while checking Razorpay status.');
			}
		});
	});

	// Manual refund for parcel orders
	$(document).on('click', '.btn-manual-refund-parcel', function(e){
		e.preventDefault();
		var $btn = $(this);
		var orderId = $btn.data('order-id');
		var paymentId = $('#manual_parcel_payment_id').val().trim();

		if(!confirm('Are you sure you want to initiate Razorpay refund for Parcel Order #' + orderId + (paymentId ? (' using Payment ID: ' + paymentId) : '') + '?')){
			return;
		}

		$btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Initiating...');

		$.ajax({
			url: 'api-firebase/order-process.php',
			type: 'POST',
			data: {
				process_refund: 1,
				order_id: orderId,
				order_type: 'parcel',
				payment_id: paymentId
			},
			dataType: 'json',
			success: function(resp){
				$btn.prop('disabled', false).html('<i class="fa fa-undo"></i> Initiate Refund Now');
				alert(resp.message);
				location.reload();
			},
			error: function(){
				$btn.prop('disabled', false).html('<i class="fa fa-undo"></i> Initiate Refund Now');
				alert('Server error while processing refund.');
			}
		});
	});
</script>

<?php $db->disconnect(); ?>