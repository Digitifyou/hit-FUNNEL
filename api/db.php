<?php
// CONFIG: SAAS DATABASE CONNECTION
// ==========================================
date_default_timezone_set('Asia/Kolkata');
// Note: You must run the `database.sql` script in your MySQL server first.
// Then, update these credentials to match your local or production database.

// Environment Detection & Credentials
$db_host = getenv('DB_HOST') ?: 'localhost';
$db_user = getenv('DB_USER') ?: 'root';
$db_pass = getenv('DB_PASS') ?: '';
$db_name = getenv('DB_NAME') ?: 'quiz_saas';

// Legacy detection for local/server context if ENV not provided
if (!getenv('DB_HOST')) {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $is_localhost = (
        php_sapi_name() === 'cli' || 
        strpos($host, 'localhost') !== false || 
        $ip === '127.0.0.1' || 
        $ip === '::1'
    );

    if ($is_localhost) {
        $db_host = 'localhost';
        $db_user = 'root';
        $db_pass = '';
        $db_name = 'quiz_saas';
    } else {
        // SERVER CREDENTIALS (Hardcoded fallback)
        $db_host = 'localhost'; 
        $db_user = 'u230344840_quizflow';
        $db_pass = 'QuizFlow@12';
        $db_name = 'u230344840_quiz';
    }
}

try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name;charset=utf8mb4", $db_user, $db_pass);
    // Set PDO error mode to exception
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Fetch objects by default
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_OBJ);
    // Force MySQL session to IST so CURRENT_TIMESTAMP and stored values align with PHP
    $pdo->exec("SET time_zone = '+05:30'");

    try {
        $pdo->query("SELECT module_type FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN module_type VARCHAR(20) DEFAULT 'chat'");
    }
    // ============================
    // Existing migrations...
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
        $pdo->query("SELECT landing_banner_url FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients ADD COLUMN landing_banner_url VARCHAR(500) DEFAULT ''");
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
    try {
        $pdo->query("SELECT offer_banner_text FROM clients LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE clients 
            ADD COLUMN offer_banner_text VARCHAR(255) DEFAULT '',
            ADD COLUMN offer_headline VARCHAR(255) DEFAULT 'Try 2 Days Risk-Free',
            ADD COLUMN offer_pitch TEXT,
            ADD COLUMN offer_benefit_1 VARCHAR(255) DEFAULT 'Live access',
            ADD COLUMN offer_benefit_2 VARCHAR(255) DEFAULT 'Meet mentors',
            ADD COLUMN offer_benefit_3 VARCHAR(255) DEFAULT 'Full materials',
            ADD COLUMN offer_guarantee_text VARCHAR(255) DEFAULT '100% Money Back Guarantee'");
        
        $pdo->exec("UPDATE clients SET offer_pitch = 'Attend live classes, meet mentors, and experience the full program — before you pay a rupee.'");
    }

    try {
        $pdo->query("SELECT question_type FROM questions LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE questions ADD COLUMN question_type VARCHAR(20) DEFAULT 'choice'");
    }

    try {
        $pdo->query("SELECT status FROM leads LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN status VARCHAR(50) DEFAULT 'New'");
    }

    try {
        $pdo->query("SELECT landing_url FROM leads LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN landing_url VARCHAR(500) DEFAULT ''");
        $pdo->exec("ALTER TABLE leads ADD COLUMN referrer VARCHAR(500) DEFAULT ''");
    }

    try {
        $pdo->query("SELECT id FROM lead_feedback LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("CREATE TABLE lead_feedback (
            id INT AUTO_INCREMENT PRIMARY KEY,
            lead_id INT NOT NULL,
            content TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (lead_id) REFERENCES leads(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    // --- TRACKING TABLES ---
    try {
        $pdo->query("SELECT id FROM user_sessions LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("CREATE TABLE user_sessions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_key VARCHAR(100) NOT NULL UNIQUE,
            client_id INT NOT NULL,
            ip_address VARCHAR(45),
            user_agent TEXT,
            referrer TEXT,
            utm_source VARCHAR(100),
            utm_medium VARCHAR(100),
            utm_campaign VARCHAR(100),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    try {
        $pdo->query("SELECT id FROM user_activities LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("CREATE TABLE user_activities (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_key VARCHAR(100) NOT NULL,
            event_name VARCHAR(50) NOT NULL,
            event_data JSON,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX (session_key),
            INDEX (event_name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    try {
        $pdo->query("SELECT is_deleted FROM questions LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE questions ADD COLUMN is_deleted TINYINT(1) DEFAULT 0");
    }

    // --- FUNNEL ARCHITECTURE MIGRATION ---
    try {
        $pdo->query("SELECT id FROM funnels LIMIT 1");
    } catch (PDOException $e) {
        // 1. Create Funnels Table
        $pdo->exec("CREATE TABLE funnels (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id INT NOT NULL,
            funnel_name VARCHAR(255) NOT NULL,
            funnel_slug VARCHAR(100) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (client_id, funnel_slug),
            FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // 2. Add funnel_id to dependent tables
        $pdo->exec("ALTER TABLE questions ADD COLUMN funnel_id INT DEFAULT NULL, ADD FOREIGN KEY (funnel_id) REFERENCES funnels(id) ON DELETE SET NULL");
        $pdo->exec("ALTER TABLE leads ADD COLUMN funnel_id INT DEFAULT NULL, ADD FOREIGN KEY (funnel_id) REFERENCES funnels(id) ON DELETE SET NULL");
        $pdo->exec("ALTER TABLE user_sessions ADD COLUMN funnel_id INT DEFAULT NULL, ADD FOREIGN KEY (funnel_id) REFERENCES funnels(id) ON DELETE SET NULL");

        // 3. Migrate Existing Data
        $clients = $pdo->query("SELECT id FROM clients")->fetchAll();
        foreach ($clients as $c) {
            $stmt = $pdo->prepare("INSERT INTO funnels (client_id, funnel_name, funnel_slug) VALUES (?, ?, ?)");
            $stmt->execute([$c->id, 'Default Funnel', 'default']);
            $new_funnel_id = $pdo->lastInsertId();

            $pdo->prepare("UPDATE questions SET funnel_id = ? WHERE client_id = ?")->execute([$new_funnel_id, $c->id]);
            $pdo->prepare("UPDATE leads SET funnel_id = ? WHERE client_id = ?")->execute([$new_funnel_id, $c->id]);
            $pdo->prepare("UPDATE user_sessions SET funnel_id = ? WHERE client_id = ?")->execute([$new_funnel_id, $c->id]);
        }
    }

    // Independent checks for funnel_id (in case funnels table existed but these didn't)
    try {
        $pdo->query("SELECT funnel_id FROM leads LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN funnel_id INT DEFAULT NULL");
    }
    try {
        $pdo->query("SELECT intent FROM leads LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN intent VARCHAR(50) DEFAULT 'WARM'");
    }
    try {
        $pdo->query("SELECT funnel_id FROM user_sessions LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE user_sessions ADD COLUMN funnel_id INT DEFAULT NULL");
    }
    try {
        $pdo->query("SELECT landing_url FROM leads LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN landing_url TEXT DEFAULT NULL");
    }
    try {
        $pdo->query("SELECT referrer FROM leads LIMIT 1");
    } catch (PDOException $e) {
        $pdo->exec("ALTER TABLE leads ADD COLUMN referrer TEXT DEFAULT NULL");
    }
    // ============================
} catch (PDOException $e) {
    // If DB isn't set up yet, we will fallback to a graceful error
    die("SaaS Database Connection Failed: " . $e->getMessage() . " <br><br><b>Did you import the database.sql file yet?</b>");
}

// ==========================================
// FUNNEL ROUTER (Multi-Tenant & Multi-Form Logic)
// ==========================================
// Checks for `?c=client-slug` and `?f=funnel-slug`
$client_slug = $_GET['c'] ?? 'demo';
$funnel_slug = $_GET['f'] ?? ''; // Optional funnel slug

// Fallback: Check if slugs were passed in POST JSON (common for submit/track)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $pData = json_decode($raw, true);
    if (isset($pData['clientSlug']) && $client_slug === 'demo') {
        $client_slug = $pData['clientSlug'];
    }
    if (isset($pData['funnelSlug']) && empty($funnel_slug)) {
        $funnel_slug = $pData['funnelSlug'];
    }
}

// 1. Fetch Client
$stmt = $pdo->prepare("SELECT * FROM clients WHERE slug = ? LIMIT 1");
$stmt->execute([$client_slug]);
$clientData = $stmt->fetch();

// Fallback if client missing
if (!$clientData) {
    $fallbackStmt = $pdo->query("SELECT * FROM clients ORDER BY id ASC LIMIT 1");
    $clientData = $fallbackStmt->fetch();
    if ($clientData) $client_slug = $clientData->slug;
    else { header("Location: admin/login.php"); exit; }
}

// 2. Fetch Funnel
if (!empty($funnel_slug)) {
    $fStmt = $pdo->prepare("SELECT * FROM funnels WHERE client_id = ? AND funnel_slug = ? LIMIT 1");
    $fStmt->execute([$clientData->id, $funnel_slug]);
    $funnelData = $fStmt->fetch();
} else {
    // Default to the first funnel if none specified
    $fStmt = $pdo->prepare("SELECT * FROM funnels WHERE client_id = ? ORDER BY id ASC LIMIT 1");
    $fStmt->execute([$clientData->id]);
    $funnelData = $fStmt->fetch();
}

// Fallback if no funnels exist for this client (shouldn't happen with migration, but safety first)
if (!$funnelData && $clientData) {
    $pdo->prepare("INSERT INTO funnels (client_id, funnel_name, funnel_slug) VALUES (?, ?, ?)")
        ->execute([$clientData->id, 'Main Funnel', 'main']);
    $funnel_id = $pdo->lastInsertId();
    $funnelData = (object)['id' => $funnel_id, 'funnel_slug' => 'main', 'funnel_name' => 'Main Funnel'];
}
?>