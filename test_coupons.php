<?php
require_once 'config.php';
$res = $conn->query("SELECT * FROM coupons");
if ($res) {
    while($row = $res->fetch_assoc()) {
        echo json_encode($row, JSON_UNESCAPED_UNICODE) . PHP_EOL;
    }
} else {
    echo "Query error: " . $conn->error;
}
