<?php
// ==========================================
// CONFIG: SAAS DATABASE CONNECTION
// ==========================================
// Note: You must run the `database.sql` script in your MySQL server first.
// Then, update these credentials to match your local or production database.

$db_host = 'localhost';
$db_user = 'u230344840_quizflow';
$db_pass = 'QuizFlow@12';
$db_name = 'u230344840_quiz';

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    // Set PDO error mode to exception
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Fetch objects by default
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_OBJ);

    // === AUTO MIGRATIONS (V5) ===
    try {
        $pdo->query("SELECT client_username FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN client_username VARCHAR(100) DEFAULT NULL UNIQUE, ADD COLUMN client_password_hash VARCHAR(255) DEFAULT NULL");
    }

    try {
        $pdo->query("SELECT welcome_text FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN welcome_text TEXT DEFAULT NULL");
    }
    try {
        $pdo->query("SELECT allow_designer FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN allow_designer TINYINT(1) DEFAULT 0");
    }
    try {
        $pdo->query("SELECT client_password_plain FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN client_password_plain VARCHAR(255) DEFAULT NULL");
    }
    try {
        $pdo->query("SELECT notification_email FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN notification_email VARCHAR(255) DEFAULT NULL");
    }
    // ============================
} catch (PDOException $e) {
    // If DB isn't set up yet, we will fallback to a graceful error
    die("SaaS Database Connection Failed: " . $e->getMessage() . " <br><br><b>Did you import the database.sql file yet?</b>");
}

// ==========================================
// FUNNEL ROUTER (Multi-Tenant Logic)
// ==========================================
// This checks the URL for `?c=client-slug`
// Example: http://yourdomain.com/?c=demo

$client_slug = $_GET['c'] ?? 'demo'; // Default to 'demo' if none provided for testing

// Query the database for this specific client
$stmt = $pdo->prepare("SELECT * FROM clients WHERE slug = ? LIMIT 1");
$stmt->execute([$client_slug]);
$clientData = $stmt->fetch();

if (!$clientData) {
    die("<h1>404 Error: Funnel Not Found</h1><p>The client URL you are trying to access does not exist in the SaaS database.</p>");
}

// If we found the client, we export their basic data. 
// Frontend injection should happen in index.php to avoid corrupting API JSON responses.
?>