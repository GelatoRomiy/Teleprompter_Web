<?php
session_start();
require_once 'config.php';

$db = new JsonDB();

// 获取远程IP地址（考虑代理和负载均衡器）
$ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
    $ipAddress = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
} elseif (isset($_SERVER['HTTP_X_REAL_IP'])) {
    $ipAddress = $_SERVER['HTTP_X_REAL_IP'];
}

// 设备注册处理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_SERVER['REQUEST_URI'] === '/mm.php') {
    $input = json_decode(file_get_contents('php://input'), true);

    if ($input) {
        $deviceName  = $input['device_name']  ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown Device');
        $deviceType  = $input['device_type']  ?? 'controller';
        $extraInfo   = $input['extra_info']   ?? '';

        $db->registerDevice([
            'device_name' => $deviceName,
            'device_type' => $deviceType,
            'ip_address'  => $ipAddress,
        ]);

        echo json_encode([
            'status'  => 'success',
            'message' => '设备注册成功'
        ]);
        exit;
    }
}

// 获取在线设备
$onlineDevices = $db->getOnlineDevices();

header('Content-Type: application/json; charset=utf-8');
echo json_encode($onlineDevices, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
exit;
