<?php
require_once 'auth.php';
checkAuth(true); // Super Admin Only
require_once '../api/db.php';

// Fetch Clients
$stmt = $pdo->query("
    SELECT c.*, (SELECT COUNT(*) FROM leads l WHERE l.client_id = c.id) as lead_count 
    FROM clients c ORDER BY id DESC
");
$clients = $stmt->fetchAll();

// Fetch Global Stats
$total_clients = count($clients);
$total_global_funnels = $pdo->query("SELECT COUNT(*) FROM funnels")->fetchColumn();
$active_funnels_7d = $pdo->query("SELECT COUNT(DISTINCT client_id) FROM leads WHERE created_at >= NOW() - INTERVAL 7 DAY")->fetchColumn();
$global_health = $total_clients > 0 ? round(($active_funnels_7d / $total_clients) * 100) : 0;
$new_clients_30d = $pdo->query("SELECT COUNT(*) FROM clients WHERE id > 0")->fetchColumn(); // Placeholder for new clients if no created_at exists, or just use count

// Fetch Recent Signals for Activity Feed (Client-centric)
// We'll show both new client deployments and lead capture signals as "Node Activity"
$recent_signals = $pdo->query("
    (SELECT 'node_deployment' as type, company_name, slug as data, id as sort_id, '2026-05-12 10:00:00' as created_at FROM clients ORDER BY id DESC LIMIT 5)
    UNION ALL
    (SELECT 'lead_capture' as type, c.company_name, l.name as data, l.id as sort_id, l.created_at FROM leads l JOIN clients c ON l.client_id = c.id ORDER BY l.id DESC LIMIT 5)
    ORDER BY created_at DESC 
    LIMIT 10
")->fetchAll();

// Handle New Client creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'new_client') {
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['slug'] ?? '')));

    // Hash the plain text password provided for the client
    $client_username = trim($_POST['client_username'] ?? '');
    $client_password_plain = $_POST['client_password'] ?? '';
    $client_password_hash = password_hash($client_password_plain, PASSWORD_DEFAULT);
    $allow_designer = isset($_POST['allow_designer']) ? 1 : 0;

    $stmt = $pdo->prepare("INSERT INTO clients (company_name, slug, whatsapp_number, brand_color, client_username, client_password_hash, client_password_plain, allow_designer) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$_POST['company_name'] ?? '', $slug, $_POST['whatsapp_number'] ?? '', $_POST['brand_color'] ?? '#2563eb', $client_username, $client_password_hash, $client_password_plain, $allow_designer]);

    $new_client_id = $pdo->lastInsertId();
    $default_q1 = '[{"text": "Working professional seeking change", "score": 5}, {"text": "Just exploring", "score": 1}]';
    $default_q2 = '[{"text": "Get a high-paying job", "score": 5}, {"text": "Learn a specific skill", "score": 4}]';
    $stmtQ = $pdo->prepare("INSERT INTO questions (client_id, question_text, options_json, order_index) VALUES (?, ?, ?, ?)");
    $stmtQ->execute([$new_client_id, "Before we begin, what is your current background?", $default_q1, 1]);
    $stmtQ->execute([$new_client_id, "What is the main goal you are trying to achieve right now?", $default_q2, 2]);

    header("Location: index.php");
    exit;
}

// Handle Client Deletion
if (isset($_GET['delete_client'])) {
    $client_id = intval($_GET['delete_client']);
    $stmt = $pdo->prepare("DELETE FROM clients WHERE id = ?");
    $stmt->execute([$client_id]);
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">

<head>
    <meta charset="UTF-8">
    <title>Agency Panel | Client List</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Plus Jakarta Sans', 'sans-serif'] },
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
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: #fafafa;
        }

        .glass-panel {
            background: rgba(255, 255, 255, 0.7);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(15, 23, 42, 0.25);
        }

        .mesh-bg {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: -1;
            overflow: hidden;
            pointer-events: none;
        }

        .mesh-sphere {
            position: absolute;
            border-radius: 50%;
            filter: blur(100px);
            opacity: 0.12;
            animation: float 25s infinite alternate;
        }

        @keyframes float {
            0% {
                transform: translate(0, 0) scale(1);
            }

            100% {
                transform: translate(100px, 50px) scale(1.2);
            }
        }

        .premium-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(15, 23, 42, 0.25);
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.05);
            transition: all 0.4s ease;
        }

        .premium-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px -20px rgba(1, 103, 172, 0.1);
        }

        .shimmer {
            position: relative;
            overflow: hidden;
        }

        .shimmer::after {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transform: rotate(45deg);
            transition: 0.8s;
        }

        .shimmer:hover::after {
            left: 150%;
            top: 150%;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 5px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 10px;
        }
    </style>
</head>

<body class="flex h-screen overflow-hidden" x-data="{ newClientModal: false }">
    <div class="mesh-bg">
        <div class="mesh-sphere bg-primary-400 w-[500px] h-[500px] -top-20 -left-20"></div>
        <div class="mesh-sphere bg-purple-400 w-[400px] h-[400px] bottom-40 right-20" style="animation-delay: -5s;">
        </div>
    </div>

    <!-- Premium Workspace Sidebar (Glassmorphism) -->
    <aside class="w-72 flex flex-col glass-panel border-r border-slate-200/50 relative z-20">
        <div class="h-24 flex items-center px-10 border-b border-slate-900/20">
            <div
                class="w-12 h-12 bg-gradient-to-tr from-primary-600 to-indigo-500 rounded-2xl flex items-center justify-center text-white font-bold shadow-xl shadow-primary-500/20 mr-4 rotate-6">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                        d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
            </div>
            <div class="flex flex-col">
                <span
                    class="text-xs font-black tracking-[0.25em] text-primary-600 uppercase leading-none">AgencyOS</span>
                <span class="text-[10px] font-bold text-slate-400 uppercase mt-1.5 tracking-widest">Fleet Control</span>
            </div>
        </div>
        <nav class="flex-1 px-8 py-12 space-y-2 overflow-y-auto custom-scrollbar">
            <div class="pb-10">
                <h3 class="px-4 text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mb-6 opacity-50">Main
                    Hub</h3>
                <a href="index.php"
                    class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl bg-primary-600 text-white shadow-xl shadow-primary-500/30 transition-all">
                    <svg class="w-5 h-5 mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 12l2-2m0 0l7-7 7 7M5 10v10a2 2 0 002 2h10a2 2 0 002-2V10M9 21V9a2 2 0 012-2h2a2 2 0 012 2v12">
                        </path>
                    </svg>
                    Ecosystem
                </a>
                <a href="tracking.php"
                    class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z">
                        </path>
                    </svg>
                    Activity signals
                </a>
            </div>

            <div class="pt-10 border-t border-slate-900/20">
                <h3 class="px-4 text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mb-6 opacity-50">
                    Provisioning</h3>
                <button @click="newClientModal = true"
                    class="w-full flex items-center px-5 py-4 text-sm font-bold rounded-xl text-emerald-600 hover:bg-emerald-50 transition-all">
                    <svg class="w-5 h-5 mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                    </svg>
                    Deploy Node
                </button>
            </div>
        </nav>

        <div class="p-8 border-t border-slate-900/20">
            <a href="login.php?logout=1" onclick="return confirm('Disconnect from Command Center?')"
                class="flex items-center justify-center w-full px-4 py-4 text-[10px] font-bold uppercase tracking-[0.2em] text-slate-400 bg-white/50 border border-slate-200 rounded-xl hover:text-red-500 hover:bg-red-50 hover:border-red-200 transition-all active:scale-95 shadow-sm">
                Secure Logout
            </a>
        </div>
    </aside>

    <!-- Main Command View -->
    <main class="flex-1 flex flex-col overflow-hidden relative">

        <header
            class="h-20 flex items-center justify-between px-10 glass-panel border-b border-slate-200/50 sticky top-0 z-10">
            <div class="flex flex-col">
                <nav
                    class="flex items-center text-[9px] font-bold text-slate-400 uppercase tracking-[0.2em] mb-1.5 opacity-60">
                    <span class="text-slate-900 font-bold">Fleet Command</span>
                    <span class="mx-2 text-slate-300">/</span>
                    <span>Global Ecosystem</span>
                </nav>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-none italic-none">Operational Surface
                </h1>
            </div>

            <div class="flex items-center gap-6">
                <div class="flex items-center bg-white/50 px-4 py-2 rounded-xl border border-slate-200/50 shadow-sm">
                    <svg class="w-4 h-4 text-slate-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    <input type="text" placeholder="Search operational nodes..."
                        class="bg-transparent border-none text-[11px] font-bold focus:ring-0 w-48 text-slate-600 uppercase tracking-widest">
                </div>
            </div>
        </header>

        <!-- Scrollable Command Surface -->
        <div class="flex-1 overflow-auto custom-scrollbar bg-slate-50/30 flex">

            <!-- Center Grid -->
            <div class="flex-1 p-10 space-y-10">

                <!-- Hero Highlight Section -->
                <div
                    class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary-600 to-indigo-700 p-10 text-white shadow-2xl shadow-primary-500/20">
                    <div class="relative z-10 max-w-lg">
                        <span
                            class="inline-block px-3 py-1 bg-white/20 backdrop-blur-md rounded-lg text-[9px] font-black uppercase tracking-widest mb-4">Ecosystem
                            Overview</span>
                        <h2 class="text-3xl font-bold leading-tight mb-4 tracking-tight">Scale Your Agency with
                            Intelligence.</h2>
                        <p class="text-white/70 text-sm font-medium mb-8">Manage multi-tenant funnels, monitor lead
                            signals in real-time, and automate your outreach from a single commanding interface.</p>
                        <button
                            class="px-8 py-3 bg-white text-primary-600 rounded-xl text-xs font-black uppercase tracking-widest hover:bg-slate-50 transition-all">View
                            Full Documentation</button>
                    </div>
                    <!-- Abstract Visuals -->
                    <div class="absolute top-0 right-0 w-1/2 h-full opacity-10 pointer-events-none">
                        <svg class="w-full h-full" viewBox="0 0 400 400" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="200" cy="200" r="150" stroke="white" stroke-width="2"
                                stroke-dasharray="10 10" />
                            <circle cx="200" cy="200" r="100" stroke="white" stroke-width="2" />
                            <path d="M200 50V350M50 200H350" stroke="white" stroke-width="2" />
                        </svg>
                    </div>
                </div>

                <div class="flex items-center justify-between">
                    <h3 class="text-lg font-bold text-slate-900 tracking-tight">Operational Nodes</h3>
                    <div class="flex items-center gap-2">
                        <button
                            class="p-2 bg-white border border-slate-200 rounded-lg text-slate-400 hover:text-primary-600 transition-all shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16m-7 6h7"></path>
                            </svg>
                        </button>
                        <button
                            class="p-2 bg-primary-50 border border-primary-100 rounded-lg text-primary-600 transition-all shadow-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16"></path>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 pb-10">
                    <?php foreach ($clients as $client): ?>
                        <div class="premium-card rounded-3xl p-8 group flex flex-col relative overflow-hidden">
                            <div class="flex items-start justify-between mb-8">
                                <div class="flex items-center">
                                    <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-xl font-bold shadow-inner"
                                        style="background-color: <?php echo $client->brand_color; ?>15; color: <?php echo $client->brand_color; ?>;">
                                        <?php echo strtoupper(substr($client->company_name, 0, 1)); ?>
                                    </div>
                                    <div class="ml-5">
                                        <h4
                                            class="text-base font-bold text-slate-900 group-hover:text-primary-600 transition-colors">
                                            <?php echo htmlspecialchars($client->company_name); ?></h4>
                                        <p class="text-[10px] text-slate-900 font-bold uppercase tracking-widest mt-1">
                                            /<?php echo htmlspecialchars($client->slug); ?></p>
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <a href="client.php?id=<?php echo $client->id; ?>"
                                        class="p-2.5 bg-slate-50 text-slate-900 rounded-xl hover:text-primary-600 hover:bg-primary-50 transition-all shadow-sm border border-slate-100">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z">
                                            </path>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        </svg>
                                    </a>
                                    <a href="index.php?delete_client=<?php echo $client->id; ?>"
                                        onclick="return confirm('Archive this node?')"
                                        class="p-2.5 bg-slate-50 text-slate-900 rounded-xl hover:text-red-500 hover:bg-red-50 transition-all shadow-sm border border-slate-100">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                            </path>
                                        </svg>
                                    </a>
                                </div>
                            </div>

                            <div class="grid grid-cols-3 gap-6 mb-8">
                                <div class="bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                                    <p class="text-[9px] font-black text-slate-900 uppercase tracking-widest mb-1">Total
                                        Leads</p>
                                    <p class="text-xl font-bold text-slate-900">
                                        <?php echo number_format($client->lead_count); ?></p>
                                </div>
                                <div class="bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                                    <p class="text-[9px] font-black text-slate-900 uppercase tracking-widest mb-1">Conv.
                                        Rate</p>
                                    <p class="text-xl font-bold text-emerald-600">12.4%</p>
                                </div>
                                <div class="bg-slate-50/50 p-4 rounded-2xl border border-slate-100">
                                    <p class="text-[9px] font-black text-slate-900 uppercase tracking-widest mb-1">Status
                                    </p>
                                    <span
                                        class="inline-flex items-center px-2 py-1 rounded-md bg-emerald-100 text-emerald-700 text-[9px] font-black uppercase">Active</span>
                                </div>
                            </div>

                            <div class="space-y-4">
                                <div class="flex items-center justify-between text-[10px] font-bold">
                                    <span class="text-slate-500">Funnel Performance</span>
                                    <span class="text-primary-600">75%</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-primary-500 rounded-full" style="width: 75%;"></div>
                                </div>
                            </div>

                            <div class="mt-8 pt-8 border-t border-slate-100 flex items-center justify-between">
                                <div class="flex -space-x-2">
                                    <div class="w-8 h-8 rounded-full border-2 border-white bg-slate-200"></div>
                                    <div class="w-8 h-8 rounded-full border-2 border-white bg-slate-300"></div>
                                    <div class="w-8 h-8 rounded-full border-2 border-white bg-slate-400"></div>
                                    <div
                                        class="w-8 h-8 rounded-full border-2 border-white bg-primary-100 flex items-center justify-center text-[10px] font-bold text-primary-600">
                                        +5</div>
                                </div>
                                <a href="funnels.php?client_id=<?php echo $client->id; ?>"
                                    class="flex items-center text-[10px] font-black uppercase tracking-widest text-primary-600 hover:text-primary-700 transition-all">
                                    Enter Dashboard
                                    <svg class="w-3 h-3 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                            d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Right Panel: Intelligence -->
            <aside class="w-96 glass-panel border-l border-slate-200/50 p-10 hidden xl:flex flex-col gap-10">

                <!-- Operational Intelligence -->
                <div>
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Operational Intelligence
                    </h3>
                    <div
                        class="bg-white p-8 rounded-3xl border border-slate-200/50 shadow-sm mb-6 relative overflow-hidden group">
                        <div class="relative z-10 text-center">
                            <div
                                class="w-20 h-20 rounded-full border-4 border-indigo-500/20 border-t-indigo-500 mx-auto flex items-center justify-center mb-6">
                                <span class="text-2xl font-bold text-slate-900"><?php echo $global_health; ?>%</span>
                            </div>
                            <h4 class="text-sm font-bold text-slate-900 mb-1">Ecosystem Node Health</h4>
                            <p class="text-[10px] text-slate-400 font-medium"><?php echo $active_funnels_7d; ?> of
                                <?php echo $total_clients; ?> nodes signaling</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="bg-white p-5 rounded-2xl border border-slate-200/50 shadow-sm">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Provisioned
                                Nodes</p>
                            <p class="text-lg font-bold text-slate-900"><?php echo $total_clients; ?></p>
                        </div>
                        <div class="bg-white p-5 rounded-2xl border border-slate-200/50 shadow-sm">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Active
                                Funnels</p>
                            <p class="text-lg font-bold text-slate-900"><?php echo $total_global_funnels; ?></p>
                        </div>
                    </div>
                </div>

                <!-- Activity Feed -->
                <div class="flex-1 flex flex-col min-h-0">
                    <div class="flex items-center justify-between mb-6">
                        <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest">Node Pulse Feed</h3>
                        <span
                            class="px-2 py-1 bg-primary-100 text-primary-600 text-[8px] font-black uppercase rounded">Live</span>
                    </div>
                    <div class="flex-1 overflow-y-auto space-y-6 custom-scrollbar pr-2">
                        <?php if (empty($recent_signals)): ?>
                            <p class="text-[10px] text-slate-400 italic text-center py-10">No signals detected yet.</p>
                        <?php else: ?>
                            <?php foreach ($recent_signals as $index => $signal): ?>
                                <div class="flex gap-4 relative">
                                    <?php if ($index < count($recent_signals) - 1): ?>
                                        <div class="absolute top-8 left-4 w-px h-full bg-slate-100"></div><?php endif; ?>
                                    <div
                                        class="w-8 h-8 rounded-full <?php echo $signal->type === 'node_deployment' ? 'bg-indigo-50 border-indigo-100 text-indigo-600' : 'bg-primary-50 border-primary-100 text-primary-600'; ?> border flex items-center justify-center shrink-0 shadow-sm">
                                        <?php if ($signal->type === 'node_deployment'): ?>
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                            </svg>
                                        <?php else: ?>
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071a9.05 9.05 0 0112.728 0M6.343 17.657l1.414-1.414m7.071 0l1.414 1.414m-12.728 0l1.414-1.414m12.728 0l1.414-1.414">
                                                </path>
                                            </svg>
                                        <?php endif; ?>
                                    </div>
                                    <div class="flex-1">
                                        <p class="text-xs font-bold text-slate-900">
                                            <?php echo htmlspecialchars($signal->company_name); ?></p>
                                        <p class="text-[10px] text-slate-500 mt-1">
                                            <?php if ($signal->type === 'node_deployment'): ?>
                                                New node provisioned at <span
                                                    class="font-bold text-indigo-600">/<?php echo htmlspecialchars($signal->data); ?></span>
                                            <?php else: ?>
                                                Node signaling activity from visitor session.
                                            <?php endif; ?>
                                        </p>
                                        <p class="text-[9px] text-slate-300 font-bold uppercase mt-2">
                                            <?php
                                            $diff = time() - strtotime($signal->created_at);
                                            if ($diff < 60)
                                                echo "Just now";
                                            elseif ($diff < 3600)
                                                echo round($diff / 60) . "m ago";
                                            else
                                                echo round($diff / 3600) . "h ago";
                                            ?>
                                        </p>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mt-auto">
                    <button
                        class="w-full py-4 bg-slate-900 text-white rounded-2xl text-[10px] font-black uppercase tracking-[0.2em] hover:bg-primary-600 transition-all shadow-xl shadow-slate-900/20 active:scale-95">
                        Global Operational Report
                    </button>
                </div>
            </aside>
        </div>

        <!-- Glassmorphism Modal Overlay System -->
        <style>
            .shadow-soft {
                box-shadow: 0 10px 40px -10px rgba(0, 0, 0, 0.05);
            }

            .shadow-hover {
                box-shadow: 0 20px 60px -15px rgba(0, 0, 0, 0.08);
            }

            .custom-scrollbar::-webkit-scrollbar {
                width: 6px;
            }

            .custom-scrollbar::-webkit-scrollbar-track {
                background: transparent;
            }

            .custom-scrollbar::-webkit-scrollbar-thumb {
                background: #e2e8f0;
                border-radius: 10px;
            }

            .custom-scrollbar::-webkit-scrollbar-thumb:hover {
                background: #cbd5e1;
            }
        </style>
        <!-- Create Modal using Alpine -->
        <div x-show="newClientModal" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div x-show="newClientModal" x-transition.opacity
                    class="fixed inset-0 bg-slate-900/60 transition-opacity backdrop-blur-sm"
                    @click="newClientModal = false" aria-hidden="true"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                <div x-show="newClientModal" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    class="inline-block align-bottom bg-white rounded-xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-xl sm:w-full border border-slate-100">

                    <form method="POST">
                        <input type="hidden" name="action" value="new_client">
                        <div class="bg-white px-8 pt-8 pb-6">
                            <h3 class="text-xl leading-6 font-semibold text-slate-900 mb-6" id="modal-title">Provision
                                New Tenant Server</h3>
                            <div class="grid grid-cols-2 gap-6">
                                <div class="col-span-2">
                                    <label class="block text-sm font-medium text-slate-700 mb-1">Company / Brand
                                        Name</label>
                                    <input type="text" name="company_name" placeholder="E.g., Acme Cloud"
                                        class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                        required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1">URL Slug</label>
                                    <input type="text" name="slug" placeholder="acme"
                                        class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all font-mono text-sm"
                                        required>
                                </div>
                                <!-- 
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1">WhatsApp Routing
                                        Number</label>
                                    <input type="text" name="whatsapp_number" placeholder="+123456789"
                                        class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                        required>
                                </div>
                                -->
                                <div class="col-span-2">
                                    <label class="block text-sm font-medium text-slate-700 mb-1">Brand Accent
                                        Color</label>
                                    <div class="flex items-center gap-3">
                                        <input type="color" name="brand_color" value="#0f172a"
                                            class="h-10 w-12 rounded border border-slate-200 cursor-pointer p-0">
                                        <span class="text-sm text-slate-500">This color will theme the chat
                                            workflow.</span>
                                    </div>
                                    <div class="col-span-2 mt-4 pt-4 border-t border-slate-100">
                                        <h4 class="text-sm font-semibold text-slate-900 mb-4">Designer & Permissions
                                        </h4>
                                        <div class="flex items-center gap-3 mb-6">
                                            <label class="relative inline-flex items-center cursor-pointer">
                                                <input type="checkbox" name="allow_designer" class="sr-only peer">
                                                <div
                                                    class="w-11 h-6 bg-slate-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600">
                                                </div>
                                                <span class="ml-3 text-sm font-medium text-slate-700">Allow Client to
                                                    access Flow Designer</span>
                                            </label>
                                        </div>
                                        <h4 class="text-sm font-semibold text-slate-900 mb-4">Sub-Account Credentials
                                        </h4>
                                        <div class="grid grid-cols-2 gap-6">
                                            <div>
                                                <label class="block text-sm font-medium text-slate-700 mb-1">Client
                                                    Login Username</label>
                                                <input type="text" name="client_username" placeholder="e.g. acme_admin"
                                                    class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all font-mono text-sm"
                                                    required>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-slate-700 mb-1">Client
                                                    Portal Password</label>
                                                <input type="password" name="client_password"
                                                    placeholder="Secure password"
                                                    class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all font-mono text-sm"
                                                    required>
                                            </div>
                                        </div>
                                        <p class="text-xs text-slate-500 mt-3">Provide these exact credentials to your
                                            client. They will only be able to view their own leads, not the overall
                                            agency workspace.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-slate-50 px-8 py-4 sm:flex sm:flex-row-reverse border-t border-slate-100">
                                <button type="submit"
                                    class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-5 py-2.5 bg-primary text-base font-medium text-white hover:bg-blue-700 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm">Provision
                                    Client</button>
                                <button type="button" @click="newClientModal = false"
                                    class="mt-3 w-full inline-flex justify-center rounded-lg border border-slate-300 shadow-sm px-5 py-2.5 bg-white text-base font-medium text-slate-700 hover:bg-slate-50 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">Cancel</button>
                            </div>
                    </form>
                </div>
            </div>
        </div>

    </main>
</body>

</html>