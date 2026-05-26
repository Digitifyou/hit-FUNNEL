<?php
require_once 'auth.php';
require_once '../api/db.php';
require_once '../api/whatsapp_service_api.php';

$client_id = $_GET['client_id'] ?? ($_SESSION['client_id'] ?? 1); 
$waApi = new WhatsAppServiceAPI();

// Fetch Client Info
$stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

$waApi = new WhatsAppServiceAPI($client->wa_api_key ?? null);

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_wa_key') {
        $wa_api_key = $_POST['wa_api_key'] ?? '';
        $wa_tenant_id = $_POST['wa_tenant_id'] ?? '';
        
        $stmt = $pdo->prepare("UPDATE clients SET wa_api_key = ?, wa_tenant_id = ? WHERE id = ?");
        $stmt->execute([$wa_api_key, $wa_tenant_id, $client_id]);
        $client->wa_api_key = $wa_api_key;
        $client->wa_tenant_id = $wa_tenant_id;
        $waApi = new WhatsAppServiceAPI($client->wa_api_key);
    }

    if ($action === 'reset_wa_key') {
        $stmt = $pdo->prepare("UPDATE clients SET wa_api_key = NULL, wa_tenant_id = NULL WHERE id = ?");
        $stmt->execute([$client_id]);
        $client->wa_api_key = null;
        $client->wa_tenant_id = null;
        $waApi = new WhatsAppServiceAPI(null);
    }

    if ($action === 'create_sequence') {
        $stmt = $pdo->prepare("INSERT INTO wa_sequences (client_id, name, intent_trigger) VALUES (?, ?, ?)");
        $stmt->execute([$client_id, $_POST['name'], $_POST['intent_trigger'] ?? 'ALL']);
    }

    if ($action === 'add_step') {
        $total_minutes = (intval($_POST['delay_days'] ?? 0) * 1440) + (intval($_POST['delay_hours'] ?? 0) * 60) + intval($_POST['delay_minutes'] ?? 0);
        $stmt = $pdo->prepare("INSERT INTO wa_steps (sequence_id, message_template, delay_minutes, step_order) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $_POST['sequence_id'],
            $_POST['message_template'],
            $total_minutes,
            $_POST['step_order']
        ]);
    }

    if ($action === 'delete_step') {
        $stmt = $pdo->prepare("DELETE FROM wa_steps WHERE id = ?");
        $stmt->execute([$_POST['step_id']]);
    }

    if ($action === 'update_step') {
        $total_minutes = (intval($_POST['delay_days'] ?? 0) * 1440) + (intval($_POST['delay_hours'] ?? 0) * 60) + intval($_POST['delay_minutes'] ?? 0);
        $stmt = $pdo->prepare("UPDATE wa_steps SET message_template = ?, delay_minutes = ?, step_order = ? WHERE id = ?");
        $stmt->execute([
            $_POST['message_template'],
            $total_minutes,
            $_POST['step_order'],
            $_POST['step_id']
        ]);
    }

    if ($action === 'toggle_active_sequence') {
        $seq_id = $_POST['sequence_id'];
        $is_active = $_POST['is_active'] ? 1 : 0;
        
        // If activating, deactivate all others first
        if ($is_active) {
            $pdo->prepare("UPDATE wa_sequences SET is_active = 0 WHERE client_id = ?")->execute([$client_id]);
        }
        
        $stmt = $pdo->prepare("UPDATE wa_sequences SET is_active = ? WHERE id = ? AND client_id = ?");
        $stmt->execute([$is_active, $seq_id, $client_id]);
    }

    if ($action === 'logout') {
        $waApi->logout($client_id);
    }
}

// Fetch Sequences with Active Lead Counts
$stmt = $pdo->prepare("SELECT s.*, 
                        (SELECT COUNT(*) FROM wa_nurture_queue q 
                         JOIN wa_steps st ON q.current_step_id = st.id 
                         WHERE st.sequence_id = s.id AND q.status = 'PENDING') as active_leads
                        FROM wa_sequences s 
                        WHERE s.client_id = ? 
                        ORDER BY s.id DESC");
$stmt->execute([$client_id]);
$sequences = $stmt->fetchAll();

// Fetch Steps for the first sequence (or selected)
$selected_seq_id = $_GET['seq_id'] ?? ($sequences[0]->id ?? 0);
$steps = [];
if ($selected_seq_id) {
    $stmt = $pdo->prepare("SELECT * FROM wa_steps WHERE sequence_id = ? ORDER BY step_order ASC");
    $stmt->execute([$selected_seq_id]);
    $steps = $stmt->fetchAll();
}

// Get WA Status
if (empty($client->wa_api_key) || empty($client->wa_tenant_id)) {
    $waStatus = 'MISSING_API_KEY';
    $waQR = null;
} else {
    $statusData = $waApi->getStatus($client->wa_tenant_id);
    if (!$statusData['success'] && stripos($statusData['error'] ?? '', 'Unauthorized') !== false) {
        $waStatus = 'UNAUTHORIZED';
        $waQR = null;
    } else {
        $waStatus = $statusData['data']['status'] ?? 'UNKNOWN';
        $waQR = $statusData['data']['qr'] ?? null;
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">
<head>
    <meta charset="UTF-8">
    <title>WhatsApp Nurturing | AgencyOS</title>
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
            border: 1px solid rgba(255, 255, 255, 0.3);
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
            100% { transform: translate(120px, 60px) scale(1.3); }
        }

        .premium-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.05);
            transition: all 0.4s ease;
        }

        .premium-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 30px 60px -20px rgba(1, 103, 172, 0.1);
        }

        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(15, 23, 42, 0.1); border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden" x-data="{ 
    selected_seq: <?php echo $selected_seq_id; ?>, 
    showQR: false, 
    showApiKeyModal: false,
    activeStep: 1,
    editingStep: null,
    editStepData: { id: null, message: '', delay_days: 0, delay_hours: 0, delay_mins: 0, order: 1 }
}" @edit-step.window="
    editingStep = $event.detail; 
    let total = parseInt($event.detail.delay) || 0;
    let d = Math.floor(total / 1440);
    let h = Math.floor((total % 1440) / 60);
    let m = total % 60;
    editStepData = { id: $event.detail.id, message: $event.detail.message, delay_days: d, delay_hours: h, delay_mins: m, order: $event.detail.order };
">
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
                <a href="funnels.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    Funnels & Forms
                </a>
                <a href="leads.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl text-slate-500 hover:text-primary-600 hover:bg-white/50 transition-all">
                    <svg class="w-5 h-5 mr-4 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                    Lead Intelligence
                </a>
                <a href="nurture.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl bg-primary-600 text-white shadow-xl shadow-primary-500/30 transition-all">
                    <svg class="w-5 h-5 mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"></path></svg>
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
                    <span class="text-slate-900 font-bold">Nurture Hub</span>
                </nav>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-none italic-none"><?php echo htmlspecialchars($client->company_name); ?> Sequence Architecture</h1>
            </div>
            
            <div class="flex items-center space-x-6">
                <?php if ($waStatus === 'CONNECTED'): ?>
                    <div class="flex items-center px-4 py-2 bg-emerald-50 text-emerald-600 rounded-xl text-[9px] font-black uppercase tracking-widest border border-emerald-100">
                        <span class="w-2 h-2 bg-emerald-500 rounded-full mr-2 animate-pulse"></span>
                        Neural Uplink Active
                    </div>
                <?php elseif ($waStatus === 'MISSING_API_KEY' || $waStatus === 'UNAUTHORIZED'): ?>
                    <button @click="showApiKeyModal = true" class="px-6 py-2.5 bg-rose-600 text-white rounded-xl text-[10px] font-bold uppercase tracking-widest hover:bg-rose-700 transition-all shadow-lg shadow-rose-600/20 active:scale-95 shimmer">
                        <?php echo $waStatus === 'UNAUTHORIZED' ? 'Update API Key' : 'Set API Key'; ?>
                    </button>
                <?php else: ?>
                    <button @click="showQR = true" class="px-6 py-2.5 bg-slate-900 text-white rounded-xl text-[10px] font-bold uppercase tracking-widest hover:bg-primary-600 transition-all shadow-lg shadow-slate-900/20 active:scale-95 shimmer">
                        Connect Node
                    </button>
                <?php endif; ?>
            </div>
        </header>

        <!-- Command Surface -->
        <div class="flex-1 overflow-auto custom-scrollbar bg-slate-50/30 flex">
            
            <!-- Main Content Area -->
            <div class="flex-1 p-10 space-y-10 min-w-0">
                
                <!-- Hero: Strategic Automation -->
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary-600 to-indigo-700 p-8 text-white shadow-2xl shadow-primary-500/20">
                    <div class="relative z-10">
                        <span class="inline-block px-3 py-1 bg-white/20 backdrop-blur-md rounded-lg text-[9px] font-black uppercase tracking-widest mb-4">Strategic Nurturing</span>
                        <h2 class="text-2xl font-bold mb-2 tracking-tight">Automate Interaction Pipelines.</h2>
                        <p class="text-white/70 text-xs font-medium mb-6">Manage automated WhatsApp sequences triggered by funnel completion. Maintain constant presence without manual overhead.</p>
                        <div class="flex gap-4">
                            <div class="px-4 py-2 bg-white/5 rounded-xl border border-white/10">
                                <p class="text-[8px] font-bold text-white/50 uppercase tracking-widest mb-1">Active Sequences</p>
                                <p class="text-lg font-bold"><?php echo count($sequences); ?></p>
                            </div>
                            <div class="px-4 py-2 bg-white/5 rounded-xl border border-white/10">
                                <p class="text-[8px] font-bold text-white/50 uppercase tracking-widest mb-1">In Queue</p>
                                <p class="text-lg font-bold text-primary-400">
                                    <?php 
                                    $total_queue = 0;
                                    foreach($sequences as $s) $total_queue += $s->active_leads;
                                    echo $total_queue;
                                    ?>
                                </p>
                            </div>
                        </div>
                    </div>
                    <!-- Abstract Visuals -->
                    <div class="absolute top-0 right-0 w-1/2 h-full opacity-10 pointer-events-none">
                        <svg class="w-full h-full" viewBox="0 0 400 400" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="200" cy="200" r="150" stroke="white" stroke-width="2" stroke-dasharray="10 10" />
                            <circle cx="200" cy="200" r="100" stroke="white" stroke-width="2" />
                        </svg>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                    <!-- Left: Sequences (Column 1) -->
                    <div class="lg:col-span-4 space-y-6">
                        <div class="flex items-center justify-between">
                            <h3 class="text-[11px] font-black text-slate-900 uppercase tracking-widest">Architected Flows</h3>
                            <button onclick="document.getElementById('new_seq_modal').showModal()" class="text-primary-600 font-black text-[10px] uppercase tracking-widest hover:underline">+ Provision</button>
                        </div>
                        <div class="space-y-4">
                            <?php foreach ($sequences as $seq): ?>
                                <a href="?client_id=<?php echo $client_id; ?>&seq_id=<?php echo $seq->id; ?>" class="group block p-6 rounded-2xl border transition-all <?php echo ($selected_seq_id == $seq->id) ? 'bg-white border-primary-500 shadow-xl shadow-primary-500/10' : 'bg-white border-slate-200 hover:border-primary-300'; ?>">
                                    <div class="flex items-center justify-between mb-4">
                                        <h4 class="font-bold text-slate-900 group-hover:text-primary-600 transition-colors"><?php echo htmlspecialchars($seq->name); ?></h4>
                                        <div class="flex items-center gap-2">
                                            <?php if ($seq->is_active): ?>
                                                <span class="w-2 h-2 bg-emerald-500 rounded-full"></span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-[9px] font-black uppercase tracking-widest px-2 py-1 bg-slate-50 text-slate-900 rounded-lg"><?php echo htmlspecialchars($seq->intent_trigger); ?></span>
                                        <span class="text-[9px] font-black text-primary-600 uppercase tracking-widest"><?php echo $seq->active_leads; ?> Queueing</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Middle: Steps (Column 2) -->
                    <div class="lg:col-span-8 space-y-6">
                        <?php if ($selected_seq_id): ?>
                            <div class="flex items-center justify-between">
                                <h3 class="text-[11px] font-black text-slate-900 uppercase tracking-widest">Automation Pipeline</h3>
                                <div class="flex gap-4">
                                    <button onclick="document.getElementById('new_step_modal').showModal()" class="px-4 py-2 bg-primary-600 text-white rounded-xl text-[9px] font-black uppercase tracking-widest hover:bg-primary-700 transition-all shadow-lg shadow-primary-500/20">+ Add Step</button>
                                </div>
                            </div>

                            <div class="space-y-4 relative">
                                <div class="absolute left-6 top-6 bottom-6 w-px bg-slate-100"></div>
                                <?php foreach ($steps as $index => $step): ?>
                                    <div class="relative pl-12 group">
                                        <div class="absolute left-0 top-6 w-3 h-3 bg-white border-2 border-primary-500 rounded-full z-10"></div>
                                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm transition-all hover:shadow-md hover:border-primary-200">
                                            <div class="flex justify-between items-start mb-4">
                                                <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest">Step <?php echo $index + 1; ?> / Delay: <?php 
                                                    $d = floor($step->delay_minutes / 1440);
                                                    $h = floor(($step->delay_minutes % 1440) / 60);
                                                    $m = $step->delay_minutes % 60;
                                                    $delay_str = [];
                                                    if ($d > 0) $delay_str[] = $d . 'd';
                                                    if ($h > 0) $delay_str[] = $h . 'h';
                                                    if ($m > 0 || empty($delay_str)) $delay_str[] = $m . 'm';
                                                    echo implode(' ', $delay_str);
                                                ?></span>
                                                <div class="flex gap-2 opacity-0 group-hover:opacity-100 transition-opacity">
                                                    <button @click="$dispatch('edit-step', { id: <?php echo $step->id; ?>, message: <?php echo htmlspecialchars(json_encode($step->message_template), ENT_QUOTES, 'UTF-8'); ?>, delay: <?php echo $step->delay_minutes; ?>, order: <?php echo $step->step_order; ?> })" class="p-2 text-slate-300 hover:text-primary-500 transition-colors">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                                    </button>
                                                </div>
                                            </div>
                                            <p class="text-xs font-medium text-slate-700 leading-relaxed"><?php echo nl2br(htmlspecialchars($step->message_template)); ?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="p-20 text-center glass-panel rounded-3xl border border-dashed border-slate-300">
                                <p class="text-slate-400 font-bold uppercase tracking-widest text-[10px]">Select a sequence to manage steps</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right: Intelligence Sidebar (Column 3) -->
            <aside class="w-96 glass-panel border-l border-slate-200/50 p-10 hidden xl:flex flex-col gap-10">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Uplink Health</h3>
                    <div class="bg-white p-8 rounded-3xl border border-slate-200/50 shadow-sm mb-6 relative overflow-hidden group text-center">
                        <div class="relative z-10">
                            <div class="w-20 h-20 rounded-full border-4 <?php echo ($waStatus === 'CONNECTED' ? 'border-emerald-500/20 border-t-emerald-500' : 'border-red-500/20 border-t-red-500'); ?> mx-auto flex items-center justify-center mb-6">
                                <svg class="w-8 h-8 <?php echo ($waStatus === 'CONNECTED' ? 'text-emerald-500' : 'text-red-500'); ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                            </div>
                            <h4 class="text-sm font-bold text-slate-900 mb-1">Logic Node: <?php echo $waStatus; ?></h4>
                            <p class="text-[10px] text-slate-400 font-medium">WhatsApp Bridge Status</p>
                            <?php if (!empty($client->wa_tenant_id)): ?>
                                <p class="text-[9px] text-primary-500 font-bold mt-2 uppercase tracking-widest">Managing: <?php echo htmlspecialchars($client->wa_tenant_id); ?></p>
                            <?php endif; ?>
                            <?php if (!empty($client->wa_api_key)): ?>
                                <form method="POST" class="mt-4" onsubmit="return confirm('Are you sure you want to reset the API key? You will need to reconnect the WhatsApp node.')">
                                    <input type="hidden" name="action" value="reset_wa_key">
                                    <button type="submit" class="px-3 py-1 bg-slate-100 text-slate-500 rounded-lg text-[9px] font-black uppercase tracking-widest hover:bg-red-50 hover:text-red-500 transition-colors">Reset Node</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="p-6 bg-white rounded-2xl border border-slate-100 shadow-sm">
                            <p class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">Queue Saturation</p>
                            <p class="text-2xl font-bold text-slate-900"><?php echo $total_queue; ?></p>
                            <div class="mt-4 h-1 w-full bg-slate-50 rounded-full overflow-hidden">
                                <div class="h-full bg-primary-500" style="width: <?php echo min(100, ($total_queue / 50) * 100); ?>%;"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex-1 flex flex-col min-h-0">
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Active Logs</h3>
                    <div class="flex-1 overflow-y-auto space-y-4 custom-scrollbar pr-2">
                        <?php 
                        $logs = $pdo->prepare("SELECT q.*, l.name FROM wa_nurture_queue q JOIN leads l ON q.lead_id = l.id WHERE l.client_id = ? ORDER BY q.created_at DESC LIMIT 10");
                        $logs->execute([$client_id]);
                        $log_entries = $logs->fetchAll();
                        ?>
                        <?php if (empty($log_entries)): ?>
                            <p class="text-[10px] text-slate-400 italic text-center py-10">No recent transmissions.</p>
                        <?php else: ?>
                            <?php foreach ($log_entries as $log): ?>
                            <div class="p-4 bg-white rounded-xl border border-slate-100 shadow-sm">
                                <div class="flex justify-between items-center mb-1">
                                    <p class="text-[10px] font-bold text-slate-900"><?php echo htmlspecialchars($log->name); ?></p>
                                    <span class="text-[8px] font-black uppercase text-primary-500"><?php echo $log->status; ?></span>
                                </div>
                                <p class="text-[9px] text-slate-400 font-medium"><?php echo date('M d, H:i', strtotime($log->created_at)); ?></p>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mt-auto">
                    <button @click="location.reload()" class="w-full py-4 bg-slate-900 text-white rounded-2xl text-[10px] font-black uppercase tracking-[0.2em] hover:bg-primary-600 transition-all shadow-xl shadow-slate-900/20">
                        Refresh Node State
                    </button>
                </div>
            </aside>
        </div>
    </main>

    <!-- Modals -->
    <dialog id="new_seq_modal" class="bg-white rounded-3xl p-10 max-w-sm w-full shadow-2xl border-none">
        <h3 class="text-2xl font-bold text-slate-900 mb-6">Provision Sequence</h3>
        <form method="POST">
            <input type="hidden" name="action" value="create_sequence">
            <div class="space-y-6">
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Sequence Name</label>
                    <input type="text" name="name" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500" required>
                </div>
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Intent Trigger</label>
                    <select name="intent_trigger" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                        <option value="ALL">ALL</option>
                        <option value="HOT">HOT</option>
                        <option value="WARM">WARM</option>
                    </select>
                </div>
                <div class="flex gap-4 pt-4">
                    <button type="submit" class="flex-1 py-4 bg-primary-600 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest shadow-lg shadow-primary-500/20">Create</button>
                    <button type="button" onclick="this.closest('dialog').close()" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-bold text-[10px] uppercase tracking-widest">Cancel</button>
                </div>
            </div>
        </form>
    </dialog>

    <dialog id="new_step_modal" class="bg-white rounded-3xl p-10 max-w-lg w-full shadow-2xl border-none">
        <h3 class="text-2xl font-bold text-slate-900 mb-6">Append Automation Step</h3>
        <form method="POST">
            <input type="hidden" name="action" value="add_step">
            <input type="hidden" name="sequence_id" value="<?php echo $selected_seq_id; ?>">
            <div class="space-y-6">
                <div>
                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Message Template</label>
                    <textarea name="message_template" rows="4" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500" required></textarea>
                </div>
                <div class="grid grid-cols-4 gap-4">
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Days</label>
                        <input type="number" name="delay_days" value="0" min="0" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Hours</label>
                        <input type="number" name="delay_hours" value="0" min="0" max="23" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Minutes</label>
                        <input type="number" name="delay_minutes" value="0" min="0" max="59" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Order</label>
                        <input type="number" name="step_order" value="<?php echo count($steps) + 1; ?>" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                    </div>
                </div>
                <div class="flex gap-4 pt-4">
                    <button type="submit" class="flex-1 py-4 bg-primary-600 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest shadow-lg shadow-primary-500/20">Append Step</button>
                    <button type="button" onclick="this.closest('dialog').close()" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-bold text-[10px] uppercase tracking-widest">Cancel</button>
                </div>
            </div>
        </form>
    </dialog>

    <!-- Connection Modal -->
    <div x-show="showQR" class="fixed inset-0 z-[100] flex items-center justify-center p-6 bg-slate-950/80 backdrop-blur-md" style="display: none;">
        <div class="bg-white rounded-3xl max-w-md w-full p-12 text-center relative shadow-2xl">
            <button @click="showQR = false" class="absolute top-8 right-8 text-slate-300 hover:text-slate-900">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-3xl font-bold text-slate-900 mb-4">Neural Link</h3>
            <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-10">Scan to authorize sequence transmission</p>
            <?php if ($waQR): ?>
                <img src="<?php echo $waQR; ?>" alt="QR" class="w-64 h-64 mx-auto rounded-2xl border-4 border-slate-50 shadow-inner mb-10">
                <button onclick="location.reload()" class="w-full py-5 bg-primary-600 text-white rounded-xl font-black uppercase tracking-widest text-[10px]">I've Scanned It</button>
            <?php else: ?>
                <div class="h-64 flex flex-col items-center justify-center space-y-4">
                    <div class="w-10 h-10 border-4 border-primary-500 border-t-transparent rounded-full animate-spin"></div>
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Initializing Secure Bridge...</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- API Key Modal -->
    <div x-show="showApiKeyModal" class="fixed inset-0 z-[100] flex items-center justify-center p-6 bg-slate-950/80 backdrop-blur-md" style="display: none;">
        <div class="bg-white rounded-3xl max-w-md w-full p-10 shadow-2xl border border-slate-100">
            <h3 class="text-2xl font-bold text-slate-900 mb-8">Provision Node Key</h3>
            <form method="POST">
                <input type="hidden" name="action" value="save_wa_key">
                <div class="space-y-6">
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">WhatsApp Microservice API Key</label>
                        <input type="text" name="wa_api_key" placeholder="Paste secure token here" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500" required>
                        <?php if ($waStatus === 'UNAUTHORIZED'): ?>
                            <p class="text-xs text-red-500 mt-2 font-medium">The current API key was rejected. Please enter a valid one.</p>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">WA Pro Account Name (Tenant ID)</label>
                        <input type="text" name="wa_tenant_id" placeholder="e.g. algo" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500" required>
                    </div>
                    <div class="flex gap-4 pt-4">
                        <button type="submit" class="flex-1 py-4 bg-slate-900 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest shadow-lg shadow-slate-900/20 hover:bg-primary-600 transition-all">Save & Connect</button>
                        <button type="button" @click="showApiKeyModal = false" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-bold text-[10px] uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Step Modal -->
    <div x-show="editingStep" x-transition.opacity class="fixed inset-0 z-[100] flex items-center justify-center p-6 bg-slate-950/80 backdrop-blur-md" style="display: none;">
        <div class="bg-white rounded-3xl max-w-lg w-full p-10 shadow-2xl border border-slate-100">
            <h3 class="text-2xl font-bold text-slate-900 mb-8">Refine Automation Step</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_step">
                <input type="hidden" name="step_id" :value="editStepData.id">
                <div class="space-y-6">
                    <div>
                        <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Message Template</label>
                        <textarea name="message_template" rows="4" x-model="editStepData.message" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-primary-500" required></textarea>
                    </div>
                    <div class="grid grid-cols-4 gap-4">
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Days</label>
                            <input type="number" name="delay_days" x-model="editStepData.delay_days" min="0" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Hours</label>
                            <input type="number" name="delay_hours" x-model="editStepData.delay_hours" min="0" max="23" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Minutes</label>
                            <input type="number" name="delay_minutes" x-model="editStepData.delay_mins" min="0" max="59" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Order</label>
                            <input type="number" name="step_order" x-model="editStepData.order" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold">
                        </div>
                    </div>
                    <div class="flex gap-4 pt-4">
                        <button type="submit" class="flex-1 py-4 bg-primary-600 text-white rounded-xl font-bold text-[10px] uppercase tracking-widest shadow-lg shadow-primary-500/20">Update Pipeline</button>
                        <button type="button" @click="editingStep = null" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-bold text-[10px] uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</body>
</html>
