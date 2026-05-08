<?php
require_once 'auth.php';
checkAuth();
require_once '../api/db.php';

// Secure the client_id based on User Role to prevent URL spoofing
if ($_SESSION['role'] === 'client') {
    $client_id = $_SESSION['client_id'];
} else {
    $client_id = isset($_GET['client_id']) ? intval($_GET['client_id']) : 0;
}
$funnel_id = isset($_GET['funnel_id']) ? intval($_GET['funnel_id']) : 0;

$stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

if (!$client) {
    die("Client not found");
}

if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $client->slug . '_leads.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Name', 'Email', 'Phone', 'Tier', 'Score', 'Date', 'UTM Source']);
    $leads = $pdo->prepare("SELECT * FROM leads WHERE client_id = ? AND funnel_id = ? ORDER BY id DESC");
    $leads->execute([$client_id, $funnel_id]);
    while ($row = $leads->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, [$row['id'], $row['name'], $row['email'], $row['phone'], $row['tier'], $row['score'], $row['created_at'], $row['utm_source']]);
    }
    fclose($output);
    exit;
}

// Handle Deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_lead_id'])) {
    $lead_id = intval($_POST['delete_lead_id']);
    
    // Authorization: Only delete if it belongs to this client (or admin can delete any)
    $checkStmt = $pdo->prepare("SELECT client_id FROM leads WHERE id = ?");
    $checkStmt->execute([$lead_id]);
    $lead = $checkStmt->fetch();
    
    if ($lead && ($_SESSION['role'] === 'admin' || $lead->client_id == $_SESSION['client_id'])) {
        $delStmt = $pdo->prepare("DELETE FROM leads WHERE id = ?");
        $delStmt->execute([$lead_id]);
        header("Location: leads.php?client_id=" . $client_id . "&funnel_id=" . $funnel_id . "&deleted=1");
        exit;
    }
}

// Handle Filters
$search = trim($_GET['search'] ?? '');
$filterStatus = $_GET['status'] ?? '';
$filterTier = $_GET['tier'] ?? '';

$query = "SELECT * FROM leads WHERE client_id = ? AND funnel_id = ?";
$params = [$client_id, $funnel_id];

if (!empty($search)) {
    $query .= " AND (name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $searchParam = "%$search%";
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if (!empty($filterStatus)) {
    $query .= " AND status = ?";
    $params[] = $filterStatus;
}

if (!empty($filterTier)) {
    $query .= " AND tier = ?";
    $params[] = $filterTier;
}

$query .= " ORDER BY id DESC";

$leadsStmt = $pdo->prepare($query);
$leadsStmt->execute($params);
$leads = $leadsStmt->fetchAll();

// Fetch Question Map for this client to render transcripts correctly
// [NOTE] We include is_deleted questions here to ensure historical leads still show their text!
$qStmt = $pdo->prepare("SELECT CONCAT('q_', id), question_text FROM questions WHERE client_id = ? AND funnel_id = ?");
$qStmt->execute([$client_id, $funnel_id]);
$questionMap = $qStmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Fetch Lead Feedbacks
$fStmt = $pdo->prepare("SELECT * FROM lead_feedback WHERE lead_id IN (SELECT id FROM leads WHERE client_id = ? AND funnel_id = ?) ORDER BY created_at ASC");
$fStmt->execute([$client_id, $funnel_id]);
$feedbacksRaw = $fStmt->fetchAll(PDO::FETCH_OBJ);
$allFeedbacks = [];
foreach ($feedbacksRaw as $fb) {
    if (!isset($allFeedbacks[$fb->lead_id])) $allFeedbacks[$fb->lead_id] = [];
    $allFeedbacks[$fb->lead_id][] = $fb;
}

// Analytics Computation (Last 7 Days)
$chartLabels = [];
$chartData = [];
for ($i = 6; $i >= 0; $i--) {
    $dateObj = new DateTime("-$i days");
    $dateLabel = $dateObj->format('D');
    $dateSql = $dateObj->format('Y-m-d');

    // Count leads for this specific date
    $count = 0;
    foreach ($leads as $l) {
        if (substr($l->created_at, 0, 10) === $dateSql) {
            $count++;
        }
    }

    $chartLabels[] = '"' . $dateLabel . '"';
    $chartData[] = $count;
}

// Calculate generic increase text for now (could be dynamic in v2)
$weeklyVolume = array_sum($chartData);
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">

<head>
    <meta charset="UTF-8">
    <title>Leads Analytics | <?php echo htmlspecialchars($client->company_name); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Outfit', 'sans-serif'] },
                    colors: { primary: '#2563eb' }
                }
            }
        }
        
        function confirmDelete(leadId) {
            if (confirm('Are you sure you want to delete this lead? This action cannot be undone.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'delete_lead_id';
                input.value = leadId;
                form.appendChild(input);
                document.body.appendChild(form);
                form.submit();
            }
        }

        function getStatusClasses(status) {
            switch(status) {
                case 'Qualified': return 'bg-indigo-100 text-indigo-700';
                case 'Interested': return 'bg-blue-100 text-blue-700';
                case 'Sale': return 'bg-emerald-100 text-emerald-700';
                case 'Junk': return 'bg-red-100 text-red-700';
                default: return 'bg-slate-100 text-slate-600';
            }
        }

        async function updateLeadStatus(leadId, newStatus, selectEl) {
            try {
                // Visual feedback (shimmer or opacity)
                selectEl.style.opacity = '0.5';
                const response = await fetch('../api/update_lead_status.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ leadId, status: newStatus })
                });
                const result = await response.json();
                if(result.success) {
                    // Update classes smoothly
                    selectEl.className = 'text-xs font-bold rounded-lg px-3 py-2 border-none ring-1 ring-slate-200 focus:ring-2 focus:ring-primary outline-none transition-all ' + getStatusClasses(newStatus);
                    selectEl.style.opacity = '1';
                } else {
                    alert('Error updating lead: ' + (result.error || 'Unknown error'));
                    selectEl.style.opacity = '1';
                }
            } catch (err) {
                console.error(err);
                alert('Fatal error connecting to status API');
                selectEl.style.opacity = '1';
            }
        }

        async function deleteLeadNote(feedbackId, element) {
            if (!confirm('Remove this note?')) return;
            try {
                element.style.opacity = '0.5';
                const response = await fetch('../api/delete_lead_feedback.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ feedbackId })
                });
                const result = await response.json();
                if(result.success) {
                    element.remove();
                } else {
                    alert('Error: ' + result.error);
                    element.style.opacity = '1';
                }
            } catch (err) {
                console.error(err);
                element.style.opacity = '1';
            }
        }

        async function addLeadNote(leadId) {
            const textarea = document.getElementById(`note-input-${leadId}`);
            const btn = textarea.nextElementSibling.querySelector('button');
            const list = document.getElementById(`notes-list-${leadId}`);
            const content = textarea.value.trim();
            if (!content) return alert('Please enter a note.');
            
            try {
                btn.disabled = true;
                btn.innerText = 'Saving...';
                const response = await fetch('../api/add_lead_feedback.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ leadId, content })
                });
                const result = await response.json();
                if(result.success) {
                    // Prepend/Append the new note to the list
                    const noteDiv = document.createElement('div');
                    noteDiv.className = 'bg-slate-50 p-4 rounded-xl border border-slate-100 animate-pulse group/note relative';
                    noteDiv.innerHTML = `
                        <div class="flex justify-between items-start mb-2">
                            <span class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Feedback Entry</span>
                            <span class="text-[10px] font-bold text-slate-400">Just now</span>
                        </div>
                        <p class="text-sm text-slate-700 leading-relaxed">${content.replace(/\n/g, '<br>')}</p>
                        <button onclick="event.stopPropagation(); deleteLeadNote(${result.id || 0}, this.parentElement)" 
                            class="absolute top-4 right-4 opacity-0 group-hover/note:opacity-100 p-1 text-slate-300 hover:text-red-500 transition-all">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    `;
                    
                    // Remove "No notes" if exists
                    if (list.querySelector('.italic')) list.innerHTML = '';
                    
                    list.appendChild(noteDiv);
                    textarea.value = '';
                    btn.disabled = false;
                    btn.innerHTML = '<span>Add Note</span> <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>';
                    
                    setTimeout(() => noteDiv.classList.remove('animate-pulse'), 2000);
                } else {
                    alert('Error adding note: ' + (result.error || 'Unknown error'));
                    btn.disabled = false;
                    btn.innerHTML = 'Add Note';
                }
            } catch (err) {
                console.error(err);
                alert('Fatal error connecting to feedback API');
                btn.disabled = false;
                btn.innerHTML = 'Add Note';
            }
        }
    </script>
</head>

<body class="flex h-screen overflow-hidden text-slate-800" x-data="{ expandedLead: null }">
    <!-- Premium Workspace Sidebar -->
    <aside class="w-72 flex flex-col bg-slate-950 text-slate-300 border-r border-slate-800 relative z-20 shadow-2xl">
        <div class="h-20 flex items-center px-8 border-b border-slate-800/50">
            <div class="w-10 h-10 bg-gradient-to-tr from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center text-white font-black shadow-lg mr-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-black tracking-[0.2em] text-indigo-400 uppercase leading-none">AgencyOS</span>
                <span class="text-[10px] font-bold text-slate-500 uppercase mt-1 tracking-wider">Client Workspace</span>
            </div>
        </div>

        <nav class="flex-1 px-6 py-10 space-y-2 overflow-y-auto">
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="pb-4">
                    <h3 class="px-2 text-[10px] font-bold text-slate-500 uppercase tracking-[0.15em] mb-4">Navigation</h3>
                    <a href="index.php" class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all">
                        <svg class="w-5 h-5 mr-3 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a2 2 0 002 2h10a2 2 0 002-2V10M9 21V9a2 2 0 012-2h2a2 2 0 012 2v12"></path></svg>
                        Back to Fleet
                    </a>
                </div>
            <?php endif; ?>

            <div class="pt-6 border-t border-slate-800/50">
                <h3 class="px-2 text-[10px] font-bold text-slate-500 uppercase tracking-[0.15em] mb-4">Current Client</h3>
                <div class="px-4 py-3 mb-4 rounded-xl bg-indigo-600/10 border border-indigo-500/20">
                    <p class="text-xs font-black text-indigo-400 truncate"><?php echo htmlspecialchars($client->company_name); ?></p>
                </div>

                <a href="funnels.php?client_id=<?php echo $client->id; ?>" class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all">
                    <svg class="w-5 h-5 mr-3 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    Funnels & Forms
                </a>

                <a href="leads.php?client_id=<?php echo $client->id; ?>&funnel_id=<?php echo $funnel_id; ?>" class="group flex items-center px-4 py-3 text-sm font-semibold rounded-xl bg-indigo-600/10 text-indigo-400 border border-indigo-500/20 shadow-lg transition-all mt-1">
                    <svg class="w-5 h-5 mr-3 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Lead Analytics
                </a>

                <a href="client.php?id=<?php echo $client->id; ?>&funnel_id=<?php echo $funnel_id; ?>" class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all mt-1">
                    <svg class="w-5 h-5 mr-3 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    Flow Designer
                </a>
            </div>

            <div class="pt-8 mt-8 border-t border-slate-800/50">
                <a href="login.php?logout=1" onclick="return confirm('Disconnect from Workspace?')" class="flex items-center justify-center w-full px-4 py-3 text-xs font-black uppercase tracking-widest text-slate-400 bg-slate-900 border border-slate-800 rounded-xl hover:text-red-400 hover:bg-red-900/20 transition-all shadow-lg active:scale-95">
                    Secure Logout
                </a>
            </div>
        </nav>
    </aside>

    <!-- Main Content -->
    <main class="flex-1 flex flex-col overflow-hidden bg-slate-50">
        <header class="h-20 flex items-center justify-between px-10 bg-white border-b border-slate-200">
            <div class="flex flex-col">
                <nav class="flex items-center text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">
                    <a href="index.php" class="hover:text-indigo-600 transition-colors">Fleet</a>
                    <span class="mx-2 opacity-50">/</span>
                    <a href="funnels.php?client_id=<?php echo $client->id; ?>" class="hover:text-indigo-600 transition-colors"><?php echo htmlspecialchars($client->company_name); ?></a>
                    <span class="mx-2 opacity-50">/</span>
                    <span class="text-slate-900">Leads & Analytics</span>
                </nav>
                <h1 class="text-xl font-black text-slate-900 tracking-tight">Intelligence Command</h1>
            </div>
            <div class="flex items-center gap-4">
                <?php if (isset($_GET['deleted'])): ?>
                    <span class="text-xs font-bold text-emerald-600 bg-emerald-50 px-3 py-1 rounded-full animate-pulse">Lead
                        Removed Successfully</span>
                <?php endif; ?>
                <a href="?client_id=<?php echo $client->id; ?>&export=1"
                    class="inline-flex items-center px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 shadow-sm transition-all focus:ring-2 focus:ring-offset-1 focus:ring-primary">
                    <svg class="w-4 h-4 mr-2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                    </svg>
                    Export CSV Batch
                </a>
            </div>
        </header>

        <div class="flex-1 overflow-auto p-8">
            <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 mb-8">
                <!-- Analytics Chart -->
                <div class="lg:col-span-3 bg-white p-6 rounded-xl border border-slate-200 shadow-sm flex flex-col">
                    <h2 class="text-sm font-semibold text-slate-800 mb-4 flex-shrink-0">Lead Velocity (Daily)</h2>
                    <div class="relative flex-1 min-h-[200px] max-h-[250px] w-full">
                        <canvas id="leadsChart"></canvas>
                    </div>
                </div>
                <!-- Total Box -->
                <div
                    class="bg-gradient-to-br from-blue-600 to-indigo-700 p-6 rounded-xl border border-blue-500 shadow-lg text-white flex flex-col justify-center relative overflow-hidden">
                    <div class="absolute -right-6 -top-6 text-white/10">
                        <svg class="w-32 h-32" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12 2L2 22h20L12 2z"></path>
                        </svg>
                    </div>
                    <h3 class="text-blue-100 font-medium z-10">Total Pipeline Value</h3>
                    <p class="text-5xl font-bold mt-2 z-10"><?php echo count($leads); ?></p>
                    <p class="text-xs text-blue-200 mt-4 z-10">+
                        <?php echo current($chartData) ?? 0; ?> today
                    </p>
                </div>
            </div>

            <!-- Conversion Funnel Section -->
            <div class="bg-white p-8 rounded-xl border border-slate-200 shadow-sm mb-8">
                <div class="flex items-center justify-between mb-8">
                    <div>
                        <h2 class="text-lg font-bold text-slate-900">Conversion Funnel Analytics</h2>
                        <p class="text-xs text-slate-400 font-bold uppercase tracking-widest mt-1">Measuring step-by-step user attrition</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-3 h-3 bg-indigo-500 rounded-full"></span>
                        <span class="text-xs font-bold text-slate-500">Active engagement drop-off</span>
                    </div>
                </div>
                
                <div class="grid grid-cols-1 lg:grid-cols-5 gap-12 items-center">
                    <div class="lg:col-span-3 relative min-h-[400px]">
                        <canvas id="funnelChart"></canvas>
                    </div>
                    <div class="lg:col-span-2 space-y-6" id="funnel-stats-list">
                        <!-- Stats injected here via JS -->
                        <div class="flex items-center justify-center h-40">
                            <p class="text-slate-400 font-bold animate-pulse">Calculating Funnel Efficiency...</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modern Table -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden text-left">
                <div class="px-6 py-5 border-b border-slate-200 flex justify-between items-center text-left">
                    <h3 class="text-base font-semibold leading-6 text-slate-900">Captured Identity Records</h3>
                </div>

                <!-- Filter Bar -->
                <div class="px-6 py-4 bg-slate-50/50 border-b border-slate-200">
                    <form method="GET" class="flex flex-wrap items-end gap-4">
                        <input type="hidden" name="client_id" value="<?php echo $client_id; ?>">
                        <input type="hidden" name="funnel_id" value="<?php echo $funnel_id; ?>">
                        
                        <div class="flex-1 min-w-[200px]">
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Search Leads</label>
                            <div class="relative">
                                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                                    placeholder="Name, Email or Phone..."
                                    class="w-full pl-9 pr-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:border-primary focus:ring-4 focus:ring-primary/5 outline-none transition-all">
                            </div>
                        </div>

                        <div class="w-40">
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Status</label>
                            <select name="status" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:border-primary outline-none transition-all cursor-pointer">
                                <option value="">All Statuses</option>
                                <option value="New" <?php echo $filterStatus === 'New' ? 'selected' : ''; ?>>New Lead</option>
                                <option value="Interested" <?php echo $filterStatus === 'Interested' ? 'selected' : ''; ?>>Interested</option>
                                <option value="Qualified" <?php echo $filterStatus === 'Qualified' ? 'selected' : ''; ?>>Qualified</option>
                                <option value="Sale" <?php echo $filterStatus === 'Sale' ? 'selected' : ''; ?>>Closed Sale</option>
                                <option value="Junk" <?php echo $filterStatus === 'Junk' ? 'selected' : ''; ?>>Junk</option>
                            </select>
                        </div>

                        <div class="w-40">
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1.5">Quality Tier</label>
                            <select name="tier" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:border-primary outline-none transition-all cursor-pointer">
                                <option value="">All Tiers</option>
                                <option value="HIGH" <?php echo $filterTier === 'HIGH' ? 'selected' : ''; ?>>High Caliber</option>
                                <option value="MID" <?php echo $filterTier === 'MID' ? 'selected' : ''; ?>>Mid Range</option>
                                <option value="LOW" <?php echo $filterTier === 'LOW' ? 'selected' : ''; ?>>Low Match</option>
                            </select>
                        </div>

                        <div class="flex gap-2">
                            <button type="submit" class="px-6 py-2.5 bg-slate-900 text-white rounded-xl text-xs font-black uppercase tracking-widest hover:bg-slate-800 transition-all shadow-md">Apply</button>
                            <?php if(!empty($search) || !empty($filterStatus) || !empty($filterTier)): ?>
                                <a href="leads.php?client_id=<?php echo $client_id; ?>&funnel_id=<?php echo $funnel_id; ?>" class="px-4 py-2.5 bg-slate-100 text-slate-500 rounded-xl text-xs font-black uppercase tracking-widest hover:bg-slate-200 transition-all flex items-center">Reset</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50 text-left">
                            <tr>
                                <th
                                    class="px-6 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wider">
                                    Contact Info</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wider">
                                    Score/Tier</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wider">
                                    Status Flow</th>
                                <th
                                    class="px-6 py-3 text-left text-xs font-semibold text-slate-500 uppercase tracking-wider">
                                    Timestamp</th>
                                <th
                                    class="px-6 py-3 text-right text-xs font-semibold text-slate-500 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100 text-left">
                            <?php foreach ($leads as $l):
                                $tierColor = match($l->tier) {
                    'HIGH'    => 'bg-emerald-100 text-emerald-800',
                    'MID'     => 'bg-amber-100 text-amber-800',
                    'LOW'     => 'bg-red-100 text-red-700',
                    default   => 'bg-slate-100 text-slate-600',
                };
                                $status = $l->status ?? 'New';
                                $statusColor = 'bg-slate-100 text-slate-600';
                                if ($status === 'Qualified') $statusColor = 'bg-indigo-100 text-indigo-700';
                                if ($status === 'Interested') $statusColor = 'bg-blue-100 text-blue-700';
                                if ($status === 'Sale') $statusColor = 'bg-emerald-100 text-emerald-700';
                                if ($status === 'Junk') $statusColor = 'bg-red-100 text-red-700';

                                $answers = json_decode($l->answers_json, true) ?: [];
                                ?>
                                <tr class="hover:bg-slate-50 transition-colors cursor-pointer group/row"
                                    @click="expandedLead === <?php echo $l->id; ?> ? expandedLead = null : expandedLead = <?php echo $l->id; ?>">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center">
                                            <div
                                                class="h-8 w-8 rounded-full bg-slate-200 flex items-center justify-center text-xs font-bold text-slate-600 mr-3">
                                                <?php echo strtoupper(substr($l->name, 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="text-sm font-semibold text-slate-900">
                                                    <?php echo htmlspecialchars($l->name); ?>
                                                </div>
                                                <div class="text-xs text-slate-400 font-mono">
                                                    <?php echo htmlspecialchars($l->phone); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-left">
                                        <div class="flex flex-col gap-1">
                                            <span
                                                class="inline-flex items-center w-fit px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider <?php echo $tierColor; ?>">
                                                <?php echo htmlspecialchars($l->tier); ?>
                                            </span>
                                            <span class="text-xs font-bold text-slate-500"><?php echo $l->score; ?>
                                                pts</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4" @click.stop="">
                                        <select
                                            onchange="updateLeadStatus(<?php echo $l->id; ?>, this.value, this)"
                                            class="text-xs font-bold rounded-lg px-3 py-2 border-none ring-1 ring-slate-200 focus:ring-2 focus:ring-primary outline-none transition-all <?php echo $statusColor; ?>">
                                            <option value="New" <?php echo $status === 'New' ? 'selected' : ''; ?>>🆕 New Lead</option>
                                            <option value="Interested" <?php echo $status === 'Interested' ? 'selected' : ''; ?>>🤔 Interested</option>
                                            <option value="Qualified" <?php echo $status === 'Qualified' ? 'selected' : ''; ?>>🎯 Qualified</option>
                                            <option value="Sale" <?php echo $status === 'Sale' ? 'selected' : ''; ?>>💰 Closed Sale</option>
                                            <option value="Junk" <?php echo $status === 'Junk' ? 'selected' : ''; ?>>🗑️ Junk / Spam</option>
                                        </select>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-slate-500">
                                        <?php echo date('M j, Y g:i A', strtotime($l->created_at)); ?>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <button onclick="event.stopPropagation(); confirmDelete(<?php echo $l->id; ?>)"
                                                class="p-1.5 text-slate-300 hover:text-red-500 hover:bg-red-50 rounded-lg transition-all"
                                                title="Delete Lead">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                            <svg class="w-5 h-5 text-slate-400 transition-transform"
                                                :class="expandedLead === <?php echo $l->id; ?> ? 'rotate-180' : ''"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </div>
                                    </td>
                                </tr>
                                <!-- Expandable Quiz Transcript Row -->
                                <tr x-show="expandedLead === <?php echo $l->id; ?>" x-transition.opacity>
                                    <td colspan="5" class="bg-slate-50 px-8 py-6">
                                        <div class="max-w-4xl mx-auto">
                                            <!-- Notes & Feedback Section -->
                                            <div class="mb-10 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
                                                <h4 class="text-sm font-black text-slate-900 uppercase tracking-widest flex items-center mb-6">
                                                    <span class="w-1.5 h-6 bg-emerald-500 mr-3 rounded-full"></span>
                                                    Lead Feedback & Notes
                                                </h4>
                                                
                                                <div id="notes-list-<?php echo $l->id; ?>" class="space-y-4 mb-6 max-h-60 overflow-y-auto pr-2 text-left">
                                                    <?php 
                                                    $feedbacks = $allFeedbacks[$l->id] ?? [];
                                                    if(empty($feedbacks)): ?>
                                                        <p class="text-sm text-slate-400 italic text-center py-4">No feedback notes yet.</p>
                                                    <?php else: ?>
                                                        <?php foreach($feedbacks as $fb): ?>
                                                            <div class="bg-slate-50 p-4 rounded-xl border border-slate-100 group/note relative">
                                                                <div class="flex justify-between items-start mb-2">
                                                                    <span class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Feedback Entry</span>
                                                                    <span class="text-[10px] font-bold text-slate-400"><?php echo date('M j, Y g:i A', strtotime($fb->created_at)); ?></span>
                                                                </div>
                                                                <p class="text-sm text-slate-700 leading-relaxed"><?php echo nl2br(htmlspecialchars($fb->content)); ?></p>
                                                                <button onclick="event.stopPropagation(); deleteLeadNote(<?php echo $fb->id; ?>, this.parentElement)" 
                                                                    class="absolute top-4 right-4 opacity-0 group-hover/note:opacity-100 p-1 text-slate-300 hover:text-red-500 transition-all"
                                                                    title="Remove Note">
                                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                                                </button>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    <?php endif; ?>
                                                </div>

                                                <div class="pt-4 border-t border-slate-100 text-left">
                                                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Add New Note</label>
                                                    <textarea 
                                                        id="note-input-<?php echo $l->id; ?>"
                                                        @click.stop=""
                                                        class="w-full text-sm p-4 rounded-xl border-none ring-1 ring-slate-200 focus:ring-2 focus:ring-primary outline-none transition-all placeholder:text-slate-400 min-h-[100px]"
                                                        placeholder="Enter client feedback, follow-up notes, or internal comments..."></textarea>
                                                    <div class="flex justify-end mt-3">
                                                        <button 
                                                            @click.stop="addLeadNote(<?php echo $l->id; ?>)"
                                                            class="px-6 py-2 bg-slate-900 text-white text-xs font-bold rounded-lg hover:bg-slate-800 transition-all flex items-center gap-2">
                                                            <span>Add Note</span>
                                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="flex items-center justify-between mb-6">
                                                <h4
                                                    class="text-sm font-black text-slate-900 uppercase tracking-widest flex items-center">
                                                    <span class="w-1.5 h-6 bg-indigo-600 mr-3 rounded-full"></span>
                                                    Quiz Transcript View
                                                </h4>
                                                <div class="text-xs font-bold text-slate-400">Total Questions:
                                                    <?php echo count($answers); ?>
                                                </div>
                                            </div>

                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <?php
                                                $qCounter = 1;
                                                foreach ($answers as $idx => $ans):
                                                    $ansText = is_array($ans) ? ($ans['text'] ?? $ans['answer'] ?? 'N/A') : $ans;
                                                    $ansScore = is_array($ans) ? ($ans['score'] ?? null) : null;
                                                    $qText = $questionMap[$idx] ?? 'Question (ID: ' . htmlspecialchars($idx) . ')';
                                                    ?>
                                                    <div
                                                        class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm hover:border-indigo-200 transition-colors">
                                                        <div
                                                            class="text-[10px] font-black text-indigo-500 uppercase tracking-widest mb-2">
                                                            Q<?php echo $qCounter++; ?></div>
                                                        <p class="text-sm font-bold text-slate-900 mb-3 leading-tight">
                                                            <?php echo htmlspecialchars($qText); ?>
                                                        </p>
                                                        <div class="flex items-center">
                                                            <div
                                                                class="px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-bold text-slate-600 flex items-center">
                                                                <svg class="w-3 h-3 mr-2 text-indigo-600" fill="currentColor"
                                                                    viewBox="0 0 20 20">
                                                                    <path fill-rule="evenodd"
                                                                        d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"
                                                                        clip-rule="evenodd" />
                                                                </svg>
                                                                <?php echo htmlspecialchars((string) $ansText); ?>
                                                            </div>
                                                            <?php if ($ansScore !== null): ?>
                                                                <span
                                                                    class="ml-3 text-[10px] font-black text-slate-400">+<?php echo htmlspecialchars((string) $ansScore); ?>
                                                                    pts</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($leads)): ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center text-slate-500 text-sm font-black">No
                                        analytics data available. Awaiting ingress traffic.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        const ctx = document.getElementById('leadsChart');
        if (ctx) {
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: [<?php echo implode(',', $chartLabels); ?>],
                    datasets: [{
                        label: 'Lead Capture Events',
                        data: [<?php echo implode(',', $chartData); ?>],
                        borderColor: '#2563eb',
                        backgroundColor: 'rgba(37, 99, 235, 0.1)',
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: { y: { beginAtZero: true, grid: { display: true, color: '#f1f5f9' } }, x: { grid: { display: false } } }
                }
            });
        }

        // Funnel Chart Logic
        async function loadFunnelStats() {
            try {
                const response = await fetch(`../api/get_funnel_stats.php?client_id=<?php echo $client_id; ?>&funnel_id=<?php echo $funnel_id; ?>`);
                const data = await response.json();
                if (!data.success) return;

                const funnelData = data.funnel;
                const labels = funnelData.map(f => f.label);
                const counts = funnelData.map(f => f.count);

                const funnelCtx = document.getElementById('funnelChart');
                new Chart(funnelCtx, {
                    type: 'bar',
                    data: {
                        labels: labels,
                        datasets: [{
                            label: 'Users',
                            data: counts,
                            backgroundColor: 'rgba(37, 99, 235, 0.8)',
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
                            x: { beginAtZero: true, grid: { display: false } }, 
                            y: { grid: { display: false }, ticks: { font: { weight: 'bold', size: 10 } } } 
                        }
                    }
                });

                // Update Stats List
                const list = document.getElementById('funnel-stats-list');
                list.innerHTML = '';
                
                funnelData.forEach((item, index) => {
                    if (index === 0) {
                        list.innerHTML += `
                            <div class="bg-slate-50 p-6 rounded-2xl border border-slate-100">
                                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-1">${item.label}</p>
                                <p class="text-3xl font-black text-slate-900">${item.count}</p>
                                <p class="text-xs font-bold text-slate-500 mt-2">100% Ingress Traffic</p>
                            </div>
                        `;
                    } else {
                        const prevCount = funnelData[index-1].count;
                        const dropOff = prevCount > 0 ? Math.round(((prevCount - item.count) / prevCount) * 100) : 0;
                        const retention = prevCount > 0 ? Math.round((item.count / prevCount) * 100) : 0;
                        
                        list.innerHTML += `
                            <div class="flex items-start gap-4 p-4 hover:bg-slate-50 rounded-2xl transition-all">
                                <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center text-indigo-600 font-black text-xs">
                                    ${retention}%
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between items-center mb-1">
                                        <p class="text-xs font-bold text-slate-900">${item.label}</p>
                                        <p class="text-sm font-black text-slate-700">${item.count}</p>
                                    </div>
                                    <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-indigo-500" style="width: ${retention}%"></div>
                                    </div>
                                    <p class="text-[9px] font-black ${dropOff > 30 ? 'text-red-500' : 'text-slate-400'} uppercase tracking-widest mt-2">
                                        ${dropOff}% Attrition from previous step
                                    </p>
                                </div>
                            </div>
                        `;
                    }
                });

            } catch (err) {
                console.error(err);
            }
        }
        loadFunnelStats();
    </script>
</body>

</html>