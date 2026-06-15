<?php
$pdo = new PDO('mysql:host=127.0.0.1;dbname=mahamoden_new;charset=utf8mb4', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$sql = "-- mahamoden_new export\n-- Date: " . date('Y-m-d H:i:s') . "\n\n";
$sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

foreach ($tables as $table) {
    $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
    $sql .= "DROP TABLE IF EXISTS `$table`;\n";
    $sql .= $create[1] . ";\n\n";

    $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) > 0) {
        foreach ($rows as $row) {
            $values = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), $row);
            $sql .= "INSERT INTO `$table` VALUES (" . implode(',', $values) . ");\n";
        }
        $sql .= "\n";
    }
}

$sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

file_put_contents('C:/Users/ayach/Downloads/mahamoden_new.sql', $sql);
echo "Export done! File saved to Downloads.\n";