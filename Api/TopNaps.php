<?php
require_once '../Controllers/Connections.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if ($conn === null) {
    http_response_code(503);
    echo json_encode(['error' => 'Bảng xếp hạng tạm chưa khả dụng']);
    exit;
}
$stmt = $conn->query('SELECT username, tongnap FROM account ORDER BY tongnap DESC, id ASC LIMIT 10');
$rows = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $username = (string)$row['username'];
    $rows[] = [
        'name' => substr($username, 0, 3) . str_repeat('*', max(0, strlen($username) - 3)),
        'total' => (int)$row['tongnap'],
    ];
}
echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
