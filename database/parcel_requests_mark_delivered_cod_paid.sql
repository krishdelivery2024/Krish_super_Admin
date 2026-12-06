-- Backfill payment_status and driver_payment_status for COD/cash parcel and
-- shipping orders that were already delivered before status-update code marked them paid.
UPDATE `parcel_requests`
SET `payment_status` = 'paid',
    `driver_payment_status` = 'collected'
WHERE LOWER(`status`) = 'delivered'
  AND LOWER(COALESCE(`payment_method`, '')) IN ('cod', 'cash', 'cash on delivery', '')
  AND LOWER(COALESCE(`payment_status`, '')) IN ('', 'pending', 'pending_cash');
