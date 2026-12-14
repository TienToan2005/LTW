<?php
// Khởi tạo chung cho mọi endpoint API: đánh dấu là API (lỗi trả về JSON) rồi nạp bootstrap.
define('IS_API', true);
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
