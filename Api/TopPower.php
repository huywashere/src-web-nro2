<?php
require_once '../Controllers/Connections.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if ($conn === null) {
    http_response_code(503);
    echo json_encode(['error' => 'Bảng xếp hạng tạm chưa khả dụng']);
    exit;
}
$query = "SELECT name, CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(REPLACE(REPLACE(data_point, '[', ''), ']', ''), ',', 2), ',', -1) AS UNSIGNED) AS sm
          FROM player
          ORDER BY sm DESC
          LIMIT 15";
$rows = [];
foreach ($conn->query($query)->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $rows[] = ['name' => (string)$row['name'], 'power' => (int)$row['sm']];
}
echo json_encode(['rows' => $rows], JSON_UNESCAPED_UNICODE);
