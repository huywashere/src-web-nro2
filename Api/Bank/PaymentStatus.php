<?php
require_once '../../Controllers/Connections.php';
require_once '../../Controllers/Sessions.php';
require_once '../../Controllers/ApiPay.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}
if ($_Login === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Vui lòng đăng nhập lại.']);
    exit;
}

try {
    $stmt = $conn->prepare('SELECT vnd, tongnap FROM account WHERE id = ?');
    $stmt->execute([(int)$_Id]);
    $account = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$account) {
        http_response_code(401);
        echo json_encode(['error' => 'Tài khoản không còn tồn tại.']);
        exit;
    }

    $stmt = $conn->prepare('SELECT id, amount, status, pay_url, created_at, completed_at
        FROM apipay_orders WHERE account_id = ? ORDER BY id DESC LIMIT 5');
    $stmt->execute([(int)$_Id]);
    $orders = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $order = [
            'id' => (int)$row['id'],
            'amount' => (int)$row['amount'],
            'status' => $row['status'],
            'createdAt' => $row['created_at'],
            'completedAt' => $row['completed_at'],
        ];
        if ($row['status'] === 'PENDING' && is_string($row['pay_url'])
            && apipayPayUrlValid($row['pay_url'])) {
            $order['payUrl'] = $row['pay_url'];
        }
        $orders[] = $order;
    }
    echo json_encode([
        'coin' => (int)$account['vnd'],
        'totalTopup' => (int)$account['tongnap'],
        'orders' => $orders,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('ApiPay payment status failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['error' => 'Chưa tải được trạng thái nạp tiền.']);
}
