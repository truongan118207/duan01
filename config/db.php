<?php
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(503);
    exit('Không thể kết nối cơ sở dữ liệu.');
}