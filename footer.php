<!--<footer class="footer">
            <ul class="list-inline">
                <li><?= date('Y'); ?> © Spider India.</li>
            </ul>
        </footer>-->
</div>
<!-- /.main-content -->
</div><!--/#wrapper -->
<?php
$is_seller_footer = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller');
$is_admin_mode_footer = (isset($_SESSION['secretlogin']) && $_SESSION['secretlogin'] == 'yes') || (isset($_SESSION['role']) && in_array($_SESSION['role'], array('admin', 'super admin')));
$is_restricted_seller_footer = ($is_seller_footer && !$is_admin_mode_footer);
?>
<?php if (isset($page) && ($page == "Orders" || $page == "Edit Customer" || $page == "Customers" || $page == "Home" || $page == "Order Details")) { ?>
    <!-- Modal for Admin / Seller to quickly change order status -->
    <div class="modal fade" id="editOrderStatusModal" tabindex="-1" role="dialog"
        aria-labelledby="editOrderStatusModalLabel">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="editOrderStatusModalLabel"><i class="fa fa-pencil-square-o"></i> Change
                        Order Status</h4>
                </div>
                <form id="quick_update_order_status_form">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="modal_order_id">
                        <input type="hidden" name="ajaxCall" value="1">
                        <input type="hidden" name="update_order_status" value="true">

                        <div class="form-group">
                            <label>Order ID:</label>
                            <span id="modal_order_id_display" class="label label-primary" style="font-size:14px;"></span>
                        </div>

                        <div class="form-group">
                            <label for="modal_status">Order Status <span class="text-danger">*</span></label>
                            <select name="status" id="modal_status" class="form-control" required>
                                <option value="received">Received</option>
                                <option value="processed">Processed</option>
                                <option value="ready">Ready for Pickup</option>
                                <option value="shipped">Shipped</option>
                                <option value="delivered">Delivered</option>
                                <option value="cancelled">Cancelled</option>
                                <option value="returned">Returned</option>
                            </select>
                        </div>

                        <div class="form-group" id="modal_cancelled_by_group" style="display:none;">
                            <label for="modal_cancelled_by">Cancelled By <span class="text-danger">*</span></label>
                            <select name="cancelled_by" id="modal_cancelled_by" class="form-control">
                                <?php $curr_role = (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') ? 'Seller' : 'Admin'; ?>
                                <option value="<?= $curr_role; ?>"><?= $curr_role; ?> Cancelled (Default)</option>
                                <option value="Customer">Customer Cancelled</option>
                                <option value="Seller">Seller Cancelled</option>
                                <option value="Admin">Admin Cancelled</option>
                            </select>
                        </div>

                        <?php if (!$is_restricted_seller_footer) { ?>
                            <div class="form-group" id="modal_delivery_boy_group">
                                <label for="modal_delivery_boy_id">Delivery Boy</label>
                                <select name="delivery_boy_id" id="modal_delivery_boy_id" class="form-control">
                                    <option value="">Select Delivery Boy</option>
                                    <?php
                                    $sql_dboys = "SELECT id, name FROM delivery_boys WHERE status=1 AND name <> 'dunzo' ORDER BY name ASC";
                                    $db->sql($sql_dboys);
                                    $res_dboys = $db->getResult();
                                    if (!empty($res_dboys)) {
                                        foreach ($res_dboys as $d_row) { ?>
                                            <option value="<?= $d_row['id'] ?>"><?= htmlspecialchars($d_row['name']) ?></option>
                                        <?php }
                                    } ?>
                                </select>
                            </div>
                        <?php } ?>

                        <div id="modal_result_message" style="display:none;" class="alert"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                        <button type="submit" id="btn_modal_save_status" class="btn btn-primary"><i class="fa fa-check"></i>
                            Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        $(document).on('change', '#modal_status', function () {
            if ($(this).val() === 'cancelled') {
                $('#modal_cancelled_by_group').slideDown(150);
            } else {
                $('#modal_cancelled_by_group').slideUp(150);
            }
        });

        $(document).on('click', '.btn-change-status', function (e) {
            e.preventDefault();
            var orderId = $(this).data('id');
            var currentStatus = $(this).data('status');
            var currentBoy = $(this).data('boy');
            var orderReady = parseInt($(this).data('ready') || 0);
            var isRestrictedSeller = <?= $is_restricted_seller_footer ? 'true' : 'false' ?>;

            $('#modal_order_id').val(orderId);
            $('#modal_order_id_display').text('#' + orderId);

            if (isRestrictedSeller) {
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

        $(document).on('submit', '#quick_update_order_status_form', function (e) {
            e.preventDefault();
            var $btn = $('#btn_modal_save_status');
            $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Updating...');

            var formData = $(this).serialize();
            $.ajax({
                url: 'api-firebase/order-process.php',
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function (resp) {
                    $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Update Status');
                    if (resp && resp.error) {
                        $('#modal_result_message').removeClass('alert-success').addClass('alert-danger').html(resp.message).show();
                    } else {
                        var msg = (resp && resp.message) ? resp.message : 'Order status updated successfully!';
                        $('#modal_result_message').removeClass('alert-danger').addClass('alert-success').html(msg).show();
                        setTimeout(function () {
                            $('#editOrderStatusModal').modal('hide');
                            if ($('#order_list').length) {
                                $('#order_list').bootstrapTable('refresh');
                            }
                            if ($('#orders_table').length) {
                                $('#orders_table').bootstrapTable('refresh');
                            }
                        }, 1000);
                    }
                },
                error: function () {
                    $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Update Status');
                    $('#modal_result_message').removeClass('alert-success').addClass('alert-danger').html('Server error occurred while updating order status!').show();
                }
            });
        });
    </script>
<?php } ?>
<?php if (!$is_seller_footer && isset($page) && in_array($page, array("Parcel Requests", "Shipping Requests", "Passenger Rides", "Orders", "Home", "Customers", "Edit Customer"), true)) { ?>
    <style>
        #editParcelServiceModal {
            z-index: 1060 !important;
            pointer-events: auto !important;
        }
        #editParcelServiceModal .modal-dialog {
            z-index: 1061 !important;
            position: relative;
            pointer-events: auto !important;
        }
        #editParcelServiceModal .modal-content {
            background-color: #fff !important;
            pointer-events: auto !important;
        }
    </style>
    <!-- Modal for Admin to assign driver & change status of Parcel, Shipping, and Passenger Ride orders -->
    <div class="modal fade" id="editParcelServiceModal" tabindex="-1" role="dialog" aria-labelledby="editParcelServiceModalLabel">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="editParcelServiceModalLabel"><i class="fa fa-pencil-square-o"></i> Assign Driver &amp; Change Status</h4>
                </div>
                <form id="quick_update_parcel_service_form">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="parcel_modal_order_id">
                        <input type="hidden" name="update_parcel_request_status" value="1">

                        <div class="form-group">
                            <label>Booking:</label>
                            <span id="parcel_modal_order_id_display" class="label label-primary" style="font-size:14px;"></span>
                            <span id="parcel_modal_service_badge" class="label label-info" style="font-size:12px;margin-left:6px;"></span>
                        </div>

                        <div class="form-group">
                            <label for="parcel_modal_status">Status <span class="text-danger">*</span></label>
                            <select name="status" id="parcel_modal_status" class="form-control" required></select>
                        </div>

                        <div class="form-group">
                            <label for="parcel_modal_delivery_boy_id">Assign Delivery Boy / Driver</label>
                            <select name="delivery_boy_id" id="parcel_modal_delivery_boy_id" class="form-control">
                                <option value="">Unassigned (Broadcast / Keep Pending)</option>
                                <?php
                                $sql_p_boys = "SELECT id, name, mobile, service_type, vehicle_type, active_status FROM delivery_boys WHERE status=1 AND name <> 'dunzo' ORDER BY name ASC";
                                $db->sql($sql_p_boys);
                                $res_p_boys = $db->getResult();
                                if (!empty($res_p_boys)) {
                                    foreach ($res_p_boys as $pb) {
                                        $pb_label = $pb['name'];
                                        if (!empty($pb['mobile'])) {
                                            $pb_label .= ' (' . $pb['mobile'] . ')';
                                        }
                                        $meta_parts = array();
                                        if (!empty($pb['service_type'])) {
                                            $meta_parts[] = $pb['service_type'];
                                        }
                                        if (!empty($pb['vehicle_type'])) {
                                            $meta_parts[] = $pb['vehicle_type'];
                                        }
                                        $meta_parts[] = ($pb['active_status'] === 'true') ? 'Online' : 'Offline';
                                        $pb_label .= ' - ' . implode(' | ', $meta_parts);
                                        ?>
                                        <option value="<?= (int) $pb['id'] ?>"><?= htmlspecialchars($pb_label) ?></option>
                                        <?php
                                    }
                                }
                                ?>
                            </select>
                            <small class="text-muted">Selecting a driver while status is Placed/Searching automatically updates status to Accepted / Driver On Way.</small>
                        </div>

                        <div class="alert alert-warning" id="parcel_modal_otp_hint" style="display:none; padding:8px 12px; margin-bottom:12px;">
                            <i class="fa fa-key"></i> <strong>Customer OTP:</strong> <code id="parcel_modal_otp_code"></code>
                        </div>

                        <div id="parcel_modal_result_message" style="display:none;" class="alert"></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                        <button type="submit" id="btn_parcel_modal_save" class="btn btn-primary"><i class="fa fa-check"></i> Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        (function () {
            var SERVICE_STATUS_MAP = {
                parcel: [
                    { value: 'pending', label: 'Order Placed' },
                    { value: 'accepted', label: 'Order Accepted' },
                    { value: 'picked', label: 'Order Picked' },
                    { value: 'delivered', label: 'Order Delivered' },
                    { value: 'cancelled', label: 'Cancelled' }
                ],
                shipping: [
                    { value: 'pending', label: 'Order Placed' },
                    { value: 'accepted', label: 'Driver Assigned' },
                    { value: 'picked', label: 'Goods Loaded' },
                    { value: 'delivered', label: 'Delivered' },
                    { value: 'cancelled', label: 'Cancelled' }
                ],
                passenger: [
                    { value: 'searching', label: 'Searching Driver' },
                    { value: 'accepted', label: 'Driver On Way' },
                    { value: 'arrived', label: 'Driver Arrived' },
                    { value: 'started', label: 'In Progress' },
                    { value: 'completed', label: 'Completed' },
                    { value: 'cancelled', label: 'Cancelled' }
                ]
            };

            $(document).on('click', '.btn-change-parcel-status', function (e) {
                e.preventDefault();
                var orderId = $(this).data('id');
                var service = String($(this).data('service') || 'parcel').toLowerCase();
                var currentStatus = String($(this).data('status') || '').toLowerCase();
                var currentBoy = $(this).data('boy');
                var otp = String($(this).data('otp') || '').trim();

                if (!SERVICE_STATUS_MAP[service]) {
                    service = 'parcel';
                }

                var prefix = (service === 'passenger') ? 'RIDE#' : (service === 'shipping' ? 'S#' : '#');
                var svcTitle = (service === 'passenger') ? 'Passenger Ride' : (service === 'shipping' ? 'Shipping' : 'Parcel');

                $('#parcel_modal_order_id').val(orderId);
                $('#parcel_modal_order_id_display').text(prefix + orderId);
                $('#parcel_modal_service_badge').text(svcTitle);

                var optsHtml = '';
                SERVICE_STATUS_MAP[service].forEach(function (item) {
                    optsHtml += '<option value="' + item.value + '">' + item.label + '</option>';
                });
                $('#parcel_modal_status').html(optsHtml);
                if (currentStatus === 'confirmed') currentStatus = 'accepted';
                if (service === 'passenger' && currentStatus === 'pending') currentStatus = 'searching';
                if (currentStatus) {
                    $('#parcel_modal_status').val(currentStatus);
                }

                $('#parcel_modal_delivery_boy_id').val((currentBoy && parseInt(currentBoy, 10) > 0) ? currentBoy : '');

                if (otp !== '') {
                    $('#parcel_modal_otp_code').text(otp);
                    $('#parcel_modal_otp_hint').show();
                } else {
                    $('#parcel_modal_otp_hint').hide();
                }

                $('#parcel_modal_result_message').hide().removeClass('alert-success alert-danger').html('');
                $('#btn_parcel_modal_save').prop('disabled', false).html('<i class="fa fa-check"></i> Update');

                $('#editParcelServiceModal').appendTo('body').modal('show');
            });

            $(document).on('submit', '#quick_update_parcel_service_form', function (e) {
                e.preventDefault();
                var $btn = $('#btn_parcel_modal_save');
                $btn.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Updating...');

                $.ajax({
                    url: 'api-firebase/parcel-order-process.php',
                    type: 'POST',
                    data: $(this).serialize(),
                    dataType: 'json',
                    success: function (resp) {
                        $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Update');
                        if (resp && resp.error) {
                            $('#parcel_modal_result_message').removeClass('alert-success').addClass('alert-danger').html(resp.message).show();
                        } else {
                            var msg = (resp && resp.message) ? resp.message : 'Updated successfully!';
                            $('#parcel_modal_result_message').removeClass('alert-danger').addClass('alert-success').html(msg).show();
                            setTimeout(function () {
                                $('#editParcelServiceModal').modal('hide');
                                ['#parcel_requests_list', '#shipping_requests_list', '#passenger_rides_list', '#order_list'].forEach(function (sel) {
                                    if ($(sel).length && typeof $(sel).bootstrapTable === 'function') {
                                        $(sel).bootstrapTable('refresh');
                                    }
                                });
                            }, 900);
                        }
                    },
                    error: function () {
                        $btn.prop('disabled', false).html('<i class="fa fa-check"></i> Update');
                        $('#parcel_modal_result_message').removeClass('alert-success').addClass('alert-danger').html('Server error occurred while updating!').show();
                    }
                });
            });
        })();
    </script>
<?php } ?>
<?php if ($page == "Promo Code") { ?>
    <div class="modal fade" id='editPromoCodeModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Edit Promo Code</h4>
                </div>

                <div class="modal-body">
                    <?php if ($permissions['promo_codes']['update'] == 0) { ?>
                        <div class="alert alert-danger">You have no permission to update promo code.</div>
                    <?php } ?>
                    <div class="box-body">
                        <form id="update_form" method="POST" action="public/db-operation.php" data-parsley-validate
                            class="form-horizontal form-label-left">
                            <input type='hidden' name="promo_code_id" id="promo_code_id" value='' />
                            <input type='hidden' name="update_promo_code" id="update_promo_code" value='1' />
                            <div class="form-group">
                                <label for="">Promo Code</label>
                                <input type="text" class="form-control" name="update_promo" id="update_promo">
                            </div>
                            <div class="form-group">
                                <label for="">Message</label>
                                <input type="text" class="form-control" name="update_message" id="update_message">
                            </div>
                            <div class="form-group">
                                <label for="">Start Date</label>
                                <input type="date" class="form-control" name="update_start_date" id="update_start_date">
                            </div>
                            <div class="form-group">
                                <label for="">End Date</label>
                                <input type="date" class="form-control" name="update_end_date" id="update_end_date">
                            </div>
                            <div class="form-group">
                                <label for="">No. Of Users</label>
                                <input type="text" class="form-control" name="update_no_of_users" id="update_no_of_users">
                            </div>
                            <div class="form-group">
                                <label for="">Minimum Order Amount</label>
                                <input type="text" class="form-control" name="update_minimum_order_amount"
                                    id="update_minimum_order_amount">
                            </div>
                            <div class="form-group">
                                <label for="">Discount</label>
                                <input type="text" class="form-control" name="update_discount" id="update_discount">
                            </div>
                            <div class="form-group">
                                <label for="">Discount Type</label>
                                <select name="update_discount_type" id="update_discount_type" class="form-control">
                                    <option value="">Select</option>
                                    <option value="percentage">Percentage</option>
                                    <option value="amount">Amount</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="">Max Discount Amount</label>
                                <input type="text" class="form-control" name="update_max_discount_amount"
                                    id="update_max_discount_amount">
                            </div>
                            <div class="form-group">
                                <label for="">Repeat Usage</label>
                                <select name="update_repeat_usage" id="update_repeat_usage" class="form-control">
                                    <option value="">Select</option>
                                    <option value="1">Allowed</option>
                                    <option value="0">Not Allowed</option>
                                </select>
                            </div>
                            <div class="form-group" id="update_repeat_usage_block" style="display:none">
                                <label for="">No. Of Repeat Usage</label>
                                <input type="text" class="form-control" name="update_no_of_repeat_usage"
                                    id="update_no_of_repeat_usage">
                            </div>
                            <div class="form-group">
                                <label for="exampleInputFile">Image</label>
                                <input type="file" name="category_image" id="category_image" />
                            </div>
                            <div class="form-group">
                                <label class="control-label col-md-3 col-sm-3 col-xs-12">Status</label>
                                <div class="col-md-6 col-sm-6 col-xs-12">
                                    <div id="status" class="btn-group">
                                        <label class="btn btn-default" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="0"> Deactive
                                        </label>
                                        <label class="btn btn-primary" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="1"> Active
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" id="id" name="id">
                            <div class="ln_solid"></div>
                            <div class="form-group">
                                <div class="col-md-6 col-sm-6 col-xs-12 col-md-offset-3">
                                    <button type="submit" id="update_btn" class="btn btn-success">Update</button>
                                </div>
                            </div>
                            <div class="form-group">

                                <div class="row">
                                    <div class="col-md-offset-3 col-md-8" style="display:none;" id="update_result"></div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
<?php } ?>
<?php if ($page == "Delivery Boys") { ?>
    <div class="modal fade" id='editDeliveryBoyModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Edit Delivery Boy</h4>
                </div>

                <div class="modal-body">
                    <?php if ($permissions['delivery_boys']['update'] == 0) { ?>
                        <div class="alert alert-danger">You have no permission to update delivery boy</div>
                    <?php } ?>
                    <div class="box-body">
                        <form id="update_form" method="POST" action="public/db-operation.php" data-parsley-validate
                            class="form-horizontal form-label-left" enctype="multipart/form-data">
                            <input type='hidden' name="delivery_boy_id" id="delivery_boy_id" value='' />
                            <input type='hidden' name="update_delivery_boy" id="update_delivery_boy" value='1' />
                            <!-- <input type='hidden' name="image_url" id="image_url" value=''/> -->


                            <div class="form-group">
                                <label class="" for="">Name</label>
                                <input type="text" id="update_name" name="update_name"
                                    class="form-control col-md-7 col-xs-12">
                            </div>
                            <div class="form-group">
                                <label class="" for="">Mobile</label>
                                <input type="text" id="update_mobile" name="update_mobile"
                                    class="form-control col-md-7 col-xs-12" maxlength="15" required>
                            </div>
                            <div class="form-group">
                                <label class="" for="">Password</label><small>( Leave it blank for no change )</small>
                                <input type="password" id="update_password" name="update_password"
                                    class="form-control col-md-7 col-xs-12">
                            </div>
                            <div class="form-group">
                                <label class="" for="">Confirm Password</label>
                                <input type="password" id="confirm_password" name="confirm_password"
                                    class="form-control col-md-7 col-xs-12">
                            </div>
                            <div class="form-group">
                                <label class="" for="">Address</label>
                                <textarea name="update_address" id="update_address"
                                    style=" min-width:500px; max-width:100%;min-height:100px;height:100%;width:100%;"></textarea>
                            </div>
                            <div class="form-group">
                                <label for="">Bonus (%)</label>
                                <input type="number" class="form-control" name="update_bonus" id="update_bonus">
                            </div>
                            <div class="form-group">
                                <label for="">Commission (₹ per order)</label>
                                <input type="number" step="0.01" min="0" class="form-control" name="update_commission"
                                    id="update_commission" placeholder="Enter Commission in ₹">
                            </div>
                            <div class="form-group">
                                <label>Assigned Services <small class="text-muted">(Can select multiple)</small></label>
                                <div
                                    style="background: #fdfdfd; border: 1px solid #e0e0e0; border-radius: 6px; padding: 10px 14px;">
                                    <label style="margin-right: 18px; font-weight: normal; cursor: pointer;">
                                        <input type="checkbox" class="update_st_cb" name="update_service_types[]"
                                            value="food"> 🍕 Food Delivery
                                    </label>
                                    <label style="margin-right: 18px; font-weight: normal; cursor: pointer;">
                                        <input type="checkbox" class="update_st_cb" name="update_service_types[]"
                                            value="parcel"> 📦 Parcel Service
                                    </label>
                                    <label style="margin-right: 18px; font-weight: normal; cursor: pointer;">
                                        <input type="checkbox" class="update_st_cb" name="update_service_types[]"
                                            value="passenger"> 🛵 Passenger Pickup &amp; Drop
                                    </label>
                                    <label style="margin-right: 10px; font-weight: normal; cursor: pointer;">
                                        <input type="checkbox" class="update_st_cb" name="update_service_types[]"
                                            value="shipping"> 🚚 Shipping / Cargo
                                    </label>
                                </div>
                            </div>
                            <div class="form-group" id="update_vehicle_type_container">
                                <label>Vehicle Type <small class="text-muted">(Vehicle used for passenger
                                        rides)</small></label>
                                <div
                                    style="background: #fdfdfd; border: 1px solid #e0e0e0; border-radius: 6px; padding: 10px 14px;">
                                    <label style="margin-right: 20px; font-weight: normal; cursor: pointer;">
                                        <input type="radio" class="update_vt_radio" name="update_vehicle_type" value="bike"
                                            checked> 🛵 Bike
                                    </label>
                                    <label style="margin-right: 20px; font-weight: normal; cursor: pointer;">
                                        <input type="radio" class="update_vt_radio" name="update_vehicle_type" value="auto">
                                        🛺 Auto
                                    </label>
                                    <label style="margin-right: 20px; font-weight: normal; cursor: pointer;">
                                        <input type="radio" class="update_vt_radio" name="update_vehicle_type" value="cab">
                                        🚗 Cab
                                    </label>
                                </div>
                            </div>
                            <div class="form-group" id="update_vehicle_number_container">
                                <label for="update_vehicle_number">Vehicle Number <span style="color:red;">*</span></label>
                                <input type="text" class="form-control" name="update_vehicle_number"
                                    id="update_vehicle_number" placeholder="e.g. TN 76 AB 1234" required>
                            </div>
                            <div class="form-group">
                                <label for="">Zone</label>
                                <?php
                                $db->sql("SELECT id, name FROM zone WHERE status=1 ORDER BY id DESC");
                                $active_zones = $db->getResult();
                                ?>
                                <select class="form-control" name="update_zone_id" id="update_zone_id">
                                    <option value="">Select Zone (Leave empty for All Zones)</option>
                                    <?php foreach ($active_zones as $zone) { ?>
                                        <option value="<?= $zone['id'] ?>"><?= $zone['name'] ?></option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="">Aadhaar Number <span style="color:red;">*</span></label>
                                <input type="text" name="update_aadhaar" id="update_aadhaar"
                                    class="form-control col-md-7 col-xs-12" maxlength="12"
                                    placeholder="12-digit Aadhaar number">
                            </div>
                            <div class="form-group">
                                <label for="">Driving License Number <span style="color:red;">*</span></label>
                                <input type="text" name="update_driving_license" id="update_driving_license"
                                    class="form-control col-md-7 col-xs-12" placeholder="e.g. MH12 20250012345">
                            </div>
                            <div class="form-group">
                                <label for="">Photo</label><small>( Leave blank for no change )</small>
                                <input type="file" name="update_profile" id="update_profile" class="form-control"
                                    accept="image/*">
                            </div>
                            <div class="form-group">
                                <label for="">Aadhaar Card Photo</label><small>( Leave blank for no change )</small>
                                <input type="file" name="update_aadhaar_image" id="update_aadhaar_image"
                                    class="form-control" accept="image/*">
                            </div>
                            <div class="form-group">
                                <label for="">Driving License Photo</label><small>( Leave blank for no change )</small>
                                <input type="file" name="update_driving_license_image" id="update_driving_license_image"
                                    class="form-control" accept="image/*">
                            </div>
                            <div class="form-group">
                                <label class="control-label col-md-3 col-sm-3 col-xs-12">Status</label>
                                <div class="col-md-6 col-sm-6 col-xs-12">
                                    <div id="status" class="btn-group">
                                        <label class="btn btn-default" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="0"> Deactive
                                        </label>
                                        <label class="btn btn-primary" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="1"> Active
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" id="id" name="id">
                            <div class="ln_solid"></div>
                            <div class="form-group">
                                <div class="col-md-6 col-sm-6 col-xs-12 col-md-offset-3">
                                    <button type="submit" id="update_btn" class="btn btn-success">Update</button>
                                </div>
                            </div>
                            <div class="form-group">

                                <div class="row">
                                    <div class="col-md-offset-3 col-md-8" style="display:none;" id="update_result"></div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id='fundTransferModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Transfer Fund</h4>
                </div>
                <div class="modal-body">
                    <?php if ($permissions['delivery_boys']['update'] == 0) { ?>
                        <div class="alert alert-danger">You have no permission to update delivery boy</div>
                    <?php } ?>
                    <form id="transfer_form" method="POST" action="public/db-operation.php" data-parsley-validate
                        class="form-horizontal form-label-left">
                        <input type='hidden' name="boy_id" id="boy_id" value='' />
                        <input type='hidden' name="transfer_fund" id="transfer_fund" value='1' />
                        <div class="form-group">
                            <!-- <label class="control-label col-md-1 col-sm-3 col-xs-12" for="name">Name</label> -->
                            <div class="col-md-6 col-sm-6 col-xs-12">
                                <label>Name</label><input type="text" name="delivery_boy_name" id="delivery_boy_name"
                                    class="form-control" readonly>
                            </div>
                            <!-- <label class="control-label col-md-1 col-sm-3 col-xs-12" for="email">Email</label> -->
                            <!-- <label class="control-label col-md-1 col-sm-3 col-xs-12" for="mobile">Mobile</label> -->
                            <div class="col-md-6 col-sm-6 col-xs-12">
                                <label>Mobile</label><input type="text" name="delivery_boy_mobile" id="delivery_boy_mobile"
                                    class="form-control" readonly>
                            </div>


                        </div>
                        <!-- <div class="form-group">
                                                    <label class="" for="">Address</label>
                                                    <textarea name="delivery_boy_address" id="delivery_boy_address" style=" min-width:10px; max-width:100%;min-height:100px;height:100%;width:100%;"></textarea>
                                                </div> -->
                        <div class="form-group">
                            <!-- <label class="control-label col-md-1 col-sm-3 col-xs-12" for="account holder">A/C Holder</label> -->
                            <div class="col-md-6 col-sm-6 col-xs-12">
                                <label>Balance</label><input type="text" name="delivery_boy_balance"
                                    id="delivery_boy_balance" class="form-control" readonly>
                            </div>
                            <!-- <label class="control-label col-md-1 col-sm-3 col-xs-12" for="account number">A/C Number</label> -->
                            <div class="col-md-6 col-sm-6 col-xs-12">
                                <label>Transfer Amount</label><input type="text" name="amount" id="amount"
                                    class="form-control" onkeyup="validate_amount(this.value);">
                            </div>
                            <div class="col-md-12 col-sm-6 col-xs-12">
                                <label>Message</label><input type="text" name="message" id="message" class="form-control">
                            </div>
                            <!-- <label class="control-label col-md-1 col-sm-3 col-xs-12" for="ifsc code">IFSC code</label> -->



                        </div>


                        <div class="ln_solid"></div>
                        <div class="form-group">
                            <div class="col-md-6 col-sm-6 col-xs-12 col-md-offset-3">
                                <button type="submit" id="submit_button" class="btn btn-success">Submit</button>
                            </div>
                        </div>
                    </form>
                    <div class="row">
                        <div class="col-md-offset-3 col-md-8" style="display:none;" id="transfer_result"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id='docPreviewModal' tabindex="-1" role="dialog" aria-labelledby="docPreviewTitle">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="docPreviewTitle">Documents</h4>
                </div>
                <div class="modal-body">
                    <div id="docPreviewContent"></div>
                </div>
                <div class="modal-footer">
                    <a href="#" id="docFullLink" target="_blank" rel="noopener" class="btn btn-primary"><i
                            class="fa fa-search-plus"></i> Open Full Size</a>
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
<?php } ?>
<?php if ($page == "Payment Requests") { ?>
    <div class="modal fade" id='editPaymentRequestModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Update Payment Request</h4>
                </div>

                <div class="modal-body">
                    <div class="box-body">
                        <form id="update_form" method="POST" action="public/db-operation.php" data-parsley-validate
                            class="form-horizontal form-label-left">
                            <input type='hidden' name="payment_request_id" id="payment_request_id" value='' />
                            <input type='hidden' name="update_payment_request" id="update_payment_request" value='1' />

                            <div class="form-group">
                                <label class="control-label col-md-3 col-sm-3 col-xs-12">Status</label>
                                <div class="col-md-7 col-sm-6 col-xs-12">
                                    <div id="status" class="btn-group">
                                        <label class="btn btn-warning" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="0"> Pending
                                        </label>
                                        <label class="btn btn-primary" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="1"> Success
                                        </label>
                                        <label class="btn btn-danger" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="2"> Cancelled
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="" for="">Remark</label>
                                <textarea id="update_remarks" name="update_remarks" class="form-control col-md-7 col-xs-12"
                                    style=" min-width:500px; max-width:100%;min-height:100px;height:100%;width:100%;"></textarea>
                            </div>
                            <input type="hidden" id="id" name="id">
                            <div class="ln_solid"></div>
                            <div class="form-group">
                                <div class="col-md-6 col-sm-6 col-xs-12 col-md-offset-3">
                                    <button type="submit" id="update_btn" class="btn btn-success">Update</button>
                                </div>
                            </div>
                            <div class="form-group">

                                <div class="row">
                                    <div class="col-md-offset-3 col-md-8" style="display:none;" id="update_result"></div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
<?php } ?>
<?php if ($page == "Return Requests") { ?>
    <div class="modal fade" id='editReturnRequestModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Update Return Request</h4>
                </div>

                <div class="modal-body">
                    <div class="box-body">
                        <form id="update_form" method="POST" action="public/db-operation.php" data-parsley-validate
                            class="form-horizontal form-label-left">
                            <input type='hidden' name="return_request_id" id="return_request_id" value='' />
                            <input type='hidden' name="order_item_id" id="order_item_id" value='' />
                            <input type='hidden' name="order_id" id="order_id" value='' />
                            <input type='hidden' name="update_return_request" id="update_return_request" value='1' />

                            <div class="form-group">
                                <label class="control-label col-md-3 col-sm-3 col-xs-12">Status</label>
                                <div class="col-md-7 col-sm-6 col-xs-12">
                                    <div id="status" class="btn-group">
                                        <label class="btn btn-warning" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="0"> Pending
                                        </label>
                                        <label class="btn btn-primary" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="1"> Approved
                                        </label>
                                        <label class="btn btn-danger" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="2"> Cancelled
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="" for="">Remark</label>
                                <textarea id="update_remarks" name="update_remarks" class="form-control col-md-7 col-xs-12"
                                    style=" min-width:500px; max-width:100%;min-height:100px;height:100%;width:100%;"></textarea>
                            </div>
                            <input type="hidden" id="id" name="id">
                            <div class="ln_solid"></div>
                            <div class="form-group">
                                <div class="col-md-6 col-sm-6 col-xs-12 col-md-offset-3">
                                    <button type="submit" id="update_btn" class="btn btn-success">Update</button>
                                </div>
                            </div>
                            <div class="form-group">

                                <div class="row">
                                    <div class="col-md-offset-3 col-md-8" style="display:none;" id="update_result"></div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
<?php } ?>
<?php if ($page == "Time Slots") { ?>
    <div class="modal fade" id='editTimeSlotModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-md" role="document">

            <div class="modal-content">

                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Edit Time Slot</h4>
                </div>


                <div class="modal-body">
                    <?php if ($permissions['settings']['update'] == 0) { ?>
                        <div class="alert alert-danger">You have no permission to update settings</div>
                    <?php } ?>
                    <div class="box-body">
                        <form id="update_form" method="POST" action="public/db-operation.php" data-parsley-validate
                            class="form-horizontal form-label-left">
                            <input type='hidden' name="time_slot_id" id="time_slot_id" value='' />
                            <input type='hidden' name="update_time_slot" id="update_time_slot" value='1' />
                            <!-- <input type='hidden' name="image_url" id="image_url" value=''/> -->
                            <div class="form-group">
                                <label for="">Title</label>
                                <input type="text" class="form-control" name="update_title" id="update_title">
                            </div>
                            <div class="form-group">
                                <label for="">From Time</label>
                                <input type="text" class="form-control" name="update_from_time" id="update_from_time">
                            </div>
                            <div class="form-group">
                                <label for="">To Time</label>
                                <input type="text" class="form-control" name="update_to_time" id="update_to_time">
                            </div>
                            <div class="form-group">
                                <label for="">Last Order Time</label>
                                <input type="text" class="form-control" name="update_last_order_time"
                                    id="update_last_order_time">
                            </div>
                            <div class="form-group">
                                <label class="control-label col-md-3 col-sm-3 col-xs-12">Status</label>
                                <div class="col-md-6 col-sm-6 col-xs-12">
                                    <div id="status" class="btn-group">
                                        <label class="btn btn-default" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="0"> Deactive
                                        </label>
                                        <label class="btn btn-primary" data-toggle-class="btn-primary"
                                            data-toggle-passive-class="btn-default">
                                            <input type="radio" name="status" value="1"> Active
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <input type="hidden" id="id" name="id">
                            <div class="ln_solid"></div>
                            <div class="form-group">
                                <div class="col-md-6 col-sm-6 col-xs-12 col-md-offset-3">
                                    <button type="submit" id="update_btn" class="btn btn-success">Update</button>
                                </div>
                            </div>
                            <div class="form-group">

                                <div class="row">
                                    <div class="col-md-offset-3 col-md-8" style="display:none;" id="update_result"></div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
<?php } ?>

<?php if ($page == "Admin Management") { ?>
    <div class="modal fade" id='editSystemUserModal' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Edit Sub Admin Permissions</h4>
                </div>
                <div class="modal-body">
                    <form id="update_system_user_form" method="POST" action="public/db-operation.php" data-parsley-validate
                        class="form-horizontal form-label-left">
                        <input type="hidden" name="update_system_user" value="1" />
                        <input type="hidden" name="system_user_id" id="system_user_id" value="" />
                        <input type="hidden" name="system_user_name" id="system_user_name" value="" />
                        <input type="hidden" name="system_user_email" id="system_user_email" value="" />
                        <input type="hidden" name="system_user_mobile" id="system_user_mobile" value="" />
                        <div class="box-body">
                            <table class="table table-bordered">
                                <tr>
                                    <th>Module/Permissions</th>
                                    <th>Create</th>
                                    <th>Read</th>
                                    <th>Update</th>
                                    <th>Delete</th>
                                </tr>
                                <tr>
                                    <td>Orders</td>
                                    <td><input type="checkbox" id="permission-create-order-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-order"><input
                                            type="hidden" name="permission-is-create-order" id="permission-is-create-order"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-read-order-button" class="permission-checkbox"
                                            data-hidden="permission-is-read-order"><input type="hidden"
                                            name="permission-is-read-order" id="permission-is-read-order" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-order-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-order"><input
                                            type="hidden" name="permission-is-update-order" id="permission-is-update-order"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-order-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-order"><input
                                            type="hidden" name="permission-is-delete-order" id="permission-is-delete-order"
                                            value="1"></td>
                                </tr>
                                <tr>
                                    <td>Categories</td>
                                    <td><input type="checkbox" id="permission-create-category-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-category"><input
                                            type="hidden" name="permission-is-create-category"
                                            id="permission-is-create-category" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-category-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-category"><input
                                            type="hidden" name="permission-is-read-category"
                                            id="permission-is-read-category" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-category-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-category"><input
                                            type="hidden" name="permission-is-update-category"
                                            id="permission-is-update-category" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-category-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-category"><input
                                            type="hidden" name="permission-is-delete-category"
                                            id="permission-is-delete-category" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Subcategories</td>
                                    <td><input type="checkbox" id="permission-create-subcategory-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-create-subcategory"><input type="hidden"
                                            name="permission-is-create-subcategory" id="permission-is-create-subcategory"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-read-subcategory-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-subcategory"><input
                                            type="hidden" name="permission-is-read-subcategory"
                                            id="permission-is-read-subcategory" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-subcategory-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-update-subcategory"><input type="hidden"
                                            name="permission-is-update-subcategory" id="permission-is-update-subcategory"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-subcategory-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-delete-subcategory"><input type="hidden"
                                            name="permission-is-delete-subcategory" id="permission-is-delete-subcategory"
                                            value="1"></td>
                                </tr>
                                <tr>
                                    <td>Products</td>
                                    <td><input type="checkbox" id="permission-create-product-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-product"><input
                                            type="hidden" name="permission-is-create-product"
                                            id="permission-is-create-product" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-product-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-product"><input
                                            type="hidden" name="permission-is-read-product" id="permission-is-read-product"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-update-product-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-product"><input
                                            type="hidden" name="permission-is-update-product"
                                            id="permission-is-update-product" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-product-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-product"><input
                                            type="hidden" name="permission-is-delete-product"
                                            id="permission-is-delete-product" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Products Order</td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-read-products-order-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-read-products-order"><input type="hidden"
                                            name="permission-is-read-products-order" id="permission-is-read-products-order"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-update-products-order-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-update-products-order"><input type="hidden"
                                            name="permission-is-update-products-order"
                                            id="permission-is-update-products-order" value="1"></td>
                                    <td>-</td>
                                </tr>
                                <tr>
                                    <td>Home Slider Images</td>
                                    <td><input type="checkbox" id="permission-create-home-slider-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-create-home-slider"><input type="hidden"
                                            name="permission-is-create-home-slider" id="permission-is-create-home-slider"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-read-home-slider-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-home-slider"><input
                                            type="hidden" name="permission-is-read-home-slider"
                                            id="permission-is-read-home-slider" value="1"></td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-delete-home-slider-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-delete-home-slider"><input type="hidden"
                                            name="permission-is-delete-home-slider" id="permission-is-delete-home-slider"
                                            value="1"></td>
                                </tr>
                                <tr>
                                    <td>New Offer Images</td>
                                    <td><input type="checkbox" id="permission-create-new-offer-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-new-offer"><input
                                            type="hidden" name="permission-is-create-new-offer"
                                            id="permission-is-create-new-offer" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-new-offer-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-new-offer"><input
                                            type="hidden" name="permission-is-read-new-offer"
                                            id="permission-is-read-new-offer" value="1"></td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-delete-new-offer-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-new-offer"><input
                                            type="hidden" name="permission-is-delete-new-offer"
                                            id="permission-is-delete-new-offer" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Promo Codes</td>
                                    <td><input type="checkbox" id="permission-create-promo-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-promo"><input
                                            type="hidden" name="permission-is-create-promo" id="permission-is-create-promo"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-read-promo-button" class="permission-checkbox"
                                            data-hidden="permission-is-read-promo"><input type="hidden"
                                            name="permission-is-read-promo" id="permission-is-read-promo" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-promo-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-promo"><input
                                            type="hidden" name="permission-is-update-promo" id="permission-is-update-promo"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-promo-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-promo"><input
                                            type="hidden" name="permission-is-delete-promo" id="permission-is-delete-promo"
                                            value="1"></td>
                                </tr>
                                <tr>
                                    <td>Featured Section</td>
                                    <td><input type="checkbox" id="permission-create-featured-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-featured"><input
                                            type="hidden" name="permission-is-create-featured"
                                            id="permission-is-create-featured" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-featured-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-featured"><input
                                            type="hidden" name="permission-is-read-featured"
                                            id="permission-is-read-featured" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-featured-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-featured"><input
                                            type="hidden" name="permission-is-update-featured"
                                            id="permission-is-update-featured" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-featured-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-featured"><input
                                            type="hidden" name="permission-is-delete-featured"
                                            id="permission-is-delete-featured" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Customers</td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-read-customers-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-customers"><input
                                            type="hidden" name="permission-is-read-customers"
                                            id="permission-is-read-customers" value="1"></td>
                                    <td>-</td>
                                    <td>-</td>
                                </tr>
                                <tr>
                                    <td>Payment Requests</td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-read-payment-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-payment"><input
                                            type="hidden" name="permission-is-read-payment" id="permission-is-read-payment"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-update-payment-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-payment"><input
                                            type="hidden" name="permission-is-update-payment"
                                            id="permission-is-update-payment" value="1"></td>
                                    <td>-</td>
                                </tr>
                                <tr>
                                    <td>Return Requests</td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-read-return-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-return"><input
                                            type="hidden" name="permission-is-read-return" id="permission-is-read-return"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-update-return-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-return"><input
                                            type="hidden" name="permission-is-update-return"
                                            id="permission-is-update-return" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-return-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-return"><input
                                            type="hidden" name="permission-is-delete-return"
                                            id="permission-is-delete-return" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Delivery Boys</td>
                                    <td><input type="checkbox" id="permission-create-delivery-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-delivery"><input
                                            type="hidden" name="permission-is-create-delivery"
                                            id="permission-is-create-delivery" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-delivery-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-delivery"><input
                                            type="hidden" name="permission-is-read-delivery"
                                            id="permission-is-read-delivery" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-delivery-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-delivery"><input
                                            type="hidden" name="permission-is-update-delivery"
                                            id="permission-is-update-delivery" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-delivery-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-delivery"><input
                                            type="hidden" name="permission-is-delete-delivery"
                                            id="permission-is-delete-delivery" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Notifications</td>
                                    <td><input type="checkbox" id="permission-create-notification-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-create-notification"><input type="hidden"
                                            name="permission-is-create-notification" id="permission-is-create-notification"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-read-notification-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-notification"><input
                                            type="hidden" name="permission-is-read-notification"
                                            id="permission-is-read-notification" value="1"></td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-delete-notification-button"
                                            class="permission-checkbox"
                                            data-hidden="permission-is-delete-notification"><input type="hidden"
                                            name="permission-is-delete-notification" id="permission-is-delete-notification"
                                            value="1"></td>
                                </tr>
                                <tr>
                                    <td>Transactions</td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-read-transaction-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-transaction"><input
                                            type="hidden" name="permission-is-read-transaction"
                                            id="permission-is-read-transaction" value="1"></td>
                                    <td>-</td>
                                    <td>-</td>
                                </tr>
                                <tr>
                                    <td>System settings</td>
                                    <td>-</td>
                                    <td><input type="checkbox" id="permission-read-settings-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-settings"><input
                                            type="hidden" name="permission-is-read-settings"
                                            id="permission-is-read-settings" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-settings-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-settings"><input
                                            type="hidden" name="permission-is-update-settings"
                                            id="permission-is-update-settings" value="1"></td>
                                    <td>-</td>
                                </tr>
                                <tr>
                                    <td>Locations</td>
                                    <td><input type="checkbox" id="permission-create-location-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-location"><input
                                            type="hidden" name="permission-is-create-location"
                                            id="permission-is-create-location" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-location-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-location"><input
                                            type="hidden" name="permission-is-read-location"
                                            id="permission-is-read-location" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-location-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-location"><input
                                            type="hidden" name="permission-is-update-location"
                                            id="permission-is-update-location" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-location-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-location"><input
                                            type="hidden" name="permission-is-delete-location"
                                            id="permission-is-delete-location" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Reports</td>
                                    <td><input type="checkbox" id="permission-create-report-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-report"><input
                                            type="hidden" name="permission-is-create-report"
                                            id="permission-is-create-report" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-report-button"
                                            class="permission-checkbox" data-hidden="permission-is-read-report"><input
                                            type="hidden" name="permission-is-read-report" id="permission-is-read-report"
                                            value="1"></td>
                                    <td>-</td>
                                    <td>-</td>
                                </tr>
                                <tr>
                                    <td>Faqs</td>
                                    <td><input type="checkbox" id="permission-create-faq-button" class="permission-checkbox"
                                            data-hidden="permission-is-create-faq"><input type="hidden"
                                            name="permission-is-create-faq" id="permission-is-create-faq" value="1"></td>
                                    <td><input type="checkbox" id="permission-read-faq-button" class="permission-checkbox"
                                            data-hidden="permission-is-read-faq"><input type="hidden"
                                            name="permission-is-read-faq" id="permission-is-read-faq" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-faq-button" class="permission-checkbox"
                                            data-hidden="permission-is-update-faq"><input type="hidden"
                                            name="permission-is-update-faq" id="permission-is-update-faq" value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-faq-button" class="permission-checkbox"
                                            data-hidden="permission-is-delete-faq"><input type="hidden"
                                            name="permission-is-delete-faq" id="permission-is-delete-faq" value="1"></td>
                                </tr>
                                <tr>
                                    <td>Zones</td>
                                    <td><input type="checkbox" id="permission-create-zone-button"
                                            class="permission-checkbox" data-hidden="permission-is-create-zone"><input
                                            type="hidden" name="permission-is-create-zone" id="permission-is-create-zone"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-read-zone-button" class="permission-checkbox"
                                            data-hidden="permission-is-read-zone"><input type="hidden"
                                            name="permission-is-read-zone" id="permission-is-read-zone" value="1"></td>
                                    <td><input type="checkbox" id="permission-update-zone-button"
                                            class="permission-checkbox" data-hidden="permission-is-update-zone"><input
                                            type="hidden" name="permission-is-update-zone" id="permission-is-update-zone"
                                            value="1"></td>
                                    <td><input type="checkbox" id="permission-delete-zone-button"
                                            class="permission-checkbox" data-hidden="permission-is-delete-zone"><input
                                            type="hidden" name="permission-is-delete-zone" id="permission-is-delete-zone"
                                            value="1"></td>
                                </tr>
                            </table>
                            <label style="font-weight:600;margin-top:12px;">Assign Zones</label>
                            <div
                                style="border:1px solid #ddd;border-radius:4px;padding:10px;max-height:160px;overflow-y:auto;">
                                <?php
                                $db->sql("SELECT id, name, status FROM zone ORDER BY name ASC");
                                $zone_edit_options = $db->getResult();
                                if (!empty($zone_edit_options)) {
                                    foreach ($zone_edit_options as $ze) { ?>
                                        <label style="display:block;font-weight:normal;">
                                            <input type="checkbox" name="zone_ids[]" class="edit-zone-assign"
                                                value="<?= (int) $ze['id']; ?>">
                                            <?= htmlspecialchars($ze['name']); ?>            <?php if ((int) $ze['status'] != 1) {
                                                              echo ' (Inactive)';
                                                          } ?>
                                        </label>
                                    <?php }
                                } else {
                                    echo "No zones available.";
                                } ?>
                            </div>
                            <span class="help-block" style="color:#777;">Select one or more zones. If no zone is selected,
                                the sub admin will see data of all zones.</span>
                        </div>
                        <div class="ln_solid"></div>
                        <div class="box-footer">
                            <button type="submit" class="btn btn-primary" id="update_btn" name="btn_update">Update
                                Permissions</button>
                            <button type="button" class="btn btn-default pull-right" data-dismiss="modal">Close</button>
                        </div>
                        <div class="form-group">
                            <div id="update_result" style="display: none;"></div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
<?php } ?>

<?php if ($page == "Products") { ?>
    <div class="modal fade" id='count_print_barcode' tabindex="-1" role="dialog" aria-labelledby="myLargeModalLabel">
        <div class="modal-dialog" role="document">

            <div class="modal-content">

                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span
                            aria-hidden="true">&times;</span></button>
                    <h4 class="modal-title" id="myModalLabel">Enter Barcode Count</h4>
                </div>


                <div class="modal-body">
                    <div class="box-body">
                        <form id="update_form" target="_blank" method="POST" action="print_barcode.php"
                            data-parsley-validate class="form-horizontal form-label-left">
                            <input type='hidden' name="barcode_data" id="barcode_data" value='' />
                            <div class="form-group" style="text-align:center">
                                <svg id="barcode"></svg>
                            </div>
                            <div class="form-group">
                                <label for="">Barcode Count</label>
                                <input type="Number" class="form-control" name="barcode_count" id="barcode_count">
                            </div>

                            <div class="ln_solid"></div>
                            <div class="form-group">
                                <div class="col-md-12 col-sm-6 col-xs-12 col-md-offset-3">
                                    <button type="submit" id="update_btn" class="btn btn-success">Print</button>
                                </div>
                            </div>
                            <div class="form-group">

                                <div class="row">
                                    <div class="col-md-offset-3 col-md-8" style="display:none;" id="update_result"></div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </div>
        </div>
    </div>
<?php } ?>
<!-- HTML5 shim and Respond.js for IE8 support of HTML5 elements and media queries -->
<!--[if lt IE 9]>
        <script src="dist/script/html5shiv.min.js"></script>
        <script src="dist/script/respond.min.js"></script>
    <![endif]-->
<!-- 
    ================================================== -->
<script src="dist/scripts/modernizr.min.js"></script>
<script src="dist/plugin/bootstrap/js/bootstrap.min.js"></script>
<script src="dist/plugin/mCustomScrollbar/jquery.mCustomScrollbar.concat.min.js"></script>
<script>if (!$.fn.mCustomScrollbar) { $.fn.mCustomScrollbar = function () { return this; }; }</script>
<script src="dist/plugin/nprogress/nprogress.js"></script>
<script src="dist/plugin/sweet-alert/sweetalert.min.js"></script>
<script src="dist/plugin/waves/waves.min.js"></script>
<!-- Sparkline Chart -->
<script src="dist/plugin/chart/sparkline/jquery.sparkline.min.js"></script>
<script src="dist/scripts/chart.sparkline.init.min.js"></script>

<!-- Percent Circle -->
<script src="dist/plugin/percircle/js/percircle.js"></script>

<!-- Google Chart -->
<script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>

<!-- Chartist Chart -->
<script src="dist/plugin/chart/chartist/chartist.min.js"></script>
<script src="dist/scripts/jquery.chartist.init.min.js"></script>

<!-- FullCalendar -->
<script src="dist/plugin/moment/moment.js"></script>
<script src="dist/plugin/fullcalendar/fullcalendar.min.js"></script>
<script src="dist/plugin/bootstrap-table/bootstrap-table.js"></script>
<script src="dist/scripts/fullcalendar.init.js"></script>

<script src="dist/plugin/datepicker/js/bootstrap-datepicker.min.js"></script>
<script src="dist/plugin/select2/js/select2.min.js"></script>
<script src="dist/plugin/daterangepicker/daterangepicker.js"></script>
<script src="dist/scripts/main.min.js"></script>

<?php if ($page == "Admin Management") { ?>

    <script>
        $('#add_form').validate({
            rules: {
                username: "required",
                email: "required",
                password: "required",
                role: "required",
                confirm_password: {
                    required: true,
                    equalTo: "#password"
                }
            }
        });
    </script>
    <script>
        $('#add_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            //if( $("#add_form").validate().form() ){
            if (confirm('Are you sure?Want to Add.')) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#submit_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#result').html(result);
                        $('#result').show().delay(6000).fadeOut();
                        $('#submit_btn').html('Submit');
                        $('#add_form')[0].reset();
                        // $("#city_ids").val('').trigger('change');
                        $('#system-users').bootstrapTable('refresh');
                    }
                });
            }
            // }
        });
        $(".edit-system-user").click(function () {
            id = $(this).data("id");
            name = $(this).data("name");
            email = $(this).data("email");
            mobile = $(this).data("mobile");
            $("#update_form").trigger("reset");
            $('#user_id').val(id);
            $('#user_name').val(name);

        });
    </script>

    <script>
        $('#update_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            if (confirm('Are you sure?Want to update.')) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#update_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#update_result').html(result);
                        $('#update_result').show().delay(6000).fadeOut();
                        $('#update_btn').html('Submit');
                        $('#system-users').bootstrapTable('refresh');
                        setTimeout(function () { $('#editSystemUserModal').modal('hide'); }, 3000);
                    }
                });
            }
        }); 
    </script>

    <script>
        $('#editSystemUserModal .permission-checkbox').change(function () {
            $('#' + $(this).data('hidden')).val($(this).is(':checked') ? 1 : 0);
        });
        $('#update_system_user_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            if (confirm('Are you sure? Want to update permissions.')) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#update_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#update_result').html(result);
                        $('#update_result').show().delay(4000).fadeOut();
                        $('#update_btn').html('Update Permissions');
                        $('#system-users').bootstrapTable('refresh');
                        setTimeout(function () { $('#editSystemUserModal').modal('hide'); }, 2500);
                    }
                });
            }
        });
    </script>

    <script>
        var changeCheckbox = document.querySelector('#create-order-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            if ($(this).is(':checked')) {
                $('#is-create-order').val(1);
            } else {
                $('#is-create-order').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-order-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            if ($(this).is(':checked')) {
                $('#is-read-order').val(1);
            } else {
                $('#is-read-order').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-order-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            if ($(this).is(':checked')) {
                $('#is-update-order').val(1);
            } else {
                $('#is-update-order').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-order-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-order').val(1);
            } else {
                $('#is-delete-order').val(0);
            }
        };
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-category-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-category').val(1);
            } else {
                $('#is-create-category').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-category-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-category').val(1);
            } else {
                $('#is-read-category').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-category-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-category').val(1);
            } else {
                $('#is-update-category').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-category-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-category').val(1);
            } else {
                $('#is-delete-category').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-subcategory-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-subcategory').val(1);
            } else {
                $('#is-create-subcategory').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-subcategory-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-subcategory').val(1);
            } else {
                $('#is-read-subcategory').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-subcategory-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-subcategory').val(1);
            } else {
                $('#is-update-subcategory').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-subcategory-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-subcategory').val(1);
            } else {
                $('#is-delete-subcategory').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-product-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-product').val(1);
            } else {
                $('#is-create-product').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-product-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-product').val(1);
            } else {
                $('#is-read-product').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-product-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-product').val(1);
            } else {
                $('#is-update-product').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-product-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-product').val(1);
            } else {
                $('#is-delete-product').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>

        var changeCheckbox = document.querySelector('#read-products-order-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-products-order').val(1);
            } else {
                $('#is-read-products-order').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-products-order-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-products-order').val(1);
            } else {
                $('#is-update-products-order').val(0);
            }
        };

        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-home-slider-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-home-slider').val(1);
            } else {
                $('#is-create-home-slider').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-home-slider-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-home-slider').val(1);
            } else {
                $('#is-read-home-slider').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-home-slider-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-home-slider').val(1);
            } else {
                $('#is-delete-home-slider').val(0);
            }
        };

        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-new-offer-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-new-offer').val(1);
            } else {
                $('#is-create-new-offer').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-new-offer-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-new-offer').val(1);
            } else {
                $('#is-read-new-offer').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-new-offer-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-new-offer').val(1);
            } else {
                $('#is-delete-new-offer').val(0);
            }
        };

        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-promo-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-promo').val(1);
            } else {
                $('#is-create-promo').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-promo-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-promo').val(1);
            } else {
                $('#is-read-promo').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-promo-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-promo').val(1);
            } else {
                $('#is-update-promo').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-promo-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-promo').val(1);
            } else {
                $('#is-delete-promo').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-featured-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-featured').val(1);
            } else {
                $('#is-create-featured').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-featured-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-featured').val(1);
            } else {
                $('#is-read-featured').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-featured-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-featured').val(1);
            } else {
                $('#is-update-featured').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-featured-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-featured').val(1);
            } else {
                $('#is-delete-featured').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#read-customers-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-customers').val(1);
            } else {
                $('#is-read-customers').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#read-payment-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-payment').val(1);
            } else {
                $('#is-read-payment').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-payment-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-payment').val(1);
            } else {
                $('#is-update-payment').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-delivery-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-delivery').val(1);
            } else {
                $('#is-create-delivery').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-delivery-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-delivery').val(1);
            } else {
                $('#is-read-delivery').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-delivery-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-delivery').val(1);
            } else {
                $('#is-update-delivery').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-delivery-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-delivery').val(1);
            } else {
                $('#is-delete-delivery').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>

        var changeCheckbox = document.querySelector('#read-return-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-return').val(1);
            } else {
                $('#is-read-return').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-return-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-return').val(1);
            } else {
                $('#is-update-return').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-return-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-return').val(1);
            } else {
                $('#is-delete-return').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-notification-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-notification').val(1);
            } else {
                $('#is-create-notification').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-notification-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-notification').val(1);
            } else {
                $('#is-read-notification').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-notification-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-notification').val(1);
            } else {
                $('#is-delete-notification').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#read-transaction-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-transaction').val(1);
            } else {
                $('#is-read-transaction').val(0);
            }
        };

        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#read-settings-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-settings').val(1);
            } else {
                $('#is-read-settings').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-settings-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-settings').val(1);
            } else {
                $('#is-update-settings').val(0);
            }
        };

        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-location-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-location').val(1);
            } else {
                $('#is-create-location').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-location-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-location').val(1);
            } else {
                $('#is-read-location').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-location-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-location').val(1);
            } else {
                $('#is-update-location').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-location-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-location').val(1);
            } else {
                $('#is-delete-location').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-report-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-report').val(1);
            } else {
                $('#is-create-report').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-report-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-report').val(1);
            } else {
                $('#is-read-report').val(0);
            }
        };

        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-faq-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-faq').val(1);
            } else {
                $('#is-create-faq').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-faq-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-faq').val(1);
            } else {
                $('#is-read-faq').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-faq-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-faq').val(1);
            } else {
                $('#is-update-faq').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-faq-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-faq').val(1);
            } else {
                $('#is-delete-faq').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        var changeCheckbox = document.querySelector('#create-zone-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-create-zone').val(1);
            } else {
                $('#is-create-zone').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#read-zone-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-read-zone').val(1);
            } else {
                $('#is-read-zone').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#update-zone-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-update-zone').val(1);
            } else {
                $('#is-update-zone').val(0);
            }
        };
        var changeCheckbox = document.querySelector('#delete-zone-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            // alert(changeCheckbox.checked);
            if ($(this).is(':checked')) {
                $('#is-delete-zone').val(1);
            } else {
                $('#is-delete-zone').val(0);
            }
        };
        // var switchStatus = false;
    </script>
    <script>
        // var changeCheckbox = document.querySelector('#permission-create-order-button');
        // var init = new Switchery(changeCheckbox);
        // $('.switchery').trigger('click');
        // $('#permission-create-order-button').prop('checked', true);
    </script>
    <!-- removed  code goes here -->

    <script>

        window.actionEvents = {
            'click .edit-system-user2': function (e, value, row, index) {
                $("#update_form").trigger("reset");
                $('#system_user_id').val(row.system_user_id);
                $('#system_user_name').val(row.name);
                $('#system_user_email').val(row.email);
                $('#system_user_mobile').val(row.mobile);
            }
        }
        window.actionEvents = {
            'click .edit-system-user1': function (e, value, row, index) {
                permissions = row.permissions;
                permissions = JSON.parse(permissions);
                // console.log(permissions);
                $("#update_form").trigger("reset");


                $('#system_user_id').val(row.system_user_id);

                if (permissions.orders.create == 1) {
                    // $('#permission-create-order-button').prop('checked', true);
                    $('#permission-create-order-button').prop('checked', true);
                    $('#permission-is-create-order').val(1);
                } else {
                    $('#permission-create-order-button').prop('checked', false);
                    $('#permission-is-create-order').val(0);
                }
                if (permissions.orders.read == 1) {
                    $('#permission-read-order-button').prop('checked', true);
                    $('#permission-is-read-order').val(1);
                } else {
                    $('#permission-read-order-button').prop('checked', false);
                    $('#permission-is-read-order').val(0);
                }
                if (permissions.orders.update == 1) {
                    $('#permission-update-order-button').prop('checked', true);
                    $('#permission-is-update-order').val(1);
                } else {
                    $('#permission-update-order-button').prop('checked', false);
                    $('#permission-is-update-order').val(0);
                }
                if (permissions.orders.delete == 1) {
                    $('#permission-delete-order-button').prop('checked', true);
                    $('#permission-is-delete-order').val(1);
                } else {
                    $('#permission-delete-order-button').prop('checked', false);
                    $('#permission-is-delete-order').val(0);
                }

                if (permissions.categories.create == 1) {
                    $('#permission-create-category-button').prop('checked', true);
                    $('#permission-is-create-category').val(1);
                } else {
                    $('#permission-create-category-button').prop('checked', false);
                    $('#permission-is-create-category').val(0);
                }
                if (permissions.categories.read == 1) {
                    $('#permission-read-category-button').prop('checked', true);
                    $('#permission-is-read-category').val(1);
                } else {
                    $('#permission-read-category-button').prop('checked', false);
                    $('#permission-is-read-category').val(0);
                }
                if (permissions.categories.update == 1) {
                    $('#permission-update-category-button').prop('checked', true);
                    $('#permission-is-update-category').val(1);
                } else {
                    $('#permission-update-category-button').prop('checked', false);
                    $('#permission-is-update-category').val(0);
                }
                if (permissions.categories.delete == 1) {
                    $('#permission-delete-category-button').prop('checked', true);
                    $('#permission-is-delete-category').val(1);
                } else {
                    $('#permission-delete-category-button').prop('checked', false);
                    $('#permission-is-delete-category').val(0);
                }


                if (permissions.subcategories.create == 1) {
                    $('#permission-create-subcategory-button').prop('checked', true);
                    $('#permission-is-create-subcategory').val(1);
                } else {
                    $('#permission-create-subcategory-button').prop('checked', false);
                    $('#permission-is-create-subcategory').val(0);
                }
                if (permissions.subcategories.read == 1) {
                    $('#permission-read-subcategory-button').prop('checked', true);
                    $('#permission-is-read-subcategory').val(1);
                } else {
                    $('#permission-read-subcategory-button').prop('checked', false);
                    $('#permission-is-read-subcategory').val(0);
                }
                if (permissions.subcategories.update == 1) {
                    $('#permission-update-subcategory-button').prop('checked', true);
                    $('#permission-is-update-subcategory').val(1);
                } else {
                    $('#permission-update-subcategory-button').prop('checked', false);
                    $('#permission-is-update-subcategory').val(0);
                }
                if (permissions.subcategories.delete == 1) {
                    $('#permission-delete-subcategory-button').prop('checked', true);
                    $('#permission-is-delete-subcategory').val(1);
                } else {
                    $('#permission-delete-subcategory-button').prop('checked', false);
                    $('#permission-is-delete-subcategory').val(0);
                }


                if (permissions.products.create == 1) {
                    $('#permission-create-product-button').prop('checked', true);
                    $('#permission-is-create-product').val(1);
                } else {
                    $('#permission-create-product-button').prop('checked', false);
                    $('#permission-is-create-product').val(0);
                }
                if (permissions.products.read == 1) {
                    $('#permission-read-product-button').prop('checked', true);
                    $('#permission-is-read-product').val(1);
                } else {
                    $('#permission-read-product-button').prop('checked', false);
                    $('#permission-is-read-product').val(0);
                }
                if (permissions.products.update == 1) {
                    $('#permission-update-product-button').prop('checked', true);
                    $('#permission-is-update-product').val(1);
                } else {
                    $('#permission-update-product-button').prop('checked', false);
                    $('#permission-is-update-product').val(0);
                }
                if (permissions.products.delete == 1) {
                    $('#permission-delete-product-button').prop('checked', true);
                    $('#permission-is-delete-product').val(1);
                } else {
                    $('#permission-delete-product-button').prop('checked', false);
                    $('#permission-is-delete-product').val(0);
                }


                if (permissions.products_order.read == 1) {
                    $('#permission-read-products-order-button').prop('checked', true);
                    $('#permission-is-read-products-order').val(1);
                } else {
                    $('#permission-read-products-order-button').prop('checked', false);
                    $('#permission-is-read-products-order').val(0);
                }
                if (permissions.products_order.update == 1) {
                    $('#permission-update-products-order-button').prop('checked', true);
                    $('#permission-is-update-products-order').val(1);
                } else {
                    $('#permission-update-products-order-button').prop('checked', false);
                    $('#permission-is-update-products-order').val(0);
                }


                if (permissions.home_sliders.create == 1) {
                    $('#permission-create-home-slider-button').prop('checked', true);
                    $('#permission-is-create-home-slider').val(1);
                } else {
                    $('#permission-create-home-slider-button').prop('checked', false);
                    $('#permission-is-create-home-slider').val(0);
                }
                if (permissions.home_sliders.read == 1) {
                    $('#permission-read-home-slider-button').prop('checked', true);
                    $('#permission-is-read-home-slider').val(1);
                } else {
                    $('#permission-read-home-slider-button').prop('checked', false);
                    $('#permission-is-read-home-slider').val(0);
                }
                if (permissions.home_sliders.delete == 1) {
                    $('#permission-delete-home-slider-button').prop('checked', true);
                    $('#permission-is-delete-home-slider').val(1);
                } else {
                    $('#permission-delete-home-slider-button').prop('checked', false);
                    $('#permission-is-delete-home-slider').val(0);
                }


                if (permissions.new_offers.create == 1) {
                    $('#permission-create-new-offer-button').prop('checked', true);
                    $('#permission-is-create-new-offer').val(1);
                } else {
                    $('#permission-create-new-offer-button').prop('checked', false);
                    $('#permission-is-create-new-offer').val(0);
                }
                if (permissions.new_offers.read == 1) {
                    $('#permission-read-new-offer-button').prop('checked', true);
                    $('#permission-is-read-new-offer').val(1);
                } else {
                    $('#permission-read-new-offer-button').prop('checked', false);
                    $('#permission-is-read-new-offer').val(0);
                }
                if (permissions.new_offers.delete == 1) {
                    $('#permission-delete-new-offer-button').prop('checked', true);
                    $('#permission-is-delete-new-offer').val(1);
                } else {
                    $('#permission-delete-new-offer-button').prop('checked', false);
                    $('#permission-is-delete-new-offer').val(0);
                }


                if (permissions.promo_codes.create == 1) {
                    $('#permission-create-promo-button').prop('checked', true);
                    $('#permission-is-create-promo').val(1);
                } else {
                    $('#permission-create-promo-button').prop('checked', false);
                    $('#permission-is-create-promo').val(0);
                }
                if (permissions.promo_codes.read == 1) {
                    $('#permission-read-promo-button').prop('checked', true);
                    $('#permission-is-read-promo').val(1);
                } else {
                    $('#permission-read-promo-button').prop('checked', false);
                    $('#permission-is-read-promo').val(0);
                }
                if (permissions.promo_codes.update == 1) {
                    $('#permission-update-promo-button').prop('checked', true);
                    $('#permission-is-update-promo').val(1);
                } else {
                    $('#permission-update-promo-button').prop('checked', false);
                    $('#permission-is-update-promo').val(0);
                }
                if (permissions.promo_codes.delete == 1) {
                    $('#permission-delete-promo-button').prop('checked', true);
                    $('#permission-is-delete-promo').val(1);
                } else {
                    $('#permission-delete-promo-button').prop('checked', false);
                    $('#permission-is-delete-promo').val(0);
                }

                if (permissions.featured.create == 1) {
                    $('#permission-create-featured-button').prop('checked', true);
                    $('#permission-is-create-featured').val(1);
                } else {
                    $('#permission-create-featured-button').prop('checked', false);
                    $('#permission-is-create-featured').val(0);
                }
                if (permissions.featured.read == 1) {
                    $('#permission-read-featured-button').prop('checked', true);
                    $('#permission-is-read-featured').val(1);
                } else {
                    $('#permission-read-featured-button').prop('checked', false);
                    $('#permission-is-read-featured').val(0);
                }
                if (permissions.featured.update == 1) {
                    $('#permission-update-featured-button').prop('checked', true);
                    $('#permission-is-update-featured').val(1);
                } else {
                    $('#permission-update-featured-button').prop('checked', false);
                    $('#permission-is-update-featured').val(0);
                }
                if (permissions.featured.delete == 1) {
                    $('#permission-delete-featured-button').prop('checked', true);
                    $('#permission-is-delete-featured').val(1);
                } else {
                    $('#permission-delete-featured-button').prop('checked', false);
                    $('#permission-is-delete-featured').val(0);
                }


                if (permissions.customers.read == 1) {
                    $('#permission-read-customers-button').prop('checked', true);
                    $('#permission-is-read-customers').val(1);
                } else {
                    $('#permission-read-customers-button').prop('checked', false);
                    $('#permission-is-read-customers').val(0);
                }

                if (permissions.payment.read == 1) {
                    $('#permission-read-payment-button').prop('checked', true);
                    $('#permission-is-read-payment').val(1);
                } else {
                    $('#permission-read-payment-button').prop('checked', false);
                    $('#permission-is-read-payment').val(0);
                }
                if (permissions.payment.update == 1) {
                    $('#permission-update-payment-button').prop('checked', true);
                    $('#permission-is-update-payment').val(1);
                } else {
                    $('#permission-update-payment-button').prop('checked', false);
                    $('#permission-is-update-payment').val(0);
                }


                if (permissions.delivery_boys.create == 1) {
                    $('#permission-create-delivery-button').prop('checked', true);
                    $('#permission-is-create-delivery').val(1);
                } else {
                    $('#permission-create-delivery-button').prop('checked', false);
                    $('#permission-is-create-delivery').val(0);
                }
                if (permissions.delivery_boys.read == 1) {
                    $('#permission-read-delivery-button').prop('checked', true);
                    $('#permission-is-read-delivery').val(1);
                } else {
                    $('#permission-read-delivery-button').prop('checked', false);
                    $('#permission-is-read-delivery').val(0);
                }
                if (permissions.delivery_boys.update == 1) {
                    $('#permission-update-delivery-button').prop('checked', true);
                    $('#permission-is-update-delivery').val(1);
                } else {
                    $('#permission-update-delivery-button').prop('checked', false);
                    $('#permission-is-update-delivery').val(0);
                }
                if (permissions.delivery_boys.delete == 1) {
                    $('#permission-delete-delivery-button').prop('checked', true);
                    $('#permission-is-delete-delivery').val(1);
                } else {
                    $('#permission-delete-delivery-button').prop('checked', false);
                    $('#permission-is-delete-delivery').val(0);
                }


                if (permissions.return_requests.read == 1) {
                    $('#permission-read-return-button').prop('checked', true);
                    $('#permission-is-read-return').val(1);
                } else {
                    $('#permission-read-return-button').prop('checked', false);
                    $('#permission-is-read-return').val(0);
                }
                if (permissions.return_requests.update == 1) {
                    $('#permission-update-return-button').prop('checked', true);
                    $('#permission-is-update-return').val(1);
                } else {
                    $('#permission-update-return-button').prop('checked', false);
                    $('#permission-is-update-return').val(0);
                }
                if (permissions.return_requests.delete == 1) {
                    $('#permission-delete-return-button').prop('checked', true);
                    $('#permission-is-delete-return').val(1);
                } else {
                    $('#permission-delete-return-button').prop('checked', false);
                    $('#permission-is-delete-return').val(0);
                }

                if (permissions.notifications.create == 1) {
                    $('#permission-create-notification-button').prop('checked', true);
                    $('#permission-is-create-notification').val(1);
                } else {
                    $('#permission-create-notification-button').prop('checked', false);
                    $('#permission-is-create-notification').val(0);
                }
                if (permissions.notifications.read == 1) {
                    $('#permission-read-notification-button').prop('checked', true);
                    $('#permission-is-read-notification').val(1);
                } else {
                    $('#permission-read-notification-button').prop('checked', false);
                    $('#permission-is-read-notification').val(0);
                }
                if (permissions.notifications.delete == 1) {
                    $('#permission-delete-notification-button').prop('checked', true);
                    $('#permission-is-delete-notification').val(1);
                } else {
                    $('#permission-delete-notification-button').prop('checked', false);
                    $('#permission-is-delete-notification').val(0);
                }

                if (permissions.transactions.read == 1) {
                    $('#permission-read-transaction-button').prop('checked', true);
                    $('#permission-is-read-transaction').val(1);
                } else {
                    $('#permission-read-transaction-button').prop('checked', false);
                    $('#permission-is-read-transaction').val(0);
                }


                if (permissions.settings.read == 1) {
                    $('#permission-read-settings-button').prop('checked', true);
                    $('#permission-is-read-settings').val(1);
                } else {
                    $('#permission-read-settings-button').prop('checked', false);
                    $('#permission-is-read-settings').val(0);
                }

                if (permissions.settings.update == 1) {
                    $('#permission-update-settings-button').prop('checked', true);
                    $('#permission-is-update-settings').val(1);
                } else {
                    $('#permission-update-settings-button').prop('checked', false);
                    $('#permission-is-update-settings').val(0);
                }

                if (permissions.locations.create == 1) {
                    $('#permission-create-location-button').prop('checked', true);
                    $('#permission-is-create-location').val(1);
                } else {
                    $('#permission-create-location-button').prop('checked', false);
                    $('#permission-is-create-location').val(0);
                }

                if (permissions.locations.read == 1) {
                    $('#permission-read-location-button').prop('checked', true);
                    $('#permission-is-read-location').val(1);
                } else {
                    $('#permission-read-location-button').prop('checked', false);
                    $('#permission-is-read-location').val(0);
                }
                if (permissions.locations.update == 1) {
                    $('#permission-update-location-button').prop('checked', true);
                    $('#permission-is-update-location').val(1);
                } else {
                    $('#permission-update-location-button').prop('checked', false);
                    $('#permission-is-update-location').val(0);
                }

                if (permissions.locations.delete == 1) {
                    $('#permission-delete-location-button').prop('checked', true);
                    $('#permission-is-delete-location').val(1);
                } else {
                    $('#permission-delete-location-button').prop('checked', false);
                    $('#permission-is-delete-location').val(0);
                }

                if (permissions.reports.create == 1) {
                    $('#permission-create-report-button').prop('checked', true);
                    $('#permission-is-create-report').val(1);
                } else {
                    $('#permission-create-report-button').prop('checked', false);
                    $('#permission-is-create-report').val(0);
                }

                if (permissions.reports.read == 1) {
                    $('#permission-read-report-button').prop('checked', true);
                    $('#permission-is-read-report').val(1);
                } else {
                    $('#permission-read-report-button').prop('checked', false);
                    $('#permission-is-read-report').val(0);
                }


                if (permissions.faqs.create == 1) {

                    $('#permission-create-faq-button').prop('checked', true);
                    $('#permission-is-create-faq').val(1);
                } else {
                    $('#permission-create-faq-button').prop('checked', false);
                    $('#permission-is-create-faq').val(0);
                }

                if (permissions.faqs.read == 1) {
                    $('#permission-read-faq-button').prop('checked', true);
                    $('#permission-is-read-faq').val(1);
                } else {
                    $('#permission-read-faq-button').prop('checked', false);
                    $('#permission-is-read-faq').val(0);
                }

                if (permissions.faqs.update == 1) {
                    $('#permission-update-faq-button').prop('checked', true);
                    $('#permission-is-update-faq').val(1);
                } else {
                    $('#permission-update-faq-button').prop('checked', false);
                    $('#permission-is-update-faq').val(0);
                }

                if (permissions.faqs.delete == 1) {
                    $('#permission-delete-faq-button').prop('checked', true);
                    $('#permission-is-delete-faq').val(1);
                } else {
                    $('#permission-delete-faq-button').prop('checked', false);
                    $('#permission-is-delete-faq').val(0);
                }

                if (permissions.zones.create == 1) {
                    $('#permission-create-zone-button').prop('checked', true);
                    $('#permission-is-create-zone').val(1);
                } else {
                    $('#permission-create-zone-button').prop('checked', false);
                    $('#permission-is-create-zone').val(0);
                }

                if (permissions.zones.read == 1) {
                    $('#permission-read-zone-button').prop('checked', true);
                    $('#permission-is-read-zone').val(1);
                } else {
                    $('#permission-read-zone-button').prop('checked', false);
                    $('#permission-is-read-zone').val(0);
                }

                if (permissions.zones.update == 1) {
                    $('#permission-update-zone-button').prop('checked', true);
                    $('#permission-is-update-zone').val(1);
                } else {
                    $('#permission-update-zone-button').prop('checked', false);
                    $('#permission-is-update-zone').val(0);
                }

                if (permissions.zones.delete == 1) {
                    $('#permission-delete-zone-button').prop('checked', true);
                    $('#permission-is-delete-zone').val(1);
                } else {
                    $('#permission-delete-zone-button').prop('checked', false);
                    $('#permission-is-delete-zone').val(0);
                }

                $('.edit-zone-assign').prop('checked', false);
                var assignedZones = [];
                if (typeof row.zone_ids !== 'undefined' && row.zone_ids) {
                    try { assignedZones = JSON.parse(row.zone_ids); } catch (e) { assignedZones = []; }
                    if (assignedZones === null || !Array.isArray(assignedZones)) assignedZones = [];
                }
                $('.edit-zone-assign').each(function () {
                    if (assignedZones.indexOf(parseInt($(this).val())) !== -1) {
                        $(this).prop('checked', true);
                    }
                });

                $('#system_user_id').val(row.system_user_id);
                $('#editSystemUserModal').modal('show');
            }
        }
        //   var changeCheckbox = document.querySelector('#permission-create-order-button');
        // var init = new Switchery(changeCheckbox);
        // changeCheckbox.onchange = function() {
        //     if ($(this).is(':checked')) {
        //         $('#permission-is-create-order').val(1);
        //     }else{
        //         $('#permission-is-create-order').val(0);
        //     }
        // };
        $('#permission-create-order-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-order').val(1);
            } else {
                $('#permission-is-create-order').val(0);
            }
        });
        $('#permission-read-order-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-order').val(1);
            } else {
                $('#permission-is-read-order').val(0);
            }
        });
        $('#permission-update-order-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-order').val(1);
            } else {
                $('#permission-is-update-order').val(0);
            }
        });
        $('#permission-delete-order-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-order').val(1);
            } else {
                $('#permission-is-delete-order').val(0);
            }
        });

        $('#permission-create-category-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-category').val(1);
            } else {
                $('#permission-is-create-category').val(0);
            }
        });
        $('#permission-read-category-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-category').val(1);
            } else {
                $('#permission-is-read-category').val(0);
            }
        });
        $('#permission-update-category-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-category').val(1);
            } else {
                $('#permission-is-update-category').val(0);
            }
        });
        $('#permission-delete-category-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-category').val(1);
            } else {
                $('#permission-is-delete-category').val(0);
            }
        });

        $('#permission-create-subcategory-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-subcategory').val(1);
            } else {
                $('#permission-is-create-subcategory').val(0);
            }
        });
        $('#permission-read-subcategory-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-subcategory').val(1);
            } else {
                $('#permission-is-read-subcategory').val(0);
            }
        });
        $('#permission-update-subcategory-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-subcategory').val(1);
            } else {
                $('#permission-is-update-subcategory').val(0);
            }
        });
        $('#permission-delete-subcategory-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-subcategory').val(1);
            } else {
                $('#permission-is-delete-subcategory').val(0);
            }
        });


        $('#permission-create-product-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-product').val(1);
            } else {
                $('#permission-is-create-product').val(0);
            }
        });
        $('#permission-read-product-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-product').val(1);
            } else {
                $('#permission-is-read-product').val(0);
            }
        });
        $('#permission-update-product-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-product').val(1);
            } else {
                $('#permission-is-update-product').val(0);
            }
        });
        $('#permission-delete-product-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-product').val(1);
            } else {
                $('#permission-is-delete-product').val(0);
            }
        });


        $('#permission-read-products-order-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-products-order').val(1);
            } else {
                $('#permission-is-read-products-order').val(0);
            }
        });
        $('#permission-update-products-order-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-products-order').val(1);
            } else {
                $('#permission-is-update-products-order').val(0);
            }
        });


        $('#permission-create-home-slider-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-home-slider').val(1);
            } else {
                $('#permission-is-create-home-slider').val(0);
            }
        });
        $('#permission-read-home-slider-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-home-slider').val(1);
            } else {
                $('#permission-is-read-home-slider').val(0);
            }
        });
        $('#permission-update-home-slider-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-home-slider').val(1);
            } else {
                $('#permission-is-update-home-slider').val(0);
            }
        });
        $('#permission-delete-home-slider-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-home-slider').val(1);
            } else {
                $('#permission-is-delete-home-slider').val(0);
            }
        });


        $('#permission-create-new-offer-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-new-offer').val(1);
            } else {
                $('#permission-is-create-new-offer').val(0);
            }
        });
        $('#permission-read-new-offer-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-new-offer').val(1);
            } else {
                $('#permission-is-read-new-offer').val(0);
            }
        });
        $('#permission-update-new-offer-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-new-offer').val(1);
            } else {
                $('#permission-is-update-new-offer').val(0);
            }
        });
        $('#permission-delete-new-offer-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-new-offer').val(1);
            } else {
                $('#permission-is-delete-new-offer').val(0);
            }
        });


        $('#permission-create-promo-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-promo').val(1);
            } else {
                $('#permission-is-create-promo').val(0);
            }
        });
        $('#permission-read-promo-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-promo').val(1);
            } else {
                $('#permission-is-read-promo').val(0);
            }
        });
        $('#permission-update-promo-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-promo').val(1);
            } else {
                $('#permission-is-update-promo').val(0);
            }
        });
        $('#permission-delete-promo-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-promo').val(1);
            } else {
                $('#permission-is-delete-promo').val(0);
            }
        });


        $('#permission-create-featured-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-featured').val(1);
            } else {
                $('#permission-is-create-featured').val(0);
            }
        });
        $('#permission-read-featured-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-featured').val(1);
            } else {
                $('#permission-is-read-featured').val(0);
            }
        });
        $('#permission-update-featured-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-featured').val(1);
            } else {
                $('#permission-is-update-featured').val(0);
            }
        });
        $('#permission-delete-featured-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-featured').val(1);
            } else {
                $('#permission-is-delete-featured').val(0);
            }
        });

        $('#permission-read-customers-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-customers').val(1);
            } else {
                $('#permission-is-read-customers').val(0);
            }
        });

        $('#permission-read-payment-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-payment').val(1);
            } else {
                $('#permission-is-read-payment').val(0);
            }
        });

        $('#permission-update-payment-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-payment').val(1);
            } else {
                $('#permission-is-update-payment').val(0);
            }
        });


        $('#permission-create-delivery-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-delivery').val(1);
            } else {
                $('#permission-is-create-delivery').val(0);
            }
        });
        $('#permission-read-delivery-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-delivery').val(1);
            } else {
                $('#permission-is-read-delivery').val(0);
            }
        });
        $('#permission-update-delivery-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-delivery').val(1);
            } else {
                $('#permission-is-update-delivery').val(0);
            }
        });
        $('#permission-delete-delivery-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-delivery').val(1);
            } else {
                $('#permission-is-delete-delivery').val(0);
            }
        });


        $('#permission-read-return-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-return').val(1);
            } else {
                $('#permission-is-read-return').val(0);
            }
        });
        $('#permission-update-return-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-return').val(1);
            } else {
                $('#permission-is-update-return').val(0);
            }
        });
        $('#permission-delete-return-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-return').val(1);
            } else {
                $('#permission-is-delete-return').val(0);
            }
        });


        $('#permission-create-notification-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-notification').val(1);
            } else {
                $('#permission-is-create-notification').val(0);
            }
        });
        $('#permission-read-notification-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-notification').val(1);
            } else {
                $('#permission-is-read-notification').val(0);
            }
        });
        $('#permission-delete-notification-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-notification').val(1);
            } else {
                $('#permission-is-delete-notification').val(0);
            }
        });

        $('#permission-read-transaction-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-transaction').val(1);
            } else {
                $('#permission-is-read-transaction').val(0);
            }
        });


        $('#permission-read-settings-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-settings').val(1);
            } else {
                $('#permission-is-read-settings').val(0);
            }
        });

        $('#permission-update-settings-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-settings').val(1);
            } else {
                $('#permission-is-update-settings').val(0);
            }
        });

        $('#permission-create-location-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-location').val(1);
            } else {
                $('#permission-is-create-location').val(0);
            }
        });

        $('#permission-read-location-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-location').val(1);
            } else {
                $('#permission-is-read-location').val(0);
            }
        });
        $('#permission-update-location-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-location').val(1);
            } else {
                $('#permission-is-update-location').val(0);
            }
        });

        $('#permission-delete-location-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-location').val(1);
            } else {
                $('#permission-is-delete-location').val(0);
            }
        });


        $('#permission-create-report-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-report').val(1);
            } else {
                $('#permission-is-create-report').val(0);
            }
        });

        $('#permission-read-report-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-report').val(1);
            } else {
                $('#permission-is-read-report').val(0);
            }
        });


        $('#permission-create-faq-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-faq').val(1);
            } else {
                $('#permission-is-create-faq').val(0);
            }
        });

        $('#permission-read-faq-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-faq').val(1);
            } else {
                $('#permission-is-read-faq').val(0);
            }
        });
        $('#permission-update-faq-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-faq').val(1);
            } else {
                $('#permission-is-update-faq').val(0);
            }
        });

        $('#permission-delete-faq-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-faq').val(1);
            } else {
                $('#permission-is-delete-faq').val(0);
            }
        });

        $('#permission-create-zone-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-create-zone').val(1);
            } else {
                $('#permission-is-create-zone').val(0);
            }
        });

        $('#permission-read-zone-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-read-zone').val(1);
            } else {
                $('#permission-is-read-zone').val(0);
            }
        });

        $('#permission-update-zone-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-update-zone').val(1);
            } else {
                $('#permission-is-update-zone').val(0);
            }
        });

        $('#permission-delete-zone-button').change(function () {
            if ($(this).is(':checked')) {
                $('#permission-is-delete-zone').val(1);
            } else {
                $('#permission-is-delete-zone').val(0);
            }
        });
    </script>
    <script>
        $(document).on('click', '.delete-system-user', function () {
            if (confirm('Are you sure? Want to delete system user.')) {

                id = $(this).data("id");

                // image = $(this).data("image");
                $.ajax({
                    url: 'public/db-operation.php',
                    type: "get",
                    data: 'id=' + id + '&delete_system_user=1',
                    success: function (result) {
                        if (result == 0) {
                            $('#system-users').bootstrapTable('refresh');
                        }
                        else {
                            alert('Error! System user could not be deleted.');
                        }

                    }
                });
            }
        });
    </script>
    <script>
        /*$('#city_ids').select2({
          width: 'element',
          placeholder: 'type in city name to search',
          // minimumInputLength: 3,
           ajax: {
            url: 'api/get-bootstrap-table-data.php',
            dataType: 'json',
            type: "GET",
            quietMillis: 1,
            data:function(params){
              return{
                products_list: 1,
                name:params.term,
              };
            },
            processResults:function(data) {
              // alert(JSON.stringify(data));
              return {
                results: data
              };
            },
          } 
        });*/
    </script>
<?php } ?>
<?php if ($page == "Time Slots") { ?>
    <script>
        $('#add_form').validate({
            rules: {
                title: "required",
                from_time: "required",
                to_time: "required",
                last_order_time: "required",
                status: "required",
            }
        });
    </script>
    <script>
        $('#update_form').validate({
            rules: {
                update_title: "required",
                update_from_time: "required",
                update_to_time: "required",
                update_last_order_time: "required",

            }
        });
    </script>
    <script>
        $('#add_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            // if( $("#add_form").validate().form() ){
            if (confirm('Are you sure?Want to Add Time Slot')) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#submit_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#result').html(result);
                        $('#result').show().delay(6000).fadeOut();
                        $('#submit_btn').html('Submit');
                        $('#add_form')[0].reset();
                        $('#time-slots').bootstrapTable('refresh');
                        // $('#area_tp_form').find(':input').each(function(){
                        //      $('#area_tp').val('');
                        // });
                        // $('#area_tp_list').bootstrapTable('refresh');
                    }
                });
            }
            //   }
        }); 
    </script>
    <script>
        $('#update_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            //if( $("#update_form").validate().form() ){
            //if(confirm('Are you sure?Want to Update Delivery Boy')){
            $.ajax({
                type: 'POST',
                url: $(this).attr('action'),
                data: formData,
                beforeSend: function () { $('#update_btn').html('Please wait..'); },
                cache: false,
                contentType: false,
                processData: false,
                success: function (result) {
                    $('#update_result').html(result);
                    $('#update_result').show().delay(6000).fadeOut();
                    $('#update_btn').html('Update');
                    $('#update_form')[0].reset();
                    $('#time-slots').bootstrapTable('refresh');
                    setTimeout(function () { $('#editTimeSlotModal').modal('hide'); }, 3000);
                    // $('#area_tp_form').find(':input').each(function(){
                    //      $('#area_tp').val('');
                    // });
                    // $('#area_tp_list').bootstrapTable('refresh');
                }
            });
            //}
            //}
        }); 
    </script>
    <script>
        window.actionEvents = {
            'click .edit-time-slot': function (e, value, row, index) {
                // alert('You click remove icon, row: ' + JSON.stringify(row));
                // alert(row.title);
                $("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Deactive')
                    $("input[name=status][value=0]").prop('checked', true);
                $('#time_slot_id').val(row.id);
                $('#update_title').val(row.title);
                $('#update_from_time').val(row.from_time);
                $('#update_to_time').val(row.to_time);
                $('#update_last_order_time').val(row.last_order_time);
            }
        }
    </script>
    <script>
        $(document).on('click', '.delete-time-slot', function () {
            if (confirm('Are you sure? Want to delete time slot.')) {

                id = $(this).data("id");

                // image = $(this).data("image");
                $.ajax({
                    url: 'public/db-operation.php',
                    type: "get",
                    data: 'id=' + id + '&delete_time_slot=1',
                    success: function (result) {
                        if (result == 0) {
                            $('#time-slots').bootstrapTable('refresh');
                        }
                        if (result == 1) {
                            alert('Error! Time slot could not be deleted.');
                        }
                        if (result == 2) {
                            alert('You have no permission to delete time slot');
                        }


                    }
                });
            }
        });
    </script>
<?php } ?>
<?php if ($page == "Store Settings") { ?>
    <script>
        $('#system_timezone').on('change', function (e) {
            gmt = $(this).find(':selected').data('gmt');
            $('#system_timezone_gmt').val(gmt);

        });

        $('#system_configurations_form').validate({
            rules: {
                currency: "required",
            }
        });

        $('#system_configurations_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            //   if($("#system_configurations_form").validate().form()){
            $.ajax({
                type: 'POST',
                url: 'public/db-operation.php',
                data: formData,
                beforeSend: function () { $('#btn_update').html('Please wait..'); },
                cache: false,
                contentType: false,
                processData: false,
                success: function (result) {
                    $('#result').html(result);
                    $('#result').show().delay(5000).fadeOut();
                    $('#btn_update').html('Save Settings');
                    // $('#system_configurations_form')[0].reset();
                    // location.reload();
                }
            });
            //   }
        }); 
    </script>



    <script>
        var changeCheckbox = document.querySelector('#version-system-button');
        if (changeCheckbox) {
            var init = new Switchery(changeCheckbox);
            changeCheckbox.onchange = function () {
                if ($(this).is(':checked')) {
                    $('#is-version-system-on').val(1);
                } else {
                    $('#is-version-system-on').val(0);
                }
            };
        }

        var changeCheckboxDB = document.querySelector('#delivery-boy-version-system-button');
        if (changeCheckboxDB) {
            var initDB = new Switchery(changeCheckboxDB);
            changeCheckboxDB.onchange = function () {
                if ($(this).is(':checked')) {
                    $('#is_delivery_boy_version_system_on').val(1);
                } else {
                    $('#is_delivery_boy_version_system_on').val(0);
                }
            };
        }

        var changeCheckboxSeller = document.querySelector('#seller-version-system-button');
        if (changeCheckboxSeller) {
            var initSeller = new Switchery(changeCheckboxSeller);
            changeCheckboxSeller.onchange = function () {
                if ($(this).is(':checked')) {
                    $('#is_seller_version_system_on').val(1);
                } else {
                    $('#is_seller_version_system_on').val(0);
                }
            };
        }

        var changeCheckboxSellerLogin = document.querySelector('#seller-login-btn-switch');
        if (changeCheckboxSellerLogin) {
            var initSellerLogin = new Switchery(changeCheckboxSellerLogin);
            changeCheckboxSellerLogin.onchange = function () {
                if ($(this).is(':checked')) {
                    $('#show_seller_login_btn').val(1);
                } else {
                    $('#show_seller_login_btn').val(0);
                }
            };
        }

        var changeCheckbox = document.querySelector('#refer-earn-system-button');
        var init = new Switchery(changeCheckbox);
        changeCheckbox.onchange = function () {
            if ($(this).is(':checked')) {
                $('#is-refer-earn-on').val(1);
            } else {
                $('#is-refer-earn-on').val(0);
            }
        };
    </script>

<?php } ?>
<?php if ($page == "Return Requests") { ?>
    <script>
        $('#update_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            // if( $("#update_form").validate().form() ){
            //if(confirm('Are you sure?Want to Update Delivery Boy')){
            $.ajax({
                type: 'POST',
                url: $(this).attr('action'),
                data: formData,
                beforeSend: function () { $('#update_btn').html('Please wait..'); },
                cache: false,
                contentType: false,
                processData: false,
                success: function (result) {
                    $('#update_result').html(result);
                    $('#update_result').show().delay(6000).fadeOut();
                    $('#update_btn').html('Update');
                    $('#update_form')[0].reset();
                    $('#return-requests').bootstrapTable('refresh');
                    setTimeout(function () { $('#editReturnRequestModal').modal('hide'); }, 3000);
                    // $('#area_tp_form').find(':input').each(function(){
                    //      $('#area_tp').val('');
                    // });
                    // $('#area_tp_list').bootstrapTable('refresh');
                }
            });
            //}
            //  }
        }); 
    </script>
    <script>
        window.actionEvents = {
            'click .edit-return-request': function (e, value, row, index) {
                //alert('You click remove icon, row: ' + JSON.stringify(row));
                //$("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Pending')
                    $("input[name=status][value=0]").prop('checked', true);
                if ($(row.status).text() == 'Approved')
                    $("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Cancelled')
                    $("input[name=status][value=2]").prop('checked', true);
                $('#return_request_id').val(row.id);
                $('#order_item_id').val(row.order_item_id);
                $('#order_id').val(row.order_id);
                $('#update_remarks').val(row.remarks);
            }
        }
    </script>
    <script>
        $(document).on('click', '.delete-return-request', function () {
            if (confirm('Are you sure? Want to delete return request.')) {

                id = $(this).data("id");

                // image = $(this).data("image");
                $.ajax({
                    url: 'public/db-operation.php',
                    type: "get",
                    data: 'id=' + id + '&delete_return_request=1',
                    success: function (result) {
                        if (result == 0) {
                            $('#return-requests').bootstrapTable('refresh');
                        }
                        if (result == 2) {
                            alert('You have no permission to delete return request');
                        }
                        if (result == 1) {
                            alert('Error! Return request could not be deleted.');
                        }

                    }
                });
            }
        });
    </script>

<?php } ?>
<?php if ($page == "Promo Code") { ?>
    <script src="http://ajax.aspnetcdn.com/ajax/jquery.validate/1.11.1/jquery.validate.min.js"></script>
    <script>
        $('#add_form').validate({
            rules: {
                promo_code: "required",
                message: "required",
                start_date: "required",
                end_date: "required",
                no_of_users: "required",
                minimum_order_amount: "required",
                max_discount_amount: "required",
                discount: "required",
                discount_type: "required",
                repeat_usage: "required",
                status: "required",

            }
        });
    </script>
    <script>
        $('#update_form').validate({
            rules: {
                update_promo: "required",
                update_message: "required",
                update_start_date: "required",
                update_end_date: "required",
                update_no_of_users: "required",
                update_minimum_order_amount: "required",
                update_discount: "required",
                update_discount_type: "required",
                update_repeat_usage: "required",

            }
        });
    </script>
    <script>
        $('#add_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            //  if( $("#add_form").validate().form() ){
            if (confirm('Are you sure?Want to Add Promo Code')) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#submit_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#result').html(result);
                        $('#result').show().delay(6000).fadeOut();
                        $('#submit_btn').html('Submit');
                        $('#add_form')[0].reset();
                        $('#promo-codes').bootstrapTable('refresh');
                    }
                });
            }
            //        }
        }); 
    </script>
    <script>
        $('#update_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            // if( $("#update_form").validate().form() ){
            //if(confirm('Are you sure?Want to Update Delivery Boy')){
            $.ajax({
                type: 'POST',
                url: $(this).attr('action'),
                data: formData,
                beforeSend: function () { $('#update_btn').html('Please wait..'); },
                cache: false,
                contentType: false,
                processData: false,
                success: function (result) {
                    $('#update_result').html(result);
                    $('#update_result').show().delay(6000).fadeOut();
                    $('#update_btn').html('Update');
                    $('#update_form')[0].reset();
                    $('#promo-codes').bootstrapTable('refresh');
                    setTimeout(function () { $('#editPromoCodeModal').modal('hide'); }, 3000);
                    // $('#area_tp_form').find(':input').each(function(){
                    //      $('#area_tp').val('');
                    // });
                    // $('#area_tp_list').bootstrapTable('refresh');
                }
            });
            //}
            //         }
        }); 
    </script>
    <script>
        window.actionEvents = {

            'click .edit-promo-code': function (e, value, row, index) {
                //alert('You click remove icon, row: ' + JSON.stringify(row));
                $("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Deactive')
                    $("input[name=status][value=0]").prop('checked', true);
                $('#promo_code_id').val(row.id);
                $('#update_promo').val(row.promo_code);
                $('#update_message').val(row.message);
                $('#update_start_date').val(row.start_date);
                $('#update_end_date').val(row.end_date);
                $('#update_no_of_users').val(row.no_of_users);
                $('#update_minimum_order_amount').val(row.minimum_order_amount);
                $('#update_discount').val(row.discount);
                $('#update_discount_type').val(row.discount_type);
                $('#update_max_discount_amount').val(row.max_discount_amount);
                if (row.repeat_usage == 'Allowed') {
                    $('#update_repeat_usage').val(1);
                } else {
                    $('#update_repeat_usage').val(0);
                }
                if (row.repeat_usage == 'Allowed') {
                    $('#update_repeat_usage_block').show();
                    $('#update_no_of_repeat_usage').val(row.no_of_repeat_usage);

                }
            }
        }
    </script>
    <script>
        $(document).on('click', '.delete-promo-code', function () {
            if (confirm('Are you sure? Want to delete promo code.')) {

                id = $(this).data("id");

                // image = $(this).data("image");
                $.ajax({
                    url: 'public/db-operation.php',
                    type: "get",
                    data: 'id=' + id + '&delete_promo_code=1',
                    success: function (result) {
                        if (result == 0) {
                            $('#promo-codes').bootstrapTable('refresh');
                        }
                        if (result == 2) {
                            alert('You have no permission to delete promo code');
                        }
                        if (result == 1) {
                            alert('Error! Promo code could not be deleted.');
                        }


                    }
                });
            }
        });
    </script>
    <script>
        $("#repeat_usage").change(function () {
            repeat_usage = $("#repeat_usage").val();
            if (repeat_usage == 1) {
                $("#repeat_usage_block").show();
            } else {
                $("#repeat_usage_block").hide();
            }

        });
    </script>
    <script>
        $("#update_repeat_usage").change(function () {
            update_repeat_usage = $("#update_repeat_usage").val();
            if (update_repeat_usage == 1) {
                $("#update_repeat_usage_block").show();
            } else {
                $("#update_repeat_usage_block").hide();
            }

        });
    </script>
<?php } ?>
<?php if ($page == "Products") { ?>
    <script>
        function print_barcode(barcode) {
            JsBarcode("#barcode", barcode, {
                height: 50
            });
            $("#barcode_data").val(barcode);
            // $("#barcode_image").attr("src","barcode/barcode.php?codetype=Code39&size=40&text="+barcode+"&print=true");
            $("#count_print_barcode").modal('show');
        }
        function queryParams(p) {
            return {
                "category_id": $('#category_id').val(),
                limit: p.limit,
                sort: p.sort,
                order: p.order,
                offset: p.offset,
                search: p.search
            };
        }
    </script>
    <script>
        $('#category_id').on('change', function () {
            id = $('#category_id').val();
            $('#products_table').bootstrapTable('refresh');
        });
        document.addEventListener("DOMContentLoaded", function () {
            JsBarcode(".barcode").init();
        });
    </script>
<?php } ?>
<?php if ($page == "Payment Requests") { ?>
    <script>
        $('#add_form').validate({
            rules: {
                name: "required",
                mobile: "required",
                password: "required",
                address: "required",
                confirm_password: {
                    required: true,
                    equalTo: "#password"
                }
            }
        });
    </script>
    <script>
        $('#update_form').validate({
            rules: {
                update_name: "required",
                update_mobile: "required",
                update_address: "required",
                confirm_password: {
                    equalTo: "#update_password"
                }
            }
        });
    </script>
    <script>
        $('#add_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            // if( $("#add_form").validate().form() ){
            if (confirm('Are you sure?Want to Add Delivery Boy')) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#submit_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#result').html(result);
                        $('#result').show().delay(6000).fadeOut();
                        $('#submit_btn').html('Submit');
                        $('#add_form')[0].reset();
                        $('#delivery-boys').bootstrapTable('refresh');
                        // $('#area_tp_form').find(':input').each(function(){
                        //      $('#area_tp').val('');
                        // });
                        // $('#area_tp_list').bootstrapTable('refresh');
                    }
                });
            }
            //   }
        }); 
    </script>
    <script>
        $('#update_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            //  if( $("#update_form").validate().form() ){
            //if(confirm('Are you sure?Want to Update Delivery Boy')){
            $.ajax({
                type: 'POST',
                url: $(this).attr('action'),
                data: formData,
                beforeSend: function () { $('#update_btn').html('Please wait..'); },
                cache: false,
                contentType: false,
                processData: false,
                success: function (result) {
                    $('#update_result').html(result);
                    $('#update_result').show().delay(6000).fadeOut();
                    $('#update_btn').html('Update');
                    $('#update_form')[0].reset();
                    $('#payment-requests').bootstrapTable('refresh');
                    setTimeout(function () { $('#editPaymentRequestModal').modal('hide'); }, 3000);
                    // $('#area_tp_form').find(':input').each(function(){
                    //      $('#area_tp').val('');
                    // });
                    // $('#area_tp_list').bootstrapTable('refresh');
                }
            });
            //}
            // }
        }); 
    </script>
    <script>
        window.actionEvents = {
            'click .edit-payment-request': function (e, value, row, index) {
                //alert('You click remove icon, row: ' + JSON.stringify(row));
                //$("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Pending')
                    $("input[name=status][value=0]").prop('checked', true);
                if ($(row.status).text() == 'Success')
                    $("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Cancelled')
                    $("input[name=status][value=2]").prop('checked', true);
                $('#payment_request_id').val(row.id);
                $('#update_remarks').val(row.remarks);
            }
        }
    </script>
<?php } ?>
<?php if ($page == "Orders") { ?>
    <script>
        $('#filter_order').on('change', function () {
            status = $('#filter_order').val();
            $('#filter_order_status').val(status);
            $('#order_list').bootstrapTable('refresh');

        });

        $('#deliver_by').on('change', function () {
            $('#order_list').bootstrapTable('refresh');
        });

        $('#filter_zone').on('change', function () {
            $('#order_list').bootstrapTable('refresh');
        });
    </script>
    <script>
        $(document).ready(function () {
            var start = moment();
            var end = moment();
            if (!$('#start_date').val()) {
                $('#start_date').val(start.format('YYYY-MM-DD'));
            }
            if (!$('#end_date').val()) {
                $('#end_date').val(end.format('YYYY-MM-DD'));
            }

            $('#date').daterangepicker({
                "autoApply": true,
                "showDropdowns": true,
                "alwaysShowCalendars": true,
                "startDate": start,
                "endDate": end,
                "ranges": {
                    'Today': [moment(), moment()],
                    'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                    'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                    'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                    'This Month': [moment().startOf('month'), moment().endOf('month')],
                    'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1, 'month').endOf('month')],
                    'All Time': [moment('2020-01-01'), moment()]
                },
                "locale": {
                    "format": "DD/MM/YYYY",
                    "separator": " - ",
                    "cancelLabel": "Clear"
                },
            });

            $('#date').on('apply.daterangepicker', function (ev, picker) {
                if (picker.startDate.format('YYYY-MM-DD') === '2020-01-01') {
                    $('#start_date').val('');
                    $('#end_date').val('');
                    $('#date').val('All Time');
                } else {
                    $('#start_date').val(picker.startDate.format('YYYY-MM-DD'));
                    $('#end_date').val(picker.endDate.format('YYYY-MM-DD'));
                }
                $('#order_list').bootstrapTable('refresh');
            });

            $('#date').on('cancel.daterangepicker', function (ev, picker) {
                $('#start_date').val('');
                $('#end_date').val('');
                $(this).val('All Orders');
                $('#order_list').bootstrapTable('refresh');
            });

            $('#filter_order').on('change', function () {
                $('#order_list').bootstrapTable('refresh');
            });
        });
        function queryParams_1(p) {
            return {
                "start_date": $('#start_date').val(),
                "end_date": $('#end_date').val(),
                "filter_order": $('#filter_order_status').val(),
                "deliver_by": $('#deliver_by').val(),
                "filter_zone": $('#filter_zone').val(),
                limit: p.limit,
                sort: p.sort,
                order: p.order,
                offset: p.offset,
                search: p.search
            };
        }

        function totalFormatter() {
            return '<span style="color:green;font-weight:bold;font-size:large;">TOTAL</span>'
        }

        function orderFormatter(data) {
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.length + ' Order'
        }
        var total = 0;
        function priceFormatter(data) {
            // return JSON.stringify(data);
            var field = this.field
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.map(function (row) {
                return +row[field]
            })
                .reduce(function (sum, i) {
                    return sum + i
                }, 0) + ' Rs.<span>'
        }
        function delivery_chargeFormatter(data) {
            // return JSON.stringify(data);
            var field = this.field
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.map(function (row) {
                return +row[field]
            })
                .reduce(function (sum, i) {
                    return sum + i
                }, 0) + ' Rs.</span>'
        }

        function final_totalFormatter(data) {
            // return JSON.stringify(data);
            var field = this.field
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.map(function (row) {
                return +row[field]
            })
                .reduce(function (sum, i) {
                    return sum + i
                }, 0) + ' Rs.<span>'
        }
    </script>
<?php } ?>

<?php if ($page == "Incomplete Orders") { ?>

    <script>
        $(document).ready(function () {
            $('#date').daterangepicker({
                "autoApply": true,
                "showDropdowns": true,
                "alwaysShowCalendars": true,
                "startDate": moment(),
                "endDate": moment(),
                "locale": {
                    "format": "DD/MM/YYYY",
                    "separator": " - "
                },
            });

            $('#date').on('apply.daterangepicker', function (ev, picker) {
                var drp = $('#date').data('daterangepicker');
                $('#start_date').val(drp.startDate.format('YYYY-MM-DD'));
                $('#end_date').val(drp.endDate.format('YYYY-MM-DD'));
            });
            $('#date').on('apply.daterangepicker', function (ev, picker) {
                var drp = $('#date').data('daterangepicker');
                $('#start_date').val(drp.startDate.format('YYYY-MM-DD'));
                $('#end_date').val(drp.endDate.format('YYYY-MM-DD'));
                $('#order_list').bootstrapTable('refresh');
            });
        });
        function queryParams_1(p) {
            return {
                "start_date": $('#start_date').val(),
                "end_date": $('#end_date').val(),
                limit: p.limit,
                sort: p.sort,
                order: p.order,
                offset: p.offset,
                search: p.search
            };
        }

        function totalFormatter() {
            return '<span style="color:green;font-weight:bold;font-size:large;">TOTAL</span>'
        }

        function orderFormatter(data) {
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.length + ' Order'
        }
        var total = 0;
        function priceFormatter(data) {
            // return JSON.stringify(data);
            var field = this.field
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.map(function (row) {
                return +row[field]
            })
                .reduce(function (sum, i) {
                    return sum + i
                }, 0) + ' Rs.<span>'
        }
        function delivery_chargeFormatter(data) {
            // return JSON.stringify(data);
            var field = this.field
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.map(function (row) {
                return +row[field]
            })
                .reduce(function (sum, i) {
                    return sum + i
                }, 0) + ' Rs.</span>'
        }

        function final_totalFormatter(data) {
            // return JSON.stringify(data);
            var field = this.field
            return '<span style="color:green;font-weight:bold;font-size:large;">' + data.map(function (row) {
                return +row[field]
            })
                .reduce(function (sum, i) {
                    return sum + i
                }, 0) + ' Rs.<span>'
        }
    </script>
<?php } ?>

<?php if ($page == "Order Details") { ?>
    <!-- <script>
    var total_amount=$('#total_amount').val();
    $("#final_total").val(total_amount);
</script> -->
    <script>

        $(document).on('click', '.update_order_status', function (e) {
            e.preventDefault();
            var update_permission = '<?= (!empty($update_order_permission) || (isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'super admin', 'seller']))) ? 1 : 0; ?>';
            if (update_permission == 0) {
                alert('Sorry! you have no permission to update orders.');
                window.location.reload();
                return false;
            }
            var status = $('#status').val();
            var id = $('#order_id').val();
            var deliver_by = $('#deliver_by').val();
            var cancelled_by = (status === 'cancelled' && $('#cancelled_by').length) ? $('#cancelled_by').val() : '';
            var dataString = 'update_order_status=true&id=' + id + '&status=' + status + '&delivery_boy_id=' + deliver_by + '&cancelled_by=' + encodeURIComponent(cancelled_by) + '&ajaxCall=1';
            //console.log(dataString);
            $.ajax({
                url: "api-firebase/order-process.php",
                type: "POST",
                data: dataString,
                beforeSend: function () { $('#submit_btn').html('Please wait..'); $('#submit_btn').attr('disabled', true); },
                dataType: "json",
                async: false,
                success: function (data) {
                    console.log(data);
                    if (data && data.error) {
                        $('#result_fail').html(data.message || 'Could not update order status!').show().delay(3500).fadeOut();
                    } else {
                        var sMsg = (data && data.message) ? data.message : 'Order status updated successfully!';
                        $('#result_success').html(sMsg).show();
                        setTimeout(function () {
                            location.reload();
                        }, 1200);
                    }
                    $('#submit_btn').attr('disabled', false);
                    $('#submit_btn').html('Update');
                },
                error: function (err) {
                    console.log(err);
                }

            });
        });
        $(document).on('click', '.update_item_status', function (e) {
            e.preventDefault();
            var update_permission = '<?= $update_order_permission; ?>';
            if (update_permission == 0) {
                alert('Sorry! you have no permission to update orders.');
                window.location.reload();
                return false;
            }
            var status = "cancelled";
            var id = $(this).data("id");
            var order_id = $('#order_id').val();
            var dataString = 'update_order_item_status1=true&order_item_id=' + id + '&order_id=' + order_id + '&status=' + status + '&ajaxCall=1';
            //console.log(dataString);
            $.ajax({
                url: "api-firebase/order-process.php",
                type: "POST",
                data: dataString,
                //   beforeSend:function(){$('#submit_btn').html('Please wait..');$('#submit_btn').attr('disabled',true);},
                dataType: "json",
                async: false,
                success: function (data) {
                    console.log(data);
                    var result = $.map(data, function (value, index) {
                        return [value];
                    });
                    if (result[1][0] == 'C') {
                        $('#result_fail').html(result[1]);
                        $('#result_fail').show().delay(3000).fadeOut();
                    } else {
                        $('#result_success').html(result[1]);
                        $('#result_success').show().delay(3000).fadeOut();
                    }


                    //     $('#submit_btn').attr('disabled',false);
                    //   $('#submit_btn').html('Update');

                    alert(result[1]);
                    //          if(!result[0]){
                    location.reload();
                    //             }
                },
                error: function (err) {
                    console.log(err);
                }

            });
        });
    </script>

    <script>
        $(document).on('click', '.update_order_total_payable', function (e) {
            e.preventDefault();
            var update_permission = '<?= $update_order_permission; ?>';
            if (update_permission == 0) {
                alert('Sorry! you have no permission to update orders.');
                window.location.reload();
                return false;
            }
            var discount = $('#input_discount').val();
            var total_payble = $('#final_total').val();
            // alert(total_payble);
            var deliver_by = $('#deliver_by').val();
            var id = $('#order_id').val();
            var dataString = 'update_order_total_payable=true&id=' + id + '&discount=' + discount + '&total_payble=' + total_payble + '&deliver_by=' + deliver_by + '&ajaxCall=1';
            $.ajax({
                url: "api-firebase/order-process.php",
                type: "POST",
                data: dataString,
                beforeSend: function () { $(this).html('...'); },
                dataType: "json",
                success: function (data) {
                    var result = $.map(data, function (value, index) {
                        return [value];
                    });
                    alert(result[1]);
                    if (!result[0]) { }
                    location.reload();
                }

            });
        });
    </script>


    <script type="text/javascript">


    /* function sendMail(){
        var process = $('#status').val();
        window.location.href = './public/send-message.php?process='+process+'&id=<?php //echo $data['id']; ?>';
    } */
    </script>

    <script>
        $(document).ready(function () {
            $("#status").val("<?= $GLOBALS['currentStatus'] ?>");
        });
    </script>
    <script>
        function myfunction() {
            var create = '<?php echo $permissions['reports']['create']; ?>';
            if (create == 0) {
                alert('You have no permission to create invoice');
                return false;

            }
            window.location.href = 'invoice.php?id=<?php echo $res[0]['id']; ?>';
        }
    </script>

    <script>
        $('#input_discount').on('input', function () {
            var total = $("#total_amount").val();

            var delivery_charge = $("#delivery_charge").val();

            var tax_amount = $("#tax_amount").val();

            var promo_discount = $("#promo_discount").val();

            var wallet_balance = $("#wallet_balance").val();

            // alert(total);
            var discount = $('#input_discount').val();
            discounted_amount = total * discount / 100; /*  */
            final_total = total - discounted_amount;
            discount_in_rupees = total - final_total;
            discount_in_rupees = discount_in_rupees;
            var f_total = +total + +delivery_charge + +tax_amount - promo_discount - wallet_balance - discount_in_rupees;
            // alert(f_total);
            if (discount >= 0) {


                $("#final_total").val(Math.round((f_total + Number.EPSILON) * 100) / 100);
            }
        });

    </script>
<?php } ?>
<?php if ($page == "Manage Customer Wallet") { ?>
    <script>
        $('#wallet_form').validate({
            rules: {
                amount: "required",
                type: "required",
            }
        });
    </script>
    <script>
        $('#wallet_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            // if( $("#wallet_form").validate().form() ){
            if ($('#details').val() != '') {
                if (confirm('Are you sure?')) {

                    $.ajax({
                        type: 'POST',
                        url: $(this).attr('action'),
                        data: formData,
                        beforeSend: function () { $('#submit_btn').html('Please wait..'); },
                        cache: false,
                        contentType: false,
                        processData: false,
                        success: function (result) {
                            $('#result').html(result);
                            $('#result').show().delay(6000).fadeOut();
                            $('#submit_btn').html('Submit');
                            $('#wallet_form')[0].reset();
                            $('#users').bootstrapTable('refresh');
                        }
                    });
                    // }

                } else {
                    alert('Please select atleast one user.');

                }
            }
        }); 
    </script>
    <script>
        $('#users').on('check.bs.table', function (e, row) {
            $('#details').val(row.id + " | " + row.name + " | " + row.email);
            $('#user_id').val(row.id);
        });
    </script>

<?php } ?>
<?php if ($page == "Edit Product") { ?>
    <script>
        $(document).on('click', '.delete-image', function (e) {
            var SendButton = $(e.target);
            var pid = $(this).data('pid');
            var i = $(this).data('i');
            if (confirm('Are you sure want to delete the image?')) {
                $.ajax({
                    type: 'POST',
                    url: 'public/delete-other-images.php',
                    data: 'i=' + i + '&pid=' + pid,
                    // beforeSend:function(){$('#submit_btn').html('Please wait..');},
                    // cache:false,
                    // contentType: false,
                    // processData: false,
                    success: function (result) {
                        if (result == '1') {
                            SendButton.prev('img').remove();
                            SendButton.remove();
                            alert('Image deleted successfully');
                            //window.location.replace("view-product-variants.php?id="+pid);
                        }
                        else
                            alert('Image could not be deleted!');

                    }
                });
            }
        });
    </script>
    <script>
        $.validator.addMethod('lessThanEqual', function (value, element, param) {
            return this.optional(element) || parseInt(value) < parseInt($(param).val());
        }, "Discounted Price should be lesser than Price");
    </script>
    <script>
        $('#edit_product_form').validate({
            rules: {
                name: "required",
                measurement: "required",
                price: "required",
                quantity: "required",
                // image:"required",
                discounted_price: { lessThanEqual: "#price" }
            }
        });
    </script>
    <script>
        $('#add_loose_variation').on('click', function () {
            var price_type = $('#price_type').val();
            html = '<div class="row"><div class="col-item col-item-1" style="width:10%;"><div class="form-group"><label for="measurement">Measurement</label>'
                + '<input type="text" class="form-control" name="insert_loose_measurement[]" required=""></div></div>'
                + '<div class="col-item col-item-1"><div class="form-group loose_div">'
                + '<label for="unit">Unit:</label><select class="form-control" name="insert_loose_measurement_unit_id[]">'
                + '<?php
                foreach ($unit_data as $row) {
                    echo "<option value=" . $row['id'] . ">" . $row['short_code'] . "</option>";
                }
                ?>'
                + '</select></div></div>'
                + '<div class="col-item" style="width:8%"><div class="form-group"><label for="weight">Weight(Kg):</label>'
                + '<input type="text" class="form-control" name="insert_loose_weight[]"></div></div>'
                + '<div class="col-item" style="width:10%"><div class="form-group"><label for="price">MRP  (<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control" name="insert_loose_price[]" required=""></div></div>'
                + '<div class="col-item" style="width:10%"><div class="form-group"><label for="price">Vendor Price  (<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control" name="insert_loose_vendor_price[]" required=""></div></div>';
            if (price_type == "including") {
                html += '<div class="col-item di_price" style="width:14%"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                    + '<input type="text" class="form-control discounted_price" name="insert_loose_discounted_price[]" /></div></div>';
            }
            if (price_type == "excluding") {
                html += '<div class="col-item di_price" style="width:14%;"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                    + '<input type="text" class="form-control discounted_price" name="insert_loose_discounted_price[]" readonly/></div></div>';
            }
            html += '<div class="col-item" style="width:7%;"><div class="form-group"><label>Offer?</label><br><input type="hidden" name="insert_loose_is_offer[]" class="variant_offer_val" value="0"><input type="checkbox" class="variant_offer_toggle" value="1" style="width:18px;height:18px;margin-top:4px;cursor:pointer;"></div></div>'
                + '<div class="col-item variant_offer_field" style="width:11%;display:none;"><div class="form-group"><label class="text-success"><i class="fa fa-tag"></i> Offer Price(<?= $settings["currency"] ?>):</label><input type="number" step="0.01" min="0" class="form-control variant_offer_price_input" name="insert_loose_offer_price[]" value="0" placeholder="Offer Price" /></div></div>'
                + '<div class="col-item variant_offer_field" style="width:9%;display:none;"><div class="form-group"><label class="text-success">User Limit:</label><input type="number" min="0" class="form-control variant_offer_limit_input" name="insert_loose_offer_limit_per_user[]" value="0" placeholder="Limit" /></div></div>'
                + '<div class="col-item pr_price" style="width:12%;"><div class="form-group"><label for="qty">Product Price(<?= $settings['currency'] ?>):</label><input type="text" class="form-control product_price" name="insert_loose_product_price[]" ' + (price_type == "including" ? 'readonly' : '') + '/></div></div>';
            html += '<div class="col-item col-item-1 t_pr" style="display:none"><div class="form-group"><label for="qty">SGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_sgst" name="insert_loose_item_sgst[]" readonly/></div></div>'
                + '<div class="col-item col-item-1 t_pr"  style="display:none"><div class="form-group"><label for="qty">CGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_cgst" name="insert_loose_item_cgst[]" readonly/></div></div>'
                + '<div class="col-item col-item-1 t_pr"style="display:none"><div class="form-group"><label for="qty">IGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_igst" name="insert_loose_item_igst[]" readonly/></div></div>'
                + '<div class="col-item col-item-1" style="display: grid;">'
                + '<label>Remove</label><a class="remove_variation text-danger" data-id="remove" title="Remove variation of product" style="cursor: pointer;"><i class="fa fa-times fa-2x"></i></a>'
                + '</div></div>';
            $('#loose_variations').append(html);
        });
        var numl = 2;
        $('#add_packate_variation').on('click', function () {
            var price_type = $('#price_type').val();

            html = '<div class="row"><div class="col-item col-item-1" style="width:10%"><div class="form-group"><label for="measurement">Measurement</label>'
                + '<input type="text" class="form-control" name="insert_packate_measurement[]" required=""></div></div>'
                + '<div class="col-item col-item-1"><div class="form-group">'
                + '<label for="measurement_unit">Unit</label><select class="form-control" name="insert_packate_measurement_unit_id[]">'
                + '<?php
                foreach ($unit_data as $row) {
                    echo "<option value=" . $row['id'] . ">" . $row['short_code'] . "</option>";
                }
                ?>'
            + '</select></div></div>'
            + '<div class="col-item" style="width:8%"><div class="form-group"><label for="weight">Weight(Kg):</label>'
            + '<input type="text" class="form-control" name="insert_packate_weight[]"></div></div>'
            + '<div class="col-item col-item-1" ><div class="form-group"><label for="price">MRP(<?= $settings['currency'] ?>):</label>'
            + '<input type="text" class="form-control" name="insert_packate_price[]" required=""></div></div>'
            + '<div class="col-item col-item-1" ><div class="form-group"><label for="price">Vendor Price(<?= $settings['currency'] ?>):</label>'
            + '<input type="text" class="form-control" name="insert_packate_vendor_price[]" required=""></div></div>';

        if (price_type == "including") {
            html += '<div class="col-item di_price" style="width:11.3%"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control discounted_price" name="insert_packate_discounted_price[]" /></div></div>';
        }
        if (price_type == "excluding") {
            html += '<div class="col-item di_price" style="width:11.3%;"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control discounted_price" name="insert_packate_discounted_price[]" readonly/></div></div>';
        }
        html += '<div class="col-item" style="width:7%;"><div class="form-group"><label>Offer?</label><br><input type="hidden" name="insert_packate_is_offer[]" class="variant_offer_val" value="0"><input type="checkbox" class="variant_offer_toggle" value="1" style="width:18px;height:18px;margin-top:4px;cursor:pointer;"></div></div>'
            + '<div class="col-item variant_offer_field" style="width:11%;display:none;"><div class="form-group"><label class="text-success"><i class="fa fa-tag"></i> Offer Price(<?= $settings["currency"] ?>):</label><input type="number" step="0.01" min="0" class="form-control variant_offer_price_input" name="insert_packate_offer_price[]" value="0" placeholder="Offer Price" /></div></div>'
            + '<div class="col-item variant_offer_field" style="width:9%;display:none;"><div class="form-group"><label class="text-success">User Limit:</label><input type="number" min="0" class="form-control variant_offer_limit_input" name="insert_packate_offer_limit_per_user[]" value="0" placeholder="Limit" /></div></div>'
            + '<div class="col-item pr_price" style="width:12.1%;"><div class="form-group"><label for="qty">Product Price(<?= $settings['currency'] ?>):</label><input type="text" class="form-control product_price" name="insert_packate_product_price[]" ' + (price_type == "including" ? 'readonly' : '') + '/></div></div>';
        html += '<div class="col-item col-item-1 t_pr" style="display:none"><div class="form-group"><label for="qty">SGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_sgst" name="insert_packate_item_sgst[]" readonly/></div></div>'
            + '<div class="col-item col-item-1 t_pr"  style="display:none"><div class="form-group"><label for="qty">CGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_cgst" name="insert_packate_item_cgst[]" readonly/></div></div>'
            + '<div class="col-item col-item-1 t_pr"style="display:none"><div class="form-group"><label for="qty">IGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_igst" name="insert_packate_item_igst[]" readonly/></div></div>'
            + '<div class="col-item col-item-1" ><div class="form-group"><label for="stock">Stock:</label>'
            + '<input type="text" class="form-control" name="insert_packate_stock[]" /></div></div>'
            + '<div class="col-item col-item-1"><div class="form-group packate_div"><label for="qty">Status:</label><select name="insert_packate_serve_for[]" class="form-control" required><option value="Available">Available</option><option value="Sold Out">Sold Out</option></select></div></div>'
            + '<div class="col-md-10" style="display:none"><div class="form-group packate_div"><label >Barcode Data:</label><input type="text" name="insert_packate_barcode_text[]" value="' + (parseInt(<?= $fn->generateEAN() ?>) + numl) + '" style="width:50%" class=" form-control"></div>            	</div>'
            + '<div class="col-item col-item-1" style="display: grid;">'
            + '<label>Remove</label><a class="remove_variation text-danger" data-id="remove" title="Remove variation of product" style="cursor: pointer;"><i class="fa fa-times fa-2x"></i></a>'
            + '</div></div>';
        numl++;
        $('#packate_variations').append(html);
    });
    </script>
    <script>
        $(document).on('click', '.remove_variation', function () {
            if ($(this).data('id') == 'data_delete') {
                if (confirm('Are you sure? Want to delete this row')) {
                    // id = $('#product_variant_id').val();
                    var id = $(this).closest('div.row').find("input[id='product_variant_id']").val();
                    $.ajax({
                        url: 'public/db-operation.php',
                        type: "post",
                        data: 'id=' + id + '&delete_variant=1',
                        success: function (result) {
                            //alert(result);
                            // $('#class_list').bootstrapTable("refresh");
                            location.reload();
                        }
                    });
                }
            } else {
                $(this).closest('.row').remove();
            }
        });




        $(document).on('change', '#category_id', function () {
            //   alert('change');
            $.ajax({
                url: 'public/db-operation.php',
                method: 'POST',
                data: 'category_id=' + $('#category_id').val() + '&find_subcategory=1',
                success: function (data) {
                    // alert(data);
                    $('#subcategory_id').html(data);
                }
            });
        });
        $(document).on('change', '#packate', function () {
            // alert('packate');
            // $('#variations').html("");
            $('#packate_div').show();
            $('.packate_div').show();
            // $('.packate_div').children(":input").prop('disabled',false);
            $('#loose_div').hide();
            $('.loose_div').hide();

            $('#status_div').hide();
            // $('.loose_div').children(":input").prop('disabled',true);
            $('#loose_stock_div').hide();
            // $('#loose_stock_div').children(":input").prop('disabled',true);

        });
        $(document).on('change', '#loose', function () {
            // $('#variations').html("");
            // alert('loose');
            $('#loose_div').show();
            $('.loose_div').show();
            // $('.loose_div').children(":input").prop('disabled',false);
            $('#loose_stock_div').show();
            // $('#loose_stock_div').children(":input").prop('disabled',false);
            $('#status_div').show();
            $('#packate_div').hide();
            $('.packate_div').hide();
            // $('.packate_div').children(":input").prop('disabled',true);

        });
    </script>
<?php } ?>
<?php if ($page == "Delivery Boys") { ?>
    <script>
        $('#transfer_form').validate({
            rules: {
                amount: "required",
            }
        });
    </script>
    <script>
        $('#transfer_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            if ($("#transfer_form").validate().form()) {
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#submit_button').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {

                        $('#transfer_result').html(result);
                        $('#transfer_result').show().delay(3000).fadeOut();
                        $('#submit_button').html('Submit');
                        $('#amount').val('');
                        $('#delivery-boys').bootstrapTable('refresh');
                        setTimeout(function () { $('#fundTransferModal').modal('hide'); }, 3000);
                    }
                });
            }
        }); 
    </script>
    <script>
        $(document).on('click', '.transfer-fund', function () {
            id = $(this).data("id");
            name = $(this).data("name");
            mobile = $(this).data("mobile");
            address = $(this).data("address");
            balance = $(this).data("balance");

            $('#boy_id').val(id);
            $('#delivery_boy_name').val(name);
            // alert(row.city_id);
            $('#delivery_boy_mobile').val(mobile);
            $('#delivery_boy_address').val(address);
            $('#delivery_boy_balance').val(balance);

        });
    </script>
    <script>
        function validate_amount() {
            var balance = $('#delivery_boy_balance').val();
            var amount = $('#amount').val();
            if (parseInt(balance) > 0) {
                if (parseInt(amount) > parseInt(balance)) {
                    alert('You Can not enter amount greater than balance.');
                    $('#amount').val('');

                }
            } else {
                alert('Balance must be greater than zero.');
                $('#amount').val('');
            }
            if (parseInt(amount) <= 0) {
                alert('Amount must be greater than zero.');
                $('#amount').val('');
            }

        }
    </script>
    <script>
        $('#add_form').validate({
            rules: {
                name: "required",
                mobile: "required",
                password: "required",
                address: "required",
                aadhaar: {
                    required: true,
                    digits: true,
                    minlength: 12,
                    maxlength: 12
                },
                driving_license: "required",
                profile: "required",
                aadhaar_image: "required",
                driving_license_image: "required",
                confirm_password: {
                    required: true,
                    equalTo: "#password"
                }
            }
        });
    </script>
    <script>
        $('#update_form').validate({
            rules: {
                update_name: "required",
                update_mobile: {
                    required: true,
                    digits: true,
                    minlength: 10,
                    maxlength: 15
                },
                update_address: "required",
                update_vehicle_number: "required",
                update_aadhaar: {
                    required: true,
                    digits: true,
                    minlength: 12,
                    maxlength: 12
                },
                update_driving_license: "required",
                confirm_password: {
                    equalTo: "#update_password"
                }
            }
        });
    </script>
    <script>
        $('#add_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            if ($("#add_form").validate().form()) {
                if (confirm('Are you sure?Want to Add Delivery Boy')) {
                    $.ajax({
                        type: 'POST',
                        url: $(this).attr('action'),
                        data: formData,
                        beforeSend: function () { $('#submit_btn').html('Please wait..'); },
                        cache: false,
                        contentType: false,
                        processData: false,
                        success: function (result) {
                            $('#result').html(result);
                            $('#result').show().delay(6000).fadeOut();
                            $('#submit_btn').html('Submit');
                            $('#add_form')[0].reset();
                            $('#delivery-boys').bootstrapTable('refresh');
                            // $('#area_tp_form').find(':input').each(function(){
                            //      $('#area_tp').val('');
                            // });
                            // $('#area_tp_list').bootstrapTable('refresh');
                        }
                    });
                }
            }
        }); 
    </script>
    <script>
        $('#update_form').on('submit', function (e) {
            e.preventDefault();
            var formData = new FormData(this);
            if ($("#update_form").validate().form()) {
                //if(confirm('Are you sure?Want to Update Delivery Boy')){
                $.ajax({
                    type: 'POST',
                    url: $(this).attr('action'),
                    data: formData,
                    beforeSend: function () { $('#update_btn').html('Please wait..'); },
                    cache: false,
                    contentType: false,
                    processData: false,
                    success: function (result) {
                        $('#update_result').html(result);
                        $('#update_result').show().delay(6000).fadeOut();
                        $('#update_btn').html('Update');
                        if (result.indexOf('alert-danger') === -1 && result.indexOf('danger') === -1) {
                            $('#update_form')[0].reset();
                            $('#delivery-boys').bootstrapTable('refresh');
                            setTimeout(function () { $('#editDeliveryBoyModal').modal('hide'); }, 3000);
                        }
                        // $('#area_tp_form').find(':input').each(function(){
                        //      $('#area_tp').val('');
                        // });
                        // $('#area_tp_list').bootstrapTable('refresh');
                    }
                });
                //}
            }
        }); 
    </script>
    <script>
        window.actionEvents = {
            'click .edit-delivery-boy': function (e, value, row, index) {
                $('#update_result').html('').hide();
                //alert('You click remove icon, row: ' + JSON.stringify(row));
                $("input[name=status][value=1]").prop('checked', true);
                if ($(row.status).text() == 'Deactive')
                    $("input[name=status][value=0]").prop('checked', true);
                $('#delivery_boy_id').val(row.id);
                $('#update_name').val(row.name);
                // alert(row.city_id);
                $('#update_mobile').val(row.mobile);
                $('#store_id1').val(row.store_id);
                $('#update_address').val(row.address);
                $('#update_bonus').val(row.bonus_raw !== undefined ? row.bonus_raw : (row.bonus ? parseFloat(row.bonus) : '0'));
                $('#update_commission').val(row.commission_raw !== undefined ? row.commission_raw : (row.commission ? parseFloat(row.commission) : '0'));
                $('.update_st_cb').prop('checked', false);
                if (row.service_type_value !== undefined && row.service_type_value != null && row.service_type_value != '') {
                    var stVal = row.service_type_value.toString();
                    if (stVal === 'both') stVal = 'food,parcel';
                    var stParts = stVal.split(',');
                    stParts.forEach(function (s) {
                        $('.update_st_cb[value="' + s.trim() + '"]').prop('checked', true);
                    });
                } else {
                    $('.update_st_cb[value="food"]').prop('checked', true);
                    $('.update_st_cb[value="parcel"]').prop('checked', true);
                }
                var vtVal = (row.vehicle_type_value !== undefined && row.vehicle_type_value != null && row.vehicle_type_value != '') ? row.vehicle_type_value.toString().toLowerCase() : 'bike';
                $('.update_vt_radio[value="' + vtVal + '"]').prop('checked', true);
                if (row.zone_id !== undefined && row.zone_id != null && row.zone_id != '')
                    $('#update_zone_id').val(row.zone_id);
                else
                    $('#update_zone_id').val('');
                $('#update_vehicle_number').val(row.vehicle_number_value !== undefined && row.vehicle_number_value !== '' ? row.vehicle_number_value : (row.vehicle_number && row.vehicle_number !== '-' ? row.vehicle_number : ''));
                $('#update_aadhaar').val(row.aadhaar);
                $('#update_driving_license').val(row.driving_license);
            }
        }
    </script>
    <script>
        $(document).on('click', '.delete-delivery-boy', function () {
            if (confirm('Are you sure? Want to delete delivery boy.')) {

                id = $(this).data("id");

                // image = $(this).data("image");
                $.ajax({
                    url: 'public/db-operation.php',
                    type: "POST",
                    data: {
                        id: id,
                        delete_delivery_boy: 1,
                        csrf_token: '<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>'
                    },
                    success: function (result) {
                        if (result == 0) {
                            $('#delivery-boys').bootstrapTable('refresh');
                        }
                        if (result == 2) {
                            alert('You have no permission to delete delivery boy');
                        }
                        if (result == 1) {
                            alert('Error! Delivery boy could not be deleted.');
                        }
                        if (result == 3) {
                            alert('You can not delete this delivery boy.');
                        }

                    }
                });
            }
        });
    </script>

    <script>
        function delivery_boy_doc_grid(items) {
            var html = '<div class="row">';
            $.each(items, function (i, it) {
                html += '<div class="col-md-4">';
                if (it.url) {
                    html += '<a class="view-doc" data-doc="' + it.label + '" data-src="' + it.url + '">'
                        + '<img src="' + it.url + '" style="width:100%;height:230px;object-fit:contain;border:1px solid #ddd;background:#fff;">'
                        + '</a><div style="text-align:center;padding-top:6px;"><strong>' + it.label + '</strong></div>';
                } else {
                    html += '<div style="height:230px;border:1px dashed #ccc;background:#f7f7f7;"></div>'
                        + '<div style="text-align:center;padding-top:6px;color:#999;">' + it.label + ' - not uploaded</div>';
                }
                html += '</div>';
            });
            html += '</div><div class="clearfix"></div>';
            return html;
        }

        $(document).on('click', '.view-all-docs', function () {
            var btn = $(this);
            var name = btn.attr('data-name') || '';
            $('#docPreviewTitle').html('Documents' + (name !== '' ? ' - ' + name : ''));
            $('#docPreviewContent').html(delivery_boy_doc_grid([
                { label: 'Photo', url: btn.attr('data-profile') },
                { label: 'Aadhaar Card', url: btn.attr('data-aadhaar') },
                { label: 'Driving License', url: btn.attr('data-licence') }
            ]));
            $('#docFullLink').hide();
            $('#docPreviewModal').modal('show');
        });

        $(document).on('click', '.view-doc', function (e) {
            e.preventDefault();
            var url = $(this).attr('data-src');
            if (!url) return;
            $('#docPreviewTitle').html($(this).attr('data-doc') || 'Document');
            $('#docPreviewContent').html('<img src="' + url + '" style="width:100%;max-height:70vh;object-fit:contain;">');
            $('#docFullLink').attr('href', url).show();
            $('#docPreviewModal').modal('show');
        });
    </script>

<?php } ?>


<?php if ($page == "Add Product" || $page == "Edit Product") { ?>
    <script>
        function incl_gst(tagThis) {
            var discounted_price = $(tagThis).val();
            var sgst = $('#sgst').val();
            var cgst = $('#cgst').val();
            var igst = $('#igst').val();
            var gst = (sgst != '' && sgst != 'undefined') ? parseFloat(sgst) : 0;
            gst += (cgst != '' && cgst != 'undefined') ? parseFloat(cgst) : 0;
            product_price = 100 * discounted_price / (100 + gst);
            var item_sgst = item_cgst = item_igst = 0;
            if (sgst != '' && sgst != 'undefined') {
                var item_sgst = product_price * sgst / 100;
                item_sgst = parseFloat(item_sgst.toFixed(2));
                $(tagThis).closest('.di_price').nextAll(':lt(2)').find('div>.item_sgst').val(item_sgst);
                // console.log($(tagThis).closest('.di_price').nextAll(':lt(2)').find('div>.item_sgst'));
            } else {
                $(tagThis).closest('.di_price').nextAll(':lt(2)').find('div>.item_sgst').val('');
            }
            if (cgst != '' && cgst != 'undefined') {
                var item_cgst = product_price * cgst / 100;
                item_cgst = parseFloat(item_cgst.toFixed(2));
                $(tagThis).closest('.di_price').nextAll(':lt(3)').find('div>.item_cgst').val(item_cgst);
            } else {
                $(tagThis).closest('.di_price').nextAll(':lt(3)').find('div>.item_cgst').val('');
            }

            if (igst != '' && igst != 'undefined') {
                i_gst = (igst != '' && igst != 'undefined') ? parseFloat(igst) : 0;
                iproduct_price = 100 * discounted_price / (100 + i_gst);
                var item_igst = iproduct_price * igst / 100;
                item_igst = parseFloat(item_igst.toFixed(2));
                $(tagThis).closest('.di_price').nextAll(':lt(4)').find('div>.item_igst').val(item_igst);
            } else {
                $(tagThis).closest('.di_price').nextAll(':lt(4)').find('div>.item_igst').val('');
            }
            //var gst_amount=item_sgst+item_cgst+item_igst;
            var gst_amount = item_sgst + item_cgst;
            product_price = parseFloat((discounted_price - gst_amount).toFixed(2));
            $(tagThis).closest('.di_price').nextAll(':lt(1)').find('div>.product_price').val(product_price);
            $('.t_pr').show();
            $('.pr_price').show();
        }

        function excl_gst(tagThis) {
            var product_price = $(tagThis).val();
            var sgst = $('#sgst').val();
            var cgst = $('#cgst').val();
            var igst = $('#igst').val();
            var item_sgst = item_cgst = item_igst = 0;
            if (sgst != '' && sgst != 'undefined') {
                var item_sgst = product_price * sgst / 100;
                item_sgst = parseFloat(item_sgst.toFixed(2));
                $(tagThis).closest('.pr_price').nextAll(':lt(1)').find('div>.item_sgst').val(item_sgst);
                // console.log($(this).closest('.di_price').nextAll(':lt(2)').find('div>.item_sgst'));
            } else {
                $(tagThis).closest('.pr_price').nextAll(':lt(1)').find('div>.item_sgst').val('');
            }
            if (cgst != '' && cgst != 'undefined') {
                var item_cgst = product_price * cgst / 100;
                item_cgst = parseFloat(item_cgst.toFixed(2));
                $(tagThis).closest('.pr_price').nextAll(':lt(2)').find('div>.item_cgst').val(item_cgst);
            } else {
                $(tagThis).closest('.pr_price').nextAll(':lt(2)').find('div>.item_cgst').val('');
            }

            if (igst != '' && igst != 'undefined') {
                var item_igst = product_price * igst / 100;
                item_igst = parseFloat(item_igst.toFixed(2));
                $(tagThis).closest('.pr_price').nextAll(':lt(3)').find('div>.item_igst').val(item_igst);
            } else {
                $(tagThis).closest('.pr_price').nextAll(':lt(3)').find('div>.item_igst').val('');
            }
            //var gst_amount=item_sgst+item_cgst+item_igst;
            var gst_amount = item_sgst + item_cgst;
            discounted_price = parseFloat((parseInt(product_price) + gst_amount).toFixed(2));
            $(tagThis).closest('.pr_price').prevAll(':lt(1)').find('div>.discounted_price').val(discounted_price);
            $('.t_pr').show();
            $('.di_price').show();
        }
        $('#price_type').on('change', function () {

            var price_type = $('#price_type').val();
            if (price_type == "including") {
                // $('.di_price').show();
                // $('.pr_price').hide();
                $(".discounted_price").prop("readonly", false);
                $(".product_price").prop("readonly", true);

            }

            if (price_type == "excluding") {
                // $('.di_price').hide();
                // $('.pr_price').show();
                $(".discounted_price").prop("readonly", true);
                $(".product_price").prop("readonly", false);
            }
        });

        $(document).on("focusout", ".discounted_price,.product_price", function () {
            var price_type = $('#price_type').val();
            if (price_type == "including") {
                incl_gst(this);
            }

            if (price_type == "excluding") {
                excl_gst(this);
            }
        });

        $(document).on("focusout", "#sgst,#cgst,#igst", function () {
            var price_type = $('#price_type').val();
            if (price_type == "including") {
                var size = $('.discounted_price').length
                for (var i = 0; i < size; i++) {
                    if ($('.discounted_price').eq(i).val() != '' && $('.discounted_price').eq(i).val != 'undefined') {
                        incl_gst($('.discounted_price').eq(i));
                    }
                }

            }
            if (price_type == "excluding") {
                var size = $('.product_price').length
                for (var i = 0; i < size; i++) {
                    if ($('.product_price').eq(i).val() != '' && $('.product_price').eq(i).val != 'undefined') {
                        excl_gst($('.product_price').eq(i));
                    }
                }
            }
        });

        $(document).on('change', '.variant_offer_toggle', function () {
            var isChecked = $(this).is(':checked');
            var row = $(this).closest('.row');
            row.find('.variant_offer_val').val(isChecked ? '1' : '0');
            if (isChecked) {
                row.find('.variant_offer_field').show();
            } else {
                row.find('.variant_offer_field').hide();
                row.find('.variant_offer_price_input').val('0');
                row.find('.variant_offer_limit_input').val('0');
            }
        });

    </script>
<?php } ?>

<?php if ($page == "Add Product") { ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-validate/1.17.0/jquery.validate.min.js"></script>
    <script>
        $(".generate").click(function () {
            bar_data = $(this).parent().find('input').val();

        });
        if ($('#packate').prop('checked')) {
            $('#packate_div').show();
            $('#packate_server_hide').hide();
            $('.loose_div').children(":input").prop('disabled', true);
            $('#loose_stock_div').children(":input").prop('disabled', true);
        }

        $.validator.addMethod('lessThanEqual', function (value, element, param) {
            return this.optional(element) || parseInt(value) < parseInt($(param).val());
        }, "Discounted Price should be lesser than Price");
    </script>
    <script>
        $('#add_product_form').validate({
            ignore: [],
            debug: false,
            rules: {
                name: "required",
                measurement: "required",
                price: "required",
                quantity: "required",
                image: "required",
                discounted_price: { lessThanEqual: "#price" },
                description: {
                    required: function (textarea) {
                        CKEDITOR.instances[textarea.id].updateElement();
                        var editorcontent = textarea.value.replace(/<[^>]*>/gi, '');
                        return editorcontent.length === 0;
                    }
                }
            }
        });
    </script>
    <script>
        var num = 2;
        $('#add_packate_variation').on('click', function () {
            var price_type = $('#price_type').val();

            html = '<div class="row"><div class="col-item " style="width:10%"><div class="form-group"><label for="measurement">Measurement</label>'
                + '<input type="text" class="form-control" name="packate_measurement[]" required=""></div></div>'
                + '<div class="col-item col-item-1"><div class="form-group">'
                + '<label for="measurement_unit">Unit</label><select class="form-control" name="packate_measurement_unit_id[]">'
                + '<?php
                foreach ($res_unit as $row) {
                    echo "<option value=" . $row['id'] . ">" . $row['short_code'] . "</option>";
                }
                ?>'
            + '</select></div></div>'
            + '<div class="col-item" style="width:8%"><div class="form-group"><label for="weight">Weight(Kg):</label>'
            + '<input type="text" class="form-control" name="packate_weight[]"></div></div>'
            + '<div class="col-item col-item-1" ><div class="form-group"><label for="price">MRP(<?= $settings['currency'] ?>):</label>'
            + '<input type="text" class="form-control" name="packate_price[]" required=""></div></div>'
            + '<div class="col-item" style="width:11.3%"><div class="form-group"><label for="price">Vendor Price(<?= $settings['currency'] ?>):</label>'
            + '<input type="text" class="form-control" name="packate_vendor_price[]" required=""></div></div>';

        if (price_type == "including") {
            html += '<div class="col-item di_price" style="width:11.3%"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control discounted_price" name="packate_discounted_price[]" /></div></div>';
        }
        if (price_type == "excluding") {
            html += '<div class="col-item di_price" style="width:11.3%;"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control discounted_price" name="packate_discounted_price[]" readonly/></div></div>';
        }
        html += '<div class="col-item" style="width:7%;"><div class="form-group"><label>Offer?</label><br><input type="hidden" name="packate_is_offer[]" class="variant_offer_val" value="0"><input type="checkbox" class="variant_offer_toggle" value="1" style="width:18px;height:18px;margin-top:4px;cursor:pointer;"></div></div>'
            + '<div class="col-item variant_offer_field" style="width:11%;display:none;"><div class="form-group"><label class="text-success"><i class="fa fa-tag"></i> Offer Price(<?= $settings["currency"] ?>):</label><input type="number" step="0.01" min="0" class="form-control variant_offer_price_input" name="packate_offer_price[]" value="0" placeholder="Offer Price" /></div></div>'
            + '<div class="col-item variant_offer_field" style="width:9%;display:none;"><div class="form-group"><label class="text-success">User Limit:</label><input type="number" min="0" class="form-control variant_offer_limit_input" name="packate_offer_limit_per_user[]" value="0" placeholder="Limit" /></div></div>'
            + '<div class="col-item pr_price" style="width:12.1%;"><div class="form-group"><label for="qty">Product Price(<?= $settings['currency'] ?>):</label><input type="text" class="form-control product_price" name="packate_product_price[]" ' + (price_type == "including" ? 'readonly' : '') + '/></div></div>';
        html += '<div class="col-item col-item-1 t_pr" style="display:none"><div class="form-group"><label for="qty">SGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_sgst" name="packate_item_sgst[]" readonly/></div></div>'
            + '<div class="col-item col-item-1 t_pr"  style="display:none"><div class="form-group"><label for="qty">CGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_cgst" name="packate_item_cgst[]" readonly/></div></div>'
            + '<div class="col-item col-item-1 t_pr"style="display:none"><div class="form-group"><label for="qty">IGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_igst" name="packate_item_igst[]" readonly/></div></div>'
            + '<div class="col-item col-item-1" ><div class="form-group"><label for="stock">Stock:</label>'
            + '<input type="text" class="form-control" name="packate_stock[]" /></div></div>'
            + '<div class="col-item col-item-1"><div class="form-group packate_div"><label for="qty">Status:</label><select name="packate_serve_for[]" class="form-control" required><option value="Available">Available</option><option value="Sold Out">Sold Out</option></select></div></div>'
            + '<div class="col-md-10" style="display:none"><div class="form-group packate_div"><label >Barcode Data:</label><input type="text" name="barcode_text[]" value="' + (parseInt(<?= $fn->generateEAN() ?>) + num) + '" style="width:50%" class=" form-control"></div></div>'
            + '<div class="col-item col-item-1" style="display: grid;"><label>Remove</label><a class="remove_variation text-danger" title="Remove variation of product" style="cursor: pointer;"><i class="fa fa-times fa-2x"></i></a></div>'
            + '</div>';
        num++;
        $('#variations').append(html);
        $('#add_product_form').validate();
    });

        $('#add_loose_variation').on('click', function () {
            var price_type = $('#price_type').val();
            html = '<div class="row"><div class="col-item"style="width:10%;" ><div class="form-group"><label for="measurement">Measurement</label>'
                + '<input type="text" class="form-control" name="loose_measurement[]" required=""></div></div>'
                + '<div class="col-item col-item-1"><div class="form-group loose_div">'
                + '<label for="unit">Unit:</label><select class="form-control" name="loose_measurement_unit_id[]">'
                + '<?php
                foreach ($res_unit as $row) {
                    echo "<option value=" . $row['id'] . ">" . $row['short_code'] . "</option>";
                }
                ?>'
                + '</select></div></div>'
                + '<div class="col-item" style="width:8%"><div class="form-group"><label for="weight">Weight(Kg):</label>'
                + '<input type="text" class="form-control" name="loose_weight[]"></div></div>'
                + '<div class="col-item" style="width:10%"><div class="form-group"><label for="price">MRP  (<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control" name="loose_price[]" required=""></div></div>'
                + '<div class="col-item" style="width:11%"><div class="form-group"><label for="price">Vendor Price  (<?= $settings['currency'] ?>):</label>'
                + '<input type="text" class="form-control" name="loose_vendor_price[]" required=""></div></div>';
            if (price_type == "including") {
                html += '<div class="col-item di_price" style="width:14%"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                    + '<input type="text" class="form-control discounted_price" name="loose_discounted_price[]" /></div></div>';
            }
            if (price_type == "excluding") {
                html += '<div class="col-item di_price" style="width:14%;"><div class="form-group"><label for="discounted_price">Selling Price(<?= $settings['currency'] ?>):</label>'
                    + '<input type="text" class="form-control discounted_price" name="loose_discounted_price[]" readonly/></div></div>';
            }
            html += '<div class="col-item" style="width:7%;"><div class="form-group"><label>Offer?</label><br><input type="hidden" name="loose_is_offer[]" class="variant_offer_val" value="0"><input type="checkbox" class="variant_offer_toggle" value="1" style="width:18px;height:18px;margin-top:4px;cursor:pointer;"></div></div>'
                + '<div class="col-item variant_offer_field" style="width:11%;display:none;"><div class="form-group"><label class="text-success"><i class="fa fa-tag"></i> Offer Price(<?= $settings["currency"] ?>):</label><input type="number" step="0.01" min="0" class="form-control variant_offer_price_input" name="loose_offer_price[]" value="0" placeholder="Offer Price" /></div></div>'
                + '<div class="col-item variant_offer_field" style="width:9%;display:none;"><div class="form-group"><label class="text-success">User Limit:</label><input type="number" min="0" class="form-control variant_offer_limit_input" name="loose_offer_limit_per_user[]" value="0" placeholder="Limit" /></div></div>'
                + '<div class="col-item pr_price" style="width:12%;"><div class="form-group"><label for="qty">Product Price(<?= $settings['currency'] ?>):</label><input type="text" class="form-control product_price" name="loose_product_price[]" ' + (price_type == "including" ? 'readonly' : '') + '/></div></div>';
            html += '<div class="col-item col-item-1 t_pr" style="display:none"><div class="form-group"><label for="qty">SGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_sgst" name="loose_item_sgst[]" readonly/></div></div>'
                + '<div class="col-item col-item-1 t_pr"  style="display:none"><div class="form-group"><label for="qty">CGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_cgst" name="loose_item_cgst[]" readonly/></div></div>'
                + '<div class="col-item col-item-1 t_pr"style="display:none"><div class="form-group"><label for="qty">IGST(<?= $settings['currency'] ?>):</label><input type="text" class="form-control item_igst" name="loose_item_igst[]" readonly/></div></div>'
                + '<div class="col-item col-item-1" style="display: grid;"><label>Remove</label><a class="remove_variation text-danger" title="Remove variation of product" style="cursor: pointer;"><i class="fa fa-times fa-2x"></i></a></div>'
                + '</div>';
            $('#variations').append(html);
        });
    </script>
    <script>
        $(document).on('click', '.remove_variation', function () {
            $(this).closest('.row').remove();
        });

        $(document).on('change', '#category_id', function () {
            //   alert("change");
            $.ajax({
                //   url:"add-product.php",
                url: "public/db-operation.php",
                data: "category_id=" + $('#category_id').val() + "&change_category=1",
                method: "POST",
                success: function (data) {
                    //   alert(data);
                    $('#subcategory_id').html(data);
                    //   $('#res').html(data);
                }
            });
        });

        $(document).on('change', '#packate', function () {
            $('#variations').html("");
            $('#packate_div').show();
            $('#packate_server_hide').hide();
            $('.packate_div').children(":input").prop('disabled', false);
            $('#loose_div').hide();
            $('.loose_div').children(":input").prop('disabled', true);
            $('#loose_stock_div').hide();
            $('#loose_stock_div').children(":input").prop('disabled', true);

        });
        $(document).on('change', '#loose', function () {
            $('#variations').html("");
            $('#loose_div').show();
            $('.loose_div').children(":input").prop('disabled', false);
            $('#loose_stock_div').show();
            $('#loose_stock_div').children(":input").prop('disabled', false);
            $('#packate_server_hide').show();
            $('#packate_div').hide();
            $('.packate_div').children(":input").prop('disabled', true);

        });
    </script>
<?php } ?>
<?php if ($page == "Categories") { ?>
    <script>
        function queryParams_category(p) {
            return {
                "main_cat_id": $('#filter_main_cat').val(),
                limit: p.limit,
                sort: p.sort,
                order: p.order,
                offset: p.offset,
                search: p.search
            };
        }
        function queryParams_1(p) {
            return queryParams_category(p);
        }
        $('#filter_main_cat').on('change', function () {
            $('#cateory_list').bootstrapTable('refresh');
        });
    </script>
<?php } ?>
<?php if ($page == "Main Category" || $page == "Brands" || $page == "Parcel Pickup" || $page == "Parcel Requests") { ?>
    <script>
        function queryParams_1(p) {
            return {
                limit: p.limit,
                sort: p.sort,
                order: p.order,
                offset: p.offset,
                search: p.search
            };
        }
    </script>
<?php }
?>

<script>
    /* Client-side image compression for uploads.
     *
     * nginx refuses any request over 1 MB before PHP sees it, and the server-side
     * compress_image_file() only runs after move_uploaded_file(), so images have to
     * be brought down before they leave the browser.
     *
     * Compression runs when a file is chosen rather than at submit time, which
     * keeps it working regardless of how a form is submitted (plain post, jQuery
     * ajax, fetch). The submit gate below blocks the post while that work is still
     * in flight so a quick click cannot send the original file.
     */
    (function (global) {
        'use strict';

        var MAX_PER_IMAGE = 250000;   // matches PRODUCT_IMAGE_MAX_BYTES on the server
        var MAX_TOTAL = 700 * 1024;   // whole form stays under nginx's 1 MB
        var pending = 0;
        var waiters = [];

        function release() {
            pending -= 1;
            if (pending > 0) { return; }
            pending = 0;
            var queue = waiters.slice();
            waiters.length = 0;
            queue.forEach(function (fn) { fn(); });
        }

        function compress(file, maxBytes, done) {
            if (file.size <= maxBytes) {
                done(file);
                return;
            }

            var reader = new FileReader();

            reader.onerror = function () { done(file); };

            reader.onload = function (e) {
                var img = new Image();

                img.onerror = function () { done(file); };

                img.onload = function () {
                    var canvas = document.createElement('canvas');
                    var ctx = canvas.getContext('2d');
                    var scale = Math.min(1, 1600 / Math.max(img.width, img.height));
                    var width = Math.max(1, Math.round(img.width * scale));
                    var height = Math.max(1, Math.round(img.height * scale));
                    var quality = 0.85;
                    var qualityFloor = 0.4;

                    function attempt() {
                        canvas.width = width;
                        canvas.height = height;
                        // Flatten transparency onto white, otherwise png transparency
                        // would come through as black in the jpeg.
                        ctx.fillStyle = '#FFFFFF';
                        ctx.fillRect(0, 0, width, height);
                        ctx.drawImage(img, 0, 0, width, height);

                        canvas.toBlob(function (blob) {
                            if (!blob) { done(file); return; }
                            if (blob.size <= maxBytes) { done(blob); return; }
                            if (quality > qualityFloor) {
                                quality -= 0.1;
                                attempt();
                                return;
                            }
                            // Quality exhausted: shrink and restart so the budget stays
                            // a guarantee rather than a best effort for wide images.
                            if (width > 160 || height > 160) {
                                width = Math.max(64, Math.round(width * 0.8));
                                height = Math.max(64, Math.round(height * 0.8));
                                quality = 0.85;
                                attempt();
                                return;
                            }
                            done(blob);
                        }, 'image/jpeg', quality);
                    }

                    attempt();
                };

                img.src = e.target.result;
            };

            reader.readAsDataURL(file);
        }

        function formScale(form) {
            if (!form || !form.querySelectorAll) { return 1; }
            var fields = form.querySelectorAll('input[type="file"]');
            var files = 0;
            for (var i = 0; i < fields.length; i++) {
                files += fields[i].files ? fields[i].files.length : 0;
            }
            // Counting the inputs as well as the files keeps the total under budget
            // when a seller fills several inputs one after another, since each
            // selection is budgeted before the later ones exist.
            return Math.max(files, fields.length, 1);
        }

        function prepare(input) {
            if (!input || !input.files || !input.files.length || typeof DataTransfer === 'undefined') {
                return;
            }

            var images = [];
            for (var i = 0; i < input.files.length; i++) {
                var file = input.files[i];
                if (file && file.size > 0 && /^image\//.test(file.type)) {
                    images.push(file);
                }
            }
            if (!images.length) { return; }

            var scale = Math.max(formScale(input.form), images.length);
            var budget = Math.min(MAX_PER_IMAGE, Math.floor(MAX_TOTAL / scale));

            var token = (input.__kcompressToken || 0) + 1;
            input.__kcompressToken = token;
            pending += 1;

            var left = images.length;
            var out = new Array(images.length);

            images.forEach(function (file, index) {
                compress(file, budget, function (blob) {
                    var result = blob;
                    // The server derives the stored extension from the file name, so a
                    // jpeg that was just encoded has to be named .jpg to match.
                    if (blob !== file) {
                        var base = (file.name || input.name || 'image').replace(/\.[^.]+$/, '') || 'image';
                        result = new File([blob], base + '.jpg', { type: 'image/jpeg' });
                    }
                    out[index] = result;

                    if (--left > 0) { return; }

                    try {
                        if (input.__kcompressToken === token) {
                            var transfer = new DataTransfer();
                            out.forEach(function (f) { transfer.items.add(f); });
                            input.files = transfer.files;
                        }
                        console.log('image-compress: ' + (input.name || 'file') + ' budget=' + budget
                            + ' bytes=' + out.map(function (f) { return f.size; }).join(','));
                    } catch (err) {
                        console.warn('image-compress skipped', err);
                    }
                    release();
                });
            });
        }

        // Capture phase so this runs ahead of any jQuery submit handler.
        document.addEventListener('change', function (e) {
            var target = e.target;
            if (target && target.tagName === 'INPUT' && target.type === 'file') {
                prepare(target);
            }
        }, true);

        // e.submitter is missing in older browsers; remember the button that was
        // actually clicked so a deferred submit still carries btnAdd/btnEdit.
        var lastSubmitter = null;
        document.addEventListener('click', function (e) {
            var node = e.target;
            while (node && node.nodeType === 1) {
                if ((node.tagName === 'INPUT' && node.type === 'submit')
                    || (node.tagName === 'BUTTON' && node.type !== 'button' && node.type !== 'reset')) {
                    lastSubmitter = node;
                    return;
                }
                node = node.parentNode;
            }
        }, true);

        // Block the post until in-flight compression finishes, then replay it with
        // the submitter intact so buttons like btnAdd still reach PHP.
        global.addEventListener('submit', function (e) {
            if (pending === 0) { return; }
            var form = e.target;
            if (!form || typeof form.requestSubmit !== 'function') { return; }

            e.preventDefault();
            e.stopPropagation();

            var submitter = e.submitter;
            if (!submitter && lastSubmitter && lastSubmitter.form === form) {
                submitter = lastSubmitter;
            }

            waiters.push(function () {
                try {
                    form.requestSubmit(submitter || undefined);
                } catch (err) {
                    form.requestSubmit();
                }
            });
        }, true);

        global.KrishImages = {
            bind: function (input) { prepare(input); },
            pending: function () { return pending; }
        };
    })(window);
</script>
</body>

</html>