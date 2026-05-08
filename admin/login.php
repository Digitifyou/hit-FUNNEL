<?php
require_once 'auth.php';
require_once '../api/db.php'; // Need DB to check client credentials

if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: login.php");
    exit;
}

if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    if ($_SESSION['role'] === 'admin') {
        header("Location: index.php");
    } else {
        header("Location: leads.php?client_id=" . $_SESSION['client_id']);
    }
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = trim($_POST['username']);
    $pass = $_POST['password'];

    // 1. Check Master Admin Auth
    if ($user === ADMIN_USER && $pass === ADMIN_PASS) {
        $_SESSION['logged_in'] = true;
        $_SESSION['role'] = 'admin';
        header("Location: index.php");
        exit;
    } else {
        // 2. Check Client Sub-Account Auth
        $stmt = $pdo->prepare("SELECT id, client_password_hash FROM clients WHERE client_username = ? LIMIT 1");
        $stmt->execute([$user]);
        $client = $stmt->fetch();

        if ($client && password_verify($pass, $client->client_password_hash)) {
            $_SESSION['logged_in'] = true;
            $_SESSION['role'] = 'client';
            $_SESSION['client_id'] = $client->id;
            header("Location: leads.php?client_id=" . $client->id);
            exit;
        } else {
            $error = 'Invalid credentials. Contact agency for access.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">

<head>
    <meta charset="UTF-8">
    <title>Enterprise SaaS Login</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'sans-serif'] },
                    colors: { primary: '#2563eb' }
                }
            }
        }
    </script>
</head>

<body class="flex items-center justify-center min-h-screen text-slate-800">
    <div class="w-full max-w-md p-8 bg-white rounded-2xl shadow-[0_8px_30px_rgb(0,0,0,0.04)] ring-1 ring-slate-900/5">
        <div class="flex flex-col items-center mb-8">
            <div class="w-12 h-12 bg-primary/10 rounded-xl flex items-center justify-center mb-4 text-primary">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
            </div>
            <h2 class="text-2xl font-bold tracking-tight text-slate-900">Agency Workspace</h2>
            <p class="text-sm text-slate-500 mt-2">Sign in to manage your tenants</p>
        </div>

        <?php if ($error): ?>
            <div class="p-4 mb-6 text-sm text-red-700 bg-red-50 rounded-lg flex items-center gap-3">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-5">
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Workspace ID</label>
                <input type="text" name="username"
                    class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                    required>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1">Access Token</label>
                <input type="password" name="password"
                    class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                    required>
            </div>
            <button type="submit"
                class="w-full py-2.5 px-4 bg-primary hover:bg-blue-700 text-white font-medium rounded-lg shadow-sm shadow-primary/20 transition-all focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 mt-4">
                Authenticate
            </button>
        </form>
    </div>
</body>

</html>