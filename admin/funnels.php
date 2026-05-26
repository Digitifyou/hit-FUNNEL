<?php
require_once 'auth.php';
checkAuth();
require_once '../api/db.php';

$client_id = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;

// Security check for client role
if ($_SESSION['role'] === 'client') {
    $client_id = $_SESSION['client_id'];
}

$stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

if (!$client) {
    die("Client not found");
}

// Handle New Funnel Creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'new_funnel') {
    $name = trim($_POST['funnel_name'] ?? '');
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['funnel_slug'] ?? '')));

    if (!empty($name) && !empty($slug)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO funnels (client_id, funnel_name, funnel_slug) VALUES (?, ?, ?)");
            $stmt->execute([$client_id, $name, $slug]);
            header("Location: funnels.php?client_id=$client_id&success=1");
            exit;
        } catch (PDOException $e) {
            $error = "Error: Slug may already be in use.";
        }
    }
}

// Handle Deletion
if (isset($_GET['delete_funnel'])) {
    $fid = intval($_GET['delete_funnel']);
    // Ensure we don't delete the last funnel? Or just let them delete.
    $stmt = $pdo->prepare("DELETE FROM funnels WHERE id = ? AND client_id = ?");
    $stmt->execute([$fid, $client_id]);
    header("Location: funnels.php?client_id=$client_id");
    exit;
}

// Handle Funnel Update (Rename/Slug change)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_funnel') {
    $fid = intval($_POST['funnel_id']);
    $name = trim($_POST['funnel_name'] ?? '');
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['funnel_slug'] ?? '')));

    if (!empty($name) && !empty($slug)) {
        try {
            $stmt = $pdo->prepare("UPDATE funnels SET funnel_name = ?, funnel_slug = ? WHERE id = ? AND client_id = ?");
            $stmt->execute([$name, $slug, $fid, $client_id]);
            header("Location: funnels.php?client_id=$client_id&updated=1");
            exit;
        } catch (PDOException $e) {
            $error = "Error: Slug may already be in use.";
        }
    }
}

// Handle Duplication
if (isset($_GET['duplicate_funnel'])) {
    $fid = intval($_GET['duplicate_funnel']);

    // 1. Fetch Source Funnel
    $stmt = $pdo->prepare("SELECT * FROM funnels WHERE id = ? AND client_id = ?");
    $stmt->execute([$fid, $client_id]);
    $sourceFunnel = $stmt->fetch();

    if ($sourceFunnel) {
        // 2. Create New Funnel
        $newName = $sourceFunnel->funnel_name . " (Copy)";
        $newSlug = $sourceFunnel->funnel_slug . "-copy-" . substr(md5(time()), 0, 4);

        $insStmt = $pdo->prepare("INSERT INTO funnels (client_id, funnel_name, funnel_slug) VALUES (?, ?, ?)");
        $insStmt->execute([$client_id, $newName, $newSlug]);
        $newFunnelId = $pdo->lastInsertId();

        // 3. Clone Questions
        $qStmt = $pdo->prepare("SELECT * FROM questions WHERE funnel_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
        $qStmt->execute([$fid]);
        $questions = $qStmt->fetchAll();

        foreach ($questions as $q) {
            $qiStmt = $pdo->prepare("INSERT INTO questions (client_id, funnel_id, question_text, options_json, order_index, question_type) VALUES (?, ?, ?, ?, ?, ?)");
            $qiStmt->execute([
                $client_id,
                $newFunnelId,
                $q->question_text,
                $q->options_json,
                $q->order_index,
                $q->question_type
            ]);
        }

        header("Location: funnels.php?client_id=$client_id&duplicated=1");
        exit;
    }
}

$fStmt = $pdo->prepare("SELECT f.*, 
    (SELECT COUNT(*) FROM questions q WHERE q.funnel_id = f.id AND q.is_deleted = 0) as question_count,
    (SELECT COUNT(*) FROM leads l WHERE l.funnel_id = f.id) as lead_count
    FROM funnels f WHERE f.client_id = ? ORDER BY f.id DESC");
$fStmt->execute([$client_id]);
$funnels = $fStmt->fetchAll();

// Fetch Funnel-Specific Analytics for Intelligence Panel
$funnel_stats = [];
foreach ($funnels as $f) {
    $count = $pdo->prepare("SELECT COUNT(*) FROM leads WHERE funnel_id = ?");
    $count->execute([$f->id]);
    $funnel_stats[$f->id] = $count->fetchColumn();
}

$total_assets_count = count($funnels);
$recent_funnel_leads = $pdo->prepare("
    SELECT l.*, f.funnel_name 
    FROM leads l 
    JOIN funnels f ON l.funnel_id = f.id 
    WHERE f.client_id = ? 
    ORDER BY l.created_at DESC 
    LIMIT 8
");
$recent_funnel_leads->execute([$client_id]);
$signals = $recent_funnel_leads->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">
<head>
    <meta charset="UTF-8">
    <title>Manage Funnels | <?php echo htmlspecialchars($client->company_name); ?></title>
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
            top: 0; left: 0; width: 100%; height: 100%;
            z-index: -1; overflow: hidden;
            pointer-events: none;
        }

        .mesh-sphere {
            position: absolute; border-radius: 50%; filter: blur(100px); opacity: 0.12;
            animation: float 25s infinite alternate;
        }

        @keyframes float {
            0% { transform: translate(0, 0) scale(1); }
            100% { transform: translate(100px, 50px) scale(1.2); }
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
            position: relative; overflow: hidden;
        }
        .shimmer::after {
            content: ''; position: absolute; top: -50%; left: -50%; width: 200%; height: 200%;
            background: linear-gradient(45deg, transparent, rgba(255, 255, 255, 0.2), transparent);
            transform: rotate(45deg); transition: 0.8s;
        }
        .shimmer:hover::after { left: 150%; top: 150%; }

        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(15, 23, 42, 0.1); border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden" x-data="{ newFunnelModal: false, editFunnelModal: false, editFid: null, editName: '', editSlug: '' }">
    
    <div class="mesh-bg">
        <div class="mesh-sphere bg-primary-400 w-[500px] h-[500px] -top-20 -left-20"></div>
        <div class="mesh-sphere bg-purple-400 w-[400px] h-[400px] bottom-40 right-20" style="animation-delay: -5s;"></div>
    </div>

    <!-- Premium Workspace Sidebar (Glassmorphism) -->
    <aside class="w-72 flex flex-col glass-panel border-r border-slate-900/20 relative z-20">
        <div class="h-24 flex items-center px-10 border-b border-slate-900/20">
            <div class="w-12 h-12 bg-gradient-to-tr from-primary-600 to-indigo-500 rounded-2xl flex items-center justify-center text-white font-bold shadow-xl shadow-primary-500/20 mr-4 rotate-6">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-black tracking-[0.25em] text-primary-600 uppercase leading-none">AgencyOS</span>
                <span class="text-[10px] font-bold text-slate-400 uppercase mt-1.5 tracking-widest">Fleet Control</span>
            </div>
        </div>
        <nav class="flex-1 px-8 py-12 space-y-2 overflow-y-auto custom-scrollbar">
            <div class="pb-10">
                <h3 class="px-4 text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mb-6 opacity-50">Main Hub</h3>
                <a href="index.php" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a2 2 0 002 2h10a2 2 0 002-2V10M9 21V9a2 2 0 012-2h2a2 2 0 012 2v12"></path></svg>
                    Ecosystem
                </a>
                <a href="tracking.php" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Activity signals
                </a>
            </div>

            <div class="pt-10 border-t border-slate-900/20">
                <h3 class="px-4 text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mb-6 opacity-50">Provisioning</h3>
                <a href="funnels.php?client_id=<?php echo $client->id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl bg-primary-600 text-white shadow-xl shadow-primary-500/30 transition-all">
                    <svg class="w-5 h-5 mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    Funnels & Forms
                </a>
                <a href="leads.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                    Lead Intelligence
                </a>
                <a href="nurture.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
                    Nurture Hub
                </a>
            </div>
        </nav>
        
        <div class="p-8 border-t border-slate-900/20">
            <a href="login.php?logout=1" onclick="return confirm('Disconnect from Command Center?')" class="flex items-center justify-center w-full px-4 py-4 text-[10px] font-bold uppercase tracking-[0.2em] text-slate-400 bg-white/50 border border-slate-900/20 rounded-xl hover:text-red-500 hover:bg-red-50 hover:border-red-200 transition-all active:scale-95 shadow-sm">
                Secure Logout
            </a>
        </div>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden relative">
        <header class="h-20 flex items-center justify-between px-10 glass-panel border-b border-slate-900/20 sticky top-0 z-10">
            <div class="flex flex-col">
                <nav class="flex items-center text-[9px] font-bold text-slate-400 uppercase tracking-[0.2em] mb-1.5 opacity-60">
                    <a href="index.php" class="hover:text-primary-600 transition-colors">Fleet Hub</a>
                    <span class="mx-2 text-slate-300">/</span>
                    <span class="text-slate-900 font-bold"><?php echo htmlspecialchars($client->company_name); ?></span>
                </nav>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-none italic-none">Funnel Architecture</h1>
            </div>
            
            <div class="flex items-center gap-6">
                <div class="flex items-center bg-slate-100/50 px-4 py-2 rounded-xl border border-slate-200/50">
                    <svg class="w-4 h-4 text-slate-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                    <input type="text" placeholder="Search funnels..." class="bg-transparent border-none text-xs font-medium focus:ring-0 w-48 text-slate-600">
                </div>
                <button @click="newFunnelModal = true" class="px-6 py-2.5 bg-primary-600 text-white rounded-xl text-[10px] font-bold uppercase tracking-widest hover:bg-primary-700 transition-all shadow-lg shadow-primary-500/20 active:scale-95">
                    Deploy New Funnel
                </button>
            </div>
        </header>

        <!-- Command Surface -->
        <div class="flex-1 overflow-auto custom-scrollbar bg-slate-50/30 flex">
            
            <!-- Main Grid -->
            <div class="flex-1 p-10 space-y-10 min-w-0">
                
                <!-- Hero Section -->
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary-600 to-indigo-700 p-10 text-white shadow-2xl shadow-primary-500/20">
                    <div class="relative z-10 max-w-lg">
                        <span class="inline-block px-3 py-1 bg-white/20 backdrop-blur-md rounded-lg text-[9px] font-black uppercase tracking-widest mb-4">Strategic Architecture</span>
                        <h2 class="text-3xl font-bold leading-tight mb-4 tracking-tight">Engineer High-Conversion Flows.</h2>
                        <p class="text-white/70 text-sm font-medium mb-8">Design interactive quiz funnels that qualify leads automatically. Manage multi-step logic and brand aesthetics from a central node.</p>
                        <div class="flex gap-6">
                            <div>
                                <p class="text-[10px] font-black text-white/50 uppercase tracking-widest mb-1">Total Funnels</p>
                                <p class="text-2xl font-bold"><?php echo $total_assets_count; ?></p>
                            </div>
                            <div class="w-px h-10 bg-white/10"></div>
                            <div>
                                <p class="text-[10px] font-black text-white/50 uppercase tracking-widest mb-1">Active Nodes</p>
                                <p class="text-2xl font-bold text-emerald-400"><?php echo count($funnels); ?></p>
                            </div>
                        </div>
                    </div>
                    <!-- Abstract Visuals -->
                    <div class="absolute top-0 right-0 w-1/2 h-full opacity-10 pointer-events-none">
                        <svg class="w-full h-full" viewBox="0 0 400 400" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="200" cy="200" r="150" stroke="white" stroke-width="2" stroke-dasharray="10 10" />
                            <circle cx="200" cy="200" r="100" stroke="white" stroke-width="2" />
                            <path d="M200 50V350M50 200H350" stroke="white" stroke-width="2" />
                        </svg>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8 pb-10">
                    <?php if (empty($funnels)): ?>
                        <div class="col-span-2 p-20 text-center glass-panel rounded-3xl border border-dashed border-slate-300">
                            <p class="text-slate-400 font-bold uppercase tracking-widest text-xs">No Funnels Deployed on this Node</p>
                        </div>
                    <?php endif; ?>
                    
                    <?php foreach ($funnels as $f): ?>
                        <div class="premium-card rounded-3xl p-8 group flex flex-col relative overflow-hidden">
                            <div class="flex items-start justify-between mb-8">
                                <div class="flex items-center">
                                    <div class="w-14 h-14 rounded-2xl bg-primary-50 border border-primary-100 flex items-center justify-center text-primary-600 font-bold text-xl group-hover:bg-primary-600 group-hover:text-white transition-all">
                                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                                    </div>
                                    <div class="ml-5">
                                        <h4 class="text-base font-bold text-slate-900 group-hover:text-primary-600 transition-colors"><?php echo htmlspecialchars($f->funnel_name); ?></h4>
                                        <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">/<?php echo htmlspecialchars($f->funnel_slug); ?></p>
                                    </div>
                                </div>
                                <div class="flex gap-2">
                                    <button @click="editFunnelModal = true; editFid = <?php echo $f->id; ?>; editName = '<?php echo addslashes($f->funnel_name); ?>'; editSlug = '<?php echo addslashes($f->funnel_slug); ?>'" class="p-2.5 bg-slate-50 text-slate-400 rounded-xl hover:text-primary-600 hover:bg-primary-50 transition-all border border-slate-100 shadow-sm">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                    </button>
                                    <a href="?client_id=<?php echo $client_id; ?>&duplicate_funnel=<?php echo $f->id; ?>" class="p-2.5 bg-slate-50 text-slate-400 rounded-xl hover:text-indigo-600 hover:bg-indigo-50 transition-all border border-slate-100 shadow-sm">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2"></path></svg>
                                    </a>
                                    <a href="?client_id=<?php echo $client_id; ?>&delete_funnel=<?php echo $f->id; ?>" onclick="return confirm('Archive this funnel?')" class="p-2.5 bg-slate-50 text-slate-400 rounded-xl hover:text-red-500 hover:bg-red-50 transition-all border border-slate-100 shadow-sm">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    </a>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-6 mb-8">
                                <div class="bg-slate-50/50 p-5 rounded-2xl border border-slate-100">
                                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Funnel Captures</p>
                                    <p class="text-xl font-bold text-slate-900"><?php echo number_format($funnel_stats[$f->id] ?? 0); ?></p>
                                </div>
                                <div class="bg-slate-50/50 p-5 rounded-2xl border border-slate-100">
                                    <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Architecture</p>
                                    <p class="text-xl font-bold text-slate-900"><?php echo $f->question_count; ?> <span class="text-[10px] text-slate-400">Nodes</span></p>
                                </div>
                            </div>

                            <div class="mt-auto pt-8 border-t border-slate-100 grid grid-cols-2 gap-4">
                                <a target="_blank" href="../?c=<?php echo $client->slug; ?>&f=<?php echo $f->funnel_slug; ?>" class="flex items-center justify-center px-4 py-3 bg-slate-900 text-white rounded-xl text-[9px] font-black uppercase tracking-widest hover:bg-primary-600 transition-all shadow-xl shadow-slate-900/20 active:scale-95">
                                    Live Preview
                                </a>
                                <a href="client.php?id=<?php echo $client_id; ?>&funnel_id=<?php echo $f->id; ?>" class="flex items-center justify-center px-4 py-3 bg-primary-600 text-white rounded-xl text-[9px] font-black uppercase tracking-widest hover:bg-primary-700 transition-all shadow-xl shadow-primary-500/20 active:scale-95">
                                    Architect Flow
                                </a>
                                <a href="leads.php?client_id=<?php echo $client_id; ?>&funnel_id=<?php echo $f->id; ?>" class="flex items-center justify-center px-4 py-3 bg-white border border-slate-200 text-slate-900 rounded-xl text-[9px] font-black uppercase tracking-widest hover:bg-slate-50 transition-all shadow-sm active:scale-95">
                                    View Leads
                                </a>
                                <a href="nurture.php?client_id=<?php echo $client_id; ?>" class="flex items-center justify-center px-4 py-3 bg-white border border-slate-200 text-slate-900 rounded-xl text-[9px] font-black uppercase tracking-widest hover:bg-slate-50 transition-all shadow-sm active:scale-95">
                                    Nurture Hub
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Right Panel: Funnel Intelligence -->
            <aside class="w-96 glass-panel border-l border-slate-200/50 p-10 hidden xl:flex flex-col gap-10">
                
                <div>
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Funnel Saturation</h3>
                    <div class="bg-white p-8 rounded-3xl border border-slate-200/50 shadow-sm mb-6 relative overflow-hidden group text-center">
                        <?php 
                        $total_node_leads = array_sum($funnel_stats);
                        $max_capacity = 1000;
                        $percent = $max_capacity > 0 ? round(($total_node_leads / $max_capacity) * 100) : 0;
                        ?>
                        <div class="relative z-10">
                            <div class="w-24 h-24 rounded-full border-4 border-indigo-500/20 border-t-indigo-500 mx-auto flex items-center justify-center mb-6">
                                <span class="text-2xl font-bold text-slate-900"><?php echo $percent; ?>%</span>
                            </div>
                            <h4 class="text-sm font-bold text-slate-900 mb-1">Node Saturation</h4>
                            <p class="text-[10px] text-slate-400 font-medium">Monitoring bandwidth across <?php echo $total_assets_count; ?> flows</p>
                        </div>
                    </div>
                </div>

                <div class="flex-1 flex flex-col min-h-0">
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Live Acquisition</h3>
                    <div class="flex-1 overflow-y-auto space-y-6 custom-scrollbar pr-2">
                        <?php if (empty($signals)): ?>
                            <p class="text-[10px] text-slate-400 italic text-center py-10">Waiting for node traffic...</p>
                        <?php else: ?>
                            <?php foreach ($signals as $index => $s): ?>
                            <div class="flex gap-4 relative">
                                <?php if ($index < count($signals) - 1): ?><div class="absolute top-8 left-4 w-px h-full bg-slate-100"></div><?php endif; ?>
                                <div class="w-8 h-8 rounded-full bg-indigo-50 border border-indigo-100 flex items-center justify-center shrink-0">
                                    <svg class="w-3 h-3 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                </div>
                                <div class="flex-1">
                                    <p class="text-[11px] font-bold text-slate-900"><?php echo htmlspecialchars($s->funnel_name); ?></p>
                                    <p class="text-[10px] text-slate-500 mt-1">Lead "<?php echo htmlspecialchars($s->name); ?>" entered flow.</p>
                                    <p class="text-[9px] text-slate-300 font-bold uppercase mt-2">
                                        <?php 
                                        $diff = time() - strtotime($s->created_at);
                                        if ($diff < 60) echo "Just now";
                                        elseif ($diff < 3600) echo round($diff/60) . "m ago";
                                        else echo round($diff/3600) . "h ago";
                                        ?>
                                    </p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mt-auto">
                    <button class="w-full py-4 bg-slate-900 text-white rounded-2xl text-[10px] font-black uppercase tracking-[0.2em] hover:bg-primary-600 transition-all shadow-xl shadow-slate-900/20">
                        Node Deployment Report
                    </button>
                </div>
            </aside>
        </div>
    </main>

    <!-- Modals -->
    <div x-show="editFunnelModal" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center p-6 bg-slate-900/60 backdrop-blur-sm" style="display: none;">
        <div class="bg-white rounded-3xl w-full max-w-md p-10 shadow-2xl border border-slate-100">
            <h3 class="text-2xl font-bold text-slate-900 mb-8">Edit Funnel</h3>
            <form method="POST">
                <input type="hidden" name="action" value="edit_funnel">
                <input type="hidden" name="funnel_id" :value="editFid">
                <div class="space-y-6">
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Funnel Name</label>
                        <input type="text" name="funnel_name" x-model="editName" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500 transition-all" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">URL Slug</label>
                        <input type="text" name="funnel_slug" x-model="editSlug" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-mono text-sm focus:border-primary-500 transition-all" required>
                    </div>
                    <div class="pt-4 flex gap-4">
                        <button type="submit" class="flex-1 py-4 bg-primary-600 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest hover:bg-primary-700 transition-all shadow-lg shadow-primary-500/20">Update Funnel</button>
                        <button type="button" @click="editFunnelModal = false" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-bold text-[10px] uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div x-show="newFunnelModal" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center p-6 bg-slate-900/60 backdrop-blur-sm" style="display: none;">
        <div class="bg-white rounded-3xl w-full max-w-md p-10 shadow-2xl border border-slate-100">
            <h3 class="text-2xl font-bold text-slate-900 mb-8">New Project Funnel</h3>
            <form method="POST">
                <input type="hidden" name="action" value="new_funnel">
                <div class="space-y-6">
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Funnel Name</label>
                        <input type="text" name="funnel_name" placeholder="e.g. Lead Magnet 2024" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500 transition-all" required>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">URL Slug</label>
                        <input type="text" name="funnel_slug" placeholder="e.g. lead-gen" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-mono text-sm focus:border-primary-500 transition-all" required>
                    </div>
                    <div class="pt-4 flex gap-4">
                        <button type="submit" class="flex-1 py-4 bg-primary-600 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest hover:bg-primary-700 transition-all shadow-lg shadow-primary-500/20">Provision Funnel</button>
                        <button type="button" @click="newFunnelModal = false" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-bold text-[10px] uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
