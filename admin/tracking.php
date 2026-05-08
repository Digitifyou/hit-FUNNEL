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

// Fetch all activities for these sessions to avoid N+1 queries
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
    <title>Activity Tracking | Agency Panel</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Outfit', 'sans-serif'] },
                    colors: { primary: '#2563eb' }
                }
            }
        }
    </script>
</head>
<body class="flex h-screen overflow-hidden bg-[#f8fafc] text-slate-900 font-['Inter']" x-data="{ expandedSession: null }">

    <!-- Sidebar (Same as index.php) -->
    <aside class="w-72 flex flex-col bg-slate-950 text-slate-300 border-r border-slate-800 relative z-20 shadow-2xl">
        <div class="h-20 flex items-center px-8 border-b border-slate-800/50">
            <div class="w-10 h-10 bg-gradient-to-tr from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center text-white font-black shadow-[0_0_20px_rgba(99,102,241,0.3)] mr-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-black tracking-[0.2em] text-indigo-400 uppercase leading-none">AgencyOS</span>
                <span class="text-[10px] font-bold text-slate-500 uppercase mt-1 tracking-wider">Activity Center</span>
            </div>
        </div>
        <nav class="flex-1 px-6 py-10 space-y-2 overflow-y-auto custom-scrollbar">
            <div class="pb-4">
                <h3 class="px-2 text-[10px] font-bold text-slate-500 uppercase tracking-[0.15em] mb-4">Core Panel</h3>
                <a href="index.php" class="group flex items-center px-4 py-3.5 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all">
                    🏠 Client List
                </a>
                <a href="tracking.php" class="group flex items-center px-4 py-3.5 text-sm font-semibold rounded-xl bg-indigo-600/10 text-indigo-400 border border-indigo-500/20 shadow-lg shadow-indigo-500/5 transition-all mt-2">
                    🎯 Activity Live Feed
                </a>
                <a href="../api/simulate.php" target="_blank" class="group flex items-center px-4 py-3.5 text-sm font-medium rounded-xl text-slate-500 hover:text-amber-400 hover:bg-slate-900 transition-all mt-8 border-t border-slate-900 pt-8">
                    🛠️ Debug Simulation
                </a>
            </div>
        </nav>
        <div class="p-6 border-t border-slate-800/50 bg-slate-950/50 backdrop-blur-md">
            <a href="login.php?logout=1" class="flex items-center justify-center w-full px-4 py-3 text-xs font-black uppercase tracking-widest text-slate-400 bg-slate-900 border border-slate-800 rounded-xl hover:text-red-400 hover:bg-red-900/20 transition-all">
                Secure Logout
            </a>
        </div>
    </aside>

    <!-- Main View -->
    <main class="flex-1 flex flex-col overflow-hidden relative">
        <header class="h-20 flex items-center justify-between px-10 bg-white/70 backdrop-blur-xl border-b border-slate-200">
            <div>
                <h1 class="text-xl font-black text-slate-900 tracking-tight">Activity Live Feed</h1>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mt-1">Monitoring last 50 user sessions</p>
            </div>
            
            <!-- Filter Controls -->
            <div class="flex items-center gap-6">
                <div class="flex items-center gap-3">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest leading-none">Client:</label>
                    <select 
                        onchange="window.location.href = 'tracking.php?client_id=' + this.value"
                        class="bg-white border-2 border-slate-100 rounded-xl px-4 py-2 text-xs font-bold text-slate-700 outline-none focus:border-indigo-500 transition-all shadow-sm">
                        <option value="0">All Clients</option>
                        <?php foreach ($allClients as $client): ?>
                            <option value="<?php echo $client->id; ?>" <?php echo $filterClientId === (int)$client->id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($client->company_name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($filterClientId > 0): ?>
                <div class="flex items-center gap-3">
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest leading-none">Funnel:</label>
                    <select 
                        onchange="window.location.href = 'tracking.php?client_id=<?php echo $filterClientId; ?>&funnel_id=' + this.value"
                        class="bg-white border-2 border-slate-100 rounded-xl px-4 py-2 text-xs font-bold text-slate-700 outline-none focus:border-indigo-500 transition-all shadow-sm">
                        <option value="0">All Funnels</option>
                        <?php foreach ($allFunnels as $f): ?>
                            <option value="<?php echo $f->id; ?>" <?php echo $filterFunnelId === (int)$f->id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($f->funnel_name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
        </header>

        <div class="flex-1 overflow-auto p-12 custom-scrollbar">
            
            <!-- Global Conversion Funnel -->
            <div class="bg-white p-10 rounded-[2.5rem] border border-slate-200 shadow-xl mb-12">
                <div class="flex items-center justify-between mb-10">
                    <div>
                        <h2 class="text-2xl font-black text-slate-900 tracking-tight">Ecosystem Conversion Funnel</h2>
                        <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mt-1">
                            <?php echo $filterClientId > 0 ? 'Filtering by selected client' : 'Aggregated data across all active funnels'; ?>
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-16 items-start">
                    <div class="lg:col-span-2 min-h-[350px] relative">
                        <canvas id="globalFunnelChart"></canvas>
                    </div>
                    <div class="space-y-4" id="funnel-stats-sidebar">
                         <!-- Stats injected here -->
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-[2rem] border border-slate-200 shadow-xl overflow-hidden">
                <table class="min-w-full divide-y divide-slate-200 text-left">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-8 py-4 text-xs font-black text-slate-400 uppercase tracking-widest">Client / Session</th>
                            <th class="px-8 py-4 text-xs font-black text-slate-400 uppercase tracking-widest">Source / UTM</th>
                            <th class="px-8 py-4 text-xs font-black text-slate-400 uppercase tracking-widest">Events</th>
                            <th class="px-8 py-4 text-xs font-black text-slate-400 uppercase tracking-widest">Time</th>
                            <th class="px-8 py-4 text-right"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 italic-none">
                        <?php foreach ($sessions as $s): 
                            $sActivities = $activities[$s->session_key] ?? [];
                            $eventCount = count($sActivities);
                            ?>
                            <tr class="hover:bg-slate-50 transition-all cursor-pointer group" @click="expandedSession === '<?php echo $s->session_key; ?>' ? expandedSession = null : expandedSession = '<?php echo $s->session_key; ?>'">
                                <td class="px-8 py-6">
                                    <div class="flex flex-col">
                                        <div class="flex items-center gap-2">
                                            <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($s->company_name); ?></span>
                                            <span class="px-2 py-0.5 bg-indigo-50 text-indigo-600 rounded text-[9px] font-black uppercase tracking-widest border border-indigo-100"><?php echo htmlspecialchars($s->funnel_name ?: 'Default'); ?></span>
                                        </div>
                                        <span class="text-[10px] font-mono text-slate-400"><?php echo htmlspecialchars($s->session_key); ?></span>
                                    </div>
                                </td>
                                <td class="px-8 py-6">
                                    <div class="flex flex-col">
                                        <span class="text-xs font-bold text-slate-600"><?php echo htmlspecialchars($s->utm_source ?: 'Direct'); ?> / <?php echo htmlspecialchars($s->utm_medium ?: 'N/A'); ?></span>
                                        <span class="text-[10px] text-slate-400"><?php echo htmlspecialchars($s->utm_campaign ?: 'No Campaign'); ?></span>
                                    </div>
                                </td>
                                <td class="px-8 py-6">
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-black bg-indigo-50 text-indigo-600 ring-1 ring-indigo-200">
                                        <?php echo $eventCount; ?> events
                                    </span>
                                </td>
                                <td class="px-8 py-6 text-sm font-bold text-slate-500">
                                    <?php echo date('H:i:s d M', strtotime($s->created_at)); ?>
                                </td>
                                <td class="px-8 py-6 text-right">
                                    <svg class="w-5 h-5 text-slate-300 group-hover:text-indigo-500 transition-all" :class="expandedSession === '<?php echo $s->session_key; ?>' ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"></path>
                                    </svg>
                                </td>
                            </tr>
                            <tr x-show="expandedSession === '<?php echo $s->session_key; ?>'" x-transition.opacity>
                                <td colspan="5" class="bg-slate-50 px-12 py-8">
                                    <div class="max-w-3xl border-l-2 border-indigo-200 pl-8 ml-4 space-y-6">
                                        <?php if (empty($sActivities)): ?>
                                            <p class="text-sm text-slate-400">No events captured for this session.</p>
                                        <?php else: ?>
                                            <?php foreach ($sActivities as $act): 
                                                $data = json_decode($act->event_data, true);
                                                ?>
                                                <div class="relative">
                                                    <div class="absolute -left-10 top-0 w-4 h-4 rounded-full bg-white border-4 border-indigo-500 shadow-sm"></div>
                                                    <div class="flex items-center justify-between mb-1">
                                                        <span class="text-[10px] font-black text-indigo-600 uppercase tracking-widest"><?php echo htmlspecialchars($act->event_name); ?></span>
                                                        <span class="text-[10px] font-bold text-slate-400"><?php echo date('H:i:s', strtotime($act->created_at)); ?></span>
                                                    </div>
                                                    <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm">
                                                        <?php if ($act->event_name === 'question_answered'): ?>
                                                            <p class="text-xs font-bold text-slate-800 mb-1"><?php echo htmlspecialchars($data['question_text'] ?? 'Unknown Question'); ?></p>
                                                            <div class="flex items-center text-xs text-emerald-600 font-black">
                                                                <svg class="w-3 h-3 mr-1" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"></path></svg>
                                                                <?php echo htmlspecialchars($data['answer'] ?? 'No Answer'); ?>
                                                            </div>
                                                        <?php elseif ($act->event_name === 'lead_submitted'): ?>
                                                            <div class="flex flex-col gap-1">
                                                                <span class="text-sm font-black text-slate-900"><?php echo htmlspecialchars($data['name'] ?? 'N/A'); ?></span>
                                                                <span class="text-xs font-bold text-slate-500 font-mono"><?php echo htmlspecialchars($data['phone'] ?? 'N/A'); ?> | <?php echo htmlspecialchars($data['email'] ?? 'N/A'); ?></span>
                                                                <span class="text-[10px] font-black text-emerald-600 uppercase tracking-wider block mt-2">Conversion Logged!</span>
                                                            </div>
                                                        <?php else: ?>
                                                            <pre class="text-[10px] font-mono text-slate-500 bg-slate-50 p-2 rounded overflow-x-auto"><?php echo json_encode($data, JSON_PRETTY_PRINT); ?></pre>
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
                            label: 'Users',
                            data: counts,
                            backgroundColor: 'rgba(99, 102, 241, 0.8)',
                            borderRadius: 15,
                            barThickness: 40
                        }]
                    },
                    options: {
                        indexAxis: 'y',
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: { 
                            x: { beginAtZero: true, grid: { display: false } }, 
                            y: { grid: { display: false }, ticks: { font: { weight: 'bold', size: 11 } } } 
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
                        <div class="flex items-center justify-between p-4 bg-slate-50 rounded-2xl border border-slate-100 hover:border-indigo-300 transition-all group">
                            <div class="flex flex-col">
                                <span class="text-[10px] font-black text-slate-400 uppercase tracking-widest">${item.label}</span>
                                <span class="text-xl font-black text-slate-900 group-hover:text-indigo-600 transition-colors">${item.count}</span>
                            </div>
                            <div class="text-right">
                                <span class="text-[10px] font-black text-emerald-500 bg-emerald-50 px-2 py-1 rounded-lg">${retention}%</span>
                                <p class="text-[9px] font-bold text-slate-400 mt-1">Retention</p>
                            </div>
                        </div>
                    `;
                });

            } catch (err) { console.error(err); }
        }
        loadGlobalFunnel();
    </script>
    <style>
        .custom-scrollbar::-webkit-scrollbar { width: 6px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    </style>
</body>
</html>
