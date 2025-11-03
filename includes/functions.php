<?php
// Common functions
function clean_input($data) {
    return htmlspecialchars(stripslashes(trim($data)));
}

function redirect($url) {
    header("Location: $url");
    exit();
}

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function has_role($allowed_roles) {
    if (!is_logged_in()) return false;
    return in_array($_SESSION['user_role'], (array)$allowed_roles);
}

function get_user_role() {
    return $_SESSION['user_role'] ?? null;
}

function format_date($date) {
    return date('M j, Y', strtotime($date));
}

function upload_file($file, $upload_dir) {
    $target_dir = "assets/uploads/$upload_dir/";
    $filename = uniqid() . '_' . basename($file["name"]);
    $target_file = $target_dir . $filename;
    
    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return $filename;
    }
    return false;
}

?>