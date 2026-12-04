
<?php
session_start();

if (
    !isset($_SESSION['id'], $_SESSION['user'], $_SESSION['role']) ||
    (int) $_SESSION['id'] <= 0 ||
    trim((string) $_SESSION['user']) === '' ||
    trim((string) $_SESSION['role']) === ''
) {
    http_response_code(401);
    exit('Not authenticated.');
}

include('../includes/crud.php');

include('../api-firebase/send-email.php');
$db = new Database();
$db->connect();

if (
    !isset($_SESSION['secretkey']) ||
    (int) $_SESSION['secretkey'] <= 0
) {
    $db->disconnect();
    http_response_code(401);
    exit('Invalid session. Please log in again.');
}

$sessionId = (int) $_SESSION['id'];
$sessionUser = $db->escapeString((string) $_SESSION['user']);
$sessionRole = $db->escapeString((string) $_SESSION['role']);
$sessionKey = (int) $_SESSION['secretkey'];

$db->sql(
    "SELECT id FROM admin
     WHERE id = " . $sessionId . "
       AND username = '" . $sessionUser . "'
       AND role = '" . $sessionRole . "'
       AND (web_login = " . $sessionKey . " OR id IN (SELECT admin_id FROM admin_sessions WHERE session_key = '" . $sessionKey . "'))
     LIMIT 1"
);

$validSession = $db->getResult();

if (empty($validSession)) {
    $db->disconnect();
    http_response_code(401);
    exit('Session is no longer valid. Please log in again.');
}

$db->sql("SET NAMES 'utf8'");
$auth_username = $db->escapeString($_SESSION["user"]);

include_once('../includes/custom-functions.php');
include_once('../includes/zone-functions.php');
include_once('../api-firebase/order-helper.php');
$fn = new custom_functions;
$function = new custom_functions;
$permissions = $fn->get_permissions($_SESSION['id']);
$config = $fn->get_configurations();
if(isset($config['system_timezone']) && isset($config['system_timezone_gmt'])){
    date_default_timezone_set($config['system_timezone']);
    $db->sql("SET `time_zone` = '".$config['system_timezone_gmt']."'");
}else{
    date_default_timezone_set('Asia/Kolkata');
    $db->sql("SET `time_zone` = '+05:30'");
}
/**
 * Per-zone fee inputs are parsed by zn_read_fee_inputs() in
 * includes/zone-functions.php, which is unit testable on its own.
 */
function upload_compressed_image($file, $prefix, $max_width = 800){
    if (empty($file) || !is_array($file) || !isset($file['error'])) {
        return '';
    }
    if ($file['error'] != 0) {
        return '';
    }
    if ($file['size'] > 2*1024*1024) {
        return 'invalid';
    }
    if (empty($file['tmp_name']) || !is_file($file['tmp_name'])) {
        return 'invalid';
    }
    $allowed_types = array('image/jpeg','image/jpg','image/png','image/webp');
    $file_mime = mime_content_type($file['tmp_name']);
    if (!in_array($file_mime, $allowed_types)) {
        return 'invalid';
    }
    switch ($file_mime) {
        case 'image/jpeg':
        case 'image/jpg':
            $src = @imagecreatefromjpeg($file['tmp_name']);
            break;
        case 'image/png':
            $src = @imagecreatefrompng($file['tmp_name']);
            break;
        case 'image/webp':
            $src = @imagecreatefromwebp($file['tmp_name']);
            break;
        default:
            return 'invalid';
    }
    if (!$src) {
        return 'invalid';
    }
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w <= 0 || $h <= 0) {
        imagedestroy($src);
        return 'invalid';
    }
    $new_w = min($w, $max_width);
    $new_h = (int) round($new_w * $h / $w);
    $dst = imagecreatetruecolor($new_w, $new_h);
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $new_w, $new_h, $white);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $new_w, $new_h, $w, $h);

    $dir = '../upload/delivery_boys/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $filename = $prefix.'_'.time().'_'.rand(1000, 9999).'.jpg';
    $path = $dir.$filename;
    imagejpeg($dst, $path, 65);
    imagedestroy($src);
    imagedestroy($dst);
    if (!file_exists($path)) {
        return 'invalid';
    }
    return 'upload/delivery_boys/'.$filename;
}

function checkadmin($auth_username){
    $db = new Database();
    $db->connect();
    $db->sql("SELECT `username` FROM `admin` WHERE `username`='$auth_username' LIMIT 1");
    $res = $db->getResult();
    if(!empty($res)){
		return true;
	} else {
		return false;
	}
}

if(isset($_POST['change_category'])){
    if($permissions['subcategories']['read']==1){
        $category_id = $db->escapeString($fn->xss_clean($_POST['category_id']));
        if($category_id == ''){
            $sql = "SELECT * FROM subcategory";
        }else{
            $sql = "SELECT * FROM subcategory WHERE category_id=".$category_id;
        }
    }else{
        echo "<option value=''>--Select Subcategory--</option>";
        return false;
    }
   
    $db->sql($sql);
    $res = $db->getResult();
    if(!empty($res)){
        foreach($res as $row){
            echo "<option value=".$row['id'].">".$row['name']."</option>";
        }
    }else{
        echo "<option value=0>No Sub Category</option>";
    }
}
if(isset($_POST['loyalty_conversion_type'])){
    $loyalty_conversion=$_POST['loyalty_conversion'];
    
    $query1 = "UPDATE loyalty_conversion SET loyalty_conversion = " . $loyalty_conversion . " WHERE id =1 ";              
    $db->sql($query1);
    $res = $db->getResult();
    
}
if(isset($_POST['changecustomerpass'])){
    if(($_POST['newpassword'] !="") || ($_POST['confirmpassword'] != "" )){
    $new_password = md5($_POST['newpassword']);
	$confirm_password = md5($_POST['confirmpassword']);
	$id=$_POST['customerid'];
	if($new_password==$confirm_password){
	    $sql_query = "UPDATE users SET password = '".$new_password."' WHERE id =".$id;
    // Execute query
    $db->sql($sql_query);
    // store result 
    $update_result = $db->getResult();
    if(!empty($update_result)){
       echo "password not updated";
    }
    else{
       echo "password updated successfully";
    }
	}else{
	   echo "password incorrect"; 
	}
   }else{
      echo "password incorrect"; 
   }
}

if(isset($_POST['categoryorder'])){
    if($permissions['subcategories']['read']==1){
        $category_id = $db->escapeString($fn->xss_clean($_POST['category_id']));
    if($category_id == ''){
        $sql = "SELECT * FROM subcategory";
    }else{
         $sql = "SELECT * FROM subcategory WHERE category_id=".$category_id." ORDER BY `sub_cat_priority` ASC";
    }
   
    $db->sql($sql);
    $res = $db->getResult();
    if(!empty($res)){
            
             foreach($res as $sub_top) {  
               echo "<li class='ordering' id='recordsArray1_".$sub_top['id']."'>".$sub_top['name']."</li>"; 
               } 
             
    }else{
        echo "<option value=0>No Sub Category</option>";
    }
}else{
    echo "<option value=''>All</option>";
}
}

if(isset($_POST['category'])){
    if($permissions['subcategories']['read']==1){
        $category_id = $db->escapeString($fn->xss_clean($_POST['category_id']));
    if($category_id == ''){
        $sql = "SELECT * FROM subcategory";
    }else{
         $sql = "SELECT * FROM subcategory WHERE category_id=".$category_id;
    }
   
    $db->sql($sql);
    $res = $db->getResult();
    if(!empty($res)){
        echo "<option value=''>All</option>";
        foreach($res as $row){
            echo "<option value=".$row['id'].">".$row['name']."</option>";
        }
    }else{
        echo "<option value=0>No Sub Category</option>";
    }
}else{
    echo "<option value=''>All</option>";
}
}
if(isset($_POST['subcategory'])){
        $subcategory_id = $db->escapeString($fn->xss_clean($_POST['subcategory_id']));
    if($subcategory_id == ''){
        $sql = "SELECT * FROM products";
    }else{
         $sql = "SELECT * FROM products WHERE subcategory_id=".$subcategory_id;
    }
   
    $db->sql($sql);
    $res = $db->getResult();
    if(!empty($res)){
        foreach($res as $row){
            echo "<option value=".$row['id'].">".$row['name']."</option>";
        }
    }else{
        echo "<option value=0>No Products</option>";
    }
}

if(isset($_POST['find_subcategory'])){
	$category_id = $db->escapeString($fn->xss_clean($_POST['category_id']));
   
    $sql = "SELECT * FROM subcategory WHERE category_id=".$category_id;
    $db->sql($sql);
    $res = $db->getResult();
    if(!empty($res)){
        foreach($res as $row){
            echo "<option value=".$row['id'].">".$row['name']."</option>";
        }
    }else{
        echo "<option value=0>No Sub Category</option>";
    }
}

if(isset($_POST['delete_variant'])){
    $id = $db->escapeString($fn->xss_clean($_POST['id']));
    $sql="DELETE FROM product_variant WHERE id=".$id;
    $db->sql($sql);
}

if(isset($_POST['delete_product'])){
    $id = $db->escapeString($fn->xss_clean($_POST['id']));
    $sql="DELETE FROM products WHERE id=".$id;
    $db->sql($sql);
    $sql="DELETE FROM product_variant WHERE product_id=".$id;
    $db->sql($sql);
    $sql="DELETE FROM carts WHERE product_id=".$id;
    $db->sql($sql);
}

if(isset($_POST['active_product'])){
    $id = $db->escapeString($fn->xss_clean($_POST['id']));
    $sql="UPDATE products SET is_active = '1' WHERE id=".$id;
    $db->sql($sql);
}

if(isset($_POST['delete_order'])){
    $id = $db->escapeString($fn->xss_clean($_POST['id']));
    $db->delete($orders,id==$id);
}

if(isset($_POST['system_configurations'])){    
    if($permissions['settings']['update']==0){
        echo '<label class="alert alert-danger">You have no permission to update settings</label>';
        return false;
    }
    $date = $db->escapeString(date('Y-m-d'));
    // $data = $fn->get_settings('currency');
    $currency = empty($_POST['currency'])?'₹':$db->escapeString($fn->xss_clean($_POST['currency']));
    // if(empty($data)){
    //     $sql = "INSERT INTO `settings`(`variable`, `value`) VALUES ('currency','$currency')";
    //     $db->sql($sql);
    //     $message = "<div class='alert alert-success'> Settings updated successfully!</div>";
    // }else{
        $sql = "UPDATE `settings` SET `value`='".$currency."' WHERE `variable`='currency'";
        $db->sql($sql);
        $message = "<div class='alert alert-success'> Settings updated successfully!</div>";
    // }
    $_POST['system_timezone_gmt'] = (trim($_POST['system_timezone_gmt']) == '00:00') ? "+".trim($db->escapeString($fn->xss_clean($_POST['system_timezone_gmt']))) : $db->escapeString($fn->xss_clean($_POST['system_timezone_gmt']));
    
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['current_version'])))){
        $_POST['current_version']=0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['minimum_version_required'])))){
        $_POST['minimum_version_required'] = 0;
    }
    if(isset($_POST['delivery_boy_current_version']) && preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['delivery_boy_current_version'])))){
        $_POST['delivery_boy_current_version'] = 0;
    }
    if(isset($_POST['delivery_boy_min_version']) && preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['delivery_boy_min_version'])))){
        $_POST['delivery_boy_min_version'] = 0;
    }
    if(isset($_POST['seller_current_version']) && preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['seller_current_version'])))){
        $_POST['seller_current_version'] = 0;
    }
    if(isset($_POST['seller_min_version']) && preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['seller_min_version'])))){
        $_POST['seller_min_version'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['delivery_charge'])))){
        $_POST['delivery_charge'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['min-refer-earn-order-amount'])))){
        $_POST['min-refer-earn-order-amount'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['min_amount'])))){
        $_POST['min_amount'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['max-refer-earn-amount'])))){
        $_POST['max-refer-earn-amount'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['minimum-withdrawal-amount'])))){
        $_POST['minimum-withdrawal-amount'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['refer-earn-bonus'])))){
        $_POST['refer-earn-bonus'] = 0;
    }
    if(preg_match("/[a-z]/i", $db->escapeString($fn->xss_clean($_POST['tax'])))){
        $_POST['tax'] = 0;
    }
    // Handle admin UPI QR code image upload & preserve existing
    $prev_settings_sql = "SELECT value FROM settings WHERE variable='system_timezone' LIMIT 1";
    $db->sql($prev_settings_sql);
    $prev_res = $db->getResult();
    $prev_cfg = (!empty($prev_res) && !empty($prev_res[0]['value'])) ? json_decode($prev_res[0]['value'], true) : array();

    if (isset($_FILES['admin_upi_qr_code']) && !empty($_FILES['admin_upi_qr_code']['name']) && $_FILES['admin_upi_qr_code']['error'] == 0) {
        $allowedExts = array("gif", "jpeg", "jpg", "png", "webp");
        $tmp = explode('.', $_FILES['admin_upi_qr_code']['name']);
        $ext = strtolower(end($tmp));
        if (in_array($ext, $allowedExts)) {
            $target_path = '../dist/img/';
            $filename = "upi_qr_code." . $ext;
            $full_path = $target_path . $filename;
            if (file_exists($full_path)) {
                @unlink($full_path);
            }
            if (move_uploaded_file($_FILES["admin_upi_qr_code"]["tmp_name"], $full_path)) {
                $_POST['admin_upi_qr_code'] = $filename;
                $db->sql("SELECT id FROM settings WHERE variable='admin_upi_qr_code'");
                if (!empty($db->getResult())) {
                    $db->sql("UPDATE settings SET value='$filename' WHERE variable='admin_upi_qr_code'");
                } else {
                    $db->sql("INSERT INTO settings (variable, value) VALUES ('admin_upi_qr_code', '$filename')");
                }
            }
        }
    } else if (!empty($prev_cfg['admin_upi_qr_code'])) {
        $_POST['admin_upi_qr_code'] = $prev_cfg['admin_upi_qr_code'];
    }

    if (isset($_POST['admin_upi_id'])) {
        $db->sql("SELECT value FROM settings WHERE variable='payment_methods' LIMIT 1");
        $pm_res = $db->getResult();
        if (!empty($pm_res) && !empty($pm_res[0]['value'])) {
            $pm_data = json_decode($pm_res[0]['value'], true);
            if (is_array($pm_data)) {
                $pm_data['upi_id'] = $_POST['admin_upi_id'];
                if (isset($_POST['admin_upi_name'])) {
                    $pm_data['upi_secret_key'] = $_POST['admin_upi_name'];
                }
                $pm_json = $db->escapeString(json_encode($pm_data));
                $db->sql("UPDATE settings SET value='$pm_json' WHERE variable='payment_methods'");
            }
        }
    }

    $clean_post = $fn->xss_clean_array($_POST);
    $landing_preserve_keys = array(
        'facebook_url',
        'facebook_status',
        'instagram_url',
        'instagram_status',
        'youtube_url',
        'youtube_status',
        'show_whatsapp_floating_btn',
        'whatsapp_floating_msg',
        'landing_services',
        'show_seller_login_btn',
    );
    foreach ($landing_preserve_keys as $lp_key) {
        if (!isset($clean_post[$lp_key]) && isset($prev_cfg[$lp_key])) {
            $clean_post[$lp_key] = $prev_cfg[$lp_key];
        }
    }

    $settings_value = $db->escapeString(json_encode($clean_post));
    $sql = "UPDATE settings SET value='". $settings_value ."' WHERE variable='system_timezone'";
    $db->sql($sql);
    $res = $db->getResult();
    // $sql_currency = "UPDATE settings SET value='".$_POST['currency']."' WHERE variable='currency'";
    // $db->sql($sql_currency);
    $sql_logo="select value from `settings` where variable='Logo' OR variable='logo'";
    $db->sql($sql_logo);
    $res_logo = $db->getResult();
    // print_r($res_logo[0]['value']);  
    $file_name=$_FILES['logo']['name'];
    // if($_FILES['logo']['size'] > 0){
          // print_r($res_logo[0]['value']); 
    $allowedExts = array("gif", "jpeg", "jpg", "png");
    $tmp = explode('.', $file_name);
    $ext = end($tmp);
    
    if(!(in_array($ext, $allowedExts))){
            $message = "Image type is invalid! Please upload proper image!<br/>";
        }else{
            $old_image = '../dist/img/'.$res_logo[0]['value'];
            // echo $old_image;
            if(file_exists($old_image)){
                unlink($old_image);
            }
            
            $target_path = '../dist/img/';
            $filename = "logo.".strtolower($ext);
            $full_path = $target_path.''.$filename;
            // echo $full_path;
            if(!move_uploaded_file($_FILES["logo"]["tmp_name"], $full_path)){
                $message = "Image could not be uploaded<br/>";
            }else{
                //Update Logo - id = 5
                $sql = "UPDATE `settings` SET `value`='".$filename."' WHERE `variable` = 'logo'";
                $db->sql($sql);
            }
        }
        
        
    $sql_seal="select value from `settings` where variable='Store_seal' OR variable='store_seal'";
    $db->sql($sql_seal);
    $res_seal = $db->getResult();
    // print_r($_FILES['store_seal']);die;;  
    $file_name=$_FILES['store_seal']['name'];
    // if($_FILES['logo']['size'] > 0){
    // print_r($res_logo[0]['value']); 
    $allowedExts = array("gif", "jpeg", "jpg", "png");
    $tmp = explode('.', $file_name);
    $ext = end($tmp);
    
    if(!(in_array($ext, $allowedExts))){
        $message = "Image type is invalid! Please upload proper image!<br/>";
    }else{
        $old_image = '../dist/img/'.$res_seal[0]['value'];
         //echo $old_image;
        if(file_exists($old_image)){
            unlink($old_image);
        }
        
        $target_path = '../dist/img/';
        $filename = "seal.".strtolower($ext);
        $full_path = $target_path.''.$filename;
        //echo $full_path;die;
        
        if(!move_uploaded_file($_FILES["store_seal"]["tmp_name"], $full_path)){
            $message = "Image could not be uploaded<br/>";
        }else{
            //Update seal - id = 5
            $sql = "UPDATE `settings` SET `value`='".$filename."' WHERE `variable` = 'store_seal'";
            $db->sql($sql);
        }
    }
            
        // }

echo "<p class='alert alert-success'>Settings Saved!</p>";
}
if(isset($_POST['add_zone']) && $_POST['add_zone']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($_SESSION['role'] != 'super admin' && (!isset($permissions['zones']['create']) || $permissions['zones']['create']==0)){
        echo '<label class="alert alert-danger">You have no permission to create zones</label>';
        return false;
    }
    $name = $db->escapeString($fn->xss_clean($_POST['name']));
    $raw_poly = !empty($_POST['polygon']) ? $_POST['polygon'] : '[]';
    $status = (!empty($_POST['status']) && $_POST['status']==1) ? 1 : 0;
    if (empty($name)) {
        echo '<label class="alert alert-danger">Zone name is required!</label>';
        return false;
    }
    $decoded_poly = @json_decode($raw_poly, true);
    if (!is_array($decoded_poly) || count($decoded_poly) < 3) {
        echo '<label class="alert alert-danger">Zone boundary must be a valid polygon with at least 3 points (JSON array of [lat,lng] pairs).</label>';
        return false;
    }
    $poly = $db->escapeString(json_encode($decoded_poly));
    $fee_problems = array();
    $zone_fees = zn_read_fee_inputs($_POST, $fee_problems);
    if (!empty($fee_problems)) {
        echo '<label class="alert alert-danger">Zone fees must be zero or a positive number. The zone was saved using the global fees.</label>';
    }

    $sql = "INSERT INTO zone (name,polygon,status,platform_fee,convenience_fee) VALUES('$name','$poly','$status',".$zone_fees['platform_fee'].",".$zone_fees['convenience_fee'].")";
    if($db->sql($sql)){
        echo '<label class="alert alert-success">Zone Added Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occurred! Please try again.</label>';
    }
}
if(isset($_POST['update_zone']) && $_POST['update_zone']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($_SESSION['role'] != 'super admin' && (!isset($permissions['zones']['update']) || $permissions['zones']['update']==0)){
        echo '<label class="alert alert-danger">You have no permission to update zones</label>';
        return false;
    }
    $id = $db->escapeString($fn->xss_clean($_POST['zone_id']));
    $name = $db->escapeString($fn->xss_clean($_POST['name']));
    $raw_poly = !empty($_POST['polygon']) ? $_POST['polygon'] : '[]';
    $status = (!empty($_POST['status']) && $_POST['status']==1) ? 1 : 0;
    if (empty($name)) {
        echo '<label class="alert alert-danger">Zone name is required!</label>';
        return false;
    }
    $decoded_poly = @json_decode($raw_poly, true);
    if (!is_array($decoded_poly) || count($decoded_poly) < 3) {
        echo '<label class="alert alert-danger">Zone boundary is not a valid polygon (min 3 points).</label>';
        return false;
    }
    $polygon = $db->escapeString(json_encode($decoded_poly));

    // Fees are managed from Zone Settings, so editing the boundary/name/status
    // here must never overwrite a zone's stored fee values.
    $sql = "UPDATE zone SET name='$name', polygon='$polygon', status='$status' WHERE id=".$id;
    if($db->sql($sql)){
        echo '<label class="alert alert-success">Zone Updated Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occurred! Please try again.</label>';
    }
}
if(isset($_POST['update_zone_settings']) && $_POST['update_zone_settings']==1){
    if(!checkadmin($auth_username)){
        echo '<label class="alert alert-danger">Access denied - You are not authorized to access this page.</label>';
        return false;
    }
    if($_SESSION['role'] != 'super admin' && (!isset($permissions['zones']['update']) || $permissions['zones']['update']==0)){
        echo '<label class="alert alert-danger">You have no permission to update zones</label>';
        return false;
    }
    $id = (int)$db->escapeString($fn->xss_clean($_POST['zone_id']));
    if($id <= 0){
        echo '<label class="alert alert-danger">Invalid zone selected!</label>';
        return false;
    }
    $text = $db->escapeString($fn->xss_clean(!empty($_POST['announcement_text']) ? $_POST['announcement_text'] : ''));
    $enabled = (!empty($_POST['announcement_enabled']) && $_POST['announcement_enabled']==1) ? 1 : 0;
    $auto = (!empty($_POST['announcement_auto_weather']) && $_POST['announcement_auto_weather']==1) ? 1 : 0;

    $fee_problems = array();
    $zone_fees = zn_read_fee_inputs($_POST, $fee_problems);

    $set_clause = "announcement_text='".$text."', announcement_enabled=".$enabled.", announcement_auto_weather=".$auto.", platform_fee=".$zone_fees['platform_fee'].", convenience_fee=".$zone_fees['convenience_fee'];

    // Nearby-stores radius is only written once the migration that adds the
    // column has been run, so saving the other zone settings never breaks.
    $db->sql("SHOW COLUMNS FROM `zone` LIKE 'nearby_radius_km'");
    if (!empty($db->getResult())) {
        $set_clause .= ", nearby_radius_km=".zn_read_optional_number($_POST, 'nearby_radius_km', $fee_problems);
    }

    // Daily service window (user app "we are closed" popup). Guarded the same
    // way so the modal keeps saving before the migration has been run.
    $db->sql("SHOW COLUMNS FROM `zone` LIKE 'service_open_time'");
    if (!empty($db->getResult())) {
        $set_clause .= ", service_open_time=".zn_read_optional_time($_POST, 'service_open_time', $fee_problems);
        $set_clause .= ", service_close_time=".zn_read_optional_time($_POST, 'service_close_time', $fee_problems);
    }

    $sql = "UPDATE zone SET ".$set_clause." WHERE id=".$id;
    if($db->sql($sql)){
        echo '<label class="alert alert-success">Zone settings updated!'.(!empty($fee_problems) ? ' (Invalid values were ignored for: '.implode(', '. $fee_problems).')' : '').'</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occurred! Please Try Again.</label>';
    }
}

if (isset($_POST['update_global_commissions']) && $_POST['update_global_commissions'] == 1) {
    if (!checkadmin($auth_username)) {
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to update settings.</label>";
        return false;
    }
    if ($permissions['settings']['update'] == 0 && $_SESSION['role'] != 'super admin') {
        echo '<label class="alert alert-danger">You have no permission to update settings</label>';
        return false;
    }
    $seller_commission = isset($_POST['seller_commission']) ? floatval($_POST['seller_commission']) : 0.0;
    $delivery_boy_commission = isset($_POST['delivery_boy_commission']) ? floatval($_POST['delivery_boy_commission']) : 5.0;

    $sql = "SELECT value FROM settings WHERE variable='system_timezone'";
    $db->sql($sql);
    $res = $db->getResult();
    if (!empty($res)) {
        $data = json_decode($res[0]['value'], true);
        if (!is_array($data)) {
            $data = array();
        }
        $data['seller_commission'] = $seller_commission;
        $data['delivery_boy_commission'] = $delivery_boy_commission;
        $data['delivery-boy-bonus-percentage'] = $delivery_boy_commission;
        $settings_value = $db->escapeString(json_encode($data));
        $update_sql = "UPDATE settings SET value='" . $settings_value . "' WHERE variable='system_timezone'";
        if ($db->sql($update_sql)) {
            echo '<label class="alert alert-success"><i class="fa fa-check-circle"></i> Global commissions updated successfully!</label>';
        } else {
            echo '<label class="alert alert-danger">Failed to update global commissions. Please try again.</label>';
        }
    } else {
        echo '<label class="alert alert-danger">Settings record not found.</label>';
    }
}
if(isset($_GET['delete_zone']) && $_GET['delete_zone']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($_SESSION['role'] != 'super admin' && (!isset($permissions['zones']['delete']) || $permissions['zones']['delete']==0)){
        echo '<label class="alert alert-danger">You have no permission to delete zones</label>';
        return false;
    }
    $id = $db->escapeString($fn->xss_clean($_GET['id']));
    $sql = "DELETE FROM zone WHERE id=".$id;
    if($db->sql($sql)){
        echo 0;
    }else{
        echo 1;
    }
}
if(isset($_POST['add_delivery_boy']) && $_POST['add_delivery_boy']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
  $is_super_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'super admin';

if (
    !$is_super_admin &&
    (
        !isset($permissions['delivery_boys']['create']) ||
        (int)$permissions['delivery_boys']['create'] !== 1
    )
) {
    http_response_code(403);
    echo '<label class="alert alert-danger">You do not have permission to create delivery boys.</label>';
    return false;
}
    $name = $db->escapeString($fn->xss_clean($_POST['name']));
$mobile = $db->escapeString($fn->xss_clean($_POST['mobile']));
$address = $db->escapeString($fn->xss_clean($_POST['address']));
$bonus = $db->escapeString($fn->xss_clean($_POST['bonus']));
$commission = isset($_POST['commission']) ? floatval($_POST['commission']) : 0.0;

$store_id = !empty($_POST['store_id1'])
    ? (int)$fn->xss_clean($_POST['store_id1'])
    : 0;

$zone_id = isset($_POST['zone_id']) ? (int)$_POST['zone_id'] : 0;
$is_sub_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'sub admin';

if ($is_sub_admin) {
    $allowed_zone_ids = $fn->get_zone_scope(
        isset($_SESSION['id']) ? (int)$_SESSION['id'] : 0
    );

    $allowed_zone_ids = is_array($allowed_zone_ids)
        ? array_map('intval', $allowed_zone_ids)
        : array();

    if ($zone_id <= 0 || !in_array($zone_id, $allowed_zone_ids, true)) {
        http_response_code(403);
        echo '<label class="alert alert-danger">Select a valid zone assigned to your account.</label>';
        return false;
    }
}

if ($zone_id > 0) {
    $db->sql("SELECT id FROM zone WHERE id = " . $zone_id . " AND status = 1");
    $valid_zone = $db->getResult();

    if (empty($valid_zone)) {
        echo '<label class="alert alert-danger">Please select a valid active zone.</label>';
        return false;
    }
}

$zone_id = $db->escapeString((string)$zone_id);
    $allowed_services = array('food', 'parcel', 'passenger', 'shipping');
    $assigned_services = array();
    if (!empty($_POST['service_types']) && is_array($_POST['service_types'])) {
        foreach ($_POST['service_types'] as $st) {
            $st = trim(strtolower($st));
            if (in_array($st, $allowed_services)) {
                $assigned_services[] = $st;
            }
        }
    } elseif (!empty($_POST['service_type'])) {
        $raw_st = explode(',', $_POST['service_type']);
        foreach ($raw_st as $st) {
            $st = trim(strtolower($st));
            if ($st == 'both') {
                $assigned_services[] = 'food';
                $assigned_services[] = 'parcel';
            } elseif (in_array($st, $allowed_services)) {
                $assigned_services[] = $st;
            }
        }
    }
    if (empty($assigned_services)) {
        $assigned_services = array('food', 'parcel');
    }
    $service_type = $db->escapeString(implode(',', array_unique($assigned_services)));
    $allowed_vts = array('bike', 'auto', 'cab');
    $raw_vt = !empty($_POST['vehicle_type']) ? strtolower(trim($_POST['vehicle_type'])) : 'bike';
    $vehicle_type = in_array($raw_vt, $allowed_vts) ? $raw_vt : 'bike';
    $vehicle_type = $db->escapeString($vehicle_type);
    $vehicle_number = $db->escapeString($fn->xss_clean(!empty($_POST['vehicle_number']) ? strtoupper(trim($_POST['vehicle_number'])) : ''));
    if (empty($vehicle_number)) {
        echo '<label class="alert alert-danger">Vehicle number is required!</label>';
        return false;
    }
    $aadhaar = $db->escapeString($fn->xss_clean(!empty($_POST['aadhaar']) ? $_POST['aadhaar'] : ''));
    $driving_license = $db->escapeString($fn->xss_clean(!empty($_POST['driving_license']) ? $_POST['driving_license'] : ''));
    if (empty($aadhaar) || !preg_match('/^\d{12}$/', $aadhaar)) {
        echo '<label class="alert alert-danger">Aadhaar number is required and must be exactly 12 digits!</label>';
        return false;
    }
    if (empty($driving_license)) {
        echo '<label class="alert alert-danger">Driving license number is required!</label>';
        return false;
    }
    $profile = upload_compressed_image($_FILES['profile'] ?? null, 'db');
    $aadhaar_image = upload_compressed_image($_FILES['aadhaar_image'] ?? null, 'aadhaar');
    $driving_license_image = upload_compressed_image($_FILES['driving_license_image'] ?? null, 'dl');
    if ($profile === 'invalid' || $aadhaar_image === 'invalid' || $driving_license_image === 'invalid') {
        echo '<label class="alert alert-danger">Each photo must be a JPG/PNG/WEBP image under 2MB!</label>';
        return false;
    }
    if (empty($profile) || empty($aadhaar_image) || empty($driving_license_image)) {
        echo '<label class="alert alert-danger">Delivery boy photo, Aadhaar photo and Driving license photo are required!</label>';
        return false;
    }
    $password = $db->escapeString($fn->xss_clean($_POST['password']));
    $password = md5($password);
    $sql = "SELECT id FROM delivery_boys WHERE mobile = '$mobile' LIMIT 1";
    $db->sql($sql);
    $res=$db->getResult();
    $count=$db->numRows($res);
        if($count>0){
            echo '<label class="alert alert-danger">Mobile Number Already Exists!</label>';
            return false;
        }
    $sql = "INSERT INTO delivery_boys (name,mobile,otp,password,store_id,address,bonus,commission,service_type,vehicle_type,vehicle_number,aadhaar,driving_license,profile,aadhaar_image,driving_license_image,zone_id,fcm_id) VALUES ('$name', '$mobile', '', '$password', '$store_id', '$address','$bonus','$commission','$service_type','$vehicle_type','$vehicle_number','$aadhaar','$driving_license','$profile','$aadhaar_image','$driving_license_image','$zone_id','')";
    if($db->sql($sql)){
        echo '<label class="alert alert-success">Delivery Boy Added Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }
    

}
if(isset($_POST['update_delivery_boy']) && $_POST['update_delivery_boy']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
  $is_super_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'super admin';

if (
    !$is_super_admin &&
    (
        !isset($permissions['delivery_boys']['update']) ||
        (int)$permissions['delivery_boys']['update'] !== 1
    )
) {
    http_response_code(403);
    echo '<label class="alert alert-danger">You do not have permission to update delivery boys.</label>';
    return false;
}
    $id = $db->escapeString($fn->xss_clean($_POST['delivery_boy_id']));
    $id = (int)$id;

if ($id <= 0) {
    http_response_code(400);
    echo '<label class="alert alert-danger">Invalid delivery boy.</label>';
    return false;
}

$is_sub_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'sub admin';

$db->sql("SELECT id, zone_id FROM delivery_boys WHERE id = " . $id . " LIMIT 1");
$existing_delivery_boy = $db->getResult();

if (empty($existing_delivery_boy)) {
    echo '<label class="alert alert-danger">Delivery boy not found.</label>';
    return false;
}

$existing_zone_id = (int)$existing_delivery_boy[0]['zone_id'];

if ($is_sub_admin) {
    $allowed_zone_ids = $fn->get_zone_scope(
        isset($_SESSION['id']) ? (int)$_SESSION['id'] : 0
    );

    $allowed_zone_ids = is_array($allowed_zone_ids)
        ? array_values(array_unique(array_map('intval', $allowed_zone_ids)))
        : array();

    if (
        $existing_zone_id <= 0 ||
        !in_array($existing_zone_id, $allowed_zone_ids, true)
    ) {
        http_response_code(403);
        echo '<label class="alert alert-danger">You cannot update a delivery boy outside your assigned zones.</label>';
        return false;
    }
}
    if($id==104){
       echo '<label class="alert alert-danger">Sorry u can not update this delivery boy</label>';
       return false; 
    }
    $name = $db->escapeString($fn->xss_clean($_POST['update_name']));
    $mobile = isset($_POST['update_mobile']) ? $db->escapeString($fn->xss_clean(trim($_POST['update_mobile']))) : '';
    if (empty($mobile)) {
        echo '<label class="alert alert-danger">Mobile number is required!</label>';
        return false;
    }
    if (!preg_match('/^[0-9]{10,15}$/', $mobile)) {
        echo '<label class="alert alert-danger">Valid Mobile Number (10 to 15 digits) is required!</label>';
        return false;
    }

    $db->sql("SELECT id FROM delivery_boys WHERE mobile = '$mobile' AND id != " . $id . " LIMIT 1");
    $existing_mobile = $db->getResult();
    if (!empty($existing_mobile)) {
        echo '<label class="alert alert-danger">Mobile number already exists for another delivery boy!</label>';
        return false;
    }
    $password = !empty($_POST['update_password'])?$db->escapeString($fn->xss_clean($_POST['update_password'])) : '';
    $store_id = !empty($_POST['store_id1']) ? $db->escapeString($fn->xss_clean($_POST['store_id1'])) : '0';
    $address = $db->escapeString($fn->xss_clean($_POST['update_address']));
    $bonus = $db->escapeString($fn->xss_clean($_POST['update_bonus']));
    $commission = isset($_POST['update_commission']) ? floatval($_POST['update_commission']) : 0.0;
   $update_zone_id = isset($_POST['update_zone_id'])
    ? (int)$_POST['update_zone_id']
    : 0;

if ($is_sub_admin) {
    if (
        $update_zone_id <= 0 ||
        !in_array($update_zone_id, $allowed_zone_ids, true)
    ) {
        http_response_code(403);
        echo '<label class="alert alert-danger">Select a valid zone assigned to your account.</label>';
        return false;
    }
}

if ($update_zone_id > 0) {
    $db->sql(
        "SELECT id FROM zone WHERE id = " . $update_zone_id . " AND status = 1 LIMIT 1"
    );
    $valid_update_zone = $db->getResult();

    if (empty($valid_update_zone)) {
        echo '<label class="alert alert-danger">Please select a valid active zone.</label>';
        return false;
    }
}

$update_zone_id = $db->escapeString((string)$update_zone_id);
    $allowed_services = array('food', 'parcel', 'passenger', 'shipping');
    $assigned_services = array();
    if (!empty($_POST['update_service_types']) && is_array($_POST['update_service_types'])) {
        foreach ($_POST['update_service_types'] as $st) {
            $st = trim(strtolower($st));
            if (in_array($st, $allowed_services)) {
                $assigned_services[] = $st;
            }
        }
    } elseif (!empty($_POST['update_service_type'])) {
        $raw_st = explode(',', $_POST['update_service_type']);
        foreach ($raw_st as $st) {
            $st = trim(strtolower($st));
            if ($st == 'both') {
                $assigned_services[] = 'food';
                $assigned_services[] = 'parcel';
            } elseif (in_array($st, $allowed_services)) {
                $assigned_services[] = $st;
            }
        }
    }
    if (empty($assigned_services)) {
        $assigned_services = array('food', 'parcel');
    }
    $service_type = $db->escapeString(implode(',', array_unique($assigned_services)));
    $allowed_vts = array('bike', 'auto', 'cab');
    $raw_up_vt = !empty($_POST['update_vehicle_type']) ? strtolower(trim($_POST['update_vehicle_type'])) : 'bike';
    $update_vehicle_type = in_array($raw_up_vt, $allowed_vts) ? $raw_up_vt : 'bike';
    $update_vehicle_type = $db->escapeString($update_vehicle_type);
    $update_vehicle_number = $db->escapeString($fn->xss_clean(!empty($_POST['update_vehicle_number']) ? strtoupper(trim($_POST['update_vehicle_number'])) : ''));
    if (empty($update_vehicle_number)) {
        echo '<label class="alert alert-danger">Vehicle number is required!</label>';
        return false;
    }
    $aadhaar = $db->escapeString($fn->xss_clean(!empty($_POST['update_aadhaar']) ? $_POST['update_aadhaar'] : ''));
    $driving_license = $db->escapeString($fn->xss_clean(!empty($_POST['update_driving_license']) ? $_POST['update_driving_license'] : ''));
    if (empty($aadhaar) || !preg_match('/^\d{12}$/', $aadhaar)) {
        echo '<label class="alert alert-danger">Aadhaar number is required and must be exactly 12 digits!</label>';
        return false;
    }
    if (empty($driving_license)) {
        echo '<label class="alert alert-danger">Driving license number is required!</label>';
        return false;
    }
    $photo = upload_compressed_image($_FILES['update_profile'] ?? null, 'db_'.$id);
    if ($photo === 'invalid') {
        echo '<label class="alert alert-danger">Photo must be a JPG/PNG/WEBP image under 2MB!</label>';
        return false;
    }
    $profile_update = !empty($photo) ? ", `profile`='".$photo."'" : '';
    $photo = upload_compressed_image($_FILES['update_aadhaar_image'] ?? null, 'aadhaar_'.$id);
    if ($photo === 'invalid') {
        echo '<label class="alert alert-danger">Aadhaar photo must be a JPG/PNG/WEBP image under 2MB!</label>';
        return false;
    }
    $aadhaar_image_update = !empty($photo) ? ", `aadhaar_image`='".$photo."'" : '';
    $photo = upload_compressed_image($_FILES['update_driving_license_image'] ?? null, 'dl_'.$id);
    if ($photo === 'invalid') {
        echo '<label class="alert alert-danger">Driving license photo must be a JPG/PNG/WEBP image under 2MB!</label>';
        return false;
    }
    $dl_image_update = !empty($photo) ? ", `driving_license_image`='".$photo."'" : '';
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    $password = !empty($password)?md5($password):'';
    if(!empty($password)){
        $sql = "Update delivery_boys set `name`='".$name."',`mobile`='".$mobile."',password='".$password."',`address`='".$address."',`bonus`='".$bonus."',`commission`='".$commission."',`zone_id`='".$update_zone_id."',`service_type`='".$service_type."',`vehicle_type`='".$update_vehicle_type."',`vehicle_number`='".$update_vehicle_number."',`aadhaar`='".$aadhaar."',`driving_license`='".$driving_license."',`status`='".$status."'".$profile_update.$aadhaar_image_update.$dl_image_update." where `id`=".$id;
    }else{
        $sql = "Update delivery_boys set `name`='".$name."',`mobile`='".$mobile."',`address`='".$address."',`bonus`='".$bonus."',`commission`='".$commission."',`zone_id`='".$update_zone_id."',`service_type`='".$service_type."',`vehicle_type`='".$update_vehicle_type."',`vehicle_number`='".$update_vehicle_number."',`aadhaar`='".$aadhaar."',`driving_license`='".$driving_license."',`status`='".$status."'".$profile_update.$aadhaar_image_update.$dl_image_update." where `id`=".$id;
    }
    if($db->sql($sql)){
        echo "<label class='alert alert-success'>Information Updated Successfully.</label>";
    }else{
        echo "<label class='alert alert-danger'>Some Error Occurred! Please Try Again.</label>";

    }
}
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['delete_delivery_boy']) &&
    $_POST['delete_delivery_boy'] == 1
) {
    if (
        !isset($_SESSION['csrf_token'], $_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('Invalid security token.');
    }
    if (!checkadmin($auth_username)) {
        http_response_code(403);
        echo 2;
        return false;
    }

    $is_super_admin = isset($_SESSION['role']) && $_SESSION['role'] === 'super admin';

    if (
        !$is_super_admin &&
        (
            !isset($permissions['delivery_boys']['delete']) ||
            (int)$permissions['delivery_boys']['delete'] !== 1
        )
    ) {
        http_response_code(403);
        echo 2;
        return false;
    }

   $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

    if ($id <= 0) {
        http_response_code(400);
        echo 1;
        return false;
    }

    if ($id == 104) {
        echo 3;
        return false;
    }

    $db->sql("SELECT id, zone_id FROM delivery_boys WHERE id = " . $id . " LIMIT 1");
    $delivery_boy = $db->getResult();

    if (empty($delivery_boy)) {
        echo 1;
        return false;
    }

    if (isset($_SESSION['role']) && $_SESSION['role'] === 'sub admin') {
        $allowed_zone_ids = $fn->get_zone_scope(
            isset($_SESSION['id']) ? (int)$_SESSION['id'] : 0
        );

        $allowed_zone_ids = is_array($allowed_zone_ids)
            ? array_values(array_unique(array_map('intval', $allowed_zone_ids)))
            : array();

        $delivery_boy_zone_id = (int)$delivery_boy[0]['zone_id'];

        if (
            $delivery_boy_zone_id <= 0 ||
            !in_array($delivery_boy_zone_id, $allowed_zone_ids, true)
        ) {
            http_response_code(403);
            echo 2;
            return false;
        }
    }

    $sql = "DELETE FROM `delivery_boys` WHERE id = " . $id;

    if ($db->sql($sql)) {
        echo 0;
    } else {
        echo 1;
    }
}
if(isset($_POST['update_payment_request']) && $_POST['update_payment_request']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['payment']['update']==0){
        echo "<label class='alert alert-danger'>You have no permission to update payment request.</label>";
        return false;
    }
    $id = $db->escapeString($fn->xss_clean($_POST['payment_request_id']));
    $remarks = $db->escapeString($fn->xss_clean($_POST['update_remarks']));
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    if($status=='2'){
        $sql = "SELECT user_id,amount_requested FROM payment_requests WHERE id=".$id;
        $db->sql($sql);
        $res = $db->getResult();
        $user_id = $res[0]['user_id'];
        $amount = $res[0]['amount_requested'];

        $sql = "UPDATE users SET balance = balance + $amount WHERE id=".$user_id;
        $db->sql($sql);

    }
    $sql = "Update payment_requests set `remarks`='".$remarks."',`status`='".$status."' where `id`=".$id;
    if($db->sql($sql)){
        echo "<label class='alert alert-success'>Updated Successfully.</label>";
    }else{
        echo "<label class='alert alert-danger'>Some Error Occurred! Please Try Again.</label>";

    }
}
if(isset($_POST['boy_id']) && isset($_POST['transfer_fund'])){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['payment']['update']==0){
        echo "<label class='alert alert-danger'>You have no permission to update delivery boy.</label>";
        return false;
    }
    $id=$db->escapeString($fn->xss_clean($_POST['boy_id']));
    $balance=$db->escapeString($fn->xss_clean($_POST['delivery_boy_balance']));
    $amount=$db->escapeString($fn->xss_clean($_POST['amount']));
    $message=(!empty($_POST['message']))?$db->escapeString($fn->xss_clean($_POST['message'])) : 'Fund Transferred By Admin';
    $bal=$balance-$amount;
    $sql = "Update delivery_boys set `balance`='".$bal."' where `id`=".$id;
    $db->sql($sql);
    $sql = "INSERT INTO `fund_transfers` (`delivery_boy_id`,`amount`,`opening_balance`,`closing_balance`,`status`,`message`) VALUES ('".$id."','".$amount."','".$balance."','".$bal."','SUCCESS','".$message."')";
    $db->sql($sql);
    echo "<p class='alert alert-success'>Amount Transferred Successfully!</p>";
}
if(isset($_POST['add_promo_code']) && $fn->xss_clean($_POST['add_promo_code']) == 1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['promo_codes']['create']==0){
       echo '<label class="alert alert-danger">You have no permission to create promo code</label>'; 
       return false;
    }
    $promo_code = $db->escapeString($fn->xss_clean($_POST['promo_code']));
    $message = $db->escapeString($fn->xss_clean($_POST['message']));
    $start_date = $db->escapeString($fn->xss_clean($_POST['start_date']));
    $end_date = $db->escapeString($fn->xss_clean($_POST['end_date']));
    $no_of_users = $db->escapeString($fn->xss_clean($_POST['no_of_users']));
    $minimum_order_amount = $db->escapeString($fn->xss_clean($_POST['minimum_order_amount']));
    $discount = $db->escapeString($fn->xss_clean($_POST['discount']));
    $discount_type = $db->escapeString($fn->xss_clean($_POST['discount_type']));
    $max_discount_amount = $db->escapeString($fn->xss_clean($_POST['max_discount_amount']));
    $repeat_usage = $db->escapeString($fn->xss_clean($_POST['repeat_usage']));
    $no_of_repeat_usage = !empty($fn->xss_clean($_POST['repeat_usage'])) ? $db->escapeString($fn->xss_clean($_POST['no_of_repeat_usage'])) : 0;
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    // common image file extensions
    $allowedExts = array("gif", "jpeg", "jpg", "png");    
    // get image file extension
    error_reporting(E_ERROR | E_PARSE);
    $extension = end(explode(".", $_FILES["category_image"]["name"]));            
    if($image_error > 0){
        echo '<label class="alert alert-danger">Not Uploaded!!</label>';
    }else if(!(($image_type == "image/gif") || 
        ($image_type == "image/jpeg") || 
        ($image_type == "image/jpg") || 
        ($image_type == "image/x-png") ||
        ($image_type == "image/png") || 
        ($image_type == "image/pjpeg")) &&
        !(in_array($extension, $allowedExts))){
    echo '<label class="alert alert-danger">Image type must jpg, jpeg, gif, or png!</label>';
    }    
    if(!empty($error['category_image'])){
    echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }        
        // create random image file name
        $string = rand(54321,32144);
        $file = preg_replace("/\s+/", "_", $_FILES['category_image']['name']);
        $menu_image = $string."-".date("Y-m-d").".".$extension;            
        // upload new image
        $upload = move_uploaded_file($_FILES['category_image']['tmp_name'], '../upload/images/'.$menu_image);
        // insert new data to menu table
        $upload_image = 'upload/images/'.$menu_image;

    $sql = "INSERT INTO promo_codes (promo_code,message,start_date,end_date,no_of_users,minimum_order_amount,discount,discount_type,max_discount_amount,repeat_usage,no_of_repeat_usage,status,image)
                        VALUES('$promo_code', '$message', '$start_date', '$end_date','$no_of_users','$minimum_order_amount','$discount','$discount_type','$max_discount_amount','$repeat_usage','$no_of_repeat_usage','$status','$upload_image')";
                        // echo $sql;
    if($db->sql($sql)){
        $message="<h2>".$message."</h2>";
        $message.="<h3>Promo Code : ".$promo_code."</h3>";
        $message.="<h4>Offer Period : ".$start_date." - ".$end_date."</h4>";
        if($discount_type=='percentage'){
            $discount1=$discount."%";
            $max_discount_amount1="Maximum Discount Amount : ".$max_discount_amount;
        }else{
            $discount1="Rs.".$discount;
            $max_discount_amount1="";
        }
        $message.="<h3>Discount : ".$discount1."</h3>";
        $message.="<h4>Minimum Order Value : ".$minimum_order_amount."</h4>";
        $message.="<h4>".$max_discount_amount1."</h4>";
        //send_promo_email($message);
        echo '<label class="alert alert-success">Promo Code Added Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }
    

}
if(isset($_POST['update_promo_code']) && $_POST['update_promo_code']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['promo_codes']['update']==0){
       echo '<label class="alert alert-danger">You have no permission to update promo code</label>'; 
       return false;
    }
    $id = $db->escapeString($fn->xss_clean($_POST['promo_code_id']));
    $promo_code = $db->escapeString($fn->xss_clean($_POST['update_promo']));
    $message = $db->escapeString($fn->xss_clean($_POST['update_message']));
    $start_date = $db->escapeString($fn->xss_clean($_POST['update_start_date']));
    $end_date = $db->escapeString($fn->xss_clean($_POST['update_end_date']));
    $no_of_users = $db->escapeString($fn->xss_clean($_POST['update_no_of_users']));
    $minimum_order_amount = $db->escapeString($fn->xss_clean($_POST['update_minimum_order_amount']));
    $discount = $db->escapeString($fn->xss_clean($_POST['update_discount']));
    $discount_type = $db->escapeString($fn->xss_clean($_POST['update_discount_type']));
    $max_discount_amount = $db->escapeString($fn->xss_clean($_POST['update_max_discount_amount']));
    $repeat_usage = $db->escapeString($fn->xss_clean($_POST['update_repeat_usage']));
    $no_of_repeat_usage = $repeat_usage==0?'0':$db->escapeString($fn->xss_clean($_POST['update_no_of_repeat_usage']));
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    
    $sql = "Update promo_codes set `promo_code`='".$promo_code."',`message`='".$message."',`start_date`='".$start_date."',`end_date`='".$end_date."',`no_of_users`='".$no_of_users."',`minimum_order_amount`='".$minimum_order_amount."',`discount`='".$discount."',`discount_type`='".$discount_type."',`max_discount_amount`='".$max_discount_amount."',`repeat_usage`='".$repeat_usage."',`no_of_repeat_usage`='".$no_of_repeat_usage."',`status`='".$status."' where `id`=".$id;
    
    // common image file extensions
    $allowedExts = array("gif", "jpeg", "jpg", "png");    
    // get image file extension
    error_reporting(E_ERROR | E_PARSE);
    $extension = end(explode(".", $_FILES["category_image"]["name"])); 
    if(!empty($extension)){        
    if($image_error > 0){
        echo '<label class="alert alert-danger">Not Uploaded!!</label>';
    }else if(!(($image_type == "image/gif") || 
        ($image_type == "image/jpeg") || 
        ($image_type == "image/jpg") || 
        ($image_type == "image/x-png") ||
        ($image_type == "image/png") || 
        ($image_type == "image/pjpeg")) &&
        !(in_array($extension, $allowedExts))){
    echo '<label class="alert alert-danger">Image type must jpg, jpeg, gif, or png!</label>';
    }    
    if(!empty($error['category_image'])){
    echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }else{
        // create random image file name
        $string = rand(54321,32144);
        $file = preg_replace("/\s+/", "_", $_FILES['category_image']['name']);
        $menu_image = $string."-".date("Y-m-d").".".$extension;            
        // upload new image
        $upload = move_uploaded_file($_FILES['category_image']['tmp_name'], '../upload/images/'.$menu_image);
        // insert new data to menu table
        $upload_image = 'upload/images/'.$menu_image;

        $sql = "Update promo_codes set `image`='".$upload_image."' where `id`=".$id;

    } 
    
}



    if($db->sql($sql)){
        echo "<label class='alert alert-success'>Promo Code Updated Successfully.</label>";
    }else{
        echo "<label class='alert alert-danger'>Some Error Occurred! Please Try Again.</label>";

    }
}
if(isset($_GET['delete_promo_code']) && $_GET['delete_promo_code']==1){
    if($permissions['promo_codes']['delete']==0){
        echo 2;
        return false;
    }
    $id=$db->escapeString($fn->xss_clean($_GET['id']));
    $sql = "DELETE FROM `promo_codes` WHERE id=".$id;
    if($db->sql($sql)){
        echo 0;
    }else{
        echo 1;
    }

}

if (isset($_POST['active_coupon'])) {
    $id = $_POST['id'];
    $seller_id = $_POST['seller_id'];
    $seller_ids = $_POST['seller_ids'];

    $seller_ids_array = array_filter(array_map('trim', explode(',', $seller_ids)));

    if (in_array($seller_id, $seller_ids_array)) {
        // Remove seller_id
        $seller_ids_array = array_diff($seller_ids_array, [$seller_id]);
    } else {
        // Add seller_id
        $seller_ids_array[] = $seller_id;
    }

    $new_seller_ids = implode(',', $seller_ids_array);

    $query1 = "UPDATE promo_codes SET seller_ids = '$new_seller_ids' WHERE id = $id";
    $db->sql($query1);
    $res = $db->getResult();

    echo json_encode(['success' => true, 'new_seller_ids' => $new_seller_ids]);
    return;
}


if(isset($_POST['add_time_slot']) && $_POST['add_time_slot']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['settings']['update']==0){
        
       echo '<label class="alert alert-danger">You have no permission to add time slot</label>'; 
       return false;
    
    }
    $title = $db->escapeString($fn->xss_clean($_POST['title']));
    $from_time = $db->escapeString($fn->xss_clean($_POST['from_time']));
    $to_time = $db->escapeString($fn->xss_clean($_POST['to_time']));
    $last_order_time = $db->escapeString($fn->xss_clean($_POST['last_order_time']));
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    $sql = "INSERT INTO time_slots (title,from_time,to_time,last_order_time,status)
                        VALUES('$title', '$from_time', '$to_time', '$last_order_time','$status')";
    if($db->sql($sql)){
        echo '<label class="alert alert-success">Time Slot Added Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }
    

}
if(isset($_POST['update_time_slot']) && $_POST['update_time_slot']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['settings']['update']==0){
        
       echo '<label class="alert alert-danger">You have no permission to update time slot</label>'; 
       return false;
    
    }
    $id = $db->escapeString($fn->xss_clean($_POST['time_slot_id']));
    $title = $db->escapeString($fn->xss_clean($_POST['update_title']));
    $from_time = $db->escapeString($fn->xss_clean($_POST['update_from_time']));
    $to_time = $db->escapeString($fn->xss_clean($_POST['update_to_time']));
    $last_order_time = $db->escapeString($fn->xss_clean($_POST['update_last_order_time']));
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    $sql = "Update time_slots set `title`='".$title."',`from_time`='".$from_time."',`to_time`='".$to_time."',`last_order_time`='".$last_order_time."',`status`='".$status."' where `id`=".$id;
    if($db->sql($sql)){
        echo "<label class='alert alert-success'>Time Slot Updated Successfully.</label>";
    }else{
        echo "<label class='alert alert-danger'>Some Error Occurred! Please Try Again.</label>";

    }
}
if(isset($_GET['delete_time_slot']) && $_GET['delete_time_slot']==1){
    if($permissions['settings']['update']==0){
        
       echo 2; 
       return false;
    
    }
    $id=$db->escapeString($fn->xss_clean($_GET['id']));
    $sql = "DELETE FROM `time_slots` WHERE id=".$id;
    if($db->sql($sql)){
        echo 0;
    }else{
        echo 1;
    }

}
if(isset($_POST['update_return_request']) && $_POST['update_return_request']==1){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['return_requests']['update']==0){
        echo "<label class='alert alert-danger'>You have no permission to update return request.</label>";
        return false;
    }
    
    $id = $db->escapeString($fn->xss_clean($_POST['return_request_id']));
    $order_item_id = $db->escapeString($fn->xss_clean($_POST['order_item_id']));
    $order_id = $db->escapeString($fn->xss_clean($_POST['order_id']));
    $remarks = $db->escapeString($fn->xss_clean($_POST['update_remarks']));
    $status = $db->escapeString($fn->xss_clean($_POST['status']));
    $sql="select status from return_requests where id=".$id;
    $db->sql($sql);
    $res=$db->getResult();
    if($res[0]['status']==1){
        echo "<label class='alert alert-danger'>Return request already approved.</label>";
        return false;
    }
    if($status==1){
        $sql = 'SELECT oi.`product_variant_id`,oi.`quantity`,oi.`discounted_price`,oi.`price`,pv.`product_id`,pv.`type`,pv.`stock`,pv.`stock_unit_id`,pv.`measurement`,pv.`measurement_unit_id` FROM `order_items` oi join `product_variant` pv on pv.id = oi.product_variant_id WHERE oi.`id`='.$order_item_id;
        
        $db->sql($sql);
        $res_oi = $db->getResult();
		  if($res_oi[0]['type']=='packet'){
    	        $sql = "UPDATE product_variant SET stock = stock + ".$res_oi[0]['quantity']." WHERE id='".$res_oi[0]['product_variant_id']."'";
    			$db->sql($sql);
    			
    			$sql = "select stock from product_variant where id=".$res_oi[0]['product_variant_id'];
    			$db->sql($sql);
    			$res_stock = $db->getResult();
    			if($res_stock[0]['stock']>0){
        			$sql = "UPDATE product_variant set serve_for='Available' WHERE id='".$res_oi[0]['product_variant_id']."'";
        			$db->sql($sql);
    			}
    			    
    	    }else{
    	        /* When product type is loose */
    	        if($res_oi[0]['measurement_unit_id'] != $res_oi[0]['stock_unit_id']){
    	            $stock = $function->convert_to_parent($res_oi[0]['measurement'],$res_oi[0]['measurement_unit_id']);
    	            $stock = $stock * $res_oi[0]['quantity'];
    	            $sql = "UPDATE product_variant SET stock = stock + ".$stock." WHERE product_id='".$res_oi[0]['product_id']."'";
    			    $db->sql($sql);
    	        }else{
    	            $stock = $res_oi[0]['measurement'] * $res_oi[0]['quantity'];
    	            $sql = "UPDATE product_variant SET stock = stock + ".$stock." WHERE product_id='".$res_oi[0]['product_id']."'";
    			    $db->sql($sql);
    	        }
    	        $sql = "select stock from product_variant where product_id=".$res_oi[0]['product_id'];
                $db->sql($sql);
                $res_stck= $db->getResult();
                if($res_stck[0]['stock']>0){
                    $sql = "UPDATE product_variant set serve_for='Available' WHERE product_id='".$res_oi[0]['product_id']."'";
        			$db->sql($sql);
                }
    	    }
            /* update user's wallet */
            $total = $res_oi[0]['discounted_price']==0?$res_oi[0]['price']*$res_oi[0]['quantity']:$res_oi[0]['discounted_price']*$res_oi[0]['quantity'];
            $sql = "select user_id from return_requests where id=".$id;
            $db->sql($sql);
            $res_user = $db->getResult();
            $user_id = $res_user[0]['user_id'];
            // $sql = "select balance from users where id=".$user_id;
            // $db->sql($sql);
            // $balance=$db->getResult();
        //     $new_balance = ($balance[0]['balance'] + $total);
	       // $function->update_wallet_balance($new_balance,$user_id);
	       $sql = "update users set balance = balance + $total where id=".$user_id;
	       $db->sql($sql);
	        /* add wallet transaction */
	        $sql = "insert into wallet_transactions (`user_id`,`type`,`amount`,`message`,`status`)values(".$user_id.",'credit',".$total.",'Balance credited on product return approved.',1)";
	       $db->sql($sql);
		  //  $wallet_txn_id = $function->add_wallet_transaction($user_id,'credit',$total,'Balance credited on product return approved.');
		    

    }
        $sql_query = "Update return_requests set `remarks`='".$remarks."',`status`='".$status."' where `id`=".$id;
        if($db->sql($sql_query)){
            echo "<label class='alert alert-success'>Return request updated successfully.</label>";
        }else{
            echo "<label class='alert alert-danger'>Some Error Occurred! Please Try Again.</label>";
    
        }
}
if(isset($_GET['delete_return_request']) && $fn->xss_clean($_GET['delete_return_request'])==1){
    if($permissions['return_requests']['delete']==0){
        echo 2;
        return false;
    }
    $id=$db->escapeString($fn->xss_clean($_GET['id']));
    $sql = "DELETE FROM `return_requests` WHERE id=".$id;
    // echo $sql;
    if($db->sql($sql)){
        echo 0;
    }else{
        echo 1;
    }

}
if(isset($_POST['manage_customer_wallet']) && isset($_POST['user_id'])){
    if(!checkadmin($auth_username)){
        echo "<label class='alert alert-danger'>Access denied - You are not authorized to access this page.</label>";
        return false;
    }
    if($permissions['customers']['read']==0){
       echo '<label class="alert alert-danger">You have no permission to manage wallet balance</label>'; 
       return false;
    }

    $user_id = $db->escapeString($fn->xss_clean($_POST['user_id']));
    $amount = $db->escapeString($fn->xss_clean($_POST['amount']));
    $type = $db->escapeString($fn->xss_clean($_POST['type']));
    $message = !empty(trim($fn->xss_clean($_POST['message']))) ? trim($db->escapeString($fn->xss_clean($_POST['message']))) : 'Transaction by admin';
    
    $balance = $fn->get_wallet_balance($user_id);
    $new_balance = $type=='credit'?$balance+$amount:$balance-$amount;
    $fn->update_wallet_balance($new_balance,$user_id);
    if($fn->add_wallet_transaction($user_id,$type,$amount,$message)){
         echo "<label class='alert alert-success'>Balance Updated Successfully.</label>";
    }else{
        echo "<label class='alert alert-danger'>Some Error Occurred! Please Try Again.</label>";

    }


}
if(isset($_POST['add_system_user']) && $_POST['add_system_user']==1){
    if($_SESSION['role'] != 'super admin'){
        echo "<label class='alert alert-danger'>Access denied - Only Super Admin can add sub admins.</label>";
        return false;
    }
    $id = $_SESSION['id'];
    $username = $db->escapeString($fn->xss_clean($_POST['username']));
    $email = $db->escapeString($fn->xss_clean($_POST['email']));
    $password = $db->escapeString($fn->xss_clean($_POST['password']));
    $mobile = $db->escapeString($fn->xss_clean($_POST['mobile']));
    $password = md5($password);
    $role = $db->escapeString($fn->xss_clean($_POST['role']));
    if($role != 'sub admin'){
        echo '<label class="alert alert-danger">Only Sub Admin role can be created!</label>';
        return false;
    }

    $sql="SELECT id FROM admin WHERE role='sub admin'";
    $db->sql($sql);
    $res=$db->getResult();
    $count=$db->numRows($res);
        if($count>4){
            echo '<label class="alert alert-danger">Only Allowed 4 Sub Admins!</label>';
            return false;
        }

    $sql="SELECT id FROM admin WHERE email='".$email."' OR mobile='".$mobile."'";
    $db->sql($sql);
    $res=$db->getResult();
    $count=$db->numRows($res);
        if($count>0){
            echo '<label class="alert alert-danger">Email Already Exists!</label>';
            return false;
        }
    $permissions['orders']=array("create"=>$fn->xss_clean($_POST['is-create-order']), "read"=>$fn->xss_clean($_POST['is-read-order']), "update"=>$fn->xss_clean($_POST['is-update-order']),"delete"=>$fn->xss_clean($_POST['is-delete-order']));

    $permissions['categories']=array("create"=>$fn->xss_clean($_POST['is-create-category']), "read"=>$fn->xss_clean($_POST['is-read-category']),"update"=>$fn->xss_clean($_POST['is-update-category']),"delete"=>$fn->xss_clean($_POST['is-delete-category']));

    $permissions['subcategories']=array("create"=>$fn->xss_clean($_POST['is-create-subcategory']), "read"=>$fn->xss_clean($_POST['is-read-subcategory']), "update"=>$fn->xss_clean($_POST['is-update-subcategory']),"delete"=>$fn->xss_clean($_POST['is-delete-subcategory']));

    $permissions['products']=array("create"=>$fn->xss_clean($_POST['is-create-product']), "read"=>$fn->xss_clean($_POST['is-read-product']), "update"=>$fn->xss_clean($_POST['is-update-product']),"delete"=>$fn->xss_clean($_POST['is-delete-product']));

    $permissions['products_order']=array("read"=>$fn->xss_clean($_POST['is-read-products-order']), "update"=>$fn->xss_clean($_POST['is-update-products-order']));

    $permissions['home_sliders']=array("create"=>$fn->xss_clean($_POST['is-create-home-slider']), "read"=>$fn->xss_clean($_POST['is-read-home-slider']), "delete"=>$fn->xss_clean($_POST['is-delete-home-slider']));

    $permissions['new_offers']=array("create"=>$fn->xss_clean($_POST['is-create-new-offer']), "read"=>$fn->xss_clean($_POST['is-read-new-offer']), "delete"=>$fn->xss_clean($_POST['is-delete-new-offer']));

    $permissions['promo_codes']=array("create"=>$fn->xss_clean($_POST['is-create-promo']), "read"=>$fn->xss_clean($_POST['is-read-promo']), "update"=>$fn->xss_clean($_POST['is-update-promo']),"delete"=>$fn->xss_clean($_POST['is-delete-promo']));

    $permissions['featured']=array("create"=>$fn->xss_clean($_POST['is-create-featured']), "read"=>$fn->xss_clean($_POST['is-read-featured']), "update"=>$fn->xss_clean($_POST['is-update-featured']),"delete"=>$fn->xss_clean($_POST['is-delete-featured']));

    $permissions['customers']=array("read"=>$fn->xss_clean($_POST['is-read-customers']));

    $permissions['payment']=array("read"=>$fn->xss_clean($_POST['is-read-payment']), "update"=>$fn->xss_clean($_POST['is-update-payment']));

    $permissions['return_requests']=array("read"=>$fn->xss_clean($_POST['is-read-return']), "update"=>$fn->xss_clean($_POST['is-update-return']),"delete"=>$fn->xss_clean($_POST['is-delete-return']));

    $permissions['delivery_boys'] = array("create"=>$fn->xss_clean($_POST['is-create-delivery']), "read"=>$fn->xss_clean($_POST['is-read-delivery']), "update"=>$fn->xss_clean($_POST['is-update-delivery']),"delete"=>$fn->xss_clean($_POST['is-delete-delivery']));

    $permissions['notifications']=array("create"=>$fn->xss_clean($_POST['is-create-notification']), "read"=>$fn->xss_clean($_POST['is-read-notification']), "delete"=>$fn->xss_clean($_POST['is-delete-notification']));

    $permissions['transactions']=array("read"=>$fn->xss_clean($_POST['is-read-transaction']));

    $permissions['settings']=array("read"=>$fn->xss_clean($_POST['is-read-settings']), "update"=>$fn->xss_clean($_POST['is-update-settings']));

    $permissions['locations']=array("create"=>$fn->xss_clean($_POST['is-create-location']), "read"=>$fn->xss_clean($_POST['is-read-location']), "update"=>$fn->xss_clean($_POST['is-update-location']),"delete"=>$fn->xss_clean($_POST['is-delete-location']));

    $permissions['reports']=array("create"=>$fn->xss_clean($_POST['is-create-report']), "read"=>$fn->xss_clean($_POST['is-read-report']));

    $permissions['faqs']=array("create"=>$fn->xss_clean($_POST['is-create-faq']), "read"=>$fn->xss_clean($_POST['is-read-faq']), "update"=>$fn->xss_clean($_POST['is-update-faq']),"delete"=>$fn->xss_clean($_POST['is-delete-faq']));

    $permissions['zones']=array("create"=>$fn->xss_clean($_POST['is-create-zone']), "read"=>$fn->xss_clean($_POST['is-read-zone']), "update"=>$fn->xss_clean($_POST['is-update-zone']),"delete"=>$fn->xss_clean($_POST['is-delete-zone']));

    $zone_ids = isset($_POST['zone_ids']) && is_array($_POST['zone_ids']) ? array_values(array_map('intval', $_POST['zone_ids'])) : array();
    $zone_ids_json = json_encode($zone_ids);
    $encoded_permissions = json_encode($permissions);
    $sql = "INSERT INTO admin (username,mobile,email,password,role,permissions,zone_ids,created_by,applicable_for)
                        VALUES('$username','$mobile', '$email', '$password', '$role','$encoded_permissions','$zone_ids_json','$id','web')";
                        // echo $sql;
    if($db->sql($sql)){
        echo '<label class="alert alert-success">'.$role.' Added Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }
    

}
if(isset($_GET['delete_system_user']) && $_GET['delete_system_user']==1){
    if($_SESSION['role'] != 'super admin'){
        echo 2;
        return false;
    }
    $id=$db->escapeString($fn->xss_clean($_GET['id']));
    $sql = "DELETE FROM `admin` WHERE id=".$id;
    if($db->sql($sql)){
        echo 0;
    }else{
        echo 1;
    }

}
if(isset($_POST['update_system_user']) && $_POST['update_system_user']==1){
    if($_SESSION['role'] != 'super admin'){
        echo "<label class='alert alert-danger'>Access denied - Only Super Admin can update sub admins.</label>";
        return false;
    }
    $id = $db->escapeString($fn->xss_clean($_POST['system_user_id']));
    $permissions['orders']=array("create"=>$fn->xss_clean($_POST['permission-is-create-order']), "read"=>$fn->xss_clean($_POST['permission-is-read-order']), "update"=>$fn->xss_clean($_POST['permission-is-update-order']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-order']));

    $permissions['categories']=array("create"=>$fn->xss_clean($_POST['permission-is-create-category']), "read"=>$fn->xss_clean($_POST['permission-is-read-category']), "update"=>$fn->xss_clean($_POST['permission-is-update-category']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-category']));

    $permissions['subcategories']=array("create"=>$fn->xss_clean($_POST['permission-is-create-subcategory']), "read"=>$fn->xss_clean($_POST['permission-is-read-subcategory']), "update"=>$fn->xss_clean($_POST['permission-is-update-subcategory']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-subcategory']));

    $permissions['products']=array("create"=>$fn->xss_clean($_POST['permission-is-create-product']), "read"=>$fn->xss_clean($_POST['permission-is-read-product']), "update"=>$fn->xss_clean($_POST['permission-is-update-product']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-product']));

    $permissions['products_order']=array("read"=>$fn->xss_clean($_POST['permission-is-read-products-order']), "update"=>$fn->xss_clean($_POST['permission-is-update-products-order']));

    $permissions['home_sliders']=array("create"=>$fn->xss_clean($_POST['permission-is-create-home-slider']), "read"=>$fn->xss_clean($_POST['permission-is-read-home-slider']), "delete"=>$fn->xss_clean($_POST['permission-is-delete-home-slider']));

    $permissions['new_offers']=array("create"=>$fn->xss_clean($_POST['permission-is-create-new-offer']), "read"=>$fn->xss_clean($_POST['permission-is-read-new-offer']), "delete"=>$fn->xss_clean($_POST['permission-is-delete-new-offer']));

    $permissions['promo_codes']=array("create"=>$fn->xss_clean($_POST['permission-is-create-promo']), "read"=>$fn->xss_clean($_POST['permission-is-read-promo']), "update"=>$fn->xss_clean($_POST['permission-is-update-promo']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-promo']));

    $permissions['featured']=array("create"=>$fn->xss_clean($_POST['permission-is-create-featured']), "read"=>$fn->xss_clean($_POST['permission-is-read-featured']), "update"=>$fn->xss_clean($_POST['permission-is-update-featured']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-featured']));

    $permissions['customers']=array("read"=>$fn->xss_clean($_POST['permission-is-read-customers']));

    $permissions['payment']=array("read"=>$fn->xss_clean($_POST['permission-is-read-payment']), "update"=>$fn->xss_clean($_POST['permission-is-update-payment']));

    $permissions['return_requests']=array("read"=>$fn->xss_clean($_POST['permission-is-read-return']), "update"=>$fn->xss_clean($_POST['permission-is-update-return']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-return']));

    $permissions['delivery_boys']=array("create"=>$fn->xss_clean($_POST['permission-is-create-delivery']), "read"=>$fn->xss_clean($_POST['permission-is-read-delivery']), "update"=>$fn->xss_clean($_POST['permission-is-update-delivery']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-delivery']));

    $permissions['notifications']=array("create"=>$fn->xss_clean($_POST['permission-is-create-notification']), "read"=>$fn->xss_clean($_POST['permission-is-read-notification']), "delete"=>$fn->xss_clean($_POST['permission-is-delete-notification']));

    $permissions['transactions']=array("read"=>$fn->xss_clean($_POST['permission-is-read-transaction']));

    $permissions['settings']=array("read"=>$fn->xss_clean($_POST['permission-is-read-settings']), "update"=>$fn->xss_clean($_POST['permission-is-update-settings']));

    $permissions['locations']=array("create"=>$fn->xss_clean($_POST['permission-is-create-location']), "read"=>$fn->xss_clean($_POST['permission-is-read-location']), "update"=>$fn->xss_clean($_POST['permission-is-update-location']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-location']));

    $permissions['reports']=array("create"=>$fn->xss_clean($_POST['permission-is-create-report']), "read"=>$fn->xss_clean($_POST['permission-is-read-report']));

    $permissions['faqs']=array("create"=>$fn->xss_clean($_POST['permission-is-create-faq']), "read"=>$fn->xss_clean($_POST['permission-is-read-faq']), "update"=>$fn->xss_clean($_POST['permission-is-update-faq']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-faq']));

    $permissions['zones']=array("create"=>$fn->xss_clean($_POST['permission-is-create-zone']), "read"=>$fn->xss_clean($_POST['permission-is-read-zone']), "update"=>$fn->xss_clean($_POST['permission-is-update-zone']),"delete"=>$fn->xss_clean($_POST['permission-is-delete-zone']));

    $permissions = json_encode($permissions);
    // print_r($permissions);
    // return false;
    $zone_ids = isset($_POST['zone_ids']) && is_array($_POST['zone_ids']) ? array_values(array_map('intval', $_POST['zone_ids'])) : array();
    $zone_ids_json = json_encode($zone_ids);
    $sql = "UPDATE admin SET permissions='".$permissions."', zone_ids='".$zone_ids_json."' WHERE id=".$id;
    if($db->sql($sql)){
        echo '<label class="alert alert-success">Updated Successfully!</label>';
    }else{
        echo '<label class="alert alert-danger">Some Error Occrred! please try again.</label>';
    }
    

}

if(isset($_POST['find_city'])){
	$state_id = $db->escapeString($fn->xss_clean($_POST['state_id']));
   
    $sql = "SELECT * FROM city WHERE state_id=".$state_id;
    $db->sql($sql);
    $res = $db->getResult();
    $re = "<option value=''></option>";
    if(!empty($res)){
        foreach($res as $row){
            echo $re .= "<option value=".$row['id'].">".$row['name']."</option>";
        }
    }else{
        echo "<option value=0>No City</option>";
    }
}

if(isset($_POST['find_area'])){
	$city_id = $db->escapeString($fn->xss_clean($_POST['city_id']));
   
    $sql = "SELECT * FROM area WHERE city_id=".$city_id;
    $db->sql($sql);
    $res = $db->getResult();
    $re = "<option value=''></option>";
    if(!empty($res)){
        foreach($res as $row){
            echo $re .= "<option value=".$row['id'].">".$row['name']."</option>";
        }
    }else{
        echo "<option value=0>No Area</option>";
    }
}

if(isset($_POST['update_payment_status']) && $_POST['update_payment_status']==1){
    if($permissions['settings']['update']==0){
       echo 2; 
       return false;
    }
    $id=$db->escapeString($fn->xss_clean($_POST['id']));
    $sql = "UPDATE  `orders` SET `payment_status`=1 WHERE id=".$id;
    if($db->sql($sql)){
        echo 0;
    }else{
        echo 1;
    }

}

// Sync/fetch payment from Razorpay API
if(isset($_POST['sync_razorpay_payment'])){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    $payment_id = isset($_POST['payment_id']) ? trim($_POST['payment_id']) : '';
    if(empty($payment_id)){
        echo json_encode(array('error' => true, 'message' => 'Payment ID is required.'));
        exit;
    }

    require_once(__DIR__ . '/../api-firebase/razorpay/Razorpay.php');
    require_once(__DIR__ . '/../api-firebase/order-helper.php');
    $pay_settings = $fn->get_settings('payment_methods', true);
    $key = isset($pay_settings['razorpay_key']) ? $pay_settings['razorpay_key'] : '';
    $secret = isset($pay_settings['razorpay_secret_key']) ? $pay_settings['razorpay_secret_key'] : '';

    if(empty($key) || empty($secret)){
        echo json_encode(array('error' => true, 'message' => 'Razorpay credentials not configured in settings.'));
        exit;
    }

    try {
        $api = new \Razorpay\Api\Api($key, $secret);
        $payment = $api->payment->fetch($payment_id);
        if(!$payment){
            echo json_encode(array('error' => true, 'message' => 'Payment not found in Razorpay.'));
            exit;
        }

        $p_status = $payment['status'];
        $amount = (float)$payment['amount'] / 100.0;
        $contact = isset($payment['contact']) ? $payment['contact'] : '';
        $email = isset($payment['email']) ? $payment['email'] : '';
        $rp_order_id = isset($payment['order_id']) ? $payment['order_id'] : '';
        $notes = isset($payment['notes']) ? (array)$payment['notes'] : array();

        if($p_status !== 'captured'){
            echo json_encode(array(
                'error' => true,
                'message' => "Payment is not in captured status (current status: $p_status)."
            ));
            exit;
        }

        $process_res = process_razorpay_captured_payment(
            $payment_id,
            $rp_order_id,
            $amount,
            $contact,
            $email,
            $notes,
            $db,
            $fn
        );

        if (ob_get_length()) ob_clean();
        echo json_encode(array(
            'error' => false,
            'message' => 'Payment synced successfully!',
            'payment_id' => $payment_id,
            'amount' => $amount,
            'contact' => $contact,
            'email' => $email,
            'status' => $p_status,
            'result' => $process_res
        ));
    } catch (\Throwable $e) {
        if (ob_get_length()) ob_clean();
        echo json_encode(array('error' => true, 'message' => 'Razorpay / System error: ' . $e->getMessage()));
    }
    exit;
}

// Auto-sync recent captured payments from Razorpay API (e.g. last 50 payments)
if(isset($_POST['sync_recent_razorpay_payments'])){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');

    require_once(__DIR__ . '/../api-firebase/razorpay/Razorpay.php');
    require_once(__DIR__ . '/../api-firebase/order-helper.php');
    $pay_settings = $fn->get_settings('payment_methods', true);
    $key = isset($pay_settings['razorpay_key']) ? $pay_settings['razorpay_key'] : '';
    $secret = isset($pay_settings['razorpay_secret_key']) ? $pay_settings['razorpay_secret_key'] : '';

    if(empty($key) || empty($secret)){
        echo json_encode(array('error' => true, 'message' => 'Razorpay credentials not configured in settings.'));
        exit;
    }

    try {
        $api = new \Razorpay\Api\Api($key, $secret);
        $count = isset($_POST['count']) ? min(100, max(10, (int)$_POST['count'])) : 50;
        $payments = $api->payment->all(array('count' => $count));

        $total_scanned = 0;
        $captured_count = 0;
        $recovered_orders = 0;
        $unlinked_recorded = 0;
        $already_linked = 0;
        $details = array();

        if(!empty($payments) && isset($payments['items'])){
            foreach($payments['items'] as $p){
                $total_scanned++;
                if($p['status'] !== 'captured'){
                    continue;
                }
                $captured_count++;
                $p_id = $p['id'];
                $p_amount = (float)$p['amount'] / 100.0;
                $p_contact = isset($p['contact']) ? $p['contact'] : '';
                $p_email = isset($p['email']) ? $p['email'] : '';
                $p_order_id = isset($p['order_id']) ? $p['order_id'] : '';
                $p_notes = isset($p['notes']) ? (array)$p['notes'] : array();

                // Check if already in transactions with order_id > 0
                $db->sql("SELECT id, order_id FROM transactions WHERE txn_id = '$p_id' LIMIT 1");
                $chk = $db->getResult();
                if(!empty($chk) && (int)$chk[0]['order_id'] > 0){
                    $already_linked++;
                    continue;
                }

                $res = process_razorpay_captured_payment(
                    $p_id,
                    $p_order_id,
                    $p_amount,
                    $p_contact,
                    $p_email,
                    $p_notes,
                    $db,
                    $fn
                );

                if(isset($res['status'])){
                    if($res['status'] === 'order_created' || $res['status'] === 'order_linked'){
                        $recovered_orders++;
                        $details[] = "Payment $p_id: Order #" . $res['order_id'] . " recovered/linked.";
                    } elseif($res['status'] === 'recorded_unlinked'){
                        $unlinked_recorded++;
                        $details[] = "Payment $p_id: Captured without order, logged as unlinked payment.";
                    } elseif($res['status'] === 'already_processed'){
                        $already_linked++;
                    }
                }
            }
        }

        if (ob_get_length()) ob_clean();
        echo json_encode(array(
            'error' => false,
            'message' => "Sync complete. Scanned $total_scanned payments ($captured_count captured). Recovered $recovered_orders orders, logged $unlinked_recorded unlinked payments ($already_linked already linked).",
            'total_scanned' => $total_scanned,
            'captured_count' => $captured_count,
            'recovered_orders' => $recovered_orders,
            'unlinked_recorded' => $unlinked_recorded,
            'already_linked' => $already_linked,
            'details' => $details
        ));
    } catch (\Throwable $e) {
        if (ob_get_length()) ob_clean();
        echo json_encode(array('error' => true, 'message' => 'Razorpay / System error: ' . $e->getMessage()));
    }
    exit;
}

// Create order from cart for an unlinked payment
if(isset($_POST['create_order_from_cart'])){
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    require_once(__DIR__ . '/../api-firebase/order-helper.php');

    $txn_id = isset($_POST['txn_id']) ? trim($_POST['txn_id']) : '';
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;

    if(empty($txn_id) || empty($user_id)){
        echo json_encode(array('error' => true, 'message' => 'Transaction ID and User ID are required.'));
        exit;
    }

    try {
        // Fetch user cart
        $db->sql("SELECT * FROM carts WHERE user_id = '$user_id'");
        $cart_items = $db->getResult();
        if(empty($cart_items)){
            echo json_encode(array('error' => true, 'message' => 'No items found in cart for this user.'));
            exit;
        }

        $seller_id = (int)$cart_items[0]['seller_id'];
        $variant_ids = array();
        $quantities = array();
        foreach($cart_items as $ci){
            $variant_ids[] = (int)$ci['product_variant_id'];
            $quantities[] = (int)$ci['quantity'];
        }

        // Fetch default address
        $db->sql("SELECT * FROM user_address WHERE user_id = '$user_id' ORDER BY is_default DESC LIMIT 1");
        $addr_res = $db->getResult();
        $address = !empty($addr_res) ? $addr_res[0]['address'] : '';
        $lat = !empty($addr_res) ? $addr_res[0]['latitude'] : '';
        $lng = !empty($addr_res) ? $addr_res[0]['longitude'] : '';

        // Fetch transaction amount
        $db->sql("SELECT amount FROM transactions WHERE txn_id = '$txn_id' LIMIT 1");
        $txn_res = $db->getResult();
        $amount = !empty($txn_res) ? (float)$txn_res[0]['amount'] : 0.0;

        $order_params = array(
            'user_id' => $user_id,
            'seller_id' => $seller_id,
            'product_variant_id' => $variant_ids,
            'quantity' => $quantities,
            'total' => $amount,
            'final_total' => $amount,
            'payment_method' => 'Online Payment',
            'address' => $address,
            'latitude' => $lat,
            'longitude' => $lng,
            'delivery_method' => 'In Person Delivery',
            'delivery_charge' => 0
        );

        $res = execute_order_placement($order_params, $db, $fn);
        if(!$res['error'] && $res['order_id'] > 0){
            $new_order_id = $res['order_id'];
            $db->sql("UPDATE transactions SET order_id = '$new_order_id' WHERE txn_id = '$txn_id'");
            $db->sql("UPDATE razorpay_orders SET local_order_id = '$new_order_id', status = 'order_placed' WHERE payment_id = '$txn_id'");
            echo json_encode(array('error' => false, 'message' => 'Order created successfully!', 'order_id' => $new_order_id));
        } else {
            echo json_encode(array('error' => true, 'message' => 'Failed to create order: ' . $res['message']));
        }
    } catch (\Throwable $e) {
        if (ob_get_length()) ob_clean();
        echo json_encode(array('error' => true, 'message' => 'System error: ' . $e->getMessage()));
    }
    exit;
}

// Manually link payment to existing Order ID
if(isset($_POST['link_payment_to_order'])){
    header('Content-Type: application/json');
    $txn_id = isset($_POST['txn_id']) ? trim($_POST['txn_id']) : '';
    $order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : 0;

    if(empty($txn_id) || empty($order_id)){
        echo json_encode(array('error' => true, 'message' => 'Transaction ID and Order ID are required.'));
        exit;
    }

    $db->sql("UPDATE transactions SET order_id = '$order_id' WHERE txn_id = '$txn_id'");
    $db->sql("UPDATE orders SET payment_status = 1 WHERE id = '$order_id'");
    $db->sql("UPDATE razorpay_orders SET local_order_id = '$order_id', status = 'order_placed' WHERE payment_id = '$txn_id'");
    echo json_encode(array('error' => false, 'message' => "Payment $txn_id successfully linked to Order #$order_id."));
    exit;
}

// Toggle seller store status (Open / Closed)
if(isset($_POST['toggle_store_status']) && $_POST['toggle_store_status'] == 1){
    header('Content-Type: application/json');
    if(!checkadmin($auth_username)){
        echo json_encode(array('error' => true, 'message' => 'Access denied. You are not authorized.'));
        exit;
    }
    $seller_id = isset($_POST['seller_id']) ? (int)$_POST['seller_id'] : 0;
    $new_status = (isset($_POST['status']) && $_POST['status'] === 'true') ? 'true' : 'false';
    if($seller_id <= 0){
        echo json_encode(array('error' => true, 'message' => 'Invalid seller ID.'));
        exit;
    }
    $sql = "UPDATE `seller` SET `store_status` = '$new_status' WHERE `id` = $seller_id";
    if($db->sql($sql)){
        $status_text = ($new_status === 'true') ? 'Opened' : 'Closed';
        try {
            $fn->send_notification_to_seller($seller_id, "Store Status Update", "Your store is now " . $status_text, "store_status", 0, $new_status);
        } catch(Exception $e) {
        } catch(Error $e) {}
        echo json_encode(array('error' => false, 'message' => "Store is now $status_text!"));
    }else{
        echo json_encode(array('error' => true, 'message' => 'Failed to update store status in database.'));
    }
    exit;
}

?>
