<?php
/*
functions
---------------------------------------------
1. xss_clean_array($array)
0. xss_clean($data)
1. get_product_by_id($id=null)
2. get_product_by_variant_id($arr)
3. convert_to_parent($measurement,$measurement_unit_id)
4. rows_count($table,$field = '*',$where = '')
5. get_configurations()
6. get_balance($id)
7. get_bonus($id)
8. get_wallet_balance($id)
9. update_wallet_balance($balance,$id)
10. add_wallet_transaction($id,$type,$amount,$message,$status = 1)
11. update_order_item_status($order_item_ids,$order_id,$status)
12. validate_promo_code($user_id,$promo_code,$total)
13. get_settings($variable,$is_json = false)
14. send_order_update_notification($uid,$title,$message,$type)
15. send_notification_to_delivery_boy($uid,$title,$message,$type,$order_id)
16. get_promo_details($promo_code)
17. store_return_request($user_id,$order_id,$order_item_id)
18. get_role($id)
19. get_permissions($id)
20. add_delivery_boy_commission($id,$type,$amount,$message,$status = "SUCCESS")
21. store_delivery_boy_notification($delivery_boy_id,$order_id,$title,$message,$type)

*/
include_once('crud.php');
require_once('firebase.php');
require_once ('push.php');
require_once 'functions.php';
$fn = new functions;


class custom_functions{
    protected $db;
    // Why the last Google routing call failed; see get_last_maps_error()
    protected $last_maps_error = '';

    // Two-stage order dispatch: Phase-1 reaches only online delivery boys whose
    // live location is within DISPATCH_PHASE1_RADIUS_KM of the pickup and who
    // belong to the order's zone. If the job is still unclaimed after
    // DISPATCH_PHASE1_WAIT_SECONDS, Phase-2 broadcasts it to every online boy
    // across the service area. First to tap Accept keeps it.
    const DISPATCH_PHASE1_RADIUS_KM = 4.0;
    const DISPATCH_PHASE1_WAIT_SECONDS = 60;
    function __construct(){
        $this->db = new Database();
        $this->db->connect();
        // date_default_timezone_set('Asia/Kolkata');
        } 
    
    function xss_clean_array($array)
    {
        foreach ($array as $key => $value) {
            $array[$key] = $this->xss_clean($value);
        }
        return $array;
    }
    
    function xss_clean($data)
    {
        if (!is_string($data)) {
            $data = ($data === null || is_scalar($data)) ? (string) $data : '';
        }
        // Fix &entity\n;
        $data = str_replace(array('&amp;','&lt;','&gt;'), array('&amp;amp;','&amp;lt;','&amp;gt;'), $data);
        $data = preg_replace('/(&#*\w+)[\x00-\x20]+;/u', '$1;', $data);
        $data = preg_replace('/(&#x*[0-9A-F]+);*/iu', '$1;', $data);
        $data = html_entity_decode($data, ENT_COMPAT, 'UTF-8');

        // Remove any attribute starting with "on" or xmlns
        $data = preg_replace('#(<[^>]+?[\x00-\x20"\'])(?:on|xmlns)[^>]*+>#iu', '$1>', $data);

        // Remove javascript: and vbscript: protocols
        $data = preg_replace('#([a-z]*)[\x00-\x20]*=[\x00-\x20]*([`\'"]*)[\x00-\x20]*j[\x00-\x20]*a[\x00-\x20]*v[\x00-\x20]*a[\x00-\x20]*s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:#iu', '$1=$2nojavascript...', $data);
        $data = preg_replace('#([a-z]*)[\x00-\x20]*=([\'"]*)[\x00-\x20]*v[\x00-\x20]*b[\x00-\x20]*s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:#iu', '$1=$2novbscript...', $data);
        $data = preg_replace('#([a-z]*)[\x00-\x20]*=([\'"]*)[\x00-\x20]*-moz-binding[\x00-\x20]*:#u', '$1=$2nomozbinding...', $data);

        // Only works in IE: <span style="width: expression(alert('Ping!'));"></span>
        $data = preg_replace('#(<[^>]+?)style[\x00-\x20]*=[\x00-\x20]*[`\'"]*.*?expression[\x00-\x20]*\([^>]*+>#i', '$1>', $data);
        $data = preg_replace('#(<[^>]+?)style[\x00-\x20]*=[\x00-\x20]*[`\'"]*.*?behaviour[\x00-\x20]*\([^>]*+>#i', '$1>', $data);
        $data = preg_replace('#(<[^>]+?)style[\x00-\x20]*=[\x00-\x20]*[`\'"]*.*?s[\x00-\x20]*c[\x00-\x20]*r[\x00-\x20]*i[\x00-\x20]*p[\x00-\x20]*t[\x00-\x20]*:*[^>]*+>#iu', '$1>', $data);

        // Remove namespaced elements (we do not need them)
        $data = preg_replace('#</*\w+:\w[^>]*+>#i', '', $data);

        do
        {
            // Remove really unwanted tags
            $old_data = $data;
            $data = preg_replace('#</*(?:applet|b(?:ase|gsound|link)|embed|frame(?:set)?|i(?:frame|layer)|l(?:ayer|ink)|meta|object|s(?:cript|tyle)|title|xml)[^>]*+>#i', '', $data);
        }
        while ($old_data !== $data);

        // we are done...
        return $data;
    }

    function get_product_by_id($id=null){
         if(!empty($id)){
            $sql="SELECT * FROM products WHERE id=".$id;
         }else{
             $sql="SELECT * FROM products";
         }
        $this->db->sql($sql);
        $res = $this->db->getResult();
        $product = array();
        $i=1;
        foreach($res as $row){
            $sql = "SELECT *,(SELECT short_code FROM unit u WHERE u.id=pv.measurement_unit_id) as measurement_unit_name,(SELECT short_code FROM unit u WHERE u.id=pv.stock_unit_id) as stock_unit_name FROM product_variant pv WHERE pv.product_id=".$row['id'];
            $this->db->sql($sql);
            $product[$i] = $row;
            $product[$i]['variant'] = $this->db->getResult();
            $i++;
        }
        if(!empty($product)){
            return $product;
        }
    }
    function get_product_by_variant_id($arr){
        $arr = stripslashes($arr);
        if(!empty($arr)){
            $arr = json_decode($arr,1);
            if(!is_array($arr)){
                return array();
            }
            $i=0;
            $res = array();
            foreach($arr as $id){
                $id = (int)$id;
                if ($id <= 0) continue;
                $sql="SELECT p.*, pv.*, pv.id, pv.is_offer as is_offer, pv.offer_price as offer_price, pv.offer_limit_per_user as offer_limit_per_user, (SELECT short_code FROM unit u WHERE u.id=pv.measurement_unit_id) as measurement_unit_name,(SELECT short_code FROM unit u WHERE u.id=pv.stock_unit_id) as stock_unit_name FROM product_variant pv JOIN products p ON pv.product_id=p.id WHERE pv.id=".$id;
                $this->db->sql($sql);
                $rows = $this->db->getResult();
                if(!empty($rows) && isset($rows[0])){
                    $res[$i] = $rows[0];
                    $res[$i]['is_offer'] = (string)(isset($res[$i]['is_offer']) ? $res[$i]['is_offer'] : '0');
                    $res[$i]['offer_price'] = (string)(isset($res[$i]['offer_price']) ? $res[$i]['offer_price'] : '0');
                    $res[$i]['offer_limit_per_user'] = (string)(isset($res[$i]['offer_limit_per_user']) ? $res[$i]['offer_limit_per_user'] : '0');
                    $i++;
                }
            }
            return $res;
        }
        return array();
    }

    function convert_to_parent($measurement,$measurement_unit_id){
        $sql="SELECT * FROM unit WHERE id=".$measurement_unit_id;
        $this->db->sql($sql);
        $unit = $this->db->getResult();
        if(!empty($unit[0]['parent_id'])){
            $stock=$measurement/$unit[0]['conversion'];
        }else{
            $stock = ($measurement)*$unit[0]['conversion'];
        }
            return $stock;
    }
    function rows_count($table,$field = '*',$where = ''){
        // Total count
        if(!empty($where))$where = "Where ".$where;
        $sql = "SELECT COUNT(".$field.") as total FROM ".$table." ".$where;
        // echo $sql;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        foreach($res as $row)
        return $row['total'];
    }

    public function get_zone_scope($id){
       if (
    isset($_SESSION['id'], $_SESSION['role']) &&
    $_SESSION['role'] === 'sub admin'
) {
            $this->db->sql(
    "SELECT zone_ids FROM admin WHERE id=" . (int) $_SESSION['id']
);
            $res = $this->db->getResult();
            if(!empty($res) && !empty($res[0]['zone_ids'])){
                $zones = json_decode($res[0]['zone_ids'], true);
                if(is_array($zones) && count($zones) > 0){
                    $zones = array_map('intval', $zones);
                    return array_values(array_filter($zones, function($z){ return $z > 0; }));
                }
            }
        }
        return array();
    }
//     function orders_count(){
//         $where = '';
//         if($_SESSION['role'] == 'seller'){
//             $id =$_SESSION['id'];
//             $where = " WHERE o.seller_id='$id'";
//         }
//         $sql = "SELECT COUNT(o.id) as total FROM `orders` o JOIN users u ON u.id=o.user_id $where";
// 		$this->db->sql($sql);
//         $res = $this->db->getResult();
// 		$total = isset($res)?$res[0]['total']:0;
//         return $total;
//     }

    function orders_count(){
        $config = $this->get_configurations();
        $tz_gmt = (isset($config['system_timezone_gmt']) && !empty($config['system_timezone_gmt'])) ? $config['system_timezone_gmt'] : '+05:30';
        $this->db->sql("SET `time_zone` = '".$this->db->escapeString($tz_gmt)."'");

        $where = [];
        if(isset($_SESSION['role']) && $_SESSION['role'] == 'seller'){
            $id = (int)$_SESSION['id'];
            $where[] = "o.seller_id='$id'";
        }
        $where[] = "(LOWER(o.payment_method) IN ('cod', 'cash on delivery', 'wallet', 'loyaltypoints', 'paid to admin') OR o.payment_status = 1)";
        $where[] = "o.date_added >= CURDATE()";
        $where[] = "o.date_added < CURDATE() + INTERVAL 1 DAY";
        $where_sql = " WHERE " . implode(' AND ', $where);
        $sql = "SELECT COUNT(o.id) as total FROM orders o $where_sql";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        $total = isset($res[0]['total']) ? (int)$res[0]['total'] : 0;
        return $total;
    }
    public function get_configurations(){
        $sql = "SELECT value FROM settings WHERE `variable`='system_timezone'";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            return json_decode($res[0]['value'],true);
        }else{
            return false;
        }
    }
    public function get_meal_availability_filter(){
        /* All products are returned to the app now; availability is decided
           client-side using get_meal_time_slots() + each product's available_time. */
        return '';
    }
    public function get_meal_time_slots(){
        $config = $this->get_configurations();
        $timezone = (!empty($config) && isset($config['system_timezone']) && !empty($config['system_timezone'])) ? $config['system_timezone'] : 'Asia/Kolkata';
        date_default_timezone_set($timezone);
        $meal_slots = array(
            'anytime'   => 0,
            'breakfast' => array('from_time' => '06:00', 'to_time' => '11:00'),
            'lunch'     => array('from_time' => '11:00', 'to_time' => '16:00'),
            'dinner'    => array('from_time' => '16:00', 'to_time' => '23:00')
        );
        $sql = "SELECT value FROM settings WHERE variable='meal_time_slots'";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            $saved = json_decode($res[0]['value'], true);
            if(is_array($saved)){
                if(isset($saved['anytime'])){
                    $meal_slots['anytime'] = (int)$saved['anytime'];
                }
                foreach(array('breakfast','lunch','dinner') as $meal){
                    if(isset($saved[$meal])){
                        foreach(array('from_time','to_time') as $field){
                            if(isset($saved[$meal][$field]) && $saved[$meal][$field] !== ''){
                                $meal_slots[$meal][$field] = $saved[$meal][$field];
                            }
                        }
                    }
                }
            }
        }
        return $meal_slots;
    }
    public function get_meal_availability_info($available_time){
        /* All timing logic lives on the server. Returns:
           available_now : boolean
           label         : display text for the app badge or null when always available */
        $meal_slots = $this->get_meal_time_slots();
        $current = date('H:i');
        $meals = array_filter(array_map('trim', explode(',', (string)$available_time)));
        if(empty($meals)){
            return array('available_now' => true, 'label' => null);
        }
        foreach($meals as $m){
            if(strcasecmp($m, 'anytime') == 0){
                return array('available_now' => true, 'label' => null);
            }
        }
        $specified = array();
        foreach(array('breakfast','lunch','dinner') as $meal){
            foreach($meals as $m){
                if(strcasecmp($m, $meal) == 0){
                    $specified[$meal] = array($meal_slots[$meal]['from_time'], $meal_slots[$meal]['to_time']);
                    break;
                }
            }
        }
        if(empty($specified)){
            return array('available_now' => true, 'label' => null);
        }
        foreach($specified as $range){
            if(strcmp($range[0], $current) <= 0 && strcmp($current, $range[1]) < 0){
                return array('available_now' => true, 'label' => 'Available '.$this->format_meal_window($range[0], $range[1]));
            }
        }
        $next = null;
        $next_min = PHP_INT_MAX;
        foreach($specified as $range){
            $min = $this->minutes_until_meal($current, $range[0]);
            if($min < $next_min){
                $next_min = $min;
                $next = $range;
            }
        }
        if($next !== null){
            return array('available_now' => false, 'label' => 'Available '.$this->format_meal_window($next[0], $next[1]));
        }
        return array('available_now' => false, 'label' => null);
    }
    public function minutes_until_meal($current, $from){
        $parts = explode(':', $current);
        $now_total = (int)$parts[0] * 60 + (int)$parts[1];
        $parts = explode(':', $from);
        $from_total = (int)$parts[0] * 60 + (int)$parts[1];
        $diff = $from_total - $now_total;
        if($diff <= 0){
            $diff += 1440;
        }
        return $diff;
    }
    public function format_meal_window($from, $to){
        $format = function($time){
            $parts = explode(':', $time);
            $h = (int)$parts[0];
            $m = (int)$parts[1];
            $suffix = $h >= 12 ? 'PM' : 'AM';
            $h12 = $h % 12;
            if($h12 == 0){ $h12 = 12; }
            return $h12.':'.str_pad($m, 2, '0', STR_PAD_LEFT).' '.$suffix;
        };
        return $format($from).' - '.$format($to);
    }
    public function get_balance($id){
        $sql = "SELECT balance FROM delivery_boys WHERE id=".$id;
        // echo $sql;
        // echo $sql;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            return !empty($res[0]['balance'])?$res[0]['balance']:0;
        }else{
            return false;
        }
    }
    public function get_bonus($id){
        $sql = "SELECT bonus FROM delivery_boys WHERE id=".$id;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            return !empty($res[0]['bonus'])?$res[0]['bonus']:0;
        }else{
            return false;
        }
    }
    public function get_wallet_balance($id){
        $sql = "SELECT balance FROM users WHERE id=".$id;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            return !empty($res[0]['balance'])?$res[0]['balance']:0;
        }else{
            return 0;
        }
    }
    public function update_wallet_balance($balance,$id){
        $data = array(
            'balance'=>$balance 
        );
        if($this->db->update('users',$data,'id='.$id))
            return true;
         else
            return false;
    }
    
    public function add_wallet_transaction($id,$type,$amount,$message='Used against Order Placement',$status = 1){
        $data = array(
            'user_id'=> $id,
            'type'=> $type,
            'amount'=> $amount,
            'message'=> $message,
            'status'=> $status
        );
        $this->db->insert('wallet_transactions',$data);
        return $this->db->getResult()[0];
    }
    
    public function get_loyalty_points($id){
        $sql = "SELECT earned_loyalty_points FROM users WHERE id=".$id;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            return !empty($res[0]['earned_loyalty_points'])?$res[0]['earned_loyalty_points']:0;
        }else{
            return 0;
        }
    }
    
    public function update_loyalty_points($redeem_loyalty_points,$idupdate_loyalty_points){
        
        $sql = "SELECT * FROM users WHERE id=".$id;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        
        $updated_balance_loyalty=($res[0]['balance_loyalty_points'])-($redeem_loyalty_points);
        $updated_redeem_loyalty=($res[0]['redeem_loyalty_points'])+($redeem_loyalty_points);
        $data = array(
            // 'balance_loyalty_points'=>$updated_balance_loyalty, 
            'redeem_loyalty_points'=>$updated_redeem_loyalty
        );
        
        // print_r($data);
        // exit;
        if($this->db->update('users',$data,'id='.$id))
            return true;
        else
            return false;
    }
    public function update_loyalty_points_after_insert($total,$redeem_loyalty_points,$user_id,$order_id){
        // print_r("ram");
        $sql = "SELECT * FROM loyalty_conversion where id=1"; 
        $this->db->sql($sql);
        $loyalty_conversion = $this->db->getResult(); 
        $loyalvalue=$loyalty_conversion[0]['loyalty_conversion'];
        
        
        $updateloyaltypoint=round(($total)/$loyalvalue);
        $sql = "SELECT * FROM users WHERE id=".$user_id;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        
        // print_r("ram");
        // print_r($res);
        // exit;
        
        $new=($res[0]['earned_loyalty_points'])+($updateloyaltypoint);
        $newupdated_balance_loyalty=($new)-($res[0]['redeem_loyalty_points']);
        
        
        $newredeem=($res[0]['redeem_loyalty_points'])+$redeem_loyalty_points;
        $new=($updateloyaltypoint)+($res[0]['earned_loyalty_points']);
        $bal=($new)-($newredeem);
        
        
        $data = array(
            'balance_loyalty_points'=>$bal, 
            'earned_loyalty_points'=>$new,
            'redeem_loyalty_points'=>$newredeem
        );
        if($redeem_loyalty_points =="" && $redeem_loyalty_points == 0){
            $msg=$res[0]['name']." Earned ".$updateloyaltypoint." Loyalty Points Against ORDER ID: ".$order_id;
        }else{
            $msg=$res[0]['name']." Earned ".$updateloyaltypoint." Loyalty Points and Redeem ".$redeem_loyalty_points." Against ORDER ID: ".$order_id;
        }
        $data1 = array(
            'user_id'=>$user_id, 
            'user_name'=>$res[0]['name'],
            'order_id'=>$order_id,
            'message'=>$msg,
            'Redeem_Loyalty_Points'=>$redeem_loyalty_points,
            'earned_loyalty_points'=>$updateloyaltypoint
        );
        $this->db->insert('Loyalty_Points_Transaction',$data1);
        $transupdate=$this->db->getResult()[0];
    
        if($this->db->update('users',$data,'id='.$user_id))
            return true;
        else
            return false;
        
    }
    public function update_order_item_status($order_item_ids,$order_id,$status){
        $order_item_ids = stripslashes($order_item_ids);
        if(!empty($order_item_ids)){
            $order_item_ids = json_decode($order_item_ids,1);
            
        }
        $order_item_ids = explode(',',$order_item_ids);
        $status[] = array( $status,date("d-m-Y h:i:sa") );
        $status = json_encode($status);
        $sql = "update order_items set status = '".$status."' WHERE id IN($order_item_ids)";
        echo $sql;
        return false;
    }
    
    public function validate_promo_code($user_id,$promo_code,$total,$seller_id){
        $seller_id = (int)$seller_id;
        $sql = "select * from promo_codes where promo_code='".$promo_code."' and FIND_IN_SET($seller_id, seller_ids)";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(empty($res)){
            $response['error'] = true;
            $response['message'] = "Invalid promo code.";
            return $response;
            exit();
        }
        if($res[0]['status']==0){
            $response['error'] = true;
            $response['message'] = "This promo code is either expired / invalid.";
            return $response;
            exit();
        }
        
        $sql = "select id from users where id='".$user_id."'";
        $this->db->sql($sql);
        $res_user = $this->db->getResult();
        if(empty($res_user)){
            $response['error'] = true;
            $response['message'] = "Invalid user data.";
            return $response;
            exit();
        }
        
        $start_date = $res[0]['start_date'];
        $end_date = $res[0]['end_date'];
        $date = date('Y-m-d h:i:s a');
        
        if($date<$start_date){
            $response['error'] = true;
            $response['message'] = "This promo code can't be used before ".date('d-m-Y',strtotime($start_date))."";
            return $response;
            exit();
        }
        if($date>$end_date){
            $response['error'] = true;
            $response['message'] = "This promo code can't be used after ".date('d-m-Y',strtotime($end_date))."";
            return $response;
            exit();
        }
        if($total<$res[0]['minimum_order_amount']){
            $response['error'] = true;
            $response['message'] = "This promo code is applicable only for order amount greater than or equal to ".$res[0]['minimum_order_amount']."";
            return $response;
            exit();
    
        }
        //check how many users have used this promo code and no of users used this promo code crossed max users or not
        $sql = "select id from orders where promo_code='".$promo_code."' GROUP BY user_id";
        $this->db->sql($sql);
        $res_order = $this->db->numRows();
        
        if($res_order>=$res[0]['no_of_users']){
            $response['error'] = true;
            $response['message'] = "This promo code is applicable only for first ".$res[0]['no_of_users']." users.";
            return $response;
            exit();
    
        }
        //check how many times user have used this promo code and count crossed max limit or not
        if($res[0]['repeat_usage']==1){
            $sql = "select id from orders where user_id=".$user_id." and promo_code='".$promo_code."'";
            $this->db->sql($sql);
            $total_usage = $this->db->numRows();
            if($total_usage>=$res[0]['no_of_repeat_usage']){
                $response['error'] = true;
                $response['message'] = "This promo code is applicable only for ".$res[0]['no_of_repeat_usage']." times.";
                return $response;
                exit();
            }
    
    
        }
        //check if repeat usage is not allowed and user have already used this promo code 
        if($res[0]['repeat_usage']==0){
            $sql = "select id from orders where user_id=".$user_id." and promo_code='".$promo_code."'";
            $this->db->sql($sql);
            $total_usage = $this->db->numRows();
            if($total_usage>=1){
                $response['error'] = true;
                $response['message'] = "This promo code is applicable only for 1 time.";
                return $response;
                exit();
            }
    
    
        }
        if($res[0]['discount_type']=='percentage'){
            $percentage = $res[0]['discount'];
            $discount = $total/100*$percentage;
            if($discount>$res[0]['max_discount_amount']){
                $discount=$res[0]['max_discount_amount'];
            }
        }else{
            $discount=$res[0]['discount'];
        }
        $discounted_amount = $total - $discount;
        $response['error'] = false;
        $response['message'] = "promo code applied successfully.";
        $response['promo_code'] = $promo_code;
        $response['promo_code_message'] = $res[0]['message'];
        $response['total'] = $total;
        $response['discount'] = "$discount";
        $response['discounted_amount'] = "$discounted_amount";
        return $response;
        exit();
    }
    public function get_settings($variable,$is_json = false){
        if($variable=='logo' || $variable=='Logo'){
            $sql = "select value from `settings` where variable='Logo' OR variable='logo'";
        }else{
            $sql = "SELECT value FROM `settings` WHERE `variable`='$variable'";
        }
        
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res) && isset($res[0]['value'])){
            if($is_json)
                return json_decode($res[0]['value'],true);
            else
                return $res[0]['value'];
        }else{
            return false;
        }
    }
    
    /* send email notification for the order received */
    
     public function send_order_confirmation($order_id){
         
           $sql="SELECT oi.*,oi.id AS order_item_id,v.product_id,v.type, v.measurement,v.measurement_unit_id,v.stock_unit_id,o.*,o.total as order_total,o.wallet_balance,oi.active_status as oi_active_status,u.email,u.name as uname,u.country_code,o.status as order_status,p.name as pname,p.hsn as hsn ,oi.sgst as sgstp,oi.cgst as cgstp,oi.igst as igstp,(SELECT short_code FROM unit un where un.id=v.measurement_unit_id)as mesurement_unit_name 
                FROM `order_items` oi
                JOIN users u ON u.id=oi.user_id
                JOIN product_variant v ON oi.product_variant_id=v.id
                JOIN products p ON p.id=v.product_id
                JOIN orders o ON o.id=oi.order_id
            WHERE o.id=".$order_id;
            $this->db->sql($sql);
            $res= $this->db->getResult();
			
			$to = $res[0]['email'];
			$mobile = $res[0]['mobile'];
			$country_code = $res[0]['country_code'];
            $usersTimezone = new DateTimeZone('Asia/Kolkata');
            $l10nDate = new DateTime($res[0]['date_added']);
            $l10nDate->setTimeZone($usersTimezone);
            $order_date= $l10nDate->format('Y-m-d h:i A');
			$subject = "Order received successfully";
			$message = "<div style='justify-content: left;text-align: left;'><div class='card' style='display: inline-block; flex-direction: column; justify-content: left; align-items: left; padding: 40px; position: absolute; width: 596.92px;left: 422px; top: 40px; background: #FFFFFF; box-shadow: 0px 8px 24px rgba(0, 0, 0, 0.08); border-radius: 8px;'>"; 
			$message .= "<p><h4>Hi ".ucwords($res[0]['uname']).",</h4>&nbsp;&nbsp;&nbsp; We have received your order successfully.</p>";
			$message .= "<p><b>Order Summary</b> <table><tr><th>Order ID :</th><td> #".$order_id."</td></tr><tr><th>Order Date :</th><td> ".$res[0]['date_added']."</td></tr><tr><th>Order Total :</th><td> ".$res[0]['final_total']."</td></tr></table></p>";
		
			$message .="<div style=''> <table style='width: -webkit-fill-available;'><thead><th>Items</th><th>Qty</th><th style='text-align:right'>Amount</th></thead><tbody>";
			for($i=0;$i<count($res);$i++){
				$product_id = $res[$i]['product_id'];
				// $unit = (float) filter_var( $res[$i][2], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION ) ; // float(55.35) 
				$measurement = $res[$i]['measurement'];
				$product_variant_id = $res[$i]['id'];
				// echo $product_variant_id;
				$measurement_unit_id = $res[$i]['measurement_unit_id'];
				$stock_unit_id = $res[$i]['stock_unit_id'];
				$price = $res[$i]['price'];
				$discounted_price = $res[$i]['discounted_price'];
				// $seller_id = $res[$i]['seller_id'];
				$type = $res[$i]['type'];
			
				$quantity = $res[$i]['quantity'];
				// print_r($res[0]['price']);
				$price = $res[$i]['discounted_price']==0?$res[$i]['price']:$res[$i]['discounted_price'];
				$message .= "<tr><td>".$res[$i]['pname']."</td><td>".$quantity."</td><td style='text-align:right'>".$price*$quantity."</td></tr>";
			}
			$message .= "<tr><td>&nbsp;</td><td style='text-align:right'><b>Total Amount : </b></td><td style='text-align:right'>".$res[0]['total']." </td></tr><tr><td>&nbsp;</td><td style='text-align:right'><b>Delivery Charge : </b></td><td style='text-align:right'>".$res[0]['delivery_charge']." </td></tr><tr><td>&nbsp;</td><td style='text-align:right'><b>Tax Amount : </b></td><td style='text-align:right'>".$res[0]['tax_amount']." </td></tr><tr><td>&nbsp;</td><td style='text-align:right'><b>Discount : </b></td><td style='text-align:right'>".$res[0]['discount']." </td></tr><tr><td>&nbsp;</td><td style='text-align:right'><b>Wallet Used : </b></td><td style='text-align:right'>".$res[0]['wallet_balance']." </td></tr><tr><td>&nbsp;</td><td style='text-align:right'><b>Final Total :</b></td><td style='text-align:right'>".$res[0]['final_total']."</td></tr>";
			$message .="</tbody></table></div><br>";
			$message .= "<br>Payment Method : ".$res[0]['payment_method'];
			$message .= "<br><br>Thank you for placing an order with us!<br><br>You will receive future updates on your order via Email!</div></div>";
		
			send_email($to,$subject,$message);
			
     }
     
        public function send_notification_to_user($uid, $title, $message, $type = 'order', $order_id = 0) {
        $push = new Push($title, $message, null, $type, $order_id);
        $mPushNotification = $push->getPush();
        $sql = "SELECT fcm_id FROM users WHERE id = '" . (int)$uid . "'";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        $token = array();
        if (!empty($res)) {
            foreach ($res as $row) {
                if (!empty($row['fcm_id'])) {
                    $token[] = $row['fcm_id'];
                }
            }
        }
        if (!empty($token)) {
            $firebase = new Firebase();
            $firebase->send($token, $mPushNotification);
        }
    }
    public function send_order_update_notification($uid,$title,$message,$type){
        if($_SERVER['REQUEST_METHOD']=='POST'){
        //hecking the required params 
            //creating a new push
            /*dynamically getting the domain of the app*/
            $url  = isset($_SERVER['HTTPS']) ? 'https://' : 'http://';
            $url .= $_SERVER['SERVER_NAME'];
            $url .= $_SERVER['REQUEST_URI'];
            $server_url = dirname($url).'/';
            
            $push = null;
            //first check if the push has an image with it
                //if the push don't have an image give null in place of image
                $push = new Push(
                    $title,
                    $message,
                    null,
                    $type,
                    null
                );
            //getting the push from push object
            $mPushNotification = $push->getPush();
            
            //getting the token from database object
            $sql="SELECT fcm_id FROM users WHERE id = '".$uid."'";
            $this->db->sql($sql); 
            $res=$this->db->getResult();
            $token = array(); 
            foreach($res as $row){
                if(!empty($row['fcm_id'])){
                    array_push($token, $row['fcm_id']);
                }
            }
            
            //creating firebase class object 
            $firebase = new Firebase(); 
    
            //sending push notification and displaying result 
            $firebase->send($token, $mPushNotification);
            $response['error']=false;
            $response['message']="Successfully Send";
        }else{
            $response['error']=true;
            $response['message']='Invalid request';
        }
        // echo str_replace("\\/","/",json_encode($response['message']));
        // echo(json_encode($response));
    }
    
     public function send_new_order_notification($title,$message,$type,$store_id='0'){
        if($_SERVER['REQUEST_METHOD']=='POST'){
        //hecking the required params 
            //creating a new push
            /*dynamically getting the domain of the app*/
            $url  = isset($_SERVER['HTTPS']) ? 'https://' : 'http://';
            $url .= $_SERVER['SERVER_NAME'];
            $url .= $_SERVER['REQUEST_URI'];
            $server_url = dirname($url).'/';
            
            $push = null;
            //first check if the push has an image with it
                //if the push don't have an image give null in place of image
                $push = new Push(
                    $title,
                    $message,
                    null,
                    $type,
                    null
                );
            //getting the push from push object
            $mPushNotification = $push->getPush();
            
            //getting the token from database object
            if($store_id=='0'){
                $sql="SELECT fcm_id FROM admin";
            }else{
                $sql="SELECT fcm_id FROM stores WHERE id=".$store_id;
            }
            
            $this->db->sql($sql); 
            $res=$this->db->getResult();
            $token = array(); 
            foreach($res as $row){
                if(!empty($row['fcm_id'])){
                    array_push($token, $row['fcm_id']);
                }
                
            }
            
            //creating firebase class object 
            $firebase = new Firebase(); 
    
            //sending push notification and displaying result 
            $firebase->send($token, $mPushNotification);
            $response['error']=false;
            $response['message']="Successfully Send";
        }else{
            $response['error']=true;
            $response['message']='Invalid request';
        }
        // echo str_replace("\\/","/",json_encode($response['message']));
        // echo(json_encode($response));
    }
    
    public function send_notification_to_delivery_boy($delivery_boy_id,$title,$message,$type,$order_id,$order_type='food',$custom_data=array()){
        // Delivery boy does not need to receive delivered, completed, or commission notifications
        if (stripos($title, 'delivered') !== false || stripos($title, 'completed') !== false || stripos($title, 'commission') !== false) {
            return false;
        }
        if(isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD']=='POST'){
        //hecking the required params 
            //creating a new push
            /*dynamically getting the domain of the app*/
            $url  = isset($_SERVER['HTTPS']) ? 'https://' : 'http://';
            $url .= $_SERVER['SERVER_NAME'];
            $url .= $_SERVER['REQUEST_URI'];
            $server_url = dirname($url).'/';
            
            $push = null;
            //echo $order_id;
            //first check if the push has an image with it
            //if the push don't have an image give null in place of image
                $push = new Push(
                    $title,
                    $message,
                    null,
                    $type,
                    $order_id,
                    $order_type
                );
            //getting the push from push object
            $m_push_notification = $push->getPush();
            
            //getting the token from database object
                if ($delivery_boy_id == 0) {
                $order_zone_id = 0;
                if ($order_type == 'parcel') {
                    $this->db->sql("SELECT zone_id FROM parcel_requests WHERE id = '$order_id'");
                } else {
                    $this->db->sql("SELECT zone_id FROM orders WHERE id = '$order_id'");
                }
                $res_zone = $this->db->getResult();
                if (!empty($res_zone) && isset($res_zone[0]['zone_id'])) {
                    $order_zone_id = (int)$res_zone[0]['zone_id'];
                }

                $sql="SELECT fcm_id FROM delivery_boys WHERE active_status = 'true'";
                if ($order_zone_id > 0) {
                    $sql .= " AND (zone_id = 0 OR zone_id IS NULL OR zone_id = '$order_zone_id')";
                }
                
                // Broadcast only to delivery boys whose assigned service covers this order type
                if ($this->delivery_boy_has_service_type()) {
                    $sql .= " AND (FIND_IN_SET('".$order_type."', service_type) > 0 OR service_type = 'both' OR service_type LIKE '%".$order_type."%')";
                }
            } else {
                $sql="SELECT fcm_id FROM delivery_boys WHERE id = '".$delivery_boy_id."' AND active_status = 'true'";
            }
            $this->db->sql($sql); 
            $res=$this->db->getResult();
            $token = array(); 
            foreach($res as $row){
                if(!empty($row['fcm_id'])){
                    array_push($token, $row['fcm_id']);
                }
            }
            
            //creating firebase class object 
            $firebase = new Firebase(); 
    
            //sending push notification and displaying result 
            $firebase->send($token, $m_push_notification);
            $response['error']=false;
            $response['message'] = "Successfully Send";
            //print_r(json_encode($response));
        }else{
            $response['error']=true;
            $response['message']='Invalid request';
           // print_r(json_encode($response));
        }
    }
    
    private function delivery_boy_has_service_type(){
        $sql = "SELECT COUNT(*) as c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'delivery_boys' AND COLUMN_NAME = 'service_type'";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        return (!empty($res) && isset($res[0]['c']) && $res[0]['c'] > 0);
    }

    /**
     * Run the two-stage dispatch for a single order.
     *
     * Stage '':        order is unassigned and no notification has gone out yet.
     *                  Phase-1 notifies only online boys whose live location is
     *                  within 4 km of the pickup point and who belong to the
     *                  order's zone, then stamps dispatch_stage='phase1' so the
     *                  60 second wait starts. The claim is a guarded UPDATE so
     *                  exactly one caller ever runs Phase-1.
     * Stage 'phase1':  once 60 seconds pass without an acceptance the same job
     *                  is promoted to Phase-2 and broadcast to every online boy
     *                  across the service area (first to accept keeps it).
     * Stage 'phase2'/assigned: nothing left to do.
     *
     * Expected $title/$message can be omitted; sensible defaults are built from
     * the order type so every call site speaks the same copy.
     */
    public function dispatch_new_order($order_type, $order_id, $title = '', $message = ''){
        $order_type = ($order_type === 'parcel') ? 'parcel' : 'food';
        $order_id = (int)$order_id;
        $result = array('type' => $order_type, 'stage' => '', 'notified' => 0);
        if ($order_id <= 0) {
            return $result;
        }

        $row = $this->get_dispatch_context($order_type, $order_id);
        if ($row === null || (int)$row['delivery_boy_id'] !== 0) {
            return $result;
        }

        $stage = $row['dispatch_stage'];
        if ($stage === 'phase2' || ($stage !== 'phase1' && !$this->claim_dispatch_phase1($order_type, $order_id))) {
            return $result;
        }

        if ($stage === 'phase1') {
            $result['stage'] = 'phase1';
            if ($this->promote_dispatch_to_phase2($order_type, $order_id)) {
                $result['stage'] = 'phase2';
                $this->broadcast_dispatch_push($order_type, $order_id, $title, $message);
            }
            return $result;
        }

        // Claimed '' -> 'phase1'. Fresh row data is refetched because the claim
        // happened after get_dispatch_context() read the stage.
        $row = $this->get_dispatch_context($order_type, $order_id);
        $count = ($row !== null) ? $this->dispatch_phase1_nearby($order_type, $order_id, $row, $title, $message) : 0;
        $result['stage'] = 'phase1';
        $result['notified'] = (int)$count;
        return $result;
    }

    /**
     * Escalates a Phase-1 order to Phase-2 when its 60 second window has run
     * out without an acceptance. Idempotent: the guarded UPDATE returns 1 for
     * exactly one caller, which is the only caller that broadcasts. Cheap
     * enough to call from cron (dispatch-worker.php) and from new-order list
     * fetches so escalation is never starved of a scheduler.
     */
    public function escalate_due_dispatch($order_type, $order_id){
        $order_type = ($order_type === 'parcel') ? 'parcel' : 'food';
        $order_id = (int)$order_id;
        if ($order_id <= 0) {
            return false;
        }
        if ($this->promote_dispatch_to_phase2($order_type, $order_id)) {
            $this->broadcast_dispatch_push($order_type, $order_id, '', '');
            return true;
        }
        return false;
    }

    private function get_dispatch_context($order_type, $order_id){
        if ($order_type === 'parcel') {
            $sql = "SELECT delivery_boy_id, zone_id, dispatch_stage, dispatch_phase1_at,
                           pickup_lat AS p_lat, pickup_lng AS p_lng
                    FROM parcel_requests WHERE id = '$order_id' LIMIT 1";
        } else {
            $sql = "SELECT o.delivery_boy_id, o.zone_id, o.dispatch_stage, o.dispatch_phase1_at,
                           o.latitude AS o_lat, o.longitude AS o_lng,
                           s.latitude AS s_lat, s.longitude AS s_lng
                    FROM orders o LEFT JOIN seller s ON s.id = o.seller_id
                    WHERE o.id = '$order_id' LIMIT 1";
        }
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if (empty($res) || empty($res[0])) {
            return null;
        }
        $row = $res[0];

        if ($order_type === 'parcel') {
            $row['pickup_lat'] = $row['p_lat'];
            $row['pickup_lng'] = $row['p_lng'];
        } else {
            $s_lat = $row['s_lat'];
            $s_lng = $row['s_lng'];
            $o_lat = $row['o_lat'];
            $o_lng = $row['o_lng'];
            $row['pickup_lat'] = (is_numeric($s_lat) && is_numeric($s_lng)) ? $s_lat : $o_lat;
            $row['pickup_lng'] = (is_numeric($s_lat) && is_numeric($s_lng)) ? $s_lng : $o_lng;
        }
        return $row;
    }

    private function claim_dispatch_phase1($order_type, $order_id){
        $status_guard = ($order_type === 'parcel')
            ? "status IN ('pending','accepted')"
            : "active_status = 'processed'";
        $table = ($order_type === 'parcel') ? 'parcel_requests' : 'orders';
        // Phase-1 timestamp comes from MySQL's own clock (NOW()) so the stored
        // value and the Phase-2 "NOW() - INTERVAL 60 SECOND" check share one
        // timebase. affected_rows from update() is reliable here; ROW_COUNT()
        // cannot be used because crud.php's sql() issues "SET NAMES utf8"
        // before every statement, which resets it.
        $this->db->sql("SELECT NOW() AS db_now");
        $r = $this->db->getResult();
        $db_now = (!empty($r) && isset($r[0]['db_now'])) ? $r[0]['db_now'] : date('Y-m-d H:i:s');
        $this->db->update(
            $table,
            array('dispatch_stage' => 'phase1', 'dispatch_phase1_at' => $db_now),
            "id = '$order_id' AND delivery_boy_id = '0'
             AND (dispatch_stage = '' OR dispatch_stage IS NULL)
             AND " . $status_guard
        );
        $aff = $this->db->getResult();
        return (!empty($aff) && (int)$aff[0] === 1);
    }

    private function promote_dispatch_to_phase2($order_type, $order_id){
        $status_guard = ($order_type === 'parcel')
            ? "status IN ('pending','accepted')"
            : "active_status = 'processed'";
        $wait = (int)self::DISPATCH_PHASE1_WAIT_SECONDS;
        $this->db->update(
            ($order_type === 'parcel') ? 'parcel_requests' : 'orders',
            array('dispatch_stage' => 'phase2'),
            "id = '$order_id' AND delivery_boy_id = '0' AND dispatch_stage = 'phase1'
             AND dispatch_phase1_at IS NOT NULL
             AND dispatch_phase1_at <= NOW() - INTERVAL $wait SECOND AND " . $status_guard
        );
        $r = $this->db->getResult();
        return (!empty($r) && (int)$r[0] === 1);
    }

    /**
     * Phase-1 target push: online boys in the order's zone whose live location
     * is within 4 km of the pickup point. Boys with no coordinates are never
     * reached because their distance is unknown - they are still online so
     * they naturally surface again in the Phase-2 broadcast.
     */
   private function dispatch_phase1_nearby($order_type, $order_id, $row, $title, $message){
        $pickup_lat = isset($row['pickup_lat']) ? $row['pickup_lat'] : '';
        $pickup_lng = isset($row['pickup_lng']) ? $row['pickup_lng'] : '';
        if (!is_numeric($pickup_lat) || !is_numeric($pickup_lng)) {
            return 0;
        }
        $order_zone = (int)$row['zone_id'];

        $sql = "SELECT id, fcm_id, latitude, longitude FROM delivery_boys
                WHERE active_status = 'true'
                  AND fcm_id IS NOT NULL AND fcm_id != ''
                  AND latitude IS NOT NULL AND longitude IS NOT NULL";
        if ($order_zone > 0) {
            $sql .= " AND (zone_id IS NULL OR zone_id = '' OR zone_id = '0' OR zone_id = '$order_zone')";
        }
        if ($this->delivery_boy_has_service_type()) {
            $sql .= " AND (FIND_IN_SET('" . $order_type . "', service_type) > 0 OR service_type = 'both' OR service_type LIKE '%" . $order_type . "%')";
        }
        $this->db->sql($sql);
        $boys = $this->db->getResult();

        $ids = array();
        $tokens = array();
        $radius = (float)self::DISPATCH_PHASE1_RADIUS_KM;
        foreach ($boys as $boy) {
            $distance = $this->GetDeliveryDistance(
                (float)$boy['latitude'], (float)$pickup_lat,
                (float)$boy['longitude'], (float)$pickup_lng
            );
            if ($distance <= $radius) {
                $ids[] = $boy['id'];
                $tokens[] = $boy['fcm_id'];
            }
        }

        if (empty($tokens)) {
            return 0;
        }

        $copy = $this->dispatch_copy($order_type, $order_id, $title, $message);
        $this->push_to_delivery_boy_tokens($tokens, $copy['title'], $copy['message'], 'delivery_boys', $order_id, $order_type);
        $store_type = ($order_type === 'parcel') ? 'parcel' : 'order_status';
        foreach ($ids as $boy_id) {
            $this->store_delivery_boy_notification($boy_id, $order_id, $copy['title'], $copy['message'], $store_type);
        }
        return count($ids);
    }

    private function broadcast_dispatch_push($order_type, $order_id, $title, $message){
        $copy = $this->dispatch_copy($order_type, $order_id, $title, $message);
        $this->send_notification_to_delivery_boy(0, $copy['title'], $copy['message'], 'delivery_boys', $order_id, $order_type);
        $store_type = ($order_type === 'parcel') ? 'parcel' : 'order_status';
        $this->store_delivery_boy_notification(0, $order_id, $copy['title'], $copy['message'], $store_type);
    }

    private function dispatch_copy($order_type, $order_id, $title, $message){
        if ($order_type === 'parcel') {
            $default_title = 'New Parcel Order';
            $default_message = 'New parcel delivery request #' . $order_id . ' is ready. Open the app to view the details.';
        } else {
            $default_title = 'New Order Ready for Delivery';
            $default_message = 'Hello, A new order (ID : #' . $order_id . ') is ready for delivery. Please check your app to accept it.';
        }
        return array(
            'title' => ($title !== '') ? $title : $default_title,
            'message' => ($message !== '') ? $message : $default_message
        );
    }

    private function push_to_delivery_boy_tokens($tokens, $title, $message, $type, $order_id = 0, $order_type = 'food'){
        $push = new Push(
            $title,
            $message,
            null,
            $type,
            $order_id,
            $order_type
        );
        $m_push_notification = $push->getPush();
        $firebase = new Firebase();
        $firebase->send($tokens, $m_push_notification);
    }

    public function get_promo_details($promo_code){
        $sql = "SELECT * FROM `promo_codes` WHERE `promo_code`='$promo_code'";
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res)){
            return $res;
        }else{
            return false;
        }
    }
    
    public function store_return_request($user_id,$order_id,$order_item_id,$reason=''){
        
        $sql = "select product_variant_id from order_items where id=".$order_item_id;
        $this->db->sql($sql);
        $res=$this->db->getResult();
        $pv_id = $res[0]['product_variant_id'];
        $sql = "select product_id from product_variant where id=".$pv_id;
        $this->db->sql($sql);
        $res=$this->db->getResult();

        $data = array(
            'user_id'=> $user_id,
            'order_id'=> $order_id,
            'order_item_id'=> $order_item_id,
            'product_id'=> $res[0]['product_id'],
            'product_variant_id'=> $pv_id,
            
        );
         //return $reason;
        $this->db->insert('return_requests',$data);
        return $this->db->getResult()[0];
    }
    
    public function send_notification_to_seller($seller_id,$title,$message,$type,$order_id=0,$order_type='food'){
        // Seller does not need to receive completed or delivered notifications
        if (stripos($title, 'completed') !== false || stripos($title, 'delivered') !== false) {
            return false;
        }
        if($_SERVER['REQUEST_METHOD']=='POST'){
        //hecking the required params 
            //creating a new push
            /*dynamically getting the domain of the app*/
            $url  = isset($_SERVER['HTTPS']) ? 'https://' : 'http://';
            $url .= $_SERVER['SERVER_NAME'];
            $url .= $_SERVER['REQUEST_URI'];
            $server_url = dirname($url).'/';
            
            $push = null;
            //echo $order_id;
            //first check if the push has an image with it
            //if the push don't have an image give null in place of image
                $push = new Push(
                    $title,
                    $message,
                    null,
                    $type,
                    $order_id,
                    $order_type
                );
            //getting the push from push object
            $m_push_notification = $push->getPush();
            
            //getting the token from database object
                $sql="SELECT fcm_id FROM seller WHERE id = '".$seller_id."' AND status = '1'";
            
            $this->db->sql($sql); 
            $res=$this->db->getResult();
            $token = array(); 
            foreach($res as $row){
                if(!empty($row['fcm_id'])){
                    array_push($token, $row['fcm_id']);
                }
            }
            
            //creating firebase class object 
            $firebase = new Firebase(); 
    
            //sending push notification and displaying result 
            $firebase->send($token, $m_push_notification);
            $response['error']=false;
            $response['message'] = "Successfully Send";
            //print_r(json_encode($response));
        }else{
            $response['error']=true;
            $response['message']='Invalid request';
           // print_r(json_encode($response));
        }
    }

    public function get_role($id){
        $sql = "SELECT role FROM admin WHERE id=".$id;
        // echo $sql;
        $this->db->sql($sql);
        $res = $this->db->getResult();
        if(!empty($res) && isset($res[0]['role'])){
            return $res[0]['role'];
        }else{
            return 0;
        }
    }
    
   
public function get_permissions($id){
    if (isset($_SESSION['role']) && $_SESSION['role'] == 'seller') {
        $sql = "SELECT permissions FROM admin WHERE id=30";
    } else {
        $id = (int) $id;
        $sql = "SELECT permissions FROM admin WHERE id=".$id;
    }

    $this->db->sql($sql);
    $res = $this->db->getResult();

    if (empty($res) || !isset($res[0]['permissions'])) {
        return 0;
    }

    $permissions = json_decode($res[0]['permissions'], true);

    if (!is_array($permissions)) {
        return 0;
    }

    // Missing zone permissions must remain denied by default.
    $zoneDefaults = [
        'create' => 0,
        'read'   => 0,
        'update' => 0,
        'delete' => 0
    ];

    if (!isset($permissions['zones']) || !is_array($permissions['zones'])) {
        $permissions['zones'] = [];
    }

    $permissions['zones'] = array_merge(
        $zoneDefaults,
        $permissions['zones']
    );

    return $permissions;
}

    
    public function add_delivery_boy_commission($id,$type,$amount,$message,$status = "SUCCESS"){
        $balance=$this->get_balance($id);
        $data = array(
            'delivery_boy_id'=> $id,
            'type'=> $type,
            'opening_balance'=>$balance,
            'closing_balance'=>$balance+$amount,
            'amount'=> $amount,
            'message'=> $message,
            'status'=> $status
        );
        $this->db->insert('fund_transfers',$data);
        return $this->db->getResult()[0];
    }
    
    public function store_delivery_boy_notification($delivery_boy_id,$order_id,$title,$message,$type){
              if ($delivery_boy_id == 0) {
                $order_zone_id = 0;
                if ($type == 'parcel') {
                    $this->db->sql("SELECT zone_id FROM parcel_requests WHERE id = '$order_id'");
                } else {
                    $this->db->sql("SELECT zone_id FROM orders WHERE id = '$order_id'");
                }
                $res_zone = $this->db->getResult();
                if (!empty($res_zone) && isset($res_zone[0]['zone_id'])) {
                    $order_zone_id = (int)$res_zone[0]['zone_id'];
                }

            $sql = "SELECT id FROM delivery_boys WHERE active_status = 'true'";
            if ($order_zone_id > 0) {
                $sql .= " AND (zone_id = 0 OR zone_id IS NULL OR zone_id = '$order_zone_id')";
            }
            if ($this->delivery_boy_has_service_type()) {
                $sql .= " AND (FIND_IN_SET('".$type."', service_type) > 0 OR service_type = 'both' OR service_type LIKE '%".$type."%')";
            }
            
            $this->db->sql($sql);
            $res = $this->db->getResult();
            foreach ($res as $row) {
                $data = array(
                    'delivery_boy_id'=> $row['id'],
                    'order_id'=> $order_id,
                    'title'=> $title,
                    'message'=> $message,
                    'type'=> $type
                );
                $this->db->insert('delivery_boy_notifications',$data);
            }
            return true;
        } else {

        $data = array(
            'delivery_boy_id'=> $delivery_boy_id,
            'order_id'=> $order_id,
            'title'=> $title,
            'message'=> $message,
            'type'=> $type
        );
        $this->db->insert('delivery_boy_notifications',$data);
        return $this->db->getResult()[0];
        }
    }
    
    public function generateEAN()
    {
        $date = new DateTime();
        $time = $date->getTimestamp();
    
        $code = '20' . str_pad($time, 10, '0');
        $weightflag = true;
        $sum = 0;
    
        for ($i = strlen($code) - 1; $i >= 0; $i--) {
            $sum += (int)$code[$i] * ($weightflag ? 3 : 1);
            $weightflag = !$weightflag;
        }
        $code .= (10 - ($sum % 10)) % 10;
        return $code;
    }
   
    function GetDeliveryDistance($lat1, $lat2, $long1, $long2)
    {
        
        
        //  $settings=$this->get_configurations();
        // // $url = "https://maps.googleapis.com/maps/api/distancematrix/json?origins=".$lat1.",".$long1."&destinations=".$lat2.",".$long2."&mode=driving&language=en&sensor=false&key=AIzaSyBRWiTFuf7Tr1mD2mGUBxqworfOuXVwYe0";
        // $url = "https://maps.googleapis.com/maps/api/distancematrix/json?units=imperial&origins=".$lat1.",".$long1."&destinations=".$lat2.",".$long2."&key=".$settings['store_map_api'];
        // $ch = curl_init();
        // curl_setopt($ch, CURLOPT_URL, $url);
        // curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        // curl_setopt($ch, CURLOPT_PROXYPORT, 3128);
        // curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        // curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);
        // $response = curl_exec($ch);
        // curl_close($ch);
        // $response_a = json_decode($response, true);
        
        // // $dist = $response_a['rows'][0]['elements'][0]['distance']['value'];
        
        // if (
        //     isset($response_a['rows'][0]['elements'][0]['distance']['value'])
        // ) {
        //     $dist = $response_a['rows'][0]['elements'][0]['distance']['value'];
        // } else {
        //     $dist = 0;
        // }
        // $k_dist =  $dist/1000;
        
        
        $earthRadius = 6371; // in KM

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($long2 - $long1);
    
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
    
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    
        $dist = $earthRadius * $c;
        
        return $dist;
    }

    /**
     * Driving distance in km between two coordinate pairs, used for parcel
     * billing. GetDeliveryDistance() is a straight line, which understates the
     * real journey whenever a river, rail line or wall sits between the two
     * points, so parcels are priced on the routed distance instead.
     *
     * Tries the Routes API v2 first because the legacy Distance Matrix API is
     * deprecated, then falls back to Distance Matrix, and finally to the
     * straight-line figure so a Google outage can never block a parcel booking.
     *
     * Returns array('km' => float, 'source' => 'routes'|'matrix'|'fallback').
     * 'source' exists so the fallback rate can be audited rather than failing
     * silently.
     */
    public function get_road_distance_km($lat1, $lng1, $lat2, $lng2)
    {
        $straight = (float)$this->GetDeliveryDistance($lat1, $lat2, $lng1, $lng2);

        if (!is_numeric($lat1) || !is_numeric($lng1) || !is_numeric($lat2) || !is_numeric($lng2)) {
            return array('km' => round($straight, 2), 'source' => 'fallback');
        }

        $api_key = $this->get_google_maps_api_key();
        if ($api_key === false) {
            return array('km' => round($straight, 2), 'source' => 'fallback');
        }

        // Routes API v2 - the currently supported routing endpoint
        $body = array(
            'origin' => array('location' => array('latLng' => array(
                'latitude' => (float)$lat1, 'longitude' => (float)$lng1))),
            'destination' => array('location' => array('latLng' => array(
                'latitude' => (float)$lat2, 'longitude' => (float)$lng2))),
            'travelMode' => 'DRIVE',
            // Deliberately not TRAFFIC_AWARE: billing on live traffic would make
            // the same trip cost a different amount depending on the time of
            // day, which customers would dispute. This is the typical driving
            // distance, which is also what Google Maps shows by default.
            'routingPreference' => 'TRAFFIC_UNAWARE'
        );
        $res = $this->http_post_json(
            'https://routes.googleapis.com/directions/v2:computeRoutes',
            $body,
            array('X-Goog-Api-Key: ' . $api_key, 'X-Goog-FieldMask: routes.distanceMeters')
        );
        $km = $this->parse_routes_distance_km($res);
        if ($km !== false) {
            return array('km' => round($km, 2), 'source' => 'routes');
        }

        // legacy Distance Matrix, kept for keys that still have it enabled
        $url = 'https://maps.googleapis.com/maps/api/distancematrix/json'
            . '?origins=' . rawurlencode($lat1 . ',' . $lng1)
            . '&destinations=' . rawurlencode($lat2 . ',' . $lng2)
            . '&mode=driving&units=metric&key=' . rawurlencode($api_key);
        $km = $this->parse_matrix_distance_km($this->http_get_json($url));
        if ($km !== false) {
            return array('km' => round($km, 2), 'source' => 'matrix');
        }

        return array('km' => round($straight, 2), 'source' => 'fallback');
    }

    /**
     * Pure tariff arithmetic for an in-person food delivery, with no Maps call.
     *
     * The tariff in delivery_method.in_persion_data is a flat amount covering the
     * first first_km kilometres, plus rest_km_amount for every kilometre past
     * that. The excess is NOT rounded up to whole kilometres: a 2.46 km trip is
     * billed on 2.46 km, so the figure the customer is shown is the figure they
     * are charged for. The previous ceil() inflated short trips - a 1.34 km
     * straight line was reported as 2Km and billed as 2.
     *
     * Split out from get_food_delivery_charge() and kept free of any API call so
     * the money can be exercised without a network round trip.
     */
    public function food_delivery_tariff_charge($km, $in_persion_data)
    {
        $tariff = is_string($in_persion_data) ? json_decode($in_persion_data, true) : $in_persion_data;
        if (!is_array($tariff)) {
            $tariff = array();
        }
        $first_km     = isset($tariff['first_km']) ? (float)$tariff['first_km'] : 0;
        $first_amount = isset($tariff['first_km_amount']) ? (float)$tariff['first_km_amount'] : 0;
        $rest_per_km  = isset($tariff['rest_km_amount']) ? (float)$tariff['rest_km_amount'] : 0;

        $excess = ((float)$km) - $first_km;
        if ($excess < 0) {
            $excess = 0;
        }

        return round($first_amount + ($excess * $rest_per_km), 2);
    }

    /**
     * Platform and convenience fees for a zone, falling back to the global
     * settings when the zone has not overridden them.
     *
     * Both zone columns are nullable, and NULL means "inherit", so a zone that
     * an admin has not touched keeps charging the global amount. That is what
     * makes this safe to roll out: every existing zone behaves identically
     * until a fee is actually entered for it.
     *
     * A zone_id of 0, NULL or '' means the order could not be attributed to a
     * zone, which also falls back to the global fees rather than charging
     * nothing.
     *
     * Returns array(
     *   'platform_fee'    => float, in rupees,
     *   'convenience_fee' => float, a percentage of the item subtotal,
     *   'zone_id'         => int, 0 when unattributed,
     *   'inherited'       => bool, true when the global values were used.
     * ).
     */
    public function get_zone_fees($zone_id, $global_platform_fee, $global_convenience_fee)
    {
        $global_platform_fee    = (float)$global_platform_fee;
        $global_convenience_fee = (float)$global_convenience_fee;

        $result = array(
            'platform_fee'    => $global_platform_fee,
            'convenience_fee' => $global_convenience_fee,
            'zone_id'         => 0,
            'inherited'       => true,
        );

        $zone_id = is_numeric($zone_id) ? (int)$zone_id : 0;
        if ($zone_id <= 0) {
            return $result;
        }
        $result['zone_id'] = $zone_id;

        $this->db->sql("SELECT platform_fee, convenience_fee FROM `zone` WHERE id=" . $zone_id . " LIMIT 1");
        $row = $this->db->getResult();
        if (empty($row) || !is_array($row[0])) {
            return $result;
        }

        // A zone only overrides a fee when it actually holds a value, so the
        // two fees can be set independently.
        if ($row[0]['platform_fee'] !== null && $row[0]['platform_fee'] !== '') {
            $result['platform_fee'] = (float)$row[0]['platform_fee'];
            $result['inherited'] = false;
        }
        if ($row[0]['convenience_fee'] !== null && $row[0]['convenience_fee'] !== '') {
            $result['convenience_fee'] = (float)$row[0]['convenience_fee'];
            $result['inherited'] = false;
        }

        return $result;
    }

    /**
     * Delivery method flags and the per-km tariff that apply to a zone.
     *
     * Mirrors get_zone_fees(): every tariff column is nullable and NULL means
     * "inherit the global value from delivery_method id=1", so a zone an admin
     * has not configured behaves exactly as it did before zone-wise delivery
     * existed. That is what makes this safe to roll out.
     *
     * The method flags are per zone but default to the global flags when the
     * zone has no row at all, so a newly created zone is never left with
     * delivery switched off.
     *
     * A zone_id of 0, NULL or '' means the address could not be attributed to a
     * zone, which also falls back to the global configuration.
     *
     * Returns array(
     *   'storepickup'        => int,
     *   'in_person_delivery' => int,
     *   'in_persion_data'    => array, the tariff to hand to
     *                           food_delivery_tariff_charge(),
     *   'zone_id'            => int, 0 when unattributed,
     *   'inherited'          => bool, true when the global tariff was used,
     * ).
     *
     * There is no per-zone courier flag on purpose. Courier has no charge path of
     * its own - courier orders are priced on the in-person per-km tariff - so a
     * courier switch would only look like it does something.
     */
    public function get_zone_delivery_config($zone_id, $global_dm_row)
    {
        $global = is_array($global_dm_row) ? $global_dm_row : array();
        $global_tariff = array();
        if (isset($global['in_persion_data'])) {
            $decoded = is_string($global['in_persion_data'])
                ? json_decode($global['in_persion_data'], true)
                : $global['in_persion_data'];
            if (is_array($decoded)) {
                $global_tariff = $decoded;
            }
        }

        $result = array(
            'storepickup'        => isset($global['storepickup']) ? (int)$global['storepickup'] : 0,
            'in_person_delivery' => isset($global['in_persion_delivery']) ? (int)$global['in_persion_delivery'] : 0,
            'in_persion_data'    => $global_tariff,
            'zone_id'            => 0,
            'inherited'          => true,
        );

        $zone_id = is_numeric($zone_id) ? (int)$zone_id : 0;
        if ($zone_id <= 0) {
            return $result;
        }
        $result['zone_id'] = $zone_id;

        $this->db->sql(
            "SELECT storepickup, in_person_delivery, is_active,
                    first_km, first_km_amount, rest_km_amount
             FROM `zone_delivery_method` WHERE zone_id=" . $zone_id . " LIMIT 1"
        );
        $row = $this->db->getResult();
        if (empty($row) || !is_array($row[0])) {
            return $result;
        }

        $row = $row[0];

        // A zone row that has been switched off is not serviceable, whatever the
        // global setting says.
        if (isset($row['is_active']) && (int)$row['is_active'] !== 1) {
            $result['storepickup']        = 0;
            $result['in_person_delivery'] = 0;
            $result['zone_id']            = $zone_id;
            $result['inherited']          = false;
            return $result;
        }

        $result['storepickup']        = (int)$row['storepickup'];
        $result['in_person_delivery'] = (int)$row['in_person_delivery'];

        // Each tariff column overrides independently, so a zone can override
        // only the per-km rate and keep the global first-km slab.
        $tariff = $global_tariff;
        $overrode = false;
        if ($row['first_km'] !== null && $row['first_km'] !== '') {
            $tariff['first_km'] = (float)$row['first_km'];
            $overrode = true;
        }
        if ($row['first_km_amount'] !== null && $row['first_km_amount'] !== '') {
            $tariff['first_km_amount'] = (float)$row['first_km_amount'];
            $overrode = true;
        }
        if ($row['rest_km_amount'] !== null && $row['rest_km_amount'] !== '') {
            $tariff['rest_km_amount'] = (float)$row['rest_km_amount'];
            $overrode = true;
        }
        $result['in_persion_data'] = $tariff;
        $result['inherited']       = !$overrode;

        return $result;
    }

    /**
     * Split a subtotal into platform fee, convenience fee and tax using the
     * fees that apply to a zone, so the preview and the stored order agree.
     *
     * platform_fee is a flat rupee amount, convenience_fee is a percentage of
     * the subtotal, and tax is a percentage of the subtotal plus both fees -
     * the same order the parcel endpoints have always used.
     *
     * Returns array with 'platform_fee', 'convenience_fee', 'gst' and
     * 'grand_total', plus the fee inputs that produced them.
     */
    public function split_zone_fees($subtotal, $zone_id, $global_settings)
    {
        $subtotal = (float)$subtotal;

        $global_platform    = isset($global_settings['platform_fee']) ? (float)$global_settings['platform_fee'] : 0;
        $global_convenience = isset($global_settings['convenience_fee']) ? (float)$global_settings['convenience_fee'] : 0;
        $tax_percent        = isset($global_settings['tax']) ? (float)$global_settings['tax'] : 0;

        $fees = $this->get_zone_fees($zone_id, $global_platform, $global_convenience);

        $platform_fee    = round($fees['platform_fee'], 2);
        $convenience_fee = round(($subtotal * $fees['convenience_fee']) / 100, 2);
        $gst             = round(($subtotal + $convenience_fee + $platform_fee) * $tax_percent / 100, 2);

        return array(
            'platform_fee'      => $platform_fee,
            'convenience_fee'   => $convenience_fee,
            'gst'               => $gst,
            'grand_total'       => round($subtotal + $convenience_fee + $platform_fee + $gst, 2),
            'zone_id'           => $fees['zone_id'],
            'fees_inherited'    => $fees['inherited'],
            'convenience_fee_percent' => $fees['convenience_fee'],
        );
    }

    /**
     * Delivery charge for an in-person food order, priced on the real driving
     * distance between the store and the delivery address.
     *
     * The charge is worked out by food_delivery_tariff_charge() so the preview
     * shown when an address is picked and the amount actually stored on the
     * order come from the same code and cannot drift apart.
     *
     * Returns array(
     *   'distance_km'     => float, rounded to 2dp and used for billing,
     *   'delivery_charge' => float,
     *   'distance_source' => 'routes'|'matrix'|'fallback',
     *   'error'           => '' when usable, otherwise why it is not
     * ).
     */
    public function get_food_delivery_charge($store_lat, $store_lng, $user_lat, $user_lng, $in_persion_data)
    {
        $blank = array(
            'distance_km' => 0.0,
            'delivery_charge' => 0.0,
            'distance_source' => '',
            'error' => 'Store or delivery location is missing.'
        );

        foreach (array($store_lat, $store_lng, $user_lat, $user_lng) as $coord) {
            if (!is_numeric($coord) || (float)$coord == 0) {
                return $blank;
            }
        }

        $road = $this->get_road_distance_km($store_lat, $store_lng, $user_lat, $user_lng);
        // Charge the rounded figure that the customer is shown, so the
        // displayed distance and the billed distance are the same number.
        $km = round((float)$road['km'], 2);

        return array(
            'distance_km' => $km,
            'delivery_charge' => $this->food_delivery_tariff_charge($km, $in_persion_data),
            'distance_source' => $road['source'],
            'error' => ''
        );
    }

    /**
     * Pull the driving distance out of a Routes API v2 response.
     * Returns km, or false when the response is absent or carries an error.
     * Split out from the request so it can be exercised without a live call.
     */
    public function parse_routes_distance_km($res)
    {
        if (!is_array($res)) {
            return false;
        }
        if (isset($res['error'])) {
            $msg = isset($res['error']['message']) ? $res['error']['message'] : 'unknown Routes API error';
            $this->last_maps_error = 'Routes API: ' . $msg;
            return false;
        }
        if (empty($res['routes']) || !is_array($res['routes'])) {
            $this->last_maps_error = 'Routes API: no routes returned';
            return false;
        }
        // The shape depends on the field mask. Asking for routes.distanceMeters
        // flattens it to routes[0].distanceMeters, while an unfiltered response
        // puts it at routes[0].legs[0].distanceMeters. Accept either.
        $meters = null;
        if (isset($res['routes'][0]['legs'][0]['distanceMeters'])) {
            $meters = $res['routes'][0]['legs'][0]['distanceMeters'];
        } elseif (isset($res['routes'][0]['distanceMeters'])) {
            $meters = $res['routes'][0]['distanceMeters'];
        }
        if ($meters === null) {
            $this->last_maps_error = 'Routes API: response had no distance';
            return false;
        }
        $km = ((float)$meters) / 1000;
        if ($km > 0) {
            $this->last_maps_error = '';
            return $km;
        }
        $this->last_maps_error = 'Routes API: reported a zero distance';
        return false;
    }

    /**
     * Pull the driving distance out of a legacy Distance Matrix response.
     * Returns km, or false when the element is missing or not OK.
     */
    public function parse_matrix_distance_km($res)
    {
        if (!is_array($res)) {
            return false;
        }
        // Distance Matrix answers HTTP 200 even for refusals such as
        // REQUEST_DENIED, so the reason has to be read out of the body.
        if (isset($res['status']) && $res['status'] !== 'OK') {
            $msg = isset($res['error_message']) ? $res['error_message'] : ('status ' . $res['status']);
            $this->last_maps_error = 'Distance Matrix: ' . $res['status'] . ' - ' . $msg;
            $this->log_maps_error($this->last_maps_error);
            return false;
        }
        $el = isset($res['rows'][0]['elements'][0]) ? $res['rows'][0]['elements'][0] : null;
        if (!is_array($el)) {
            $this->last_maps_error = 'Distance Matrix: no rows in response';
            return false;
        }
        if (!isset($el['status']) || $el['status'] !== 'OK') {
            $this->last_maps_error = 'Distance Matrix: element status ' . (isset($el['status']) ? $el['status'] : 'missing');
            $this->log_maps_error($this->last_maps_error);
            return false;
        }
        if (!isset($el['distance']['value'])) {
            $this->last_maps_error = 'Distance Matrix: element had no distance';
            return false;
        }
        $km = ((float)$el['distance']['value']) / 1000;
        if ($km > 0) {
            $this->last_maps_error = '';
            return $km;
        }
        $this->last_maps_error = 'Distance Matrix: reported a zero distance';
        return false;
    }

    // The Maps key is stored alongside the other store settings in system_timezone
    private function get_google_maps_api_key()
    {
        $settings = $this->get_settings('system_timezone', true);
        if (is_array($settings) && !empty($settings['store_map_api'])) {
            return trim($settings['store_map_api']);
        }
        return false;
    }

    /**
     * Optional custom CA bundle for the Google calls, read from the
     * store_map_ca_bundle setting.
     *
     * This exists because TLS-inspecting antivirus software (Avast and similar)
     * re-signs HTTPS traffic with its own root certificate. PHP's cURL then
     * fails with "unable to get local issuer certificate" and the distance
     * silently falls back to a straight line. Pointing this at a bundle that
     * includes the inspector's root makes verification succeed.
     *
     * Left unset on servers that are not intercepted, which is the normal case
     * in production. Turning verification off is deliberately not supported.
     */
    private function get_google_maps_ca_bundle()
    {
        $settings = $this->get_settings('system_timezone', true);
        if (is_array($settings) && !empty($settings['store_map_ca_bundle'])) {
            $path = trim($settings['store_map_ca_bundle']);
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }
        return false;
    }

    // Bounded so a customer waiting on a quote is never stuck, but generous
    // enough for a cold DNS lookup, which measured up to ~8s on some networks.
    // IPv6 is left to cURL's own happy-eyeballs ordering: forcing IPv4 was tried
    // and was slower here, not faster.
    private function http_post_json($url, $body, $headers = array())
    {
        // The Routes API rejects POST bodies that are not declared as JSON.
        // Without this the call fails and silently drops to the next provider.
        array_unshift($headers, 'Content-Type: application/json');
        return $this->http_json('POST', $url, json_encode($body), $headers);
    }

    private function http_get_json($url)
    {
        return $this->http_json('GET', $url, null, array());
    }

    /**
     * Reason the most recent Google call failed, or '' if it succeeded.
     * A distance call that silently falls back to a straight line looks like a
     * pricing bug, so the cause is recorded instead of being swallowed.
     */
    public function get_last_maps_error()
    {
        return $this->last_maps_error;
    }

    private function http_json($method, $url, $payload, $headers)
    {
        $this->last_maps_error = '';
        if (!function_exists('curl_init')) {
            $this->last_maps_error = 'php cURL extension is not installed';
            return false;
        }
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 8);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        $ca = $this->get_google_maps_ca_bundle();
        if ($ca !== false) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }
        $raw = curl_exec($ch);
        $curl_error = curl_error($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            $this->last_maps_error = 'transport failure: ' . ($curl_error ? $curl_error : 'unknown');
            $this->log_maps_error($this->last_maps_error);
            return false;
        }
        if ($status < 200 || $status >= 300) {
            $this->last_maps_error = 'HTTP ' . $status;
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['error']['message'])) {
                $this->last_maps_error .= ': ' . $decoded['error']['message'];
            } elseif (is_array($decoded) && isset($decoded['error_message'])) {
                $this->last_maps_error .= ': ' . $decoded['error_message'];
            }
            $this->log_maps_error($this->last_maps_error);
            return false;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->last_maps_error = 'response was not valid JSON';
            $this->log_maps_error($this->last_maps_error);
            return false;
        }
        return $decoded;
    }

    private function log_maps_error($message)
    {
        error_log('[google-maps-distance] ' . $message);
    }
   
   public function get_dunzo_delivery_charge($payload){ 
       $dunzo_data_query=$this->db->sql("SELECT * FROM delivery_method WHERE id='1'");
        $res=$this->db->getResult();
        $dunzo_data=$res[0]['dunzo_data'];
        $dunz = json_decode($dunzo_data);
        $dunzo_client_id=$dunz->dunzo_client_id;
        $dunzo_client_secret=$dunz->dunzo_secret_key;
        
       
        $token_data_query=$this->db->sql("SELECT value FROM settings WHERE variable='dunzo_token'");
        $token_data=$this->db->getResult();
        $dunzo_token=$token_data[0]['value'];
        
        //var_dump($payload);die;
        $curl = curl_init();
        
        curl_setopt_array($curl, array(
          CURLOPT_URL => 'https://api.dunzo.in/api/v2/quote',
          CURLOPT_RETURNTRANSFER => true,
          CURLOPT_ENCODING => '',
          CURLOPT_MAXREDIRS => 10,
          CURLOPT_TIMEOUT => 0,
          CURLOPT_FOLLOWLOCATION => true,
          CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
          CURLOPT_CUSTOMREQUEST => 'POST',
          CURLOPT_POSTFIELDS =>json_encode($payload),
          CURLOPT_HTTPHEADER => array(
            'client-id: '.$dunzo_client_id,
            'Authorization: '.$dunzo_token,
            'Content-Type: application/json',
            'Accept-Language: en_US'
          ),
        ));
        
        $response = curl_exec($curl);
        
        curl_close($curl);
        $result = json_decode($response);
        return $result;
    }
    
    
    public function generateBeamsToken($userId) {
        $key = PUSHER_SECRET_KEY; // This should be your secret key
        $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
        $payload = json_encode(['user_id' => $userId, 'exp' => time() + 7200]); // 2 hours validity
    
        $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));
    
        $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $key, true);
        $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
    
        return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
    }

    public function getAllTokens() {
        $sql = "SELECT `fcm_id` FROM `users` WHERE `fcm_id` IS NOT NULL AND `fcm_id` != ''";
        $this->db->sql($sql); 
        
        $res = $this->db->getResult();
        
        if (empty($res)) {
            echo "No device tokens found!";
            return [];
        }
    
        $tokens = [];
        foreach ($res as $row) {
            array_push($tokens, $row['fcm_id']);
        }
    
        // print_r($tokens); // Debugging output
        return $tokens; 
    }

    public function get_zone_id_from_latlng($latitude, $longitude){
        if (empty($latitude) || empty($longitude) || !is_numeric($latitude) || !is_numeric($longitude)) {
            return null;
        }
        $lat = (float)$latitude;
        $lng = (float)$longitude;
        $this->db->sql("SELECT id, polygon FROM zone WHERE status = 1");
        $zones = $this->db->getResult();
        if (empty($zones)) {
            return null;
        }
        foreach ($zones as $zone) {
            $polygon = json_decode($zone['polygon'], true);
            if (!is_array($polygon) || count($polygon) < 3) {
                continue;
            }
            $vertices = [];
            foreach ($polygon as $point) {
                $vertices[] = array(
                    'lat' => (float)$point['lat'],
                    'lng' => (float)$point['lng']
                );
            }
            $inside = false;
            $j = count($vertices) - 1;
            for ($i = 0; $i < count($vertices); $i++) {
                $xi = $vertices[$i]['lng'];
                $yi = $vertices[$i]['lat'];
                $xj = $vertices[$j]['lng'];
                $yj = $vertices[$j]['lat'];
                $intersect = (($yi > $lat) != ($yj > $lat)) &&
                             ($lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi);
                if ($intersect) {
                    $inside = !$inside;
                }
                $j = $i;
            }
            if ($inside) {
                return (int)$zone['id'];
            }
        }
        return null;
    }

    /**
     * Resolve a delivery address to the zone it falls in.
     * Prefers the stored user_address.zone_id, otherwise runs a live
     * point-in-polygon test on the address coordinates.
     * Returns 0 when the address cannot be resolved to any active zone
     * (missing/zero coordinates, or outside every configured polygon).
     */
    public function get_address_zone($address_row) {
        if (!empty($address_row['zone_id'])) {
            return (int)$address_row['zone_id'];
        }
        $zone = $this->get_zone_id_from_latlng(
            isset($address_row['latitude']) ? $address_row['latitude'] : 0,
            isset($address_row['longitude']) ? $address_row['longitude'] : 0
        );
        return ($zone === null) ? 0 : (int)$zone;
    }

    /**
     * Zone-wise service rule: can $seller_zone deliver to $address_zone?
     * - Address resolves to no zone  => disallowed (outside service zones)
     * - Seller has no zone assigned  => allowed for any valid address zone
     * - Otherwise                   => zones must match exactly
     */
    public function is_address_in_seller_zone($address_zone, $seller_zone) {
        $address_zone = (int)$address_zone;
        if ($address_zone <= 0) return false;
        $seller_zone = (int)$seller_zone;
        if ($seller_zone <= 0) return true;
        return $address_zone === $seller_zone;
    }

    /**
     * Returns the zone a seller belongs to, or 0 when unassigned.
     */
    public function get_seller_zone($seller_id) {
        $seller_id = (int)$seller_id;
        if ($seller_id <= 0) return 0;
        $this->db->sql("SELECT zone_id FROM seller WHERE id='".$seller_id."' LIMIT 1");
        $res = $this->db->getResult();
        if (!empty($res) && isset($res[0]['zone_id']) && !empty($res[0]['zone_id'])) {
            return (int)$res[0]['zone_id'];
        }
        return 0;
    }

    /**
     * Returns the shortest great-circle distance (in km) from point P to the
     * line segment A-B (Haversine approximation via projected coordinates).
     */
    private function point_to_segment_distance($plat, $plng, $alat, $alng, $blat, $blng) {
        $plat_r = deg2rad($plat); $plng_r = deg2rad($plng);
        $alat_r = deg2rad($alat); $alng_r = deg2rad($alng);
        $blat_r = deg2rad($blat); $blng_r = deg2rad($blng);
        $dx = $blat_r - $alat_r;
        $dy = $blng_r - $alng_r;
        $len2 = $dx * $dx + $dy * $dy;
        if ($len2 == 0) {
            $t = 0;
        } else {
            $t = (($plat_r - $alat_r) * $dx + ($plng_r - $alng_r) * $dy) / $len2;
            $t = max(0.0, min(1.0, $t));
        }
        $nlat = $alat_r + $t * $dx;
        $nlng = $alng_r + $t * $dy;
        $dlat = $plat_r - $nlat;
        $dlng = $plng_r - $nlng;
        $a = sin($dlat / 2) * sin($dlat / 2)
           + cos($plat_r) * cos($nlat) * sin($dlng / 2) * sin($dlng / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return 6371 * $c;
    }

    /**
     * Measures a point against ONE zone polygon.
     * Returns null   when the polygon is missing or unusable.
     * Returns 0.0    when the point falls inside the polygon.
     * Otherwise the shortest straight-line distance in km to its edges.
     */
    private function polygon_boundary_distance($lat, $lng, $polygon_raw) {
        $polygon = json_decode($polygon_raw, true);
        if (!is_array($polygon) || count($polygon) < 3) {
            return null;
        }
        $vertices = array();
        foreach ($polygon as $point) {
            if (!isset($point['lat']) || !isset($point['lng'])) {
                return null;
            }
            $vertices[] = array((float)$point['lat'], (float)$point['lng']);
        }
        $n = count($vertices);
        // Ray-casting: is the point inside this zone?
        $inside = false;
        $j = $n - 1;
        for ($i = 0; $i < $n; $i++) {
            $xi = $vertices[$i][1]; $yi = $vertices[$i][0];
            $xj = $vertices[$j][1]; $yj = $vertices[$j][0];
            if ((($yi > $lat) != ($yj > $lat)) &&
                ($lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi)) {
                $inside = !$inside;
            }
            $j = $i;
        }
        if ($inside) {
            return 0.0;
        }
        // Measure shortest distance to each edge
        $min_dist = 999999;
        for ($i = 0; $i < $n; $i++) {
            $j2 = ($i + 1) % $n;
            $d = $this->point_to_segment_distance(
                $lat, $lng,
                $vertices[$i][0], $vertices[$i][1],
                $vertices[$j2][0], $vertices[$j2][1]
            );
            if ($d < $min_dist) {
                $min_dist = $d;
            }
        }
        return $min_dist;
    }

    /**
     * Returns the minimum straight-line distance in km from a lat/lng point
     * to the nearest boundary of any active zone.
     * Returns 0.0   if the point is already inside a zone.
     * Returns 999999 if there are no active zones configured.
     */
    public function get_nearest_zone_distance($latitude, $longitude) {
        if (empty($latitude) || empty($longitude) || !is_numeric($latitude) || !is_numeric($longitude)) {
            return 999999;
        }
        $lat = (float)$latitude;
        $lng = (float)$longitude;
        $this->db->sql("SELECT id, polygon FROM zone WHERE status = 1");
        $zones = $this->db->getResult();
        if (empty($zones)) {
            return 999999;
        }
        $min_dist = 999999;
        foreach ($zones as $zone) {
            $d = $this->polygon_boundary_distance($lat, $lng, $zone['polygon']);
            if ($d === null) {
                continue;
            }
            if ($d <= 0.0) {
                return 0.0; // Inside a zone: zero distance to boundary
            }
            if ($d < $min_dist) {
                $min_dist = $d;
            }
        }
        return $min_dist;
    }

    /**
     * Distance in km from a point to the boundary of ONE named zone, ignoring
     * every other zone.
     *
     * Parcel serviceability has to be judged this way. Measuring against "the
     * nearest zone of any kind" lets a pickup in zone A be paired with a drop
     * that sits inside some far-away zone B, because B's own polygon makes the
     * measured distance zero even though B is nowhere near A.
     *
     * Returns 0.0    when the point is inside the given zone.
     * Returns 999999 when the zone is unknown/inactive or the point cannot be
     *                shown to be near it, so callers fail closed.
     */
    public function get_zone_boundary_distance($latitude, $longitude, $zone_id) {
        $zone_id = (int)$zone_id;
        if ($zone_id <= 0) {
            return 999999;
        }
        if (empty($latitude) || empty($longitude) || !is_numeric($latitude) || !is_numeric($longitude)) {
            return 999999;
        }
        $lat = (float)$latitude;
        $lng = (float)$longitude;
        $this->db->sql("SELECT polygon FROM zone WHERE id = '".$zone_id."' AND status = 1 LIMIT 1");
        $zones = $this->db->getResult();
        if (empty($zones)) {
            return 999999;
        }
        $d = $this->polygon_boundary_distance($lat, $lng, $zones[0]['polygon']);
        return ($d === null) ? 999999 : $d;
    }

    /**
     * Display name of a zone, or an empty string when it cannot be resolved.
     */
    public function get_zone_name($zone_id) {
        $zone_id = (int)$zone_id;
        if ($zone_id <= 0) {
            return '';
        }
        $this->db->sql("SELECT name FROM zone WHERE id = '".$zone_id."' LIMIT 1");
        $res = $this->db->getResult();
        if (!empty($res) && isset($res[0]['name'])) {
            return (string)$res[0]['name'];
        }
        return '';
    }

    // target ceiling for a stored product image, in bytes
    const PRODUCT_IMAGE_MAX_BYTES = 250000;

    /**
     * Shrink an already uploaded image until it fits inside $max_bytes.
     *
     * Files that are already within the limit are left completely untouched, so
     * nothing is needlessly re-encoded. Otherwise quality is stepped down first
     * and the dimensions are only reduced once quality has bottomed out, which
     * keeps the picture recognisable for as long as possible. JPEG is preferred
     * when a resize is unavoidable because it is far cheaper per pixel than PNG.
     *
     * Returns true when the file ends up within the limit. Returns false when it
     * could not be processed - the original upload is then left in place rather
     * than replaced with a broken file.
     */
    public function compress_image_file($file_path, $max_bytes = self::PRODUCT_IMAGE_MAX_BYTES)
    {
        if (!is_string($file_path) || $file_path === '' || !is_file($file_path)) {
            return false;
        }
        if (filesize($file_path) <= $max_bytes) {
            return true;
        }
        if (!function_exists('imagecreatetruecolor')) {
            return false; // no GD, leave the upload untouched
        }

        $info = @getimagesize($file_path);
        if ($info === false) {
            return false;
        }
        $width = (int)$info[0];
        $height = (int)$info[1];
        $type = (int)$info[2];

        $image = $this->gd_load_image($file_path, $type);
        if ($image === false) {
            return false;
        }

        // transparency has to be preserved for the formats that support it
        if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_GIF || $type === IMAGETYPE_WEBP) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        // step_quality is off for GIF (no quality dial) and PNG (level 9 is the
        // best it does, so walking it cannot get us to the target on its own)
        $step_quality = ($type === IMAGETYPE_JPEG || $type === IMAGETYPE_WEBP);
        $quality = 80;
        $floor = 30;
        $passes = 0;

        // Every attempt is written to a scratch file and only swapped in once it
        // is known to be good. GD can fail part way through a write (CMYK JPEG,
        // 16 bit PNG and the like) and leave the target truncated, so the
        // original upload must never be the thing being written to.
        $tmp = $file_path . '.compress_tmp';

        while (true) {
            if (++$passes > 40) {
                break; // safety net so a huge image can never spin
            }
            if (!$this->gd_write_image($image, $tmp, $type, $quality)) {
                imagedestroy($image);
                @unlink($tmp);
                return false; // original left exactly as it was uploaded
            }
            // the scratch file was just rewritten, so its cached stat is stale
            clearstatcache(true, $tmp);
            $size = filesize($tmp);
            if ($size !== false && $size <= $max_bytes) {
                imagedestroy($image);
                return $this->replace_with_compressed($tmp, $file_path);
            }

            if ($step_quality && $quality > $floor) {
                $quality -= 10;
                continue;
            }

            // quality exhausted - shrink by 20% and walk the quality back up
            $new_w = (int)($width * 0.75);
            $new_h = (int)($height * 0.75);
            if ($new_w < 100 || $new_h < 100) {
                break;
            }
            $resized = $this->gd_resize($image, $width, $height, $new_w, $new_h);
            if ($resized === false) {
                break;
            }
            imagedestroy($image);
            $image = $resized;
            $width = $new_w;
            $height = $new_h;
            $quality = 80;
        }

        imagedestroy($image);
        clearstatcache(true, $tmp);
        $final = filesize($tmp);
        if ($final !== false && $final <= $max_bytes) {
            $done = $this->replace_with_compressed($tmp, $file_path);
            if ($done) {
                return true;
            }
        }
        @unlink($tmp);
        return false;
    }

    /**
     * Swap the compressed scratch file in for the original upload. rename() will
     * not clobber an existing file on Windows, so the original is removed first.
     * If the swap cannot be completed the original is left in place.
     */
    private function replace_with_compressed($tmp, $file_path)
    {
        if (!is_file($tmp)) {
            return false;
        }
        if (!@rename($tmp, $file_path)) {
            @unlink($file_path);
            if (!@rename($tmp, $file_path)) {
                @unlink($tmp);
                return false;
            }
        }
        clearstatcache(true, $file_path);
        return true;
    }

    private function gd_load_image($path, $type)
    {
        switch ($type) {
            case IMAGETYPE_JPEG:
                return @imagecreatefromjpeg($path);
            case IMAGETYPE_PNG:
                return @imagecreatefrompng($path);
            case IMAGETYPE_GIF:
                return @imagecreatefromgif($path);
            case IMAGETYPE_WEBP:
                return function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
            default:
                return false;
        }
    }

    private function gd_write_image($image, $path, $type, $quality)
    {
        if ($quality < 0) {
            $quality = 0;
        } elseif ($quality > 100) {
            $quality = 100;
        }
        switch ($type) {
            case IMAGETYPE_JPEG:
                // JPEG has no alpha channel, so flatten onto white first -
                // otherwise transparent source images come out with black areas
                $flat = $this->gd_flatten($image);
                $ok = @imagejpeg($flat, $path, $quality);
                imagedestroy($flat);
                return $ok;
            case IMAGETYPE_PNG:
                // imagepng's third argument is a 0-9 compression level, which runs
                // opposite to jpeg's quality. 9 is the best PNG can do, so there is
                // no useful quality walk to make here.
                return @imagepng($image, $path, 9);
            case IMAGETYPE_GIF:
                return @imagegif($image, $path);
            case IMAGETYPE_WEBP:
                return function_exists('imagewebp') ? @imagewebp($image, $path, $quality) : false;
            default:
                return false;
        }
    }

    private function gd_flatten($image)
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $flat = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($flat, 255, 255, 255);
        imagefilledrectangle($flat, 0, 0, $w, $h, $white);
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, $w, $h);
        return $flat;
    }

    private function gd_resize($image, $old_w, $old_h, $new_w, $new_h)
    {
        $resized = imagecreatetruecolor($new_w, $new_h);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        $transparent = imagecolorallocatealpha($resized, 255, 255, 255, 127);
        imagefilledrectangle($resized, 0, 0, $new_w, $new_h, $transparent);
        if (!imagecopyresampled($resized, $image, 0, 0, 0, 0, $new_w, $new_h, $old_w, $old_h)) {
            imagedestroy($resized);
            return false;
        }
        return $resized;
    }

    /*
     * ----------------------------------------------------------------------
     * Announcement banner (weather-aware)
     * ----------------------------------------------------------------------
     * The admin controls the banner from the settings page: a manual
     * on/off switch plus an optional "auto-enable on rain" mode. The
     * home page banner is visible when:
     *   - the manual switch is ON, OR
     *   - auto-weather is ON and the customer's zone is detecting rain.
     * Rain is resolved per zone (nearest coordinates = polygon centroid)
     * through the free Open-Meteo API and cached for 10 minutes in the
     * settings table to avoid hammering the external API on every request.
     */

    function get_zone_center_ll($zone_id){
        $zone_id = (int)$zone_id;
        if($zone_id <= 0){
            return null;
        }
        $this->db->sql("SELECT polygon FROM zone WHERE id=".$zone_id." LIMIT 1");
        $res = $this->db->getResult();
        if(empty($res) || empty($res[0]['polygon'])){
            return null;
        }
        $poly = json_decode($res[0]['polygon'], true);
        if(!is_array($poly) || count($poly) < 3){
            return null;
        }
        $lat_sum = 0.0;
        $lng_sum = 0.0;
        $count = 0;
        foreach($poly as $point){
            if(is_array($point) && isset($point[0], $point[1])){
                $lat = (float)$point[0];
                $lng = (float)$point[1];
            }elseif(is_array($point) && isset($point['lat'], $point['lng'])){
                $lat = (float)$point['lat'];
                $lng = (float)$point['lng'];
            }else{
                continue;
            }
            if($lat == 0.0 && $lng == 0.0){
                continue;
            }
            $lat_sum += $lat;
            $lng_sum += $lng;
            $count++;
        }
        if($count == 0){
            return null;
        }
        return array('lat' => round($lat_sum / $count, 5), 'lng' => round($lng_sum / $count, 5));
    }

    function get_zone_rain_status($zone_id, $force_refresh = false){
        $zone_id = (int)$zone_id;
        if($zone_id <= 0){
            return false;
        }
        $center = $this->get_zone_center_ll($zone_id);
        if(empty($center)){
            return false;
        }
        $cache_ttl = 600; // seconds (10 minutes)
        $now = time();
        $cache = array();
        $cache_row = false;
        $this->db->sql("SELECT value FROM settings WHERE variable='zone_weather_cache' LIMIT 1");
        $res = $this->db->getResult();
        if(!empty($res)){
            $cache_row = true;
            $decoded = json_decode($res[0]['value'], true);
            if(is_array($decoded)){
                $cache = $decoded;
            }
        }
        $key = (string)$zone_id;
        if(!$force_refresh && isset($cache[$key]) && is_array($cache[$key])
            && isset($cache[$key]['ts']) && ($now - (int)$cache[$key]['ts']) < $cache_ttl){
            return !empty($cache[$key]['rain']);
        }

        $weather_code = null;
        if(function_exists('curl_init')){
            $url = 'https://api.open-meteo.com/v1/forecast?latitude='.$center['lat'].'&longitude='.$center['lng'].'&current=weather_code';
            $ch = curl_init();
            curl_setopt_array($ch, array(
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => 0,
                CURLOPT_USERAGENT => 'Mozilla/5.0'
            ));
            $body = curl_exec($ch);
            $err = curl_error($ch);
            curl_close($ch);
            if(!$err && !empty($body)){
                $data = json_decode($body, true);
                if(is_array($data) && isset($data['current']['weather_code'])){
                    $weather_code = (int)$data['current']['weather_code'];
                }
            }
        }

        if($weather_code === null){
            // The external API failed - fall back to the last cached status
            // for this zone (if any) instead of flashing the banner by
            // guessing the weather.
            return isset($cache[$key]['rain']) ? !empty($cache[$key]['rain']) : false;
        }

        // Rain families in Open-Meteo's WMO weather codes: 51-67 cover
        // drizzle/rain/freezing rain, 80-82 cover rain showers and 95-99
        // cover thunderstorms (which are rain/hail events).
        $rain = ($weather_code >= 51 && $weather_code <= 67)
            || ($weather_code >= 80 && $weather_code <= 82)
            || ($weather_code >= 95 && $weather_code <= 99);

        $cache[$key] = array('rain' => $rain ? 1 : 0, 'ts' => $now);
        $cache_value = $this->db->escapeString(json_encode($cache));
        if($cache_row){
            $sql = "UPDATE settings SET value='".$cache_value."' WHERE variable='zone_weather_cache'";
        }else{
            $sql = "INSERT INTO settings (variable, value) VALUES ('zone_weather_cache','".$cache_value."')";
        }
        $this->db->sql($sql);
        $this->db->getResult();

        return $rain;
    }

    function get_zone_announcement_settings($zone_id){
        $zone_id = (int)$zone_id;
        if($zone_id <= 0){
            return null;
        }
        $this->db->sql("SELECT id, name, announcement_text, announcement_enabled, announcement_auto_weather FROM zone WHERE id=".$zone_id." LIMIT 1");
        $res = $this->db->getResult();
        if(empty($res)){
            return null;
        }
        return $res[0];
    }

    function get_announcement_banner($zone_id){
        $zone = $this->get_zone_announcement_settings($zone_id);
        if(empty($zone)){
            return array('visible' => 0, 'text' => '');
        }
        $text = isset($zone['announcement_text']) ? trim($zone['announcement_text']) : '';
        if($text === ''){
            return array('visible' => 0, 'text' => '');
        }
        $manual_on = !empty($zone['announcement_enabled']);
        if($manual_on){
            return array('visible' => 1, 'text' => $text);
        }
        $auto_weather = !empty($zone['announcement_auto_weather']);
        $visible = $auto_weather && $this->get_zone_rain_status($zone_id);
        return array('visible' => $visible ? 1 : 0, 'text' => $text);
    }

    /**
     * Raw per-zone parcel overrides. A NULL column means "inherit the global
     * parcel_settings value" (same convention as the zone platform/convenience
     * fees). Returns null when the zone does not exist.
     */
    function get_zone_parcel_settings($zone_id){
        $zone_id = (int)$zone_id;
        if($zone_id <= 0){
            return null;
        }
        $this->db->sql("SELECT id, name, parcel_per_km_price, parcel_base_price, parcel_max_weight_kg, parcel_is_service_available FROM zone WHERE id=".$zone_id." LIMIT 1");
        $res = $this->db->getResult();
        if(empty($res)){
            return null;
        }
        return $res[0];
    }

    /**
     * Effective parcel settings for a zone: the global parcel_settings row with
     * any non-null zone override layered on top. $zone_id may be null/0 to get
     * the global values. Returns per_km_price, base_price, max_weight_kg,
     * terms_conditions, is_service_available plus zone_id and the list of keys
     * that came from the zone override.
     */
    function get_effective_parcel_settings($zone_id = null){
        $this->db->sql("SELECT per_km_price, base_price, max_weight_kg, terms_conditions, is_service_available, is_shipping_available, is_passenger_available, opening_time, closing_time, cod_payment_method, razorpay_payment_method FROM parcel_settings ORDER BY id ASC LIMIT 1");
        $res = $this->db->getResult();
        $settings = !empty($res) ? $res[0] : array();

        // Also check settings table for parcel_payment_methods fallback
        $cod_pm = isset($settings['cod_payment_method']) ? (int)$settings['cod_payment_method'] : null;
        $rzp_pm = isset($settings['razorpay_payment_method']) ? (int)$settings['razorpay_payment_method'] : null;
        if ($cod_pm === null || $rzp_pm === null) {
            $this->db->sql("SELECT value FROM settings WHERE variable = 'parcel_payment_methods'");
            $ppm_res = $this->db->getResult();
            if (!empty($ppm_res)) {
                $ppm = json_decode($ppm_res[0]['value'], true);
                if (is_array($ppm)) {
                    if ($cod_pm === null && isset($ppm['cod_payment_method'])) {
                        $cod_pm = (int)$ppm['cod_payment_method'];
                    }
                    if ($rzp_pm === null && isset($ppm['razorpay_payment_method'])) {
                        $rzp_pm = (int)$ppm['razorpay_payment_method'];
                    }
                }
            }
        }

        $out = array(
            'per_km_price'            => (isset($settings['per_km_price']) && is_numeric($settings['per_km_price'])) ? (float)$settings['per_km_price'] : 0,
            'base_price'              => (isset($settings['base_price']) && is_numeric($settings['base_price'])) ? (float)$settings['base_price'] : 0,
            'max_weight_kg'           => (isset($settings['max_weight_kg']) && is_numeric($settings['max_weight_kg'])) ? (float)$settings['max_weight_kg'] : 0,
            'terms_conditions'        => isset($settings['terms_conditions']) ? $settings['terms_conditions'] : '',
            'is_service_available'    => isset($settings['is_service_available']) ? (int)$settings['is_service_available'] : 1,
            'is_shipping_available'   => isset($settings['is_shipping_available']) ? (int)$settings['is_shipping_available'] : 1,
            'is_passenger_available'  => isset($settings['is_passenger_available']) ? (int)$settings['is_passenger_available'] : 1,
            'cod_payment_method'      => ($cod_pm !== null) ? $cod_pm : 0,
            'razorpay_payment_method' => ($rzp_pm !== null) ? $rzp_pm : 1,
            // Daily operating window (global only, not overridable per zone).
            // NULL/empty on either end means no time restriction.
            'opening_time'            => (isset($settings['opening_time']) && $settings['opening_time'] !== '') ? $settings['opening_time'] : null,
            'closing_time'            => (isset($settings['closing_time']) && $settings['closing_time'] !== '') ? $settings['closing_time'] : null,
            'zone_id'                 => null,
            'overrides'               => array(),
        );

        if($zone_id === null || (int)$zone_id <= 0){
            return $out;
        }
        $zone = $this->get_zone_parcel_settings($zone_id);
        if(empty($zone)){
            return $out;
        }
        $out['zone_id'] = (int)$zone_id;

        if($zone['parcel_per_km_price'] !== null && is_numeric($zone['parcel_per_km_price'])){
            $out['per_km_price'] = (float)$zone['parcel_per_km_price'];
            $out['overrides'][] = 'per_km_price';
        }
        if($zone['parcel_base_price'] !== null && is_numeric($zone['parcel_base_price'])){
            $out['base_price'] = (float)$zone['parcel_base_price'];
            $out['overrides'][] = 'base_price';
        }
        if($zone['parcel_max_weight_kg'] !== null && is_numeric($zone['parcel_max_weight_kg'])){
            $out['max_weight_kg'] = (float)$zone['parcel_max_weight_kg'];
            $out['overrides'][] = 'max_weight_kg';
        }
        if($zone['parcel_is_service_available'] !== null){
            $out['is_service_available'] = (int)$zone['parcel_is_service_available'];
            $out['overrides'][] = 'is_service_available';
        }
        return $out;
    }

    /**
     * The daily operating window for parcel pickup. Both ends are nullable:
     * leave either empty and the service has no time restriction (24 hours).
     * Times are returned as stored ('HH:MM:SS') or null, plus 'enabled' which
     * is true only when both ends are set.
     */
    function get_parcel_operating_hours(){
        $this->db->sql("SELECT opening_time, closing_time FROM parcel_settings ORDER BY id ASC LIMIT 1");
        $res = $this->db->getResult();
        $opening = isset($res[0]['opening_time']) ? $res[0]['opening_time'] : null;
        $closing = isset($res[0]['closing_time']) ? $res[0]['closing_time'] : null;
        if($opening === ''){ $opening = null; }
        if($closing === ''){ $closing = null; }
        return array(
            'opening_time' => $opening,
            'closing_time' => $closing,
            'enabled'      => ($opening !== null && $closing !== null),
        );
    }

    /**
     * Whether parcel pickup is inside its daily operating window right now, in
     * the store timezone. A missing window means 24-hour service. Overnight
     * windows (e.g. 22:00 -> 06:00) are supported. The opening minute is
     * inclusive and the closing minute is exclusive.
     *
     * Pass the window explicitly, or leave both args null to read it from
     * parcel_settings.
     */
    function is_parcel_service_open_now($opening_time = null, $closing_time = null){
        if($opening_time === null && $closing_time === null){
            $hours = $this->get_parcel_operating_hours();
            $opening_time = $hours['opening_time'];
            $closing_time = $hours['closing_time'];
        }
        if($opening_time === null || $closing_time === null || $opening_time === '' || $closing_time === ''){
            return true; // no window configured
        }

        // Compare on the store clock, not the PHP default timezone.
        $config = $this->get_configurations();
        $timezone = (!empty($config) && isset($config['system_timezone']) && !empty($config['system_timezone']))
            ? $config['system_timezone'] : 'Asia/Kolkata';
        date_default_timezone_set($timezone);

        $open  = (strlen($opening_time) === 5) ? $opening_time . ':00' : $opening_time;
        $close = (strlen($closing_time) === 5) ? $closing_time . ':00' : $closing_time;
        $now   = date('H:i:s');

        if($open === $close){
            return true; // a zero-length window is treated as 24 hours
        }
        if($open < $close){
            return ($now >= $open && $now < $close);
        }
        // Overnight window, e.g. 22:00 -> 06:00.
        return ($now >= $open || $now < $close);
    }

    /**
     * Human-readable "09:00 to 21:00" label for the configured operating
     * window, or '' when the service has no time restriction.
     */
    function get_parcel_operating_hours_label(){
        $hours = $this->get_parcel_operating_hours();
        if(!$hours['enabled']){
            return '';
        }
        return substr($hours['opening_time'], 0, 5) . ' to ' . substr($hours['closing_time'], 0, 5);
    }

    /**
     * Combined parcel availability: the manual service switch AND the daily
     * operating window. This is what the app and the booking gate should use.
     * Pass an effective settings array (from get_effective_parcel_settings) to
     * avoid a second lookup, or leave null to read the global settings.
     */
    function is_parcel_service_available_now($effective = null){
        if($effective === null){
            $effective = $this->get_effective_parcel_settings(null);
        }
        $manual = (int)$effective['is_service_available'] === 1;
        $open = $this->is_parcel_service_open_now(
            isset($effective['opening_time']) ? $effective['opening_time'] : null,
            isset($effective['closing_time']) ? $effective['closing_time'] : null
        );
        return ($manual && $open);
    }

    /**
     * Minutes since midnight on the store clock (system_timezone). Cached per
     * request so a whole seller list is compared against one point in time.
     */
    public function get_store_now_minutes(){
        static $now_min = null;
        if($now_min !== null){
            return $now_min;
        }
        $config = $this->get_configurations();
        $timezone = (!empty($config) && isset($config['system_timezone']) && !empty($config['system_timezone']))
            ? $config['system_timezone'] : 'Asia/Kolkata';
        date_default_timezone_set($timezone);
        $now_min = ((int)date('G') * 60) + (int)date('i');
        return $now_min;
    }

    /**
     * Whether a seller/store is currently open. Mirrors the check used when an
     * order is placed (order-process.php): the manual store_status switch plus
     * the optional daily opening/closing window. A missing window is treated as
     * always open. $seller_row is a row from the `seller` table.
     */
    public function is_seller_open_now($seller_row, $now_min = null){
        if($now_min === null){
            $now_min = $this->get_store_now_minutes();
        }
        if(isset($seller_row['store_status']) && $seller_row['store_status'] === 'false'){
            return false;
        }
        $open_time  = isset($seller_row['opening_time'])  ? $seller_row['opening_time']  : '';
        $close_time = isset($seller_row['closing_time']) ? $seller_row['closing_time'] : '';
        if($open_time === '' || $open_time === null || $close_time === '' || $close_time === null){
            return true; // no window configured
        }
        $op = explode(':', $open_time);
        $open_min = ((isset($op[0]) ? (int)$op[0] : 0) * 60) + (isset($op[1]) ? (int)$op[1] : 0);
        $cp = explode(':', $close_time);
        $close_min = ((isset($cp[0]) ? (int)$cp[0] : 0) * 60) + (isset($cp[1]) ? (int)$cp[1] : 0);
        if($open_min === $close_min){
            return true; // zero-length window => 24 hours
        }
        if($open_min < $close_min){
            return ($now_min >= $open_min && $now_min < $close_min);
        }
        // Overnight window, e.g. 22:00 -> 06:00.
        return ($now_min >= $open_min || $now_min < $close_min);
    }

    /**
     * Radius (km) within which a customer's zone shows nearby stores.
     *
     * The value is per zone (`zone.nearby_radius_km`) and falls back to the
     * global "nearby_store_radius_km" system setting, then to 4 km. A NULL or
     * blank zone value means "inherit the global setting", the same convention
     * used by the per-zone fees.
     *
     * The zone column is looked up once per request; if the migration that adds
     * it has not been run yet the global default is used instead of risking a
     * SQL error on a column that does not exist.
     */
    public function get_zone_store_radius_km($zone_id){
        $default = 4.0;
        $config = $this->get_configurations();
        if(is_array($config) && isset($config['nearby_store_radius_km'])
            && $config['nearby_store_radius_km'] !== '' && is_numeric($config['nearby_store_radius_km'])
            && (float)$config['nearby_store_radius_km'] >= 0){
            $default = (float)$config['nearby_store_radius_km'];
        }

        $zone_id = is_numeric($zone_id) ? (int)$zone_id : 0;
        if($zone_id <= 0){
            return $default;
        }

        static $has_column = null;
        if($has_column === null){
            $this->db->sql("SHOW COLUMNS FROM `zone` LIKE 'nearby_radius_km'");
            $has_column = !empty($this->db->getResult());
        }
        if(!$has_column){
            return $default;
        }

        $this->db->sql("SELECT nearby_radius_km FROM `zone` WHERE id=".$zone_id." LIMIT 1");
        $row = $this->db->getResult();
        if(!empty($row) && isset($row[0]['nearby_radius_km'])
            && $row[0]['nearby_radius_km'] !== null && $row[0]['nearby_radius_km'] !== ''
            && is_numeric($row[0]['nearby_radius_km'])){
            return (float)$row[0]['nearby_radius_km'];
        }
        return $default;
    }

    /** Minutes since midnight for a stored TIME value ("HH:MM" / "HH:MM:SS"). */
    public function get_zone_service_time_minutes($time){
        $parts = explode(':', (string)$time);
        $h = isset($parts[0]) ? (int)$parts[0] : 0;
        $i = isset($parts[1]) ? (int)$parts[1] : 0;
        return ($h * 60) + $i;
    }

    /** Pretty 12-hour label for a stored TIME value, e.g. "10:00 AM". */
    public function get_zone_service_time_label($time){
        $min = $this->get_zone_service_time_minutes($time);
        $h = intdiv($min, 60) % 24;
        $i = $min % 60;
        $ampm = ($h < 12) ? 'AM' : 'PM';
        $h12 = $h % 12;
        if($h12 === 0){
            $h12 = 12;
        }
        return sprintf('%d:%02d %s', $h12, $i, $ampm);
    }

    /**
     * Daily service window configured per zone (admin -> Zone Settings).
     *
     * Drives the user app's "Sorry, we are closed for the day" popup. Returns
     * whether a window is configured ('restricted'), whether the store clock is
     * currently inside it ('open'), the raw and pretty start/end times, and a
     * ready-made 'message' for the popup body.
     *
     * A zone with no window (either end NULL/blank) returns restricted=0, which
     * the app treats as "never show the popup". The window is evaluated on the
     * same store clock (system_timezone) used for seller opening hours, and
     * overnight windows (e.g. 18:00 -> 02:00) are handled.
     *
     * The columns are looked up once per request; if the migration that adds
     * them has not been run the popup stays off instead of risking a SQL error
     * on a column that does not exist.
     */
    public function get_zone_service_status($zone_id){
        $out = array(
            'restricted'  => 0,
            'open'        => 1,
            'start'       => '',
            'end'         => '',
            'start_label' => '',
            'end_label'   => '',
            'message'     => '',
        );

        $zone_id = is_numeric($zone_id) ? (int)$zone_id : 0;
        if($zone_id <= 0){
            return $out;
        }

        static $has_column = null;
        if($has_column === null){
            $this->db->sql("SHOW COLUMNS FROM `zone` LIKE 'service_open_time'");
            $has_column = !empty($this->db->getResult());
        }
        if(!$has_column){
            return $out;
        }

        $this->db->sql("SELECT service_open_time, service_close_time FROM `zone` WHERE id=".$zone_id." LIMIT 1");
        $rows = $this->db->getResult();
        if(empty($rows)){
            return $out;
        }
        $open_raw  = isset($rows[0]['service_open_time'])  ? $rows[0]['service_open_time']  : null;
        $close_raw = isset($rows[0]['service_close_time']) ? $rows[0]['service_close_time'] : null;
        if($open_raw === null || $open_raw === '' || $close_raw === null || $close_raw === ''){
            return $out;
        }

        $open_min  = $this->get_zone_service_time_minutes($open_raw);
        $close_min = $this->get_zone_service_time_minutes($close_raw);
        $now_min   = $this->get_store_now_minutes();

        if($open_min === $close_min){
            $is_open = true; // zero-length window => treat as 24 hours
        }elseif($open_min < $close_min){
            $is_open = ($now_min >= $open_min && $now_min < $close_min);
        }else{
            // Overnight window, e.g. 18:00 -> 02:00.
            $is_open = ($now_min >= $open_min || $now_min < $close_min);
        }

        $start_label = $this->get_zone_service_time_label($open_raw);
        $end_label   = $this->get_zone_service_time_label($close_raw);

        $out['restricted']  = 1;
        $out['open']        = $is_open ? 1 : 0;
        $out['start']       = substr($open_raw, 0, 5);
        $out['end']         = substr($close_raw, 0, 5);
        $out['start_label'] = $start_label;
        $out['end_label']   = $end_label;
        $out['message']     = 'We are daily serviceable between '.$start_label.' and '.$end_label.'. Please schedule your order anytime in this slot.';
        return $out;
    }

    /**
     * Process refund for an order upon cancellation.
     * - If Razorpay online payment: initiates a refund via Razorpay API back to the
     *   customer's original payment method (bank/card/UPI account).
     * - If COD: no online refund needed.
     * - If pure wallet: credits wallet balance back.
     * - Any wallet_balance applied to the order is refunded to the customer's wallet.
     *
     * @param int|string $order_id
     * @return array [
     *    'status' => 'success'|'skipped'|'failed'|'already_refunded',
     *    'is_online' => bool,
     *    'refund_id' => string|null,
     *    'amount' => float,
     *    'message' => string
     * ]
     */
    public function refund_order_payment($order_id, $manual_payment_id = null) {
        $order_id = (int)$order_id;
        if ($order_id <= 0) {
            return array('status' => 'failed', 'is_online' => false, 'message' => 'Invalid order ID');
        }

        $this->db->sql("SELECT id, user_id, payment_method, payment_status, total, delivery_charge, tax_amount, wallet_balance, final_total FROM orders WHERE id = $order_id LIMIT 1");
        $order_res = $this->db->getResult();
        if (empty($order_res)) {
            return array('status' => 'failed', 'is_online' => false, 'message' => 'Order not found');
        }

        $order = $order_res[0];
        $user_id = (int)$order['user_id'];
        $pm = strtolower(trim($order['payment_method']));
        $is_cod = ($pm === 'cod' || $pm === 'cash on delivery');
        $is_wallet = ($pm === 'wallet');

        $wallet_portion = (!empty($order['wallet_balance']) && (float)$order['wallet_balance'] > 0) ? (float)$order['wallet_balance'] : 0;
        $order_total = (float)$order['final_total'];
        if ($order_total <= 0) {
            $tip = isset($order['tip_amount']) ? (float)$order['tip_amount'] : 0;
            $platform = isset($order['platform_fees']) ? (float)$order['platform_fees'] : (isset($order['platform_fee']) ? (float)$order['platform_fee'] : 0);
            $convenience = isset($order['convenience_fee']) ? (float)$order['convenience_fee'] : 0;
            $discount = isset($order['discount']) ? (float)$order['discount'] : 0;
            $promo = isset($order['promo_discount']) ? (float)$order['promo_discount'] : 0;
            $order_total = max(0, ((float)$order['total'] + (float)$order['delivery_charge'] + (float)$order['tax_amount'] + $tip + $platform + $convenience) - $discount - $promo);
        }
        // Total amount actually paid (wallet portion + any online/COD-paid amount). For full-wallet orders final_total can be 0.
        $paid_total = $order_total;
        if ($is_wallet || $wallet_portion >= $order_total) {
            $paid_total = max($wallet_portion, $order_total);
        } else {
            $paid_total = $wallet_portion + max(0, $order_total - $wallet_portion);
        }

        $refund_to_wallet = 0;
        if ($is_cod) {
            // COD: no cash collected online; refund only wallet portion used.
            $refund_to_wallet = $wallet_portion;
        } elseif ((int)$order['payment_status'] == 1 || $is_wallet || $wallet_portion > 0) {
            // Any cancelled paid order (wallet/online/partial): credit paid amount to wallet.
            $refund_to_wallet = $paid_total;
        }

        if ($refund_to_wallet > 0) {
            $current_bal = $this->get_wallet_balance($user_id);
            $new_bal = $current_bal + $refund_to_wallet;
            $this->update_wallet_balance($new_bal, $user_id);
            $this->add_wallet_transaction($user_id, 'credit', $refund_to_wallet, 'Refund credited to wallet for cancelled Order #' . $order_id);
            return array(
                'status' => 'success',
                'is_online' => false,
                'is_wallet' => true,
                'wallet_refunded' => $refund_to_wallet,
                'amount' => $refund_to_wallet,
                'message' => 'Refund credited to wallet balance.'
            );
        }

        if ($is_cod) {
            return array(
                'status' => 'skipped',
                'is_online' => false,
                'wallet_refunded' => 0,
                'amount' => 0,
                'message' => 'Cash on Delivery order; no payment to refund.'
            );
        }

        // Fallback: nothing to refund online.
        $is_paid_to_admin = (strpos($pm, 'paid to admin') !== false || strpos($pm, 'admin') !== false);
        if ($is_paid_to_admin) {
            return array(
                'status' => 'skipped',
                'is_online' => false,
                'wallet_refunded' => $wallet_refunded,
                'amount' => $wallet_refunded,
                'message' => 'Paid to Admin order; payment was collected directly by admin, no online refund needed.'
            );
        }

        // Online payment (Razorpay / other online methods):
        // 1. Check if already refunded or currently processing locally
        $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' AND type = 'refund' AND (status = 'success' OR status = 'process') ORDER BY id DESC LIMIT 1");
        $existing_refund = $this->db->getResult();
        if (!empty($existing_refund)) {
            $ex_status = strtolower(trim($existing_refund[0]['status']));
            $is_proc = ($ex_status === 'process' || stripos($existing_refund[0]['message'], 'processing') !== false);
            return array(
                'status' => $is_proc ? 'processing' : 'already_refunded',
                'rzp_status' => $is_proc ? 'processing' : 'processed',
                'is_online' => true,
                'refund_id' => $existing_refund[0]['txn_id'],
                'amount' => (float)$existing_refund[0]['amount'],
                'message' => $is_proc ? 'Refund is currently processing with customer\'s bank (typically takes 5-7 business days).' : 'Payment has already been refunded.'
            );
        }

        // 2. Find the original captured payment transaction
        $payment_id = '';
        $refund_amount = (float)$order['final_total'];

        if (!empty($manual_payment_id) && strpos(trim($manual_payment_id), 'pay_') === 0) {
            $payment_id = trim($manual_payment_id);
        } else {
            // Priority 1: txn_id starting with pay_
            $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' AND txn_id LIKE 'pay_%' ORDER BY id DESC LIMIT 1");
            $txn_res = $this->db->getResult();

            // Priority 2: payu_txn_id starting with pay_
            if (empty($txn_res) || empty($txn_res[0]['txn_id'])) {
                $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' AND payu_txn_id LIKE 'pay_%' ORDER BY id DESC LIMIT 1");
                $txn_res = $this->db->getResult();
                if (!empty($txn_res) && !empty($txn_res[0]['payu_txn_id'])) {
                    $payment_id = trim($txn_res[0]['payu_txn_id']);
                }
            }

            // Priority 3: any success transaction for this order
            if (empty($payment_id) && (empty($txn_res) || empty($txn_res[0]['txn_id']))) {
                $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' AND LOWER(status) = 'success' ORDER BY id DESC LIMIT 1");
                $txn_res = $this->db->getResult();
            }

            // Priority 4: any transaction for this order
            if (empty($payment_id) && (empty($txn_res) || empty($txn_res[0]['txn_id']))) {
                $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' ORDER BY id DESC LIMIT 1");
                $txn_res = $this->db->getResult();
            }

            if (empty($payment_id) && !empty($txn_res) && !empty($txn_res[0]['txn_id'])) {
                $cand = trim($txn_res[0]['txn_id']);
                if (strpos($cand, 'pay_') === 0) {
                    $payment_id = $cand;
                } elseif (!empty($txn_res[0]['payu_txn_id']) && strpos(trim($txn_res[0]['payu_txn_id']), 'pay_') === 0) {
                    $payment_id = trim($txn_res[0]['payu_txn_id']);
                }
                if (!empty($txn_res[0]['amount']) && (float)$txn_res[0]['amount'] > 0) {
                    $refund_amount = (float)$txn_res[0]['amount'];
                }
            }
        }

        if (empty($payment_id) || strpos($payment_id, 'pay_') !== 0) {
            $msg = 'No valid Razorpay payment transaction (pay_*) found for Order #' . $order_id . '.';
            error_log('[RAZORPAY_REFUND] ' . $msg);
            return array(
                'status' => 'failed',
                'is_online' => true,
                'message' => $msg
            );
        }

        if ($refund_amount <= 0) {
            $refund_amount = (float)$order['final_total'];
        }

        // 3. Fetch Razorpay API keys from settings
        $payment_settings = $this->get_settings('payment_methods', true);
        $keyId = isset($payment_settings['razorpay_key']) ? trim($payment_settings['razorpay_key']) : '';
        $keySecret = isset($payment_settings['razorpay_secret_key']) ? trim($payment_settings['razorpay_secret_key']) : '';

        // Fallback to parcel payment methods if missing
        if (empty($keyId) || empty($keySecret)) {
            $parcel_settings = $this->get_settings('parcel_payment_methods', true);
            if (empty($keyId) && !empty($parcel_settings['razorpay_key'])) {
                $keyId = trim($parcel_settings['razorpay_key']);
            }
            if (empty($keySecret) && !empty($parcel_settings['razorpay_secret_key'])) {
                $keySecret = trim($parcel_settings['razorpay_secret_key']);
            }
        }

        if (empty($keyId) || empty($keySecret)) {
            $msg = 'Razorpay API keys (key ID or secret key) not configured in Admin Settings -> Payment Methods.';
            error_log('[RAZORPAY_REFUND] Order #' . $order_id . ': ' . $msg);
            return array(
                'status' => 'failed',
                'is_online' => true,
                'message' => $msg
            );
        }

        // 4. Call Razorpay Refund API
        $amount_in_paise = (int)round($refund_amount * 100);
        $post_fields = json_encode(array(
            'amount' => $amount_in_paise,
            'reverse_all' => 1,
            'notes' => array(
                'order_id' => (string)$order_id,
                'reason' => 'Order cancelled'
            )
        ));

        $execute_refund = function($p_id, $k_id, $k_sec, $p_fields) {
            $ch = curl_init("https://api.razorpay.com/v1/payments/{$p_id}/refund");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERPWD, "{$k_id}:{$k_sec}");
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $p_fields);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);

            $raw = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            return array('raw' => $raw, 'code' => $code, 'err' => $err);
        };

        $res = $execute_refund($payment_id, $keyId, $keySecret, $post_fields);
        $raw_response = $res['raw'];
        $http_code = $res['code'];
        $curl_err = $res['err'];

        error_log("[RAZORPAY_REFUND] Order #$order_id (Payment: $payment_id): HTTP $http_code. Response: " . $raw_response);

        $rzp_response = json_decode($raw_response, true);

        // If Razorpay returns "The payment has not been captured yet", auto-capture and retry refund
        if ($http_code == 400 && isset($rzp_response['error']['description']) && stripos($rzp_response['error']['description'], 'not been captured') !== false) {
            error_log("[RAZORPAY_REFUND] Order #$order_id payment $payment_id is not captured. Attempting capture now...");
            $ch_cap = curl_init("https://api.razorpay.com/v1/payments/{$payment_id}/capture");
            curl_setopt($ch_cap, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch_cap, CURLOPT_USERPWD, "{$keyId}:{$keySecret}");
            curl_setopt($ch_cap, CURLOPT_POST, true);
            curl_setopt($ch_cap, CURLOPT_POSTFIELDS, json_encode(array('amount' => $amount_in_paise, 'currency' => 'INR')));
            curl_setopt($ch_cap, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
            curl_setopt($ch_cap, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch_cap, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch_cap, CURLOPT_TIMEOUT, 30);
            $raw_cap = curl_exec($ch_cap);
            curl_close($ch_cap);
            error_log("[RAZORPAY_REFUND] Capture response for $payment_id: " . $raw_cap);

            // Retry refund after capture
            $res = $execute_refund($payment_id, $keyId, $keySecret, $post_fields);
            $raw_response = $res['raw'];
            $http_code = $res['code'];
            $curl_err = $res['err'];
            $rzp_response = json_decode($raw_response, true);
        }

        if (($http_code == 200 || $http_code == 201) && !empty($rzp_response['id'])) {
            $refund_id = $rzp_response['id'];
            $refunded_amt = isset($rzp_response['amount']) ? ($rzp_response['amount'] / 100) : $refund_amount;
            $rzp_status = isset($rzp_response['status']) ? strtolower(trim($rzp_response['status'])) : 'processing';
            $rrn = isset($rzp_response['acquirer_data']['rrn']) ? $rzp_response['acquirer_data']['rrn'] : (isset($rzp_response['acquirer_data']['arn']) ? $rzp_response['acquirer_data']['arn'] : '');

            $db_status = ($rzp_status === 'processed') ? 'success' : 'process';
            $msg_text = ($rzp_status === 'processed')
                ? 'Razorpay: Processed (Completed)' . ($rrn ? ' | RRN: ' . $rrn : '') . ' | ID: ' . $refund_id
                : 'Razorpay: Processing (Bank settlement in 5-7 business days)' . ($rrn ? ' | RRN: ' . $rrn : '') . ' | ID: ' . $refund_id;

            // Record refund in transactions table
            $txn_data = array(
                'user_id' => $user_id,
                'order_id' => (string)$order_id,
                'type' => 'refund',
                'txn_id' => $refund_id,
                'payu_txn_id' => $payment_id,
                'amount' => $refunded_amt,
                'status' => $db_status,
                'message' => substr($msg_text, 0, 128),
                'transaction_date' => date('Y-m-d H:i:s')
            );
            $this->db->insert('transactions', $txn_data);

            $user_msg = ($rzp_status === 'processed')
                ? 'Refund of Rs. ' . number_format($refunded_amt, 2) . ' settled successfully.'
                : 'Refund of Rs. ' . number_format($refunded_amt, 2) . ' initiated to customer account. Razorpay status: Processing (Bank settlement in 5-7 business days).';

            return array(
                'status' => ($rzp_status === 'processed') ? 'success' : 'processing',
                'rzp_status' => $rzp_status,
                'is_online' => true,
                'refund_id' => $refund_id,
                'amount' => $refunded_amt,
                'rrn' => $rrn,
                'message' => $user_msg
            );
        } else {
            // Check if already refunded on Razorpay side
            $err_desc = isset($rzp_response['error']['description']) ? $rzp_response['error']['description'] : ($curl_err ? $curl_err : 'Unknown error');
            if (stripos($err_desc, 'already') !== false && stripos($err_desc, 'refund') !== false) {
                $txn_data = array(
                    'user_id' => $user_id,
                    'order_id' => (string)$order_id,
                    'type' => 'refund',
                    'txn_id' => 'rfnd_already_processed',
                    'payu_txn_id' => $payment_id,
                    'amount' => $refund_amount,
                    'status' => 'success',
                    'message' => 'Already refunded on Razorpay',
                    'transaction_date' => date('Y-m-d H:i:s')
                );
                $this->db->insert('transactions', $txn_data);

                return array(
                    'status' => 'already_refunded',
                    'is_online' => true,
                    'amount' => $refund_amount,
                    'message' => 'Payment has already been refunded on Razorpay.'
                );
            }

            // Record failed attempt in transactions table so admin and sales report can see the failure reason
            $fail_data = array(
                'user_id' => $user_id,
                'order_id' => (string)$order_id,
                'type' => 'refund',
                'txn_id' => 'rfnd_failed_' . time(),
                'payu_txn_id' => $payment_id,
                'amount' => $refund_amount,
                'status' => 'failed',
                'message' => substr('Refund failed: ' . $err_desc, 0, 128),
                'transaction_date' => date('Y-m-d H:i:s')
            );
            $this->db->insert('transactions', $fail_data);

            return array(
                'status' => 'failed',
                'is_online' => true,
                'error_code' => isset($rzp_response['error']['code']) ? $rzp_response['error']['code'] : 'RZP_ERROR',
                'message' => 'Razorpay refund failed: ' . $err_desc
            );
        }
    }

    /**
     * Issue an automatic refund for a parcel order when it is cancelled.
     *
     * Rules:
     * - COD / Cash on Delivery: no online refund needed.
     * - Pure Wallet payment: credit order grand_total back to the user's wallet.
     * - Online payment via Razorpay: call Razorpay Refund API
     *   (https://api.razorpay.com/v1/payments/{payment_id}/refund)
     *   using keys stored in settings table, record in transactions table.
     */
    public function refund_parcel_payment($order_id, $manual_payment_id = null) {
        $order_id = (int)$order_id;
        if ($order_id <= 0) {
            return array('status' => 'failed', 'is_online' => false, 'message' => 'Invalid parcel order ID');
        }

        $this->db->sql("SELECT id, user_id, grand_total, total_price, payment_method, payment_status, payment_id, status, wallet_balance FROM parcel_requests WHERE id = $order_id LIMIT 1");
        $res = $this->db->getResult();
        if (empty($res)) {
            return array('status' => 'failed', 'is_online' => false, 'message' => 'Parcel order not found');
        }

        $order = $res[0];
        $user_id = (int)$order['user_id'];
        $pm = strtolower(trim((string)$order['payment_method']));
        $p_status = strtolower(trim((string)$order['payment_status']));
        $is_cod = ($pm === 'cod' || $pm === 'cash on delivery' || strpos($pm, 'cod') === 0);
        $is_wallet = ($pm === 'wallet');
        $wallet_portion = (!empty($order['wallet_balance']) && (float)$order['wallet_balance'] > 0) ? (float)$order['wallet_balance'] : 0.0;
        $order_total = (float)$order['grand_total'];
        if ($order_total <= 0) {
            $order_total = (float)$order['total_price'];
        }
        $paid_total = $order_total;
        if ($is_wallet || $wallet_portion >= $order_total) {
            $paid_total = max($wallet_portion, $order_total);
        } else {
            $paid_total = $wallet_portion + max(0.0, $order_total);
        }

        $refund_to_wallet = 0.0;
        if ($is_cod) {
            $refund_to_wallet = $wallet_portion;
        } elseif ($p_status === 'paid' || $is_wallet || $wallet_portion > 0) {
            $refund_to_wallet = $paid_total;
        }

        if ($refund_to_wallet > 0) {
            // Guard against duplicate wallet refunds for same parcel order
            $this->db->sql("SELECT id FROM wallet_transactions WHERE user_id = '$user_id' AND type = 'credit' AND message LIKE '%cancelled Parcel Order #" . $order_id . "%' LIMIT 1");
            $existing = $this->db->getResult();
            if (!empty($existing)) {
                return array(
                    'status' => 'already_refunded',
                    'is_online' => false,
                    'is_wallet' => true,
                    'amount' => $refund_to_wallet,
                    'message' => 'Parcel order amount already refunded to wallet balance.'
                );
            }
            $current_bal = (float)$this->get_wallet_balance($user_id);
            $new_bal = $current_bal + $refund_to_wallet;
            $this->update_wallet_balance($new_bal, $user_id);
            $this->add_wallet_transaction($user_id, 'credit', $refund_to_wallet, 'Refund credited to wallet for cancelled Parcel Order #' . $order_id);
            return array(
                'status' => 'success',
                'is_online' => false,
                'is_wallet' => true,
                'amount' => $refund_to_wallet,
                'message' => 'Parcel order amount refunded to wallet balance.'
            );
        }

        return array(
            'status' => 'skipped',
            'is_online' => false,
            'amount' => 0,
            'message' => $is_cod ? 'Cash on Delivery parcel order; no online refund required.' : 'Parcel order was not paid; no refund required.'
        );

        // Online payment (Razorpay):
        // 1. Check if already refunded or currently processing in transactions table
        $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' AND (type = 'refund' OR type = 'parcel_refund') AND (status = 'success' OR status = 'process') ORDER BY id DESC LIMIT 1");
        $existing_refund = $this->db->getResult();
        if (!empty($existing_refund)) {
            $ex_status = strtolower(trim($existing_refund[0]['status']));
            $is_proc = ($ex_status === 'process' || stripos($existing_refund[0]['message'], 'processing') !== false);
            return array(
                'status' => $is_proc ? 'processing' : 'already_refunded',
                'rzp_status' => $is_proc ? 'processing' : 'processed',
                'is_online' => true,
                'refund_id' => $existing_refund[0]['txn_id'],
                'amount' => (float)$existing_refund[0]['amount'],
                'message' => $is_proc ? 'Refund is currently processing with customer\'s bank (5-7 business days).' : 'Payment has already been refunded.'
            );
        }

        // 2. Find the original payment ID
        $payment_id = '';
        if (!empty($manual_payment_id) && strpos(trim($manual_payment_id), 'pay_') === 0) {
            $payment_id = trim($manual_payment_id);
        } else {
            $payment_id = trim($order['payment_id']);
            if (empty($payment_id) || strpos($payment_id, 'pay_') !== 0) {
                // Fallback to transactions table
                $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' AND status = 'success' AND txn_id LIKE 'pay_%' ORDER BY id DESC LIMIT 1");
                $txn_res = $this->db->getResult();
                if (!empty($txn_res) && !empty($txn_res[0]['txn_id'])) {
                    $payment_id = trim($txn_res[0]['txn_id']);
                }
            }
        }

        if (empty($payment_id) || strpos($payment_id, 'pay_') !== 0) {
            return array(
                'status' => 'failed',
                'is_online' => true,
                'message' => 'No valid Razorpay payment ID (pay_*) found for this parcel order.'
            );
        }

        $refund_amount = (float)$order['grand_total'];
        if ($refund_amount <= 0) {
            $this->db->sql("SELECT amount FROM transactions WHERE order_id = '$order_id' AND txn_id = '$payment_id' LIMIT 1");
            $amt_res = $this->db->getResult();
            if (!empty($amt_res) && (float)$amt_res[0]['amount'] > 0) {
                $refund_amount = (float)$amt_res[0]['amount'];
            }
        }
        if ($refund_amount <= 0 && (float)$order['total_price'] > 0) {
            $refund_amount = (float)$order['total_price'];
        }

        if ($refund_amount <= 0) {
            return array(
                'status' => 'failed',
                'is_online' => true,
                'message' => 'Invalid refund amount for parcel order.'
            );
        }

        // 3. Fetch Razorpay API keys from settings
        $payment_settings = $this->get_settings('payment_methods', true);
        $keyId = isset($payment_settings['razorpay_key']) ? trim($payment_settings['razorpay_key']) : '';
        $keySecret = isset($payment_settings['razorpay_secret_key']) ? trim($payment_settings['razorpay_secret_key']) : '';

        // Fallback to parcel payment methods if missing
        if (empty($keyId) || empty($keySecret)) {
            $parcel_settings = $this->get_settings('parcel_payment_methods', true);
            if (empty($keyId) && !empty($parcel_settings['razorpay_key'])) {
                $keyId = trim($parcel_settings['razorpay_key']);
            }
            if (empty($keySecret) && !empty($parcel_settings['razorpay_secret_key'])) {
                $keySecret = trim($parcel_settings['razorpay_secret_key']);
            }
        }

        if (empty($keyId) || empty($keySecret)) {
            return array(
                'status' => 'failed',
                'is_online' => true,
                'message' => 'Razorpay API keys not configured in settings.'
            );
        }

        // 4. Call Razorpay Refund API
        $amount_in_paise = (int)round($refund_amount * 100);
        $post_fields = json_encode(array(
            'amount' => $amount_in_paise,
            'reverse_all' => 1,
            'notes' => array(
                'parcel_order_id' => (string)$order_id,
                'reason' => 'Parcel order cancelled'
            )
        ));

        $ch = curl_init("https://api.razorpay.com/v1/payments/{$payment_id}/refund");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, "{$keyId}:{$keySecret}");
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $raw_response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_err = curl_error($ch);
        curl_close($ch);

        $rzp_response = json_decode($raw_response, true);

        if (($http_code == 200 || $http_code == 201) && !empty($rzp_response['id'])) {
            $refund_id = $rzp_response['id'];
            $refunded_amt = isset($rzp_response['amount']) ? ($rzp_response['amount'] / 100) : $refund_amount;
            $rzp_status = isset($rzp_response['status']) ? strtolower(trim($rzp_response['status'])) : 'processing';

            $db_status = ($rzp_status === 'processed') ? 'success' : 'process';
            $msg_text = ($rzp_status === 'processed')
                ? 'Parcel Refund: Processed (Completed) | ID: ' . $refund_id
                : 'Parcel Refund: Processing (Bank settlement in 5-7 business days) | ID: ' . $refund_id;

            // Record refund in transactions table
            $txn_data = array(
                'user_id' => $user_id,
                'order_id' => (string)$order_id,
                'type' => 'refund',
                'txn_id' => $refund_id,
                'payu_txn_id' => $payment_id,
                'amount' => $refunded_amt,
                'status' => $db_status,
                'message' => substr($msg_text, 0, 128),
                'transaction_date' => date('Y-m-d H:i:s')
            );
            $this->db->insert('transactions', $txn_data);

            $user_msg = ($rzp_status === 'processed')
                ? 'Refund of Rs. ' . number_format($refunded_amt, 2) . ' settled successfully.'
                : 'Refund of Rs. ' . number_format($refunded_amt, 2) . ' initiated to customer account. Razorpay status: Processing (Bank settlement in 5-7 business days).';

            return array(
                'status' => ($rzp_status === 'processed') ? 'success' : 'processing',
                'rzp_status' => $rzp_status,
                'is_online' => true,
                'refund_id' => $refund_id,
                'amount' => $refunded_amt,
                'message' => $user_msg
            );
        } else {
            // Check if already refunded on Razorpay side
            $err_desc = isset($rzp_response['error']['description']) ? $rzp_response['error']['description'] : ($curl_err ? $curl_err : 'Unknown error');
            if (stripos($err_desc, 'already') !== false && stripos($err_desc, 'refund') !== false) {
                $txn_data = array(
                    'user_id' => $user_id,
                    'order_id' => (string)$order_id,
                    'type' => 'refund',
                    'txn_id' => 'rfnd_already_processed',
                    'payu_txn_id' => $payment_id,
                    'amount' => $refund_amount,
                    'status' => 'success',
                    'message' => 'Parcel Already refunded on Razorpay',
                    'transaction_date' => date('Y-m-d H:i:s')
                );
                $this->db->insert('transactions', $txn_data);

                return array(
                    'status' => 'already_refunded',
                    'rzp_status' => 'processed',
                    'is_online' => true,
                    'amount' => $refund_amount,
                    'message' => 'Payment has already been refunded on Razorpay.'
                );
            }

            // Record failed attempt in transactions table
            $fail_data = array(
                'user_id' => $user_id,
                'order_id' => (string)$order_id,
                'type' => 'refund',
                'txn_id' => 'rfnd_failed_' . time(),
                'payu_txn_id' => $payment_id,
                'amount' => $refund_amount,
                'status' => 'failed',
                'message' => substr('Parcel refund failed: ' . $err_desc, 0, 128),
                'transaction_date' => date('Y-m-d H:i:s')
            );
            $this->db->insert('transactions', $fail_data);

            return array(
                'status' => 'failed',
                'is_online' => true,
                'error_code' => isset($rzp_response['error']['code']) ? $rzp_response['error']['code'] : 'RZP_ERROR',
                'message' => 'Razorpay refund failed: ' . $err_desc
            );
        }
    }

    /**
     * Check live refund status directly from Razorpay API.
     * Can query using either a refund ID (rfnd_*) or payment ID (pay_*).
     * If order_id is provided, automatically keeps the local transactions table in sync.
     */
    public function check_live_razorpay_refund($refund_id_or_payment_id, $order_id = null, $order_type = 'food') {
        $id = trim((string)$refund_id_or_payment_id);
        if (empty($id)) {
            return array('status' => 'failed', 'message' => 'Refund ID or Payment ID is required.');
        }

        $payment_settings = $this->get_settings('payment_methods', true);
        $keyId = isset($payment_settings['razorpay_key']) ? trim($payment_settings['razorpay_key']) : '';
        $keySecret = isset($payment_settings['razorpay_secret_key']) ? trim($payment_settings['razorpay_secret_key']) : '';
        if (empty($keyId) || empty($keySecret)) {
            $parcel_settings = $this->get_settings('parcel_payment_methods', true);
            if (empty($keyId) && !empty($parcel_settings['razorpay_key'])) {
                $keyId = trim($parcel_settings['razorpay_key']);
            }
            if (empty($keySecret) && !empty($parcel_settings['razorpay_secret_key'])) {
                $keySecret = trim($parcel_settings['razorpay_secret_key']);
            }
        }

        if (empty($keyId) || empty($keySecret)) {
            return array('status' => 'failed', 'message' => 'Razorpay API keys not configured in settings.');
        }

        $is_refund_id = (strpos($id, 'rfnd_') === 0);
        $url = $is_refund_id
            ? "https://api.razorpay.com/v1/refunds/{$id}"
            : "https://api.razorpay.com/v1/payments/{$id}/refunds";

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, "{$keyId}:{$keySecret}");
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($code != 200) {
            $resp = json_decode($raw, true);
            $err_msg = isset($resp['error']['description']) ? $resp['error']['description'] : ($err ?: 'Unable to fetch from Razorpay (HTTP ' . $code . ')');
            return array('status' => 'failed', 'message' => $err_msg, 'http_code' => $code);
        }

        $resp = json_decode($raw, true);
        $item = null;
        if ($is_refund_id) {
            $item = $resp;
        } else {
            if (isset($resp['items']) && is_array($resp['items']) && count($resp['items']) > 0) {
                $item = $resp['items'][0];
            }
        }

        if (empty($item) || empty($item['id'])) {
            return array('status' => 'failed', 'message' => 'No refund found on Razorpay for ' . $id);
        }

        $rzp_status = isset($item['status']) ? strtolower(trim($item['status'])) : 'processing';
        $refund_id = $item['id'];
        $payment_id = isset($item['payment_id']) ? $item['payment_id'] : '';
        $amount = isset($item['amount']) ? ($item['amount'] / 100) : 0;
        $speed = isset($item['speed_processed']) ? $item['speed_processed'] : (isset($item['speed_requested']) ? $item['speed_requested'] : 'normal');
        $rrn = isset($item['acquirer_data']['rrn']) ? $item['acquirer_data']['rrn'] : (isset($item['acquirer_data']['arn']) ? $item['acquirer_data']['arn'] : '');
        $created_at = isset($item['created_at']) ? date('d-m-Y H:i:s', $item['created_at']) : '';

        // Auto-update transactions table if order_id is provided
        if (!empty($order_id)) {
            $oid = (string)$order_id;
            $db_status = ($rzp_status === 'processed') ? 'success' : (($rzp_status === 'failed') ? 'failed' : 'process');
            $status_title = ($rzp_status === 'processed') ? 'Processed (Completed)' : (($rzp_status === 'processing') ? 'Processing (5-7 business days)' : ucfirst($rzp_status));
            $msg_text = 'Razorpay: ' . $status_title . ($rrn ? ' | RRN: ' . $rrn : '') . ' | ID: ' . $refund_id;

            $this->db->sql("SELECT id FROM transactions WHERE order_id = '$oid' AND (txn_id = '$refund_id' OR payu_txn_id = '$payment_id' OR type = 'refund') ORDER BY id DESC LIMIT 1");
            $exist = $this->db->getResult();
            if (!empty($exist)) {
                $t_id = (int)$exist[0]['id'];
                $this->db->sql("UPDATE transactions SET status = '$db_status', message = '" . $this->db->escapeString(substr($msg_text, 0, 128)) . "', txn_id = '$refund_id' WHERE id = $t_id");
            } else {
                $txn_data = array(
                    'user_id' => 0,
                    'order_id' => $oid,
                    'type' => 'refund',
                    'txn_id' => $refund_id,
                    'payu_txn_id' => $payment_id,
                    'amount' => $amount,
                    'status' => $db_status,
                    'message' => substr($msg_text, 0, 128),
                    'transaction_date' => date('Y-m-d H:i:s')
                );
                $this->db->insert('transactions', $txn_data);
            }
        }

        $summary_msg = ($rzp_status === 'processed')
            ? 'Refund completed and settled by customer bank.'
            : (($rzp_status === 'processing')
                ? 'Refund is processing with customer\'s bank (typically takes 5 to 7 business days).'
                : 'Refund failed on bank side.');

        return array(
            'status' => 'success',
            'rzp_status' => $rzp_status,
            'refund_id' => $refund_id,
            'payment_id' => $payment_id,
            'amount' => $amount,
            'speed' => $speed,
            'rrn' => $rrn,
            'created_at' => $created_at,
            'message' => $summary_msg
        );
    }

    /**
     * Get consolidated refund and payment details for any order (food or parcel).
     * Used by Food Order Detail (order-detail.php) and Parcel Order Detail (parcel-request-status-update.php).
     */
    public function get_order_refund_details($order_id, $order_type = 'food') {
        $order_id = (int)$order_id;
        $order_type = ($order_type === 'parcel') ? 'parcel' : 'food';

        $is_cancelled = false;
        $payment_method = '';
        $payment_status = '';
        $payment_id = '';
        $order_amount = 0;
        $user_id = 0;

        if ($order_type === 'parcel') {
            $this->db->sql("SELECT id, user_id, grand_total, total_price, payment_method, payment_status, payment_id, status FROM parcel_requests WHERE id = $order_id LIMIT 1");
            $res = $this->db->getResult();
            if (!empty($res)) {
                $row = $res[0];
                $user_id = (int)$row['user_id'];
                $payment_method = trim($row['payment_method']);
                $payment_status = trim($row['payment_status']);
                $payment_id = trim($row['payment_id']);
                $order_amount = (float)$row['grand_total'] > 0 ? (float)$row['grand_total'] : (float)$row['total_price'];
                $is_cancelled = (strtolower(trim($row['status'])) === 'cancelled');
            }
        } else {
            $this->db->sql("SELECT id, user_id, payment_method, payment_status, total, delivery_charge, tax_amount, wallet_balance, final_total, status, active_status FROM orders WHERE id = $order_id LIMIT 1");
            $res = $this->db->getResult();
            if (!empty($res)) {
                $row = $res[0];
                $user_id = (int)$row['user_id'];
                $payment_method = trim($row['payment_method']);
                $payment_status = trim($row['payment_status']);
                $order_amount = (float)$row['final_total'] > 0 ? (float)$row['final_total'] : ((float)$row['total'] + (float)$row['delivery_charge'] + (float)$row['tax_amount']);
                $act_status = strtolower(trim($row['active_status']));
                $is_cancelled = ($act_status === 'cancelled');
                if (!$is_cancelled && !empty($row['status'])) {
                    $st_arr = json_decode($row['status'], true);
                    if (is_array($st_arr)) {
                        foreach ($st_arr as $st) {
                            if (isset($st[0]) && strtolower($st[0]) === 'cancelled') {
                                $is_cancelled = true;
                                break;
                            }
                        }
                    }
                }
            }
        }

        $pm_lower = strtolower($payment_method);
        $is_cod = ($pm_lower === 'cod' || $pm_lower === 'cash on delivery');
        $is_wallet = ($pm_lower === 'wallet');
        $is_online = (!$is_cod && !$is_wallet && !empty($payment_method));

        // Fetch transactions for this order
        $this->db->sql("SELECT * FROM transactions WHERE order_id = '$order_id' ORDER BY id DESC");
        $txns = $this->db->getResult();

        $refund_txn = null;
        $failed_refund_txn = null;

        if (is_array($txns)) {
            foreach ($txns as $t) {
                $t_type = strtolower(trim((string)$t['type']));
                $t_status = strtolower(trim((string)$t['status']));
                $t_msg = strtolower(trim((string)$t['message']));

                // Look for payment ID if not already known
                if (empty($payment_id)) {
                    if (strpos((string)$t['txn_id'], 'pay_') === 0) {
                        $payment_id = trim($t['txn_id']);
                    } elseif (strpos((string)$t['payu_txn_id'], 'pay_') === 0) {
                        $payment_id = trim($t['payu_txn_id']);
                    }
                }

                if (($t_type === 'refund' || $t_type === 'parcel_refund') && $refund_txn === null) {
                    if ($t_status === 'success' || $t_status === 'process' || stripos($t_msg, 'processing') !== false) {
                        $refund_txn = $t;
                    } elseif ($t_status === 'failed' && $failed_refund_txn === null) {
                        $failed_refund_txn = $t;
                    }
                }
            }
        }

        $refund_state = 'none'; // 'processed', 'processing', 'failed', 'not_refunded', 'wallet_refunded', 'cod_skipped', 'none'
        $refund_id = '';
        $refund_amount = 0;
        $refund_date = '';
        $refund_message = '';

        $rrn = '';
        if ($refund_txn !== null) {
            $r_st = strtolower(trim((string)$refund_txn['status']));
            $r_msg = strtolower(trim((string)$refund_txn['message']));
            $is_proc = ($r_st === 'process' || stripos($r_msg, 'processing') !== false);
            $refund_state = $is_proc ? 'processing' : 'processed';
            $refund_id = $refund_txn['txn_id'];
            $refund_amount = (float)$refund_txn['amount'];
            $refund_date = $refund_txn['transaction_date'];
            $refund_message = $refund_txn['message'];
            if (preg_match('/RRN:\s*([0-9a-zA-Z]+)/i', $refund_message, $m)) {
                $rrn = $m[1];
            }
        } elseif ($failed_refund_txn !== null) {
            $refund_state = 'failed';
            $refund_id = $failed_refund_txn['txn_id'];
            $refund_amount = (float)$failed_refund_txn['amount'];
            $refund_date = $failed_refund_txn['transaction_date'];
            $refund_message = $failed_refund_txn['message'];
        } elseif ($is_cancelled) {
            if ($is_cod) {
                $refund_state = 'cod_skipped';
            } elseif ($is_wallet) {
                $refund_state = 'wallet_refunded';
            } elseif ($is_online) {
                $refund_state = 'not_refunded';
            }
        }

        $can_retry = ($is_cancelled && $is_online && in_array($refund_state, array('not_refunded', 'failed')));
        $can_sync = ($is_online && (!empty($refund_id) || !empty($payment_id)));

        return array(
            'order_id' => $order_id,
            'order_type' => $order_type,
            'user_id' => $user_id,
            'is_cancelled' => $is_cancelled,
            'payment_method' => $payment_method ?: 'Online',
            'payment_status' => $payment_status,
            'payment_id' => $payment_id,
            'order_amount' => $order_amount,
            'is_online' => $is_online,
            'is_cod' => $is_cod,
            'is_wallet' => $is_wallet,
            'refund_state' => $refund_state,
            'refund_id' => $refund_id,
            'rrn' => $rrn,
            'refund_amount' => $refund_amount > 0 ? $refund_amount : $order_amount,
            'refund_date' => $refund_date,
            'refund_message' => $refund_message,
            'can_retry' => $can_retry,
            'can_sync' => $can_sync
        );
    }

    public function record_admin_session($admin_id, $session_key, $max_concurrent = 5) {
        $admin_id = (int)$admin_id;
        $session_key = $this->db->escapeString(trim((string)$session_key));
        if ($admin_id <= 0 || empty($session_key)) {
            return false;
        }

        // 1. Keep legacy column updated so any old direct queries still see the latest key
        $this->db->sql("UPDATE `admin` SET `web_login` = '$session_key' WHERE `id` = $admin_id");

        // 2. Insert new session into admin_sessions
        $this->db->sql("INSERT INTO `admin_sessions`(`admin_id`, `session_key`, `created_at`) VALUES ($admin_id, '$session_key', NOW())");

        // 3. Keep latest N active sessions for this admin (prune older ones beyond $max_concurrent)
        $max_concurrent = max(1, (int)$max_concurrent);
        $this->db->sql("DELETE FROM `admin_sessions` WHERE `admin_id` = $admin_id AND `id` NOT IN (
            SELECT `id` FROM (
                SELECT `id` FROM `admin_sessions` WHERE `admin_id` = $admin_id ORDER BY `id` DESC LIMIT $max_concurrent
            ) AS recent_sessions
        )");

        return true;
    }

    public function validate_admin_session($admin_id, $session_key) {
        $admin_id = (int)$admin_id;
        $session_key = $this->db->escapeString(trim((string)$session_key));
        if ($admin_id <= 0 || empty($session_key)) {
            return false;
        }

        // First check in admin_sessions
        $this->db->sql("SELECT `id` FROM `admin_sessions` WHERE `admin_id` = $admin_id AND `session_key` = '$session_key' LIMIT 1");
        $res = $this->db->getResult();
        if (!empty($res)) {
            return true;
        }

        // Fallback to admin.web_login for backward compatibility
        $this->db->sql("SELECT`id` FROM `admin` WHERE `id` = $admin_id AND `web_login` = '$session_key' LIMIT 1");
        $resLegacy = $this->db->getResult();
        if (!empty($resLegacy)) {
            // Alsoregister it in admin_sessions so it's tracked
            $this->db->sql("INSERT INTO `admin_sessions` (`admin_id`, `session_key`, `created_at`) VALUES ($admin_id, '$session_key', NOW())");
            return true;
        }

        return false;
    }

    public function remove_admin_session($admin_id, $session_key) {
        $admin_id = (int)$admin_id;
        $session_key = $this->db->escapeString(trim((string)$session_key));
        if ($admin_id <= 0 || empty($session_key)) {
            return false;
        }

        $this->db->sql("DELETE FROM `admin_sessions` WHERE `admin_id` = $admin_id AND `session_key` = '$session_key'");
        return true;
    }

    /**
     * Ensure users table has app_version, device_model, and os_version columns.
     */
    public function ensure_users_device_columns($db = null) {
        static $checked = false;
        if ($checked) {
            return;
        }
        $target_db = $db ? $db : $this->db;
        $columns = [
            'app_version' => 'VARCHAR(50) DEFAULT NULL',
            'device_model' => 'VARCHAR(100) DEFAULT NULL',
            'os_version' => 'VARCHAR(50) DEFAULT NULL',
        ];
        foreach ($columns as $col => $definition) {
            $target_db->sql("SHOW COLUMNS FROM `users` LIKE '$col'");
            $exists = $target_db->getResult();
            if (empty($exists)) {
                $target_db->sql("ALTER TABLE `users` ADD COLUMN `$col` $definition");
            }
        }
        $checked = true;
    }

    /**
     * Build escaped SQL SET clauses for non-empty device fields from request data.
     */
    public function collect_device_info_set_clauses($db = null, $source = null) {
        $target_db = $db ? $db : $this->db;
        $data = is_array($source) ? $source : $_POST;
        $clauses = [];
        $fields = [
            'app_version' => 50,
            'device_model' => 100,
            'os_version' => 50,
        ];
        foreach ($fields as $field => $max_len) {
            if (isset($data[$field])) {
                $val = trim((string)$this->xss_clean($data[$field]));
                if ($val !== '') {
                    if (strlen($val) > $max_len) {
                        $val = substr($val, 0, $max_len);
                    }
                    $escaped = $target_db->escapeString($val);
                    $clauses[] = "`$field` = '$escaped'";
                }
            }
        }
        return $clauses;
    }

    /**
     * Persist app_version, device_model, and os_version onto users row when supplied.
     */
    public function update_user_device_info($user_id, $db = null, $source = null) {
        $uid = (int)$user_id;
        if ($uid <= 0) {
            return;
        }
        $target_db = $db ? $db : $this->db;
        $clauses = $this->collect_device_info_set_clauses($target_db, $source);
        if (!empty($clauses)) {
            $this->ensure_users_device_columns($target_db);
            $target_db->sql("UPDATE `users` SET " . implode(', ', $clauses) . " WHERE `id` = '$uid'");
        }
    }

}
?>
