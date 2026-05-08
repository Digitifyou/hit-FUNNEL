<?php
require_once 'api/db.php';

try {
    $columns = [
        "offer_banner_text VARCHAR(255) DEFAULT ''",
        "offer_headline VARCHAR(255) DEFAULT 'Try 2 Days Risk-Free'",
        "offer_pitch TEXT",
        "offer_benefit_1 VARCHAR(255) DEFAULT 'Live access'",
        "offer_benefit_2 VARCHAR(255) DEFAULT 'Meet mentors'",
        "offer_benefit_3 VARCHAR(255) DEFAULT 'Full materials'",
        "offer_guarantee_text VARCHAR(255) DEFAULT '100% Money Back Guarantee'"
    ];

    foreach ($columns as $col) {
        $colName = explode(' ', $col)[0];
        // Check if column exists
        $stmt = $pdo->prepare("SHOW COLUMNS FROM clients LIKE ?");
        $stmt->execute([$colName]);
        if ($stmt->rowCount() == 0) {
            $pdo->exec("ALTER TABLE clients ADD COLUMN $col");
            echo "Added $colName\n";
        } else {
            echo "Column $colName already exists\n";
        }
    }
    
    // Set default pitch for the demo data
    $demoPitch = 'Attend live classes, meet mentors, and experience the full program — before you pay a rupee.';
    $pdo->exec("UPDATE clients SET offer_pitch = " . $pdo->quote($demoPitch) . " WHERE offer_pitch IS NULL");
    
    echo "Migration complete.\n";

} catch (PDOException $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
?>
