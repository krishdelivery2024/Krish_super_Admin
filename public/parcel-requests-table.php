<?php
    include_once('includes/functions.php');
?>

    <!-- Main row -->
    <div class="row">
        <div class="col-xs-12">
            <div class="box">
                <div class="box-header with-border" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
                    <div>
                        <h3 class="box-title" style="margin-bottom:4px;">Parcel Pickup Requests</h3>
                        <h4 class="box-subtitle" style="margin:0; color:#777; font-size:13px;">Requests placed by users or created directly by admin.</h4>
                    </div>
                    <div>
                        <a href="create-order.php?service=parcel" class="btn btn-primary btn-sm" style="font-weight:600;"><i class="fa fa-plus-circle"></i> Create Parcel Order</a>
                    </div>
                </div>
                <div class="box-body table-responsive">
                    <div class="row" style="margin-bottom: 12px;">
                        <div class="col-md-3 pull-right form-group" style="margin-bottom:0;">
                            <label for="filter_parcel_status" class="control-label">Filter By Status:</label>
                            <select id="filter_parcel_status" class="form-control">
                                <option value="">All Statuses</option>
                                <option value="pending">Order Placed</option>
                                <option value="accepted">Order Accepted</option>
                                <option value="picked">Order Picked</option>
                                <option value="delivered">Order Delivered</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <table class="table table-hover" data-toggle="table" id="parcel_requests_list"
                        data-url="api-firebase/get-bootstrap-table-data.php?table=parcel_requests"
                        data-page-list="[5, 10, 20, 50, 100, 200]"
                        data-show-refresh="true" data-show-columns="true"
                        data-side-pagination="server" data-pagination="true"
                        data-search="true" data-trim-on-search="false"
                        data-sort-name="id" data-sort-order="desc"
                        data-query-params="parcel_query_params">
                        <thead>
                        <tr>
                            <th data-field="id" data-sortable="true">ID</th>
                            <th data-field="parcel_image">Parcel Image</th>
                            <th data-field="item_type_name">Item Type</th>
                            <th data-field="weight_kg" data-sortable="true">Weight (kg)</th>
                            <th data-field="distance_km" data-sortable="true">Distance (km)</th>
                            <th data-field="total_price" data-sortable="true">Total Fare</th>
                            <th data-field="user_name">User</th>
                            <th data-field="pickup_location" data-sortable="true">Pickup Location</th>
                            <th data-field="drop_location" data-sortable="true">Drop Location</th>
                            <th data-field="sender_name">Sender</th>
                            <th data-field="recipient_name">Recipient</th>
                            <th data-field="pickup_time">Pickup Time</th>
                            <th data-field="driver_name">Assigned Driver</th>
                            <th data-field="payment_method" data-sortable="true">Payment Mode</th>
                            <th data-field="payment_status">Payment</th>
                            <th data-field="status">Status</th>
                            <th data-field="created_at" data-sortable="true">Date</th>
                            <th data-field="operate">Action</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
        <div class="separator"> </div>
    </div>
<script>
function parcel_query_params(p) {
    return {
        status: $('#filter_parcel_status').val(),
        limit: p.limit,
        sort: p.sort,
        order: p.order,
        offset: p.offset,
        search: p.search
    };
}
$(document).ready(function() {
    $('#filter_parcel_status').on('change', function() {
        $('#parcel_requests_list').bootstrapTable('refresh');
    });
});
</script>