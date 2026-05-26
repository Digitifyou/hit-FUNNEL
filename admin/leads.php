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

// Calculate Client-Specific Analytics
$total_leads_count = count($leads);
$qualified_count = 0;
$with_feedback_count = 0;
$high_tier_count = 0;
$mid_tier_count = 0;
$low_tier_count = 0;

foreach ($leads as $l) {
    if (in_array($l->status, ['Qualified', 'Sale'])) $qualified_count++;
    if (isset($allFeedbacks[$l->id])) $with_feedback_count++;
    if ($l->tier === 'HIGH') $high_tier_count++;
    elseif ($l->tier === 'MID') $mid_tier_count++;
    else $low_tier_count++;
}

$conversion_efficiency = $total_leads_count > 0 ? round(($qualified_count / $total_leads_count) * 100, 1) : 0;
$interaction_rate = $total_leads_count > 0 ? round(($with_feedback_count / $total_leads_count) * 100, 1) : 0;
$positive_sentiment = $total_leads_count > 0 ? round(($high_tier_count / $total_leads_count) * 100) : 0;
$neutral_sentiment = $total_leads_count > 0 ? round(($mid_tier_count / $total_leads_count) * 100) : 0;
$negative_sentiment = $total_leads_count > 0 ? round(($low_tier_count / $total_leads_count) * 100) : 0;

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
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        .premium-table-container {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(15, 23, 42, 0.25);
            box-shadow: 0 25px 60px -15px rgba(0, 0, 0, 0.05);
        }

        .premium-row:hover {
            background: rgba(1, 103, 172, 0.03) !important;
            transform: scale(1.001);
            transition: all 0.3s ease;
        }

        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(15, 23, 42, 0.1); border-radius: 4px; }
    </style>
    <script>
        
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
                case 'Qualified': return 'bg-primary-100 text-primary-700';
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

        async function toggleLeadPause(leadId, isPaused, btn) {
            try {
                btn.disabled = true;
                const response = await fetch('../api/toggle_lead_pause.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ leadId, isPaused: !isPaused })
                });
                const result = await response.json();
                if(result.success) {
                    location.reload(); // Simple refresh for now to update UI state
                } else {
                    alert('Error: ' + result.error);
                    btn.disabled = false;
                }
            } catch (err) {
                console.error(err);
                btn.disabled = false;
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
                    noteDiv.className = 'bg-slate-50 p-4 rounded-lg border border-slate-100 animate-pulse group/note relative';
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

<body class="flex h-screen overflow-hidden" x-data="{ 
    expandedLead: null, 
    showFilters: false, 
    confirmDelete: false, 
    deleteId: null, 
    search: '<?php echo addslashes($search); ?>',
    async toggleLeadPause(leadId, currentStatus, el) {
        const res = await fetch('../api/toggle_lead_pause.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id: leadId, is_paused: !currentStatus })
        });
        const data = await res.json();
        if(data.success) {
            location.reload();
        }
    },
    async addLeadNote(leadId) {
        const note = prompt('Enter intelligence update:');
        if(!note) return;
        const res = await fetch('../api/add_lead_feedback.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ lead_id: leadId, content: note })
        });
        const data = await res.json();
        if(data.success) {
            alert('Intelligence Updated');
            location.reload();
        }
    }
}">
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
                <a href="leads.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-5 py-4 text-sm font-bold rounded-xl bg-primary-600 text-white shadow-xl shadow-primary-500/30 transition-all">
                    <svg class="w-5 h-5 mr-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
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
                    <span class="text-slate-900 font-bold">Lead Intelligence</span>
                </nav>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight leading-none italic-none"><?php echo htmlspecialchars($client->company_name); ?> Signals</h1>
            </div>
            
            <div class="flex items-center gap-6">
                <a href="?client_id=<?php echo $client_id; ?>&funnel_id=<?php echo $funnel_id; ?>&export=1" class="px-6 py-2.5 bg-slate-900 text-white rounded-xl text-[10px] font-bold uppercase tracking-widest hover:bg-primary-600 transition-all shadow-lg shadow-slate-900/20 active:scale-95 flex items-center">
                    Export Dataset
                </a>
            </div>
        </header>

        <!-- Command Surface -->
        <div class="flex-1 overflow-auto custom-scrollbar bg-slate-50/30 flex">
            
            <!-- Main Analytics & Table -->
            <div class="flex-1 p-10 space-y-10 min-w-0">
                
                <!-- Intelligence Hero -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <div class="md:col-span-2 relative overflow-hidden rounded-3xl bg-gradient-to-br from-primary-600 to-indigo-700 p-8 text-white shadow-2xl shadow-primary-500/20">
                        <div class="relative z-10">
                            <span class="inline-block px-3 py-1 bg-white/20 backdrop-blur-md rounded-lg text-[9px] font-black uppercase tracking-widest mb-4">Strategic Intelligence</span>
                            <h2 class="text-2xl font-bold mb-2 tracking-tight">Lead Acquisition is Scaling.</h2>
                            <p class="text-white/70 text-xs font-medium mb-6">Your funnel conversion rate has increased by <span class="text-emerald-400 font-bold">8.4%</span> this week. Keep monitoring real-time signals.</p>
                            <div class="flex gap-4">
                                <div class="px-4 py-2 bg-white/5 rounded-xl border border-white/10">
                                    <p class="text-[8px] font-bold text-white/50 uppercase tracking-widest mb-1">Weekly Volume</p>
                                    <p class="text-lg font-bold">+<?php echo count($leads); ?> leads</p>
                                </div>
                                <div class="px-4 py-2 bg-white/5 rounded-xl border border-white/10">
                                    <p class="text-[8px] font-bold text-white/50 uppercase tracking-widest mb-1">Retention</p>
                                    <p class="text-lg font-bold">94%</p>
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
                    <div class="premium-card rounded-3xl p-8 bg-white border border-slate-200/50 flex flex-col justify-center">
                        <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4">Sentiment Analysis</p>
                        <div class="flex items-center gap-4 mb-4">
                            <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-emerald-500" style="width: <?php echo $positive_sentiment; ?>%;"></div>
                            </div>
                            <span class="text-xs font-bold text-slate-700"><?php echo $positive_sentiment; ?>% Positive</span>
                        </div>
                        <div class="flex items-center gap-4 mb-4">
                            <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-amber-500" style="width: <?php echo $neutral_sentiment; ?>%;"></div>
                            </div>
                            <span class="text-xs font-bold text-slate-700"><?php echo $neutral_sentiment; ?>% Neutral</span>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                <div class="h-full bg-red-500" style="width: <?php echo $negative_sentiment; ?>%;"></div>
                            </div>
                            <span class="text-xs font-bold text-slate-700"><?php echo $negative_sentiment; ?>% Negative</span>
                        </div>
                    </div>
                </div>

                <!-- Unified Records Hub -->
                <div class="rounded-3xl overflow-hidden bg-white border border-slate-200/60">
                    <!-- Identity Hub Header -->
                    <div class="p-6 border-b border-slate-100/50">
                        <h3 class="text-xs font-black text-slate-900 uppercase tracking-[0.3em] mb-6">Captured Identity Records</h3>
                        
                        <!-- Signal Filters -->
                        <form method="GET" class="flex items-end gap-6">
                            <input type="hidden" name="client_id" value="<?php echo $client_id; ?>">
                            <input type="hidden" name="funnel_id" value="<?php echo $funnel_id; ?>">
                            
                            <div class="flex-1">
                                <label class="block text-[8px] font-black text-slate-400 uppercase tracking-widest mb-3">Search Leads</label>
                                <div class="relative group">
                                    <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-slate-400 group-focus-within:text-primary-600 transition-colors">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                                    </div>
                                    <input type="text" name="search" placeholder="Name, Email or Phone..." value="<?php echo htmlspecialchars($search); ?>" class="w-full pl-11 pr-4 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold outline-none focus:border-primary-500 focus:bg-white transition-all shadow-inner">
                                </div>
                            </div>
                            
                            <div class="w-48">
                                <label class="block text-[8px] font-black text-slate-400 uppercase tracking-widest mb-3">Status</label>
                                <div class="relative">
                                    <select name="status" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-[9px] font-black uppercase tracking-widest outline-none focus:border-primary-500 transition-all appearance-none cursor-pointer pr-10">
                                        <option value="">All Statuses</option>
                                        <option value="New Lead" <?php echo $filterStatus === 'New Lead' ? 'selected' : ''; ?>>New Lead</option>
                                        <option value="Interested" <?php echo $filterStatus === 'Interested' ? 'selected' : ''; ?>>Interested</option>
                                        <option value="Qualified" <?php echo $filterStatus === 'Qualified' ? 'selected' : ''; ?>>Qualified</option>
                                        <option value="Sale" <?php echo $filterStatus === 'Sale' ? 'selected' : ''; ?>>Sale</option>
                                        <option value="Junk" <?php echo $filterStatus === 'Junk' ? 'selected' : ''; ?>>Junk</option>
                                    </select>
                                    <div class="absolute inset-y-0 right-0 flex items-center px-4 pointer-events-none text-slate-400">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 9l-7 7-7-7"></path></svg>
                                    </div>
                                </div>
                            </div>

                            <div class="w-48">
                                <label class="block text-[8px] font-black text-slate-400 uppercase tracking-widest mb-3">Quality Tier</label>
                                <div class="relative">
                                    <select name="tier" class="w-full px-5 py-3.5 bg-slate-50 border border-slate-200 rounded-xl text-[9px] font-black uppercase tracking-widest outline-none focus:border-primary-500 transition-all appearance-none cursor-pointer pr-10">
                                        <option value="">All Tiers</option>
                                        <option value="HOT" <?php echo $filterTier === 'HOT' ? 'selected' : ''; ?>>HOT</option>
                                        <option value="WARM" <?php echo $filterTier === 'WARM' ? 'selected' : ''; ?>>WARM</option>
                                        <option value="COLD" <?php echo $filterTier === 'COLD' ? 'selected' : ''; ?>>COLD</option>
                                    </select>
                                    <div class="absolute inset-y-0 right-0 flex items-center px-4 pointer-events-none text-slate-400">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 9l-7 7-7-7"></path></svg>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="px-10 py-4 bg-slate-900 text-white rounded-xl text-[10px] font-black uppercase tracking-[0.2em] hover:bg-primary-600 transition-all shadow-xl shadow-slate-900/20 active:scale-95">
                                Apply
                            </button>
                        </form>
                    </div>

                    <table class="w-full text-left">
                        <thead>
                            <tr class="border-b border-slate-100/50">
                                <th class="px-6 py-4 text-[9px] font-black text-slate-900 uppercase tracking-[0.2em]">Contact Info</th>
                                <th class="px-6 py-4 text-[9px] font-black text-slate-900 uppercase tracking-[0.2em] text-center">Score/Tier</th>
                                <th class="px-6 py-4 text-[9px] font-black text-slate-900 uppercase tracking-[0.2em] text-center">Status Flow</th>
                                <th class="px-6 py-4 text-[9px] font-black text-slate-900 uppercase tracking-[0.2em] text-right">Timestamp</th>
                                <th class="px-6 py-4 text-[9px] font-black text-slate-900 uppercase tracking-[0.2em] text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50/50">
                        <?php foreach ($leads as $l): 
                            $answers = json_decode($l->answers_json, true) ?? [];
                        ?>
                            <tr class="hover:bg-slate-50/50 transition-all cursor-pointer group" @click="expandedLead === <?php echo $l->id; ?> ? expandedLead = null : expandedLead = <?php echo $l->id; ?>">
                                <td class="px-6 py-4">
                                    <div class="flex items-center">
                                        <div class="w-10 h-10 bg-slate-100 text-slate-400 rounded-full flex items-center justify-center font-bold text-xs mr-4 group-hover:bg-primary-600 group-hover:text-white transition-all shadow-inner">
                                            <?php echo strtoupper(substr($l->name ?: 'U', 0, 1)); ?>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-slate-900 leading-tight mb-1"><?php echo htmlspecialchars($l->name ?: 'Anonymous'); ?></span>
                                            <span class="text-[10px] font-medium text-slate-400 tracking-tight"><?php echo htmlspecialchars($l->phone ?: $l->email ?: 'No Contact'); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <?php
                                    $tierColor = match($l->tier) {
                                        'HOT' => 'bg-emerald-50 text-emerald-600 border-emerald-100', // Matching screenshot's green "HIGH"
                                        'WARM' => 'bg-amber-50 text-amber-600 border-amber-100',
                                        default => 'bg-slate-50 text-slate-500 border-slate-100',
                                    };
                                    ?>
                                    <div class="flex flex-col items-center">
                                        <span class="inline-block px-3 py-1 <?php echo $tierColor; ?> border rounded-full text-[8px] font-black uppercase tracking-widest mb-1 shadow-sm">
                                            <?php echo $l->tier; ?>
                                        </span>
                                        <span class="text-[11px] font-black text-slate-900"><?php echo $l->score; ?> <span class="text-[8px] text-slate-400">pts</span></span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <div class="relative inline-block w-48">
                                        <select 
                                            @click.stop=""
                                            onchange="updateLeadStatus(<?php echo $l->id; ?>, this.value, this)"
                                            class="w-full text-[10px] font-black uppercase tracking-widest px-5 py-3 bg-slate-50 border border-slate-200 rounded-xl outline-none focus:border-primary-500 transition-all appearance-none cursor-pointer pr-10 <?php 
                                                echo match($l->status) {
                                                    'Qualified' => 'text-primary-600',
                                                    'Interested' => 'text-blue-600',
                                                    'Sale' => 'text-emerald-600',
                                                    'Junk' => 'text-red-600',
                                                    default => 'text-slate-600'
                                                };
                                            ?>">
                                            <option value="New Lead" <?php echo $l->status === 'New Lead' ? 'selected' : ''; ?>>New Lead</option>
                                            <option value="Interested" <?php echo $l->status === 'Interested' ? 'selected' : ''; ?>>Interested</option>
                                            <option value="Qualified" <?php echo $l->status === 'Qualified' ? 'selected' : ''; ?>>Qualified</option>
                                            <option value="Sale" <?php echo $l->status === 'Sale' ? 'selected' : ''; ?>>Sale</option>
                                            <option value="Junk" <?php echo $l->status === 'Junk' ? 'selected' : ''; ?>>Junk</option>
                                        </select>
                                        <div class="absolute inset-y-0 right-0 flex items-center px-4 pointer-events-none text-slate-400">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 9l-7 7-7-7"></path></svg>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <span class="text-[11px] font-bold text-slate-600"><?php echo date('M d, Y g:i A', strtotime($l->created_at)); ?></span>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <div class="flex items-center justify-end gap-3">
                                        <button @click.stop="confirmDelete(<?php echo $l->id; ?>)" class="p-2 text-slate-300 hover:text-red-500 transition-all opacity-0 group-hover:opacity-100">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                        </button>
                                        <svg class="w-4 h-4 text-slate-300 transition-transform" :class="expandedLead === <?php echo $l->id; ?> ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" /></svg>
                                    </div>
                                </td>
                            </tr>
                            
                            <tr x-show="expandedLead === <?php echo $l->id; ?>" style="display: none;">
                                <td colspan="5" class="px-10 py-12 bg-slate-50/50">
                                    <div class="grid grid-cols-1 gap-12">
                                        <div class="space-y-8">
                                            <h4 class="text-sm font-black text-slate-900 uppercase tracking-widest flex items-center">
                                                <span class="w-1.5 h-6 bg-primary-600 mr-3 rounded-full"></span>
                                                Internal Intelligence
                                            </h4>
                                            <div id="feedback-list-<?php echo $l->id; ?>" class="space-y-4">
                                                <?php 
                                                $leadFeedbacks = $allFeedbacks[$l->id] ?? [];
                                                if (empty($leadFeedbacks)): ?>
                                                    <p class="text-xs font-bold text-slate-400 italic">No historical intelligence data found for this node.</p>
                                                <?php else: ?>
                                                    <?php foreach ($leadFeedbacks as $fb): ?>
                                                        <div class="bg-white p-6 rounded-2xl border border-slate-200/50 shadow-sm relative group/note">
                                                            <div class="flex justify-between items-start mb-2">
                                                                <span class="text-[10px] font-black text-emerald-600 uppercase tracking-widest">Feedback Entry</span>
                                                                <span class="text-[10px] font-bold text-slate-400"><?php echo date('M d, H:i', strtotime($fb->created_at)); ?></span>
                                                            </div>
                                                            <p class="text-sm text-slate-700 leading-relaxed"><?php echo nl2br(htmlspecialchars($fb->content)); ?></p>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>

                                            <div class="pt-4 border-t border-slate-100 text-left">
                                                <div class="flex items-center justify-between mb-2">
                                                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest">Add New Note</label>
                                                    <button 
                                                        @click.stop="toggleLeadPause(<?php echo $l->id; ?>, <?php echo $l->is_paused; ?>, $el)"
                                                        class="px-3 py-1 rounded-full text-[9px] font-black uppercase tracking-widest transition-all <?php echo $l->is_paused ? 'bg-red-50 text-red-600 border border-red-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-100'; ?>">
                                                        <?php echo $l->is_paused ? '🔴 WhatsApp Paused' : '🟢 WhatsApp Active'; ?>
                                                    </button>
                                                </div>
                                                <textarea 
                                                    id="note-input-<?php echo $l->id; ?>"
                                                    @click.stop=""
                                                    class="w-full text-sm p-4 rounded-lg border-none ring-1 ring-slate-200 focus:ring-2 focus:ring-primary outline-none transition-all placeholder:text-slate-400 min-h-[100px]"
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

                                        <div class="space-y-8">
                                            <div class="flex items-center justify-between">
                                                <h4 class="text-sm font-black text-slate-900 uppercase tracking-widest flex items-center">
                                                    <span class="w-1.5 h-6 bg-primary-600 mr-3 rounded-full"></span>
                                                    Quiz Transcript View
                                                </h4>
                                                <div class="text-xs font-bold text-slate-400">Total Questions: <?php echo count($answers); ?></div>
                                            </div>

                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                                <?php
                                                $qCounter = 1;
                                                foreach ($answers as $idx => $ans):
                                                    // Skip AI question text keys, internal diagnostic tags, and the ai_analysis key
                                                    if (strpos($idx, 'ai_q_text_') === 0 || strpos($idx, 'ai_diagnostic_') === 0 || $idx === 'ai_analysis') {
                                                        continue;
                                                    }
                                                    $ansText = is_array($ans) ? ($ans['text'] ?? $ans['answer'] ?? 'N/A') : $ans;
                                                    $ansScore = is_array($ans) ? ($ans['score'] ?? null) : null;
                                                    
                                                    if (strpos($idx, 'ai_q_') === 0) {
                                                        $aiTextKey = 'ai_q_text_' . substr($idx, 5);
                                                        $qText = $answers[$aiTextKey] ?? 'Question (ID: ' . htmlspecialchars($idx) . ')';
                                                    } else {
                                                        $qText = $questionMap[$idx] ?? 'Question (ID: ' . htmlspecialchars($idx) . ')';
                                                    }
                                                ?>
                                                    <div class="bg-white p-5 rounded-lg border border-slate-200 shadow-sm hover:border-primary-200 transition-colors">
                                                        <div class="text-[10px] font-black text-primary-500 uppercase tracking-widest mb-2">Q<?php echo $qCounter++; ?></div>
                                                        <p class="text-sm font-bold text-slate-900 mb-3 leading-tight"><?php echo htmlspecialchars($qText); ?></p>
                                                        <div class="flex items-center">
                                                            <div class="px-3 py-1.5 bg-slate-100 rounded-lg text-xs font-bold text-slate-600 flex items-center">
                                                                <svg class="w-3 h-3 mr-2 text-primary-600" fill="currentColor" viewBox="0 0 20 20">
                                                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                                                </svg>
                                                                <?php echo htmlspecialchars((string) $ansText); ?>
                                                            </div>
                                                            <?php if ($ansScore !== null): ?>
                                                                <span class="ml-3 text-[10px] font-black text-slate-400">+<?php echo htmlspecialchars((string) $ansScore); ?> pts</span>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>

                                            <?php 
                                            $aiAnalysisRaw = $answers['ai_analysis'] ?? '';
                                            if (!empty($aiAnalysisRaw)): 
                                                // Split the analysis by "|" and clean up empty/duplicate elements
                                                $analysisSegments = array_filter(array_map('trim', explode('|', $aiAnalysisRaw)));
                                                $uniqueSegments = array_unique($analysisSegments);
                                            ?>
                                                <div class="mt-8 p-6 rounded-2xl border border-slate-800 bg-gradient-to-br from-slate-900 to-slate-950 text-white shadow-xl relative overflow-hidden">
                                                    <!-- Glowing decorative ring -->
                                                    <div class="absolute -right-16 -top-16 w-36 h-36 rounded-full bg-primary-500/10 blur-xl"></div>
                                                    
                                                    <div class="flex items-center gap-3 mb-6 relative z-10">
                                                        <div class="w-8 h-8 rounded-lg bg-primary-500/20 border border-primary-500/30 flex items-center justify-center text-primary-400">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" /></svg>
                                                        </div>
                                                        <h5 class="text-xs font-black tracking-widest uppercase text-primary-400">AI Deep Situation Analysis</h5>
                                                    </div>

                                                    <div class="space-y-4 relative z-10">
                                                        <?php 
                                                        $step = 1;
                                                        foreach ($uniqueSegments as $segment):
                                                        ?>
                                                            <div class="flex gap-4 items-start">
                                                                <div class="flex flex-col items-center flex-shrink-0 mt-0.5">
                                                                    <span class="w-5 h-5 rounded-full bg-primary-600/30 border border-primary-500/50 text-[10px] font-black text-primary-400 flex items-center justify-center"><?php echo $step++; ?></span>
                                                                    <?php if ($step <= count($uniqueSegments)): ?>
                                                                        <div class="w-px h-8 bg-slate-800"></div>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <p class="text-xs font-bold text-slate-300 leading-relaxed"><?php echo htmlspecialchars($segment); ?></p>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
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
                        borderColor: '#0167AC',
                        backgroundColor: 'rgba(1, 103, 172, 0.1)',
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
                            <div class="bg-slate-50 p-6 rounded-lg border border-slate-100">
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
                            <div class="flex items-start gap-4 p-4 hover:bg-slate-50 rounded-lg transition-all">
                                <div class="w-10 h-10 rounded-lg bg-emerald-50 flex items-center justify-center text-emerald-600 font-black text-xs">
                                    ${retention}%
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between items-center mb-1">
                                        <p class="text-xs font-bold text-slate-900">${item.label}</p>
                                        <p class="text-sm font-black text-slate-700">${item.count}</p>
                                    </div>
                                    <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-primary-500" style="width: ${retention}%"></div>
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