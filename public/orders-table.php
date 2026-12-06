<?php
    $is_seller = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller');
    $is_admin_mode = (isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes') || (isset($_SESSION['role']) && in_array($_SESSION['role'], array('admin', 'super admin')));
    $is_restricted_seller = ($is_seller && !$is_admin_mode);
    if(!empty($permissions['orders']['read']) || (isset($_SESSION['role']) && ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'super admin' || $_SESSION['role'] == 'seller'))) { 
        $sql_query = "SELECT id, short_code 
        FROM routes 
        ORDER BY id ASC";
        
        // Execute query
        $db->sql($sql_query);
        // store result 
        $res_route=$db->getResult();

        $sql_query = "SELECT title 
			FROM time_slots where status=1
			ORDER BY id ASC";
			
			// Execute query
			$db->sql($sql_query);
			// store result 
			$res_slot=$db->getResult();

        $sql_query = "SELECT id, name FROM zone ORDER BY name ASC";
        $db->sql($sql_query);
        $res_zone=$db->getResult();

        $my_zone_scope = $fn->get_zone_scope($_SESSION['id']);
        if(!empty($my_zone_scope)){
            $res_zone = array_values(array_filter($res_zone, function($z) use ($my_zone_scope){ return in_array((int)$z['id'], $my_zone_scope); }));
        }
?>
<style>
.uppercase {
  text-transform: uppercase;
}
.row.totalords {
    margin-left: -1px;
    margin-top: 13px;
    font-size: 15px;
}
#editOrderStatusModal {
    z-index: 1060 !important;
    pointer-events: auto !important;
}
#editOrderStatusModal .modal-dialog {
    z-index: 1061 !important;
    position: relative;
    pointer-events: auto !important;
}
#editOrderStatusModal .modal-content {
    background-color: #fff !important;
    pointer-events: auto !important;
}
.modal-backdrop {
    z-index: 1040 !important;
}
</style>
    <div class="row small-spacing">
        <div class="col-xs-12">
			<div class="box-content">
                    <h3 class="box-title">Latest Orders</h3>
                    <div class="dropdown js__drop_down">
						<a href="#" class="dropdown-icon glyphicon glyphicon-option-vertical js__drop_down_button"></a>
						<ul class="sub-menu">
							
						</ul>
						<!-- /.sub-menu -->
					</div>
                <form method="POST" id="filter_form" name="filter_form">
				<div class="row">
					<div class="col-md-3 form-group ">
						<label for="date" class="control-label">From & To Date:</label>
						<input type="text"  class="form-control" id="date" name="date" autocomplete="off" />
					</div>
					<input type="hidden" id="start_date" name="start_date">
					<input type="hidden" id="end_date" name="end_date">
                    <div class="col-md-3  form-group" style="display:none;">
                        <label for="filter_route" class="control-label">Filter By Route:</label>
                        <select id="filter_route" name="filter_route" placeholder="Select Route" required class="form-control">
                            <option value="">All Orders</option>
                            <?php if(!empty($res_route)){
                                foreach($res_route as $row){ ?>
                                <option value="<?php echo $row['id']; ?>"><?php echo $row['short_code']; ?></option>
                            <?php  }}?>
                        </select>
					</div>
					
					<?php if(!$is_restricted_seller){ ?>
					<div class="col-md-3  form-group">
                    <label for="deliver_by" class="control-label">Delivery boy:</label>
                        <?php
                            $sql="SELECT id,name FROM delivery_boys WHERE status=1 and name <> 'dunzo'"; 
                            $db->sql($sql);
                            $result=$db->getResult();
                        ?>
                       <select id='deliver_by' name='deliver_by' class='form-control'>
                           <option value=''></option>
                            <?php foreach($result as $row1){ ?>
                                <option value='<?=$row1['id']?>'><?=$row1['name']?></option>
                            <?php }  ?>
                        </select>
					</div>
					<?php } ?>

                    <?php if(isset($_SESSION['role']) && $_SESSION['role'] != 'seller'){ ?>
                    <div class="col-md-3  form-group">
                    <label for="filter_zone" class="control-label">Filter By Zone:</label>
                        <select id="filter_zone" name="filter_zone" placeholder="Select Zone" class="form-control">
                            <option value="">All Zones</option>
                            <?php if(!empty($res_zone)){ foreach($res_zone as $rz){ ?>
                                <option value="<?=$rz['id']?>"><?=htmlspecialchars($rz['name'])?></option>
                            <?php }} ?>
                        </select>
					</div>
                    <?php } ?>

                    <div class="col-md-3  form-group" style="display:none;">
                    <label for="filter_slot" class="control-label">Filter By Slot:</label>
                      <select id="filter_slot" name="filter_slot" placeholder="Select Slot" required class="form-control">
                            <option value="">All Orders</option>
                            <?php if(!empty($res_slot)){
                                foreach($res_slot as $row){ ?>
                                <option value="<?php echo $row['title']; ?>"><?php echo $row['title']; ?></option>
                            <?php  }}?>
                        </select>
					</div>

					<div class="col-md-3 pull-right form-group">
                        <label for="filter_order" class="control-label">Filter By Status:</label>
                        <select id="filter_order" name="filter_order" placeholder="Select Status" required class="form-control">
                            <option value="">All Orders</option>
                            <option value='received'>Received</option>
                            <option value='processed'>Processed</option>
                            <option value='ready'>Ready for Pickup</option>
                            <option value='shipped'>Shipped</option>
                            <option value='delivered'>Delivered</option>
                            <option value='cancelled'>Cancelled</option>
                            <option value='returned'>Returned</option>
                        </select>
					</div>
                    <input type="hidden" id="filter_order_status" name="filter_order_status">
                    <input type="hidden" id="filter_order_route" name="filter_order_route">
                    <input type="hidden" id="filter_order_slot" name="filter_order_slot">
				</div>
				<div class="row totalords">
				   <span><b>Total Number of Orders :</b></span> <span class="totalorder"></span>
				</div>    
                </form>
                    
                        <table class="table no-margin" data-toggle="table"  id="order_list"
                            data-url="api-firebase/get-bootstrap-table-data.php?table=orders"
                            data-page-list="[5, 10, 20, 50, 100, 200]"
                            data-show-refresh="true" data-show-columns="true"
                            data-side-pagination="server" data-pagination="true"
                            data-search="true" data-trim-on-search="false"
							data-sort-name="id" data-sort-order="desc"
                            data-query-params="queryParams_1"
                            data-show-footer="true"
                            data-footer-style="footerStyle"
                            >
                            <thead>
                                <tr>
                                    <?php if($is_restricted_seller){ ?>
                                    <th data-field="id" data-sortable='true'>O.ID</th>
                                    <th data-field="date_added" data-sortable='true' data-visible="true">Order Date</th>
                                    <th data-field="name" data-sortable='true'>Customer</th>
                                    <th data-field="mobile" data-sortable='true' data-visible="true">Mobile</th>
                                    <th data-field="items" data-sortable='true' data-visible="true">Items</th>
                                    <th data-field="distance" data-sortable='false' data-visible="true">Distance</th>
                                    <th data-field="vendor_total" data-sortable='true' data-visible="true">Vendor Total(<?=$settings['currency']?>)</th>
                                    <th data-field="seller_received" data-sortable='true' data-visible="true">Seller Received(<?=$settings['currency']?>)</th>
                                    <th data-field="active_status" data-sortable='true' data-visible='true'>Status</th>
                                    <th data-field="operate">Action</th>
                                    <?php } else { ?>
    								<th data-field="id" data-sortable='true'>O.ID</th>
									<th data-field="date_added" data-sortable='true' data-visible="true">Order Date</th>
									<th data-field="user_id" data-sortable='true' data-visible="false">User ID</th>
									<th data-field="qty" data-sortable='true' data-visible="false">Qty</th>
									 <th data-field="zone_name" data-sortable='true'>Zone</th>
									 <?php if(isset($_SESSION['role']) && $_SESSION['role'] != 'seller'){ ?>
									 <th data-field="sname" data-sortable='true'>Restaurant</th>
									 <th data-field="smobile" data-sortable='true'>Res. Mob.</th>
									 <?php } ?>
                                    <th data-field="name" data-sortable='true'>U.Name</th>
									<th data-field="mobile" data-sortable='true' data-visible="true">Mob.</th>
									<th data-field="items" data-sortable='true' data-visible="true">Items</th>
									<th data-field="total" data-sortable='true' data-visible="true">Total(<?=$settings['currency']?>)</th>
									<th data-field="delivery_charge" data-sortable='true'>D.Chrg</th>
									<th data-field="distance" data-sortable='false' data-visible="true">Distance</th>
									<th data-field="tax" data-sortable='false' data-visible="false">Tax <?=$settings['currency']?>(%)</th>
									<th data-field="discount" data-sortable='true' data-visible="false">Disc.<?=$settings['currency']?>(%)</th>
									<th data-field="promo_code" data-sortable='true' data-visible="false">Promo Code</th>
									<th data-field="promo_discount" data-sortable='true' data-visible="false">Promo Disc.(<?=$settings['currency']?>)</th>
									<th data-field="wallet_balance" data-sortable='true' data-visible="false">Wallet Used(<?=$settings['currency']?>)</th>
									<th data-field="final_total" data-sortable='true'>F.Total(<?=$settings['currency']?>)</th>
									<th data-field="vendor_total" data-sortable='true' data-visible="false">Vendor Total(<?=$settings['currency']?>)</th>
									<th data-field="seller_received" data-sortable='true' data-visible="false">Seller Received(<?=$settings['currency']?>)</th>
									<th data-field="payment_method" data-sortable='true' data-visible="true">P.Method</th>
									<th data-field="payment_id" data-sortable='false' data-visible="true">Payment ID</th>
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
    </div>
 <?php } else { ?>
    <div class="alert alert-danger topmargin-sm leftmargin-sm">You have no permission to view orders.</div>
 <?php } ?>
<!-- /.content -->

<script>
$(document).ready(function(){

    setInterval(function () {
        var ab=$(".pagination-info").html();
        if(ab) {
            var b=ab.split(" ");
            $(".totalorder").html(b[11]);
        }
    },1000);

    $(document).on('click', '.btn-change-status', function(e) {
        e.preventDefault();
        var orderId = $(this).data('id');
        var currentStatus = $(this).data('status');
        var currentBoy = $(this).data('boy');
        var orderReady = parseInt($(this).data('ready') || 0);
        var isRestrictedSeller = <?=$is_restricted_seller ? 'true' : 'false'?>;

        $('#modal_order_id').val(orderId);
        $('#modal_order_id_display').text('#' + orderId);

        if (isRestrictedSeller) {
            // Build restricted status options based on currentStatus & orderReady
            var opts = '';
            if (currentStatus === 'received') {
                opts += '<option value="processed">Processed (Accept)</option>';
                opts += '<option value="cancelled">Cancelled (Reject)</option>';
            } else if (currentStatus === 'processed') {
                if (orderReady === 0) {
                    opts += '<option value="ready" selected>Ready for Pickup</option>';
                    opts += '<option value="cancelled">Cancelled</option>';
                } else {
                    opts += '<option value="ready" selected disabled>Ready for Pickup (Waiting for Delivery Partner)</option>';
                    opts += '<option value="cancelled">Cancelled</option>';
                }
            } else {
                opts += '<option value="' + currentStatus + '" selected disabled>' + currentStatus.charAt(0).toUpperCase() + currentStatus.slice(1) + '</option>';
            }
            $('#modal_status').html(opts);
            $('#modal_delivery_boy_group').hide();
        } else {
            // Admin mode: restore standard full options
            var adminOpts = '<option value="received">Received</option>' +
                            '<option value="processed">Processed</option>' +
                            '<option value="ready">Ready for Pickup</option>' +
                            '<option value="shipped">Shipped</option>' +
                            '<option value="delivered">Delivered</option>' +
                            '<option value="cancelled">Cancelled</option>' +
                            '<option value="returned">Returned</option>';
            $('#modal_status').html(adminOpts);
            if (currentStatus === 'processed' && orderReady === 1) {
                $('#modal_status').val('ready');
            } else {
                $('#modal_status').val(currentStatus);
            }
            $('#modal_delivery_boy_group').show();
            $('#modal_delivery_boy_id').val(currentBoy ? currentBoy : '');
        }

        if ($('#modal_status').val() === 'cancelled') {
            $('#modal_cancelled_by_group').show();
        } else {
            $('#modal_cancelled_by_group').hide();
        }
        $('#modal_result_message').hide().removeClass('alert-success alert-danger').html('');
        $('#btn_modal_save_status').prop('disabled', false).html('<i class="fa fa-check"></i> Update Status');
        
        $('#editOrderStatusModal').appendTo('body');
        $('#editOrderStatusModal').modal('show');
    });

    $('#quick_update_order_status_form').on('submit', function(e) {
        e.preventDefault();
        var $btn = $('#btn_modal_save_status');
        $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Updating...');

        var formData = $(this).serialize();
        $.ajax({
            url: 'api-firebase/order-process.php',
            type: 'POST',
            data: formData,
            dataType: 'json',
            success: function(resp) {
                $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Update Status');
                if (resp && resp.error) {
                    $('#modal_result_message').removeClass('alert-success').addClass('alert-danger').html(resp.message).show();
                } else {
                    var msg = (resp && resp.message) ? resp.message : 'Order status updated successfully!';
                    $('#modal_result_message').removeClass('alert-danger').addClass('alert-success').html(msg).show();
                    setTimeout(function() {
                        $('#editOrderStatusModal').modal('hide');
                        $('#order_list').bootstrapTable('refresh');
                    }, 1000);
                }
            },
            error: function() {
                $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Update Status');
                $('#modal_result_message').removeClass('alert-success').addClass('alert-danger').html('Server error occurred while updating order status!').show();
            }
        });
    });
});
</script>