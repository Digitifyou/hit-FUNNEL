<?php
require_once 'db.php';
header('Content-Type: text/plain');

echo "Database Status Check\n";
echo "=====================\n";

$tables = ['clients', 'questions', 'leads', 'user_sessions', 'user_activities'];

foreach ($tables as $table) {
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM $table");
        $row = $stmt->fetch();
        echo "[OK] Table '$table' exists. Count: " . $row->count . "\n";
    } catch (PDOException $e) {
        echo "[ERROR] Table '$table' error: " . $e->getMessage() . "\n";
    }
}

echo "\nRecent User Sessions:\n";
try {
    $stmt = $pdo->query("SELECT * FROM user_sessions ORDER BY created_at DESC LIMIT 5");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        print_r($row);
    }
} catch (PDOException $e) {
    echo "Error fetching sessions: " . $e->getMessage() . "\n";
}

echo "\nRecent Activities:\n";
try {
    $stmt = $pdo->query("SELECT * FROM user_activities ORDER BY created_at DESC LIMIT 5");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        print_r($row);
    }
} catch (PDOException $e) {
    echo "Error fetching activities: " . $e->getMessage() . "\n";
}
?>
