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
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Outfit', 'sans-serif'] },
                    colors: { 
                        primary: {
                            50: '#f0f7fb',
                            100: '#e0eff7',
                            200: '#b8d9ed',
                            300: '#7bbbe0',
                            400: '#3899ce',
                            500: '#0167AC',
                            600: '#01558e',
                            700: '#014573',
                            800: '#013a5f',
                            900: '#023151',
                            DEFAULT: '#0167AC'
                        }
                    }
                }
            }
        }
    </script>
</head>

<body class="flex items-center justify-center min-h-screen text-slate-800 overflow-hidden relative">
    
    <div class="mesh-bg" style="opacity: 0.2;">
        <div class="mesh-sphere bg-primary-400 w-[500px] h-[500px] -top-20 -left-20"></div>
        <div class="mesh-sphere bg-purple-400 w-[400px] h-[400px] bottom-40 right-20" style="animation-delay: -5s;"></div>
    </div>
    <style>
        .mesh-bg { position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none; }
        .mesh-sphere { position: absolute; border-radius: 50%; filter: blur(120px); animation: float 10s infinite alternate ease-in-out; }
        @keyframes float { from { transform: translate(-10%, -10%); } to { transform: translate(10%, 10%); } }
    </style>

    <div class="w-full max-w-md p-10 bg-white/70 backdrop-blur-2xl rounded-3xl shadow-[0_32px_64px_-16px_rgba(0,0,0,0.1)] border border-slate-900/20 relative z-10 mx-4">
        <div class="flex flex-col items-center mb-10">
            <div class="w-16 h-16 bg-gradient-to-tr from-primary-600 to-indigo-500 rounded-2xl flex items-center justify-center mb-6 text-white font-bold shadow-2xl shadow-primary-500/30 rotate-3">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                        d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
            </div>
            <h2 class="text-3xl font-black tracking-tight text-slate-900 text-center">AgencyOS Command Center</h2>
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mt-3">Neural Authorization Required</p>
        </div>

        <?php if ($error): ?>
            <div class="p-4 mb-8 text-[11px] font-bold text-red-600 bg-red-50 border border-red-100 rounded-xl flex items-center gap-3 animate-shake">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                        d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-6">
            <div>
                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 px-1">Workspace ID</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-300">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    </div>
                    <input type="text" name="username"
                        class="w-full pl-11 pr-4 py-4 bg-slate-50/50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all font-bold text-slate-700 placeholder:text-slate-300"
                        placeholder="Enter identifier..."
                        required>
                </div>
            </div>
            <div>
                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2 px-1">Security Key</label>
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-300">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                    </div>
                    <input type="password" name="password"
                        class="w-full pl-11 pr-4 py-4 bg-slate-50/50 border border-slate-200 rounded-2xl focus:outline-none focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all font-bold text-slate-700 placeholder:text-slate-300"
                        placeholder="••••••••"
                        required>
                </div>
            </div>
            <button type="submit"
                class="w-full py-5 px-6 bg-primary-600 text-white font-black rounded-2xl shadow-2xl shadow-primary-500/40 hover:bg-primary-700 active:scale-95 transition-all focus:outline-none mt-6 uppercase tracking-[0.2em] text-[10px]">
                Initialize Uplink
            </button>
        </form>

        <div class="mt-10 pt-8 border-t border-slate-100/50 flex flex-col items-center gap-4">
            <p class="text-[9px] font-bold text-slate-400 uppercase tracking-widest text-center leading-relaxed">
                Protected by AgencyOS Institutional Guard<br>
                Unauthorized access attempts are logged.
            </p>
        </div>
    </div>
</body>

</html>