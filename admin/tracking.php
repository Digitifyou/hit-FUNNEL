<?php
require_once 'auth.php';
checkAuth(true); // Super Admin Only
require_once '../api/db.php';

// Fetch all clients for the filter dropdown
$clientsStmt = $pdo->query("SELECT id, company_name FROM clients ORDER BY company_name ASC");
$allClients = $clientsStmt->fetchAll();

// Handle filtering
$filterClientId = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;
$filterFunnelId = isset($_GET['funnel_id']) ? intval($_GET['funnel_id']) : 0;

$whereClause = "WHERE 1=1";
if ($filterClientId > 0) $whereClause .= " AND s.client_id = $filterClientId";
if ($filterFunnelId > 0) $whereClause .= " AND s.funnel_id = $filterFunnelId";

// Fetch recent sessions and their associated client/funnel names
$sessionsStmt = $pdo->query("
    SELECT s.*, c.company_name, f.funnel_name
    FROM user_sessions s
    JOIN clients c ON s.client_id = c.id
    LEFT JOIN funnels f ON s.funnel_id = f.id
    $whereClause
    ORDER BY s.created_at DESC 
    LIMIT 50
");
$sessions = $sessionsStmt->fetchAll();

// Fetch funnels for the selected client if any
$allFunnels = [];
if ($filterClientId > 0) {
    $fnStmt = $pdo->prepare("SELECT id, funnel_name FROM funnels WHERE client_id = ?");
    $fnStmt->execute([$filterClientId]);
    $allFunnels = $fnStmt->fetchAll();
}

// Fetch all activities for these sessions
$sessionKeys = array_column($sessions, 'session_key');
$activities = [];

if (!empty($sessionKeys)) {
    $placeholders = implode(',', array_fill(0, count($sessionKeys), '?'));
    $activitiesStmt = $pdo->prepare("
        SELECT * FROM user_activities 
        WHERE session_key IN ($placeholders) 
        ORDER BY created_at ASC
    ");
    $activitiesStmt->execute($sessionKeys);
    $allActivities = $activitiesStmt->fetchAll();
    
    foreach ($allActivities as $act) {
        $activities[$act->session_key][] = $act;
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">
<head>
    <meta charset="UTF-8">
    <title>Signal Intelligence | AgencyOS</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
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
    <style>
        .mesh-bg { position: fixed; inset: 0; z-index: 0; overflow: hidden; pointer-events: none; opacity: 0.4; }
        .mesh-sphere { position: absolute; border-radius: 50%; filter: blur(120px); animation: float 10s infinite alternate ease-in-out; }
        @keyframes float { from { transform: translate(-10%, -10%); } to { transform: translate(10%, 10%); } }
        .glass-panel { 
            background: rgba(255, 255, 255, 0.7); 
            backdrop-filter: blur(20px); 
            border: 1px solid rgba(15, 23, 42, 0.25);
        }
        .premium-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(15, 23, 42, 0.25);
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.05);
            transition: all 0.4s ease;
        }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(15, 23, 42, 0.1); border-radius: 4px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden" x-data="{ expandedSession: null }">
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
                <a href="tracking.php" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl bg-primary-600 text-white shadow-xl shadow-primary-500/30 transition-all">
                    <svg class="w-5 h-5 mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Activity signals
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
                    <span class="text-slate-900 font-bold">Signal Intelligence</span>
                </nav>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-none italic-none">Operational Telemetry</h1>
            </div>

            <div class="flex items-center gap-6">
                <form class="flex items-center gap-3">
                    <select name="client_id" onchange="this.form.submit()" class="bg-white/50 px-4 py-2 rounded-xl border border-slate-200/50 shadow-sm text-[10px] font-black uppercase tracking-widest outline-none focus:border-primary-500">
                        <option value="0">All Entities</option>
                        <?php foreach($allClients as $c): ?>
                            <option value="<?php echo $c->id; ?>" <?php echo $filterClientId == $c->id ? 'selected' : ''; ?>><?php echo htmlspecialchars($c->company_name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </header>

        <div class="flex-1 overflow-auto custom-scrollbar bg-slate-50/30 flex">
            <div class="flex-1 p-10 space-y-10">
                
                <!-- Hero: Strategic Telemetry -->
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary-600 to-indigo-700 p-8 text-white shadow-2xl shadow-primary-500/20">
                    <div class="relative z-10">
                        <span class="inline-block px-3 py-1 bg-white/20 backdrop-blur-md rounded-lg text-[9px] font-black uppercase tracking-widest mb-4">Live Monitoring</span>
                        <h2 class="text-2xl font-bold mb-2 tracking-tight">Neural Signal Feed.</h2>
                        <p class="text-white/70 text-xs font-medium">Monitoring real-time user engagements across all deployed funnels. Data-driven intent detection.</p>
                    </div>
                    <!-- Abstract Visuals -->
                    <div class="absolute top-0 right-0 w-1/2 h-full opacity-10 pointer-events-none">
                        <svg class="w-full h-full" viewBox="0 0 400 400" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="200" cy="200" r="150" stroke="white" stroke-width="2" stroke-dasharray="10 10" />
                            <circle cx="200" cy="200" r="100" stroke="white" stroke-width="2" />
                        </svg>
                    </div>
                </div>

                <!-- Global Conversion Funnel (Visual Component) -->
                <div class="bg-white p-10 rounded-3xl border border-slate-200 shadow-xl overflow-hidden">
                    <div class="flex items-center justify-between mb-10">
                        <div>
                            <h2 class="text-xl font-bold text-slate-900">Ecosystem Flow Distribution</h2>
                            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mt-1">Aggregated Pulse across nodes</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-16 items-start">
                        <div class="lg:col-span-2 min-h-[350px] relative">
                            <canvas id="globalFunnelChart"></canvas>
                        </div>
                        <div class="space-y-4" id="funnel-stats-sidebar">
                             <!-- Stats injected via JS -->
                        </div>
                    </div>
                </div>

                <!-- Sessions Table -->
                <div class="bg-white rounded-3xl border border-slate-200 shadow-xl overflow-hidden">
                    <table class="min-w-full divide-y divide-slate-200 text-left">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-8 py-4 text-[10px] font-black text-slate-400 uppercase tracking-widest">Entity / Trace</th>
                                <th class="px-8 py-4 text-[10px] font-black text-slate-400 uppercase tracking-widest">UTM Signals</th>
                                <th class="px-8 py-4 text-[10px] font-black text-slate-400 uppercase tracking-widest">Events</th>
                                <th class="px-8 py-4 text-[10px] font-black text-slate-400 uppercase tracking-widest">Detected At</th>
                                <th class="px-8 py-4"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 italic-none">
                            <?php foreach ($sessions as $s): 
                                $sActivities = $activities[$s->session_key] ?? [];
                                ?>
                                <tr class="hover:bg-slate-50 transition-all cursor-pointer group" @click="expandedSession === '<?php echo $s->session_key; ?>' ? expandedSession = null : expandedSession = '<?php echo $s->session_key; ?>'">
                                    <td class="px-8 py-6">
                                        <div class="flex flex-col">
                                            <div class="flex items-center gap-2">
                                                <span class="text-sm font-bold text-slate-900"><?php echo htmlspecialchars($s->company_name); ?></span>
                                                <span class="px-2 py-0.5 bg-primary-50 text-primary-600 rounded-lg text-[9px] font-black uppercase tracking-widest border border-primary-100"><?php echo htmlspecialchars($s->funnel_name ?: 'Default'); ?></span>
                                            </div>
                                            <span class="text-[10px] font-mono text-slate-400 uppercase tracking-tighter mt-1"><?php echo htmlspecialchars($s->session_key); ?></span>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6">
                                        <div class="flex flex-col">
                                            <span class="text-xs font-bold text-slate-600"><?php echo htmlspecialchars($s->utm_source ?: 'Direct'); ?> / <?php echo htmlspecialchars($s->utm_medium ?: 'N/A'); ?></span>
                                            <span class="text-[10px] text-slate-400"><?php echo htmlspecialchars($s->utm_campaign ?: 'Organic Pulse'); ?></span>
                                        </div>
                                    </td>
                                    <td class="px-8 py-6">
                                        <span class="inline-flex items-center px-3 py-1 rounded-lg text-[10px] font-black bg-primary-50 text-primary-600 ring-1 ring-primary-200">
                                            <?php echo count($sActivities); ?> SIGNALS
                                        </span>
                                    </td>
                                    <td class="px-8 py-6 text-xs font-bold text-slate-500">
                                        <?php echo date('H:i:s d M', strtotime($s->created_at)); ?>
                                    </td>
                                    <td class="px-8 py-6 text-right">
                                        <svg class="w-5 h-5 text-slate-300 group-hover:text-primary-500 transition-all" :class="expandedSession === '<?php echo $s->session_key; ?>' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"></path>
                                        </svg>
                                    </td>
                                </tr>
                                <tr x-show="expandedSession === '<?php echo $s->session_key; ?>'" x-transition.opacity>
                                    <td colspan="5" class="bg-slate-50 px-12 py-8">
                                        <div class="max-w-4xl border-l-2 border-primary-200 pl-8 ml-4 space-y-6">
                                            <?php if (empty($sActivities)): ?>
                                                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest">No telemetry captured.</p>
                                            <?php else: ?>
                                                <?php foreach ($sActivities as $act): 
                                                    $data = json_decode($act->event_data, true);
                                                    ?>
                                                    <div class="relative">
                                                        <div class="absolute -left-10 top-0 w-4 h-4 rounded-full bg-white border-4 border-primary-500 shadow-sm"></div>
                                                        <div class="flex items-center justify-between mb-2">
                                                            <span class="text-[9px] font-black text-primary-600 uppercase tracking-[0.2em]"><?php echo htmlspecialchars($act->event_name); ?></span>
                                                            <span class="text-[10px] font-bold text-slate-400"><?php echo date('H:i:s', strtotime($act->created_at)); ?></span>
                                                        </div>
                                                        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
                                                            <?php if ($act->event_name === 'question_answered'): ?>
                                                                <p class="text-sm font-bold text-slate-800 mb-2 leading-relaxed"><?php echo htmlspecialchars($data['question_text'] ?? 'Unknown Query'); ?></p>
                                                                <div class="flex items-center text-xs text-emerald-600 font-black uppercase tracking-widest">
                                                                    <svg class="w-3 h-3 mr-2" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                                                    <?php echo htmlspecialchars($data['answer'] ?? 'No Signal'); ?>
                                                                </div>
                                                            <?php elseif ($act->event_name === 'lead_submitted'): ?>
                                                                <div class="flex flex-col gap-2">
                                                                    <span class="text-base font-bold text-slate-900"><?php echo htmlspecialchars($data['name'] ?? 'Anonymous'); ?></span>
                                                                    <span class="text-xs font-bold text-slate-500 font-mono"><?php echo htmlspecialchars($data['phone'] ?? '---'); ?> | <?php echo htmlspecialchars($data['email'] ?? '---'); ?></span>
                                                                    <span class="text-[10px] font-black text-emerald-600 bg-emerald-50 px-3 py-1 rounded-lg uppercase tracking-[0.2em] w-fit mt-2">Conversion Logged</span>
                                                                </div>
                                                            <?php else: ?>
                                                                <pre class="text-[10px] font-mono text-slate-500 bg-slate-50 p-4 rounded-xl overflow-x-auto"><?php echo json_encode($data, JSON_PRETTY_PRINT); ?></pre>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Intelligence Panel -->
            <aside class="w-96 glass-panel border-l border-slate-200/50 p-10 hidden xl:flex flex-col gap-10">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Traffic Density</h3>
                    <div class="p-8 bg-white rounded-3xl border border-slate-200/50 shadow-sm text-center">
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Aggregate Signals</p>
                        <p class="text-3xl font-bold text-slate-900"><?php echo count($sessions); ?></p>
                        <div class="mt-6 h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                            <div class="h-full bg-primary-500" style="width: <?php echo min(100, (count($sessions)/50)*100); ?>%"></div>
                        </div>
                    </div>
                </div>

                <div class="flex-1 flex flex-col min-h-0">
                    <h3 class="text-sm font-bold text-slate-900 uppercase tracking-widest mb-6">Real-time Feed</h3>
                    <div class="flex-1 overflow-y-auto space-y-4 custom-scrollbar pr-2">
                        <?php foreach (array_slice($sessions, 0, 5) as $s): ?>
                        <div class="p-5 bg-white rounded-2xl border border-slate-100 shadow-sm flex items-center gap-4 group hover:border-primary-300 transition-all">
                            <div class="w-2 h-2 bg-emerald-500 rounded-full animate-pulse group-hover:bg-primary-500"></div>
                            <div>
                                <p class="text-[11px] font-bold text-slate-900"><?php echo htmlspecialchars($s->company_name); ?></p>
                                <p class="text-[9px] text-slate-400 font-bold uppercase tracking-widest mt-0.5"><?php echo date('H:i', strtotime($s->created_at)); ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </aside>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        async function loadGlobalFunnel() {
            try {
                const response = await fetch(`../api/get_funnel_stats.php?client_id=<?php echo $filterClientId; ?>&funnel_id=<?php echo $filterFunnelId; ?>`);
                const data = await response.json();
                if (!data.success) return;

                const funnelData = data.funnel;
                const labels = funnelData.map(f => f.label);
                const counts = funnelData.map(f => f.count);

                const ctx = document.getElementById('globalFunnelChart');
                new Chart(ctx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Signals',
                            data: counts,
                            backgroundColor: 'rgba(1, 103, 172, 0.8)',
                            borderRadius: 12,
                            barThickness: 30
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { 
                            x: { beginAtZero: true, grid: { display: false }, ticks: { font: { family: 'Outfit', weight: 'bold', size: 10 } } }, 
                            y: { grid: { display: false }, ticks: { font: { family: 'Outfit', weight: 'bold', size: 11 } } } 
                        }
                    }
                });

                // Stats Sidebar
                const sidebar = document.getElementById('funnel-stats-sidebar');
                sidebar.innerHTML = '';
                funnelData.forEach((item, index) => {
                    const prevCount = index > 0 ? funnelData[index-1].count : item.count;
                    const retention = prevCount > 0 ? Math.round((item.count / prevCount) * 100) : 0;
                    
                    sidebar.innerHTML += `
                        <div class="p-5 bg-slate-50 rounded-2xl border border-slate-100 hover:border-primary-300 transition-all group flex items-center justify-between">
                            <div class="flex flex-col">
                                <span class="text-[9px] font-black text-slate-400 uppercase tracking-widest mb-1">${item.label}</span>
                                <span class="text-xl font-bold text-slate-900 group-hover:text-primary-600 transition-colors">${item.count}</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[9px] font-black text-emerald-600 bg-emerald-50 px-3 py-1 rounded-lg uppercase tracking-widest">${retention}%</span>
                            </div>
                        </div>
                    `;
                });

            } catch (err) { console.error(err); }
        }
        loadGlobalFunnel();
    </script>
</body>
</html>
