<?php
require_once 'auth.php';
require_once '../api/db.php';

$client_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$funnel_id = isset($_GET['funnel_id']) ? intval($_GET['funnel_id']) : 0;

// Fetch Client Data early for auth check
$stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

if (!$client) {
    die("Client not found");
}

// Ensure the funnel belongs to the client
if ($funnel_id > 0) {
    $fStmt = $pdo->prepare("SELECT * FROM funnels WHERE id = ? AND client_id = ?");
    $fStmt->execute([$funnel_id, $client_id]);
    $funnel = $fStmt->fetch();
    if (!$funnel) die("Funnel not found or access denied.");
}
// [REMOVED] Automatic redirect to first funnel. We now allow global settings view without a funnel context.

// SECURITY: Allow Super Admin OR allow Client IF specifically enabled
if (!isset($_SESSION['role'])) {
    checkAuth();
}

if ($_SESSION['role'] === 'client') {
    if ($_SESSION['client_id'] != $client_id || !$client->allow_designer) {
        header("Location: leads.php?client_id=" . $_SESSION['client_id']);
        exit;
    }
} else {
    checkAuth(true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_client') {
    $allow_designer = isset($_POST['allow_designer']) ? 1 : 0;
    
    // Check if admin is updating the password
    if ($_SESSION['role'] === 'admin' && !empty($_POST['client_password_plain'])) {
        $new_plain = $_POST['client_password_plain'];
        $new_hash = password_hash($new_plain, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("UPDATE clients SET company_name=?, whatsapp_number=?, brand_color=?, logo_url=?, landing_banner_url=?, meta_pixel_id=?, meta_capi_token=?, webhook_url=?, welcome_text=?, module_type=?, allow_designer=?, notification_email=?, client_password_plain=?, client_password_hash=?, offer_banner_text=?, offer_headline=?, offer_pitch=?, offer_benefit_1=?, offer_benefit_2=?, offer_benefit_3=?, offer_guarantee_text=? WHERE id=?");
        $stmt->execute([
            $_POST['company_name'] ?? '',
            $_POST['whatsapp_number'] ?? '',
            $_POST['brand_color'] ?? '#0167AC',
            $_POST['logo_url'] ?? '',
            $_POST['landing_banner_url'] ?? '',
            $_POST['meta_pixel_id'] ?? '',
            $_POST['meta_capi_token'] ?? '',
            $_POST['webhook_url'] ?? '',
            $_POST['welcome_text'] ?? '',
            $_POST['module_type'] ?? 'chat',
            $allow_designer,
            $_POST['notification_email'] ?? '',
            $new_plain,
            $new_hash,
            $_POST['offer_banner_text'] ?? '',
            $_POST['offer_headline'] ?? '',
            $_POST['offer_pitch'] ?? '',
            $_POST['offer_benefit_1'] ?? '',
            $_POST['offer_benefit_2'] ?? '',
            $_POST['offer_benefit_3'] ?? '',
            $_POST['offer_guarantee_text'] ?? '',
            $client_id
        ]);
    } else {
        $stmt = $pdo->prepare("UPDATE clients SET company_name=?, whatsapp_number=?, brand_color=?, logo_url=?, landing_banner_url=?, meta_pixel_id=?, meta_capi_token=?, webhook_url=?, welcome_text=?, module_type=?, allow_designer=?, notification_email=?, offer_banner_text=?, offer_headline=?, offer_pitch=?, offer_benefit_1=?, offer_benefit_2=?, offer_benefit_3=?, offer_guarantee_text=? WHERE id=?");
        $stmt->execute([
            $_POST['company_name'] ?? '',
            $_POST['whatsapp_number'] ?? '',
            $_POST['brand_color'] ?? '#0167AC',
            $_POST['logo_url'] ?? '',
            $_POST['landing_banner_url'] ?? '',
            $_POST['meta_pixel_id'] ?? '',
            $_POST['meta_capi_token'] ?? '',
            $_POST['webhook_url'] ?? '',
            $_POST['welcome_text'] ?? '',
            $_POST['module_type'] ?? 'chat',
            $allow_designer,
            $_POST['notification_email'] ?? '',
            $_POST['offer_banner_text'] ?? '',
            $_POST['offer_headline'] ?? '',
            $_POST['offer_pitch'] ?? '',
            $_POST['offer_benefit_1'] ?? '',
            $_POST['offer_benefit_2'] ?? '',
            $_POST['offer_benefit_3'] ?? '',
            $_POST['offer_guarantee_text'] ?? '',
            $client_id
        ]);
    }
    
    $msg = "Configuration saved successfully.";
    header("Location: client.php?id=$client_id&funnel_id=$funnel_id&success=1");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_client_ai') {
    $ai_enabled = isset($_POST['ai_enabled']) ? intval($_POST['ai_enabled']) : 0;
    
    $stmt = $pdo->prepare("UPDATE clients SET ai_context=?, ai_enabled=?, ai_quiz_goal=?, ai_backend_product=? WHERE id=?");
    $stmt->execute([
        $_POST['ai_context'] ?? '',
        $ai_enabled,
        $_POST['ai_quiz_goal'] ?? '',
        $_POST['ai_backend_product'] ?? '',
        $client_id
    ]);
    
    $msg = "AI Configuration synchronized successfully.";
    header("Location: client.php?id=$client_id&funnel_id=$funnel_id&success=1");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_question') {
    $options = '[{"text": "Option 1", "score": 5}, {"text": "Option 2", "score": 1}]';
    $stmt = $pdo->prepare("INSERT INTO questions (client_id, funnel_id, question_text, options_json, order_index) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$client_id, $funnel_id, $_POST['question_text'] ?? 'New Option Card', $options, $_POST['order_index'] ?? 0]);
    $msg = "Node added to workflow tree.";
    header("Location: client.php?id=$client_id&funnel_id=$funnel_id&success=1");
    exit;
}

if (isset($_GET['delete_q'])) {
    // SOFT DELETE: Update is_deleted instead of DELETE
    $stmt = $pdo->prepare("UPDATE questions SET is_deleted = 1 WHERE id=? AND client_id=?");
    $stmt->execute([intval($_GET['delete_q']), $client_id]);
    header("Location: client.php?id=$client_id&funnel_id=$funnel_id");
    exit;
}

// Refresh client data after potential updates
$stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();

$qStmt = $pdo->prepare("SELECT * FROM questions WHERE client_id = ? AND funnel_id = ? AND is_deleted = 0 ORDER BY order_index ASC");
$qStmt->execute([$client_id, $funnel_id]);
$questions = $qStmt->fetchAll();

$showToast = isset($msg);
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">

<head>
    <meta charset="UTF-8">
    <title>Tenant Core | <?php echo htmlspecialchars($client->company_name); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap');
        
        body {
            font-family: 'Outfit', sans-serif;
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

        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(15, 23, 42, 0.1); border-radius: 4px; }
        
        [x-cloak] { display: none !important; }
    </style>
</head>

<body class="flex h-screen overflow-hidden" x-data="{ 
    tab: '<?php echo $funnel_id > 0 ? 'builder' : 'settings'; ?>', 
    showToast: <?php echo isset($_GET['success']) ? 'true' : 'false'; ?>,
    editingQuestion: null,
    editPayload: { id: null, question_text: '', question_type: 'choice', options_json: [] },
    openEditor(q) {
        this.editingQuestion = q;
        this.editPayload = { 
            id: q.id, 
            question_text: q.question_text, 
            question_type: q.question_type || 'choice',
            options_json: JSON.parse(q.options_json || '[]')
        };
    },
    addOption() {
        this.editPayload.options_json.push({ text: 'New Option', score: 1, next_id: '' });
    },
    removeOption(index) {
        this.editPayload.options_json.splice(index, 1);
    },
    async saveQuestion() {
        const res = await fetch('../api/update_question.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(this.editPayload)
        });
        const data = await res.json();
        if(data.success) {
            location.reload();
        } else {
            alert('Save failed: ' + data.error);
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
        <header class="h-20 flex items-center justify-between px-10 bg-white border-b border-slate-100">
            <div class="flex flex-col">
                <nav class="flex items-center text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">
                    <a href="index.php" class="hover:text-primary-600 transition-colors">Fleet</a>
                    <span class="mx-2 opacity-50">/</span>
                    <a href="funnels.php?client_id=<?php echo $client->id; ?>" class="hover:text-primary-600 transition-colors"><?php echo htmlspecialchars($client->company_name); ?></a>
                    <span class="mx-2 opacity-50">/</span>
                    <span class="text-slate-900">Flow Designer</span>
                </nav>
                <h1 class="text-xl font-bold text-slate-900 tracking-tight">Intelligence Architect</h1>
            </div>
                <h1 class="text-xl font-black text-slate-900 tracking-tight">
                    <?php echo $funnel_id > 0 ? 'Flow Designer' : 'Global Settings'; ?>
                </h1>
                <?php if ($funnel_id > 0): ?>
                    <span class="px-3 py-1 bg-primary-50 text-primary-600 rounded-lg text-[10px] font-bold uppercase tracking-widest border border-primary-100 italic tracking-wider">
                        <?php echo htmlspecialchars($funnel->funnel_name); ?>
                    </span>
                <?php endif; ?>
            </div>

            <div class="flex space-x-2 bg-slate-50 p-1 rounded-xl border border-slate-100 shadow-sm">
                <?php if ($funnel_id > 0): ?>
                <button @click="tab = 'builder'"
                    :class="tab === 'builder' ? 'bg-white shadow-sm text-primary-600' : 'text-slate-400 hover:text-slate-600'"
                    class="px-6 py-2 text-[10px] font-bold uppercase tracking-widest rounded-lg transition-all">Quiz Flow</button>
                <?php endif; ?>
                <button @click="tab = 'settings'"
                    :class="tab === 'settings' ? 'bg-white shadow-sm text-primary-600' : 'text-slate-400 hover:text-slate-600'"
                    class="px-6 py-2 text-[10px] font-bold uppercase tracking-widest rounded-lg transition-all">Settings</button>
                <button @click="tab = 'ai'"
                    :class="tab === 'ai' ? 'bg-white shadow-sm text-primary-600' : 'text-slate-400 hover:text-slate-600'"
                    class="px-6 py-2 text-[10px] font-bold uppercase tracking-widest rounded-lg transition-all">AI Intelligence</button>
                <button @click="tab = 'automations'"
                    :class="tab === 'automations' ? 'bg-white shadow-sm text-primary-600' : 'text-slate-400 hover:text-slate-600'"
                    class="px-6 py-2 text-[10px] font-bold uppercase tracking-widest rounded-lg transition-all">Connect</button>
            </div>
        </header>

        <div class="flex-1 overflow-auto p-12 relative custom-scrollbar">

            <!-- Builder Tab -->
            <div x-show="tab === 'builder'" class="max-w-4xl mx-auto pb-40">
                <div class="mb-12 flex justify-between items-end">
                    <div>
                        <h2 class="text-3xl font-bold text-slate-900 tracking-tighter">Experience Journey</h2>
                        <p class="text-sm font-medium text-slate-400 mt-2">Design the conversation flow for <span
                                class="text-primary-600"><?php echo htmlspecialchars($client->company_name); ?></span>.
                        </p>
                    </div>
                    <a href="/?c=<?php echo htmlspecialchars($client->slug); ?>&f=<?php echo htmlspecialchars($funnel->funnel_slug); ?>" target="_blank"
                        class="px-6 py-3 bg-white border border-slate-100 rounded-lg text-[10px] font-bold uppercase tracking-widest text-slate-500 hover:bg-slate-50 transition-all shadow-sm flex items-center">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z">
                            </path>
                        </svg>
                        Simulate Funnel
                    </a>
                </div>

                <div id="sortable-tree" class="space-y-8">
                    <?php foreach ($questions as $index => $q): ?>
                        <div class="relative group sortable-node" data-id="<?php echo $q->id; ?>">
                            <div
                                class="flex items-center justify-between bg-white p-8 rounded-2xl border border-slate-200 shadow-soft hover:shadow-hover hover:border-primary-100 transition-all group overflow-hidden relative">
                                <!-- Drag Handle -->
                                <div
                                    class="absolute left-0 inset-y-0 w-2 bg-slate-100 group-hover:bg-primary-400 transition-colors cursor-grab active:cursor-grabbing">
                                </div>

                                <div class="flex items-center space-x-8 relative z-10 w-full pl-4">
                                    <div
                                        class="flex-shrink-0 w-14 h-14 bg-primary-50 text-primary-600 rounded-[1.25rem] flex items-center justify-center font-bold text-xl order-badge group-hover:bg-primary-600 group-hover:text-white transition-all duration-500 group-hover:scale-110 group-hover:rotate-3">
                                        <?php echo $q->order_index; ?>
                                    </div>
                                    <div class="flex-1 min-w-0">
                                        <p
                                            class="text-[10px] font-bold text-slate-400 uppercase tracking-[0.25em] mb-2 leading-none">
                                            Question Card</p>
                                        <h4 class="text-xl font-bold text-slate-900 truncate leading-tight">
                                            <?php echo htmlspecialchars($q->question_text); ?>
                                        </h4>
                                        <div class="mt-4 flex flex-wrap gap-2 text-[10px] font-bold">
                                            <?php
                                            $opts = json_decode($q->options_json, true) ?? [];
                                            foreach ($opts as $opt):
                                                ?>
                                                <div
                                                    class="flex items-center bg-slate-50 border border-slate-100 px-3 py-1.5 rounded-lg text-slate-500 hover:border-primary-100 hover:bg-white transition-all">
                                                    <span
                                                        class="text-slate-900">"<?php echo htmlspecialchars($opt['text']); ?>"</span>
                                                    <span class="mx-2 text-slate-300">➔</span>
                                                    <span class="uppercase tracking-widest text-[9px]">
                                                        <?php
                                                        if (($opt['next_id'] ?? '') === 'disqualified')
                                                            echo '<span class="text-red-500">Stop</span>';
                                                        elseif (($opt['next_id'] ?? '') === 'results')
                                                            echo '<span class="text-green-600">Results</span>';
                                                        elseif (!empty($opt['next_id']))
                                                            echo 'Node #' . $opt['next_id'];
                                                        else
                                                            echo 'Next';
                                                        ?>
                                                    </span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <div
                                        class="flex items-center space-x-3 opacity-0 group-hover:opacity-100 transition-all translate-x-4 group-hover:translate-x-0">
                                        <button @click="openEditor(<?php echo htmlspecialchars(json_encode($q)); ?>)"
                                            class="px-6 py-4 bg-primary-600 text-white rounded-xl text-[10px] font-bold uppercase tracking-widest shadow-lg shadow-primary-500/20 hover:bg-primary-700 active:scale-95 transition-all">Edit Card</button>
                                        <a href="?id=<?php echo $client->id; ?>&funnel_id=<?php echo $funnel_id; ?>&delete_q=<?php echo $q->id; ?>"
                                            onclick="return confirm('Destroy dialogue node?')"
                                            class="p-4 bg-slate-50 text-slate-300 hover:text-red-500 hover:bg-red-50 rounded-xl transition-all border border-transparent hover:border-red-100">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                </path>
                                            </svg>
                                        </a>
                                    </div>
                                </div>
                            </div>
                            <!-- Visual Connector Line -->
                            <div class="absolute left-[52px] -bottom-8 w-1 bg-slate-100 group-last:hidden h-8 z-0"></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Add New Dialogue Block -->
                <div class="mt-16 group">
                    <form method="POST"
                        class="relative bg-white/50 p-12 rounded-3xl border-3 border-dashed border-slate-200 hover:border-primary-400 hover:bg-white transition-all flex flex-col items-center justify-center text-center cursor-pointer overflow-hidden shadow-inner">
                        <input type="hidden" name="action" value="add_question">
                        <input type="hidden" name="order_index" value="<?php echo count($questions) + 1; ?>"
                            id="new_order_index">

                        <div
                            class="w-20 h-20 bg-slate-100 rounded-2xl flex items-center justify-center text-slate-300 group-hover:bg-primary-600 group-hover:text-white transition-all shadow-lg group-hover:rotate-12 duration-500">
                            <svg class="w-10 h-10 stroke-[3]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path>
                            </svg>
                        </div>
                        <h4 class="mt-6 text-2xl font-bold text-slate-900 tracking-tight">Add New Question</h4>
                        <p class="text-[10px] font-bold text-slate-400 mt-2 uppercase tracking-widest leading-none">Expand your quiz journey</p>

                         <div
                            class="mt-10 w-full max-xl opacity-0 scale-95 group-hover:opacity-100 group-hover:scale-100 transition-all duration-500">
                            <input type="text" name="question_text" placeholder="Type your question here..."
                                class="w-full px-8 py-6 bg-white border border-slate-100 rounded-2xl focus:border-primary-600 focus:ring-4 focus:ring-primary-500/10 outline-none text-base font-bold shadow-sm"
                                required>
                            <button type="submit"
                                class="mt-6 px-12 py-5 bg-primary-600 text-white rounded-2xl text-[10px] font-bold uppercase tracking-[0.2em] shadow-lg shadow-primary-500/30 hover:bg-primary-700 active:scale-95 transition-all w-full">Add to Flow</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Settings Tab -->
            <div x-show="tab === 'settings'" class="max-w-4xl mx-auto pb-40">
                <div class="mb-12">
                    <h2 class="text-3xl font-bold text-slate-900 tracking-tighter">General Settings</h2>
                    <p class="text-sm font-medium text-slate-400 mt-2">Manage the core identity and logic of your funnel.
                    </p>
                </div>

                <form method="POST" class="space-y-12">
                    <input type="hidden" name="action" value="update_client">

                    <div class="bg-white rounded-3xl border border-slate-200 shadow-soft overflow-hidden">
                        <div
                            class="px-12 py-10 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 class="text-2xl font-bold text-slate-900 tracking-tighter">Branding</h3>
                                <p class="text-[10px] font-bold text-primary-600 uppercase tracking-widest mt-1">Logo & Style</p>
                            </div>
                        </div>
                        <div class="p-12 space-y-10">
                            <div class="grid grid-cols-2 gap-10">
                                <div>
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Company
                                        Name</label>
                                    <input type="text" name="company_name"
                                        value="<?php echo htmlspecialchars($client->company_name); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner">
                                </div>
                                <div>
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">WhatsApp
                                        Routing (Admin Number)</label>
                                    <input type="text" name="whatsapp_number"
                                        value="<?php echo htmlspecialchars($client->whatsapp_number); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner"
                                        placeholder="E.g. 919876543210">
                                </div>
                                <div class="col-span-2">
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Notification Alert Email</label>
                                    <input type="email" name="notification_email"
                                        value="<?php echo htmlspecialchars($client->notification_email ?? ''); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner"
                                        placeholder="leads@youragency.com">
                                    <p class="mt-2 text-[10px] text-slate-400 font-bold italic">This address will receive the 🔥 Real-time Lead Alerts.</p>
                                </div>
                            </div>
                            <div>
                                <label
                                    class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 block">Greeting
                                    Message</label>
                                <textarea name="welcome_text" rows="3"
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-6 py-4 text-sm font-bold text-slate-900 focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all outline-none placeholder:text-slate-300"
                                    placeholder="The first thing your users will see..."><?php echo htmlspecialchars($client->welcome_text ?? ''); ?></textarea>
                                <p class="mt-2 text-[10px] text-slate-400 font-bold italic">Tip: Use line breaks for
                                    multiple message bubbles.</p>
                            </div>
                            <!-- Experience Module Selector -->
                            <div>
                                <label
                                    class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4 block">Experience
                                    Module</label>
                                <div class="grid grid-cols-2 gap-4">
                                    <label class="relative cursor-pointer group">
                                        <input type="radio" name="module_type" value="chat" class="peer sr-only" <?php echo ($client->module_type ?? 'chat') === 'chat' ? 'checked' : ''; ?>>
                                        <div
                                            class="p-6 bg-slate-50 border-2 border-slate-100 rounded-2xl peer-checked:border-primary-600 peer-checked:bg-white transition-all group-hover:bg-white group-hover:border-slate-200 shadow-sm">
                                            <div class="flex items-center space-x-4 mb-3">
                                                <div
                                                    class="h-10 w-10 rounded-xl bg-primary-50 flex items-center justify-center text-primary-600">
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                                        stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                                                    </svg>
                                                </div>
                                                <span class="font-black text-slate-900 tracking-tight">Intelligence
                                                    Chat</span>
                                            </div>
                                            <p class="text-[10px] text-slate-400 font-bold leading-relaxed">Interactive
                                                conversational AI interface with message bubbles.</p>
                                        </div>
                                    </label>

                                    <label class="relative cursor-pointer group">
                                        <input type="radio" name="module_type" value="quiz" class="peer sr-only" <?php echo ($client->module_type ?? 'chat') === 'quiz' ? 'checked' : ''; ?>>
                                        <div
                                            class="p-6 bg-slate-50 border-2 border-slate-100 rounded-2xl peer-checked:border-primary-600 peer-checked:bg-white transition-all group-hover:bg-white group-hover:border-slate-200 shadow-sm">
                                            <div class="flex items-center space-x-4 mb-3">
                                                <div
                                                    class="h-10 w-10 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600">
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24"
                                                        stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                    </svg>
                                                </div>
                                                <span class="font-black text-slate-900 tracking-tight">Step-by-Step
                                                    Quiz</span>
                                            </div>
                                            <p class="text-[10px] text-slate-400 font-bold leading-relaxed">Classic
                                                full-screen slide layout with vertical choices.</p>
                                        </div>
                                    </label>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-10">
                                <div>
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Avatar/Logo URL</label>
                                    <input type="url" name="logo_url"
                                        value="<?php echo htmlspecialchars($client->logo_url ?? ''); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner"
                                        placeholder="https://cdn.example.com/logo.png">
                                </div>
                                <div>
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Landing Hero Banner Image URL</label>
                                    <input type="url" name="landing_banner_url"
                                        value="<?php echo htmlspecialchars($client->landing_banner_url ?? ''); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner"
                                        placeholder="https://images.unsplash.com/photo-15423...">
                                </div>
                            </div>
                            <!-- Designer Access Permission & Credentials (Only Admin should see/edit this) -->
                            <?php if ($_SESSION['role'] === 'admin'): ?>
                            <div class="pt-6 border-t border-slate-100">
                                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4 block">Designer Permissions</label>
                                <div class="flex items-center gap-4 p-6 bg-slate-50 rounded-2xl border border-slate-100 mb-6">
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" name="allow_designer" value="1" class="sr-only peer" <?php echo ($client->allow_designer == 1) ? 'checked' : ''; ?>>
                                        <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-primary-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary-600"></div>
                                        <span class="ml-4 text-sm font-bold text-slate-700">Allow client to access this Flow Designer page</span>
                                    </label>
                                </div>
                                
                                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4 block">Client Credentials (Admin View Only)</label>
                                <div class="grid grid-cols-2 gap-4 p-6 bg-slate-50 rounded-2xl border border-slate-100">
                                    <div>
                                        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-widest mb-2">Username</label>
                                        <input type="text" readonly value="<?php echo htmlspecialchars($client->client_username ?? ''); ?>" class="w-full px-4 py-3 bg-white border border-slate-200 rounded-lg outline-none font-mono text-slate-500">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-black text-slate-500 uppercase tracking-widest mb-2">Original or New Password</label>
                                        <div class="relative">
                                            <input type="text" name="client_password_plain" placeholder="<?php echo htmlspecialchars($client->client_password_plain ?? 'Set new password...'); ?>" class="w-full px-4 py-3 bg-white border border-slate-200 rounded-lg outline-none font-mono text-slate-700">
                                        </div>
                                        <p class="text-[10px] text-slate-400 mt-2">Enter a value to reset their password.</p>
                                    </div>
                                </div>
                            </div>
                            <?php else: ?>
                                <input type="hidden" name="allow_designer" value="<?php echo $client->allow_designer; ?>">
                            <?php endif; ?>
                            <div>
                                <label
                                    class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Brand
                                    Accent Tone</label>
                                <div
                                    class="flex items-center space-x-6 p-4 bg-slate-50 rounded-xl border border-slate-200">
                                    <input type="color" name="brand_color"
                                        value="<?php echo htmlspecialchars($client->brand_color); ?>"
                                        class="h-16 w-24 rounded-lg border-4 border-white cursor-pointer shadow-soft p-1 transition-transform hover:scale-105">
                                    <p class="text-xs font-bold text-slate-500">This tone will define the entire
                                        user-facing interface for <span
                                            class="text-slate-900 font-black"><?php echo htmlspecialchars($client->company_name); ?></span>.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-3xl border border-slate-200 shadow-soft overflow-hidden mb-12">
                        <div class="px-12 py-10 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 class="text-2xl font-bold text-slate-900 tracking-tighter">Lead Offer Engine</h3>
                                <p class="text-[10px] font-bold text-primary-600 uppercase tracking-widest mt-1">High-Trust Lead Capture Incentives</p>
                            </div>
                        </div>
                        <div class="p-12 space-y-10">
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Top Hook Banner (Sticky)</label>
                                <input type="text" name="offer_banner_text" value="<?php echo htmlspecialchars($client->offer_banner_text ?? ''); ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner text-sm" placeholder="🎁 Limited Time: Complete the assessment to unlock a Free Strategy Roadmap">
                            </div>
                            <div class="grid grid-cols-2 gap-10">
                                <div>
                                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Offer Headline</label>
                                    <input type="text" name="offer_headline" value="<?php echo htmlspecialchars($client->offer_headline ?? 'Try 2 Days Risk-Free'); ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-black text-lg shadow-inner">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">100% Guarantee Text</label>
                                    <input type="text" name="offer_guarantee_text" value="<?php echo htmlspecialchars($client->offer_guarantee_text ?? '100% Money Back Guarantee'); ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-bold shadow-inner text-sm" placeholder="100% Money Back Guarantee">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Offer Pitch / Subheadline</label>
                                <textarea name="offer_pitch" rows="2" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-6 py-4 text-sm font-bold text-slate-900 focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all outline-none"><?php echo htmlspecialchars($client->offer_pitch ?? ''); ?></textarea>
                            </div>
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4">Core Benefits (3 Items)</label>
                                <div class="grid grid-cols-3 gap-6">
                                    <input type="text" name="offer_benefit_1" value="<?php echo htmlspecialchars($client->offer_benefit_1 ?? 'Live access'); ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-lg focus:border-primary-600 outline-none font-bold shadow-inner text-sm" placeholder="Benefit 1">
                                    <input type="text" name="offer_benefit_2" value="<?php echo htmlspecialchars($client->offer_benefit_2 ?? 'Meet mentors'); ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-lg focus:border-primary-600 outline-none font-bold shadow-inner text-sm" placeholder="Benefit 2">
                                    <input type="text" name="offer_benefit_3" value="<?php echo htmlspecialchars($client->offer_benefit_3 ?? 'Full materials'); ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-lg focus:border-primary-600 outline-none font-bold shadow-inner text-sm" placeholder="Benefit 3">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-3xl border border-slate-200 shadow-soft overflow-hidden">
                        <div
                            class="px-12 py-10 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 class="text-2xl font-bold text-slate-900 tracking-tighter">Result Logic</h3>
                                <p class="text-[10px] font-bold text-primary-600 uppercase tracking-widest mt-1">Scoring Thresholds</p>
                            </div>
                        </div>
                        <div class="p-12 space-y-10">
                            <div class="grid grid-cols-3 gap-6">
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-100">
                                    <label
                                        class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-4">Tier
                                        1: High Caliber</label>
                                    <div class="flex items-center space-x-2">
                                        <span class="text-[10px] font-bold text-slate-400 italic">IF SCORE ></span>
                                        <input type="number"
                                            class="w-20 bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm font-black text-slate-900"
                                            value="25">
                                    </div>
                                </div>
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-100">
                                    <label
                                        class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-4">Tier
                                        2: Mid Range</label>
                                    <div class="flex items-center space-x-2">
                                        <span class="text-[10px] font-bold text-slate-400 italic">IF SCORE ></span>
                                        <input type="number"
                                            class="w-20 bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm font-black text-slate-900"
                                            value="15">
                                    </div>
                                </div>
                                <div class="p-6 bg-slate-50 rounded-2xl border border-slate-100">
                                    <label
                                        class="block text-[9px] font-black text-slate-400 uppercase tracking-widest mb-4">Tier
                                        3: Low Match</label>
                                    <div class="flex items-center space-x-2">
                                        <span class="text-[10px] font-bold text-slate-400 italic">IF SCORE ></span>
                                        <input type="number"
                                            class="w-20 bg-white border border-slate-200 rounded-lg px-3 py-2 text-sm font-black text-slate-900"
                                            value="0">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white rounded-3xl border border-slate-200 shadow-soft overflow-hidden">
                        <div class="px-12 py-10 bg-slate-50 border-b border-slate-100">
                            <h3 class="text-2xl font-bold text-slate-900 tracking-tighter">Marketing Pixels</h3>
                            <p class="text-[10px] font-bold text-primary-600 uppercase tracking-widest mt-1">Meta & Webhooks</p>
                        </div>
                        <div class="p-12 space-y-10">
                            <div class="grid grid-cols-2 gap-10">
                                <div>
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 font-mono">META_PIXEL_ID</label>
                                    <input type="text" name="meta_pixel_id"
                                        value="<?php echo htmlspecialchars($client->meta_pixel_id ?? ''); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-mono text-sm shadow-inner"
                                        placeholder="E.g. 1092837465">
                                </div>
                                <div>
                                    <label
                                        class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 font-mono">WEBHOOK_ENDPOINT</label>
                                    <input type="url" name="webhook_url"
                                        value="<?php echo htmlspecialchars($client->webhook_url ?? ''); ?>"
                                        class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-mono text-sm shadow-inner"
                                        placeholder="https://hooks.zapier.com/...">
                                </div>
                            </div>
                            <div>
                                <label
                                    class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 font-mono">NOTIFICATION_EMAIL</label>
                                <input type="email" name="notification_email"
                                    value="<?php echo htmlspecialchars($client->notification_email ?? ''); ?>"
                                    class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-mono text-sm shadow-inner"
                                    placeholder="leads@yourclient.com">
                                <p class="text-[10px] text-slate-400 mt-2 font-bold uppercase tracking-widest">Receive an instant email digest whenever a new lead is captured.</p>
                            </div>
                            <div>
                                <label
                                    class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 font-mono">META_CAPI_PERSISTENCE_TOKEN</label>
                                <textarea name="meta_capi_token"
                                    class="w-full px-6 py-5 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-mono text-xs h-32 shadow-inner"
                                    placeholder="EAAB..."><?php echo htmlspecialchars($client->meta_capi_token ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>

                     <div class="flex justify-end pt-10">
                        <button type="submit"
                            class="px-16 py-6 bg-slate-900 text-white rounded-2xl text-[10px] font-bold uppercase tracking-[0.2em] shadow-lg hover:bg-slate-800 active:scale-95 transition-all">Synchronize Configuration</button>
                    </div>
                </form>
            </div>

            <!-- AI Intelligence Tab -->
            <div x-show="tab === 'ai'" class="max-w-4xl mx-auto pb-40">
                <div class="mb-12">
                    <h2 class="text-3xl font-bold text-slate-900 tracking-tighter">AI Intelligence</h2>
                    <p class="text-sm font-medium text-slate-400 mt-2">Manage your conversational AI agent, context, and dynamic assessment behaviors.</p>
                </div>

                <form method="POST" class="space-y-12">
                    <input type="hidden" name="action" value="update_client_ai">

                    <div class="bg-white rounded-3xl border border-slate-200 shadow-soft overflow-hidden">
                        <div class="px-12 py-10 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
                            <div>
                                <h3 class="text-2xl font-bold text-slate-900 tracking-tighter">AI Settings</h3>
                                <p class="text-[10px] font-bold text-primary-600 uppercase tracking-widest mt-1">Gemini Integration Config</p>
                            </div>
                            <div class="flex items-center gap-2 px-4 py-2 bg-emerald-50 border border-emerald-200 rounded-xl">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse inline-block"></span>
                                <span class="text-[10px] font-black text-emerald-700 uppercase tracking-widest">Gemini Active</span>
                            </div>
                        </div>
                        <div class="p-12 space-y-8">

                            <!-- Dynamic Interaction Mode -->
                            <div>
                                <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-4 block">Interaction Mode</label>
                                <div class="grid grid-cols-2 gap-6">
                                    <label class="relative cursor-pointer group">
                                        <input type="radio" name="ai_enabled" value="0" class="peer sr-only" <?php echo intval($client->ai_enabled ?? 0) === 0 ? 'checked' : ''; ?>>
                                        <div class="p-6 bg-slate-50 border-2 border-slate-100 rounded-2xl peer-checked:border-slate-800 peer-checked:bg-white transition-all group-hover:bg-white group-hover:border-slate-200 shadow-sm">
                                            <div class="flex items-center space-x-4 mb-3">
                                                <div class="h-10 w-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600">
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                    </svg>
                                                </div>
                                                <span class="font-black text-slate-900 tracking-tight">Manual Mode</span>
                                            </div>
                                            <p class="text-[10px] text-slate-400 font-bold leading-relaxed">Predefined Questions only. Flows strictly as designed in the experience designer.</p>
                                        </div>
                                    </label>

                                    <label class="relative cursor-pointer group">
                                        <input type="radio" name="ai_enabled" value="1" class="peer sr-only" <?php echo intval($client->ai_enabled ?? 0) === 1 ? 'checked' : ''; ?>>
                                        <div class="p-6 bg-slate-50 border-2 border-slate-100 rounded-2xl peer-checked:border-primary-600 peer-checked:bg-white transition-all group-hover:bg-white group-hover:border-slate-200 shadow-sm">
                                            <div class="flex items-center space-x-4 mb-3">
                                                <div class="h-10 w-10 rounded-xl bg-primary-50 flex items-center justify-center text-primary-600">
                                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                    </svg>
                                                </div>
                                                <span class="font-black text-slate-900 tracking-tight">AI Intelligence Mode</span>
                                            </div>
                                            <p class="text-[10px] text-slate-400 font-bold leading-relaxed">Dynamic Conversational AI. Gemini injects context-specific follow-ups automatically.</p>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div class="relative">
                                <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-slate-100"></div></div>
                                <div class="relative flex justify-center"><span class="px-4 bg-white text-[10px] font-black text-slate-300 uppercase tracking-widest">AI Context Details</span></div>
                            </div>

                            <!-- Website Fetch -->
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Auto-fill from Website</label>
                                <div class="flex gap-3">
                                    <input type="url" id="ai-website-url"
                                        class="flex-1 px-6 py-4 bg-slate-50 border border-slate-200 rounded-xl focus:border-primary-600 outline-none font-medium text-sm shadow-inner"
                                        placeholder="https://yourwebsite.com">
                                    <button type="button" id="btn-fetch-website"
                                        onclick="fetchWebsiteContext()"
                                        class="px-6 py-4 bg-slate-900 text-white rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-slate-700 active:scale-95 transition-all whitespace-nowrap flex items-center gap-2">
                                        <svg id="fetch-icon" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                        <svg id="fetch-spinner" class="w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                        <span id="fetch-btn-text">Fetch from Website</span>
                                    </button>
                                </div>
                                <p id="fetch-status" class="mt-2 text-[10px] font-bold hidden"></p>
                            </div>

                            <div class="relative">
                                <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-slate-100"></div></div>
                                <div class="relative flex justify-center"><span class="px-4 bg-white text-[10px] font-black text-slate-300 uppercase tracking-widest">or write manually</span></div>
                            </div>

                            <!-- Manual textarea -->
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Business Description</label>
                                <textarea name="ai_context" id="ai-context-textarea" rows="6"
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-6 py-4 text-sm font-medium text-slate-900 focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all outline-none placeholder:text-slate-400 leading-relaxed"
                                    placeholder="Describe your business and ideal customer so the AI can ask intelligent follow-up questions.

Example:
We are a coding bootcamp that trains working professionals and graduates to land software jobs in 90 days. Our ideal leads are motivated, have 10+ hours/week, and want a career switch or salary hike. We focus on full-stack development, data science, and cloud."><?php echo htmlspecialchars($client->ai_context ?? ''); ?></textarea>
                                <p class="mt-3 text-[10px] text-slate-400 font-bold leading-relaxed">The AI reads this to generate <span class="text-primary-600">domain-specific follow-up questions</span> after each quiz answer. The more detail you add, the smarter the questions.</p>
                            </div>

                            <!-- Dynamic settings for Quiz Main Goal and Backend Product/Service -->
                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Quiz Main Goal</label>
                                <input type="text" name="ai_quiz_goal"
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-6 py-4 text-sm font-medium text-slate-900 focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all outline-none placeholder:text-slate-400"
                                    placeholder="e.g. Identify motivated candidates seeking a career transition into tech."
                                    value="<?php echo htmlspecialchars($client->ai_quiz_goal ?? ''); ?>">
                                <p class="mt-2 text-[10px] text-slate-400 font-bold">What is the ultimate purpose of this assessment quiz?</p>
                            </div>

                            <div>
                                <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3">Backend Product or Service</label>
                                <input type="text" name="ai_backend_product"
                                    class="w-full bg-slate-50 border border-slate-200 rounded-xl px-6 py-4 text-sm font-medium text-slate-900 focus:ring-4 focus:ring-primary-500/10 focus:border-primary-500 transition-all outline-none placeholder:text-slate-400"
                                    placeholder="e.g. 12-Week Premium Coding Bootcamp ($1,500)"
                                    value="<?php echo htmlspecialchars($client->ai_backend_product ?? ''); ?>">
                                <p class="mt-2 text-[10px] text-slate-400 font-bold">What specific product, offer, or program are you leading this user towards?</p>
                            </div>

                            <div class="p-6 bg-slate-50 border border-slate-100 rounded-2xl">
                                <p class="text-[10px] font-black text-slate-500 uppercase tracking-widest mb-3">What to include:</p>
                                <ul class="space-y-2 text-[11px] font-medium text-slate-500">
                                    <li class="flex items-start gap-2"><span class="text-primary-500 font-black mt-0.5">→</span> What your business does and who it's for</li>
                                    <li class="flex items-start gap-2"><span class="text-primary-500 font-black mt-0.5">→</span> What makes a lead qualified vs unqualified</li>
                                    <li class="flex items-start gap-2"><span class="text-primary-500 font-black mt-0.5">→</span> The pain points your ideal customer has</li>
                                    <li class="flex items-start gap-2"><span class="text-primary-500 font-black mt-0.5">→</span> The outcome or transformation you offer</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end pt-10">
                        <button type="submit"
                            class="px-16 py-6 bg-slate-900 text-white rounded-2xl text-[10px] font-bold uppercase tracking-[0.2em] shadow-lg hover:bg-slate-800 active:scale-95 transition-all">Synchronize AI Configuration</button>
                    </div>
                </form>
            </div>

            <!-- Automations Tab (Placeholder) -->
            <div x-show="tab === 'automations'" class="max-w-4xl mx-auto pb-40">
                <div
                    class="bg-slate-950 rounded-3xl p-20 text-center border border-slate-800 shadow-2xl relative overflow-hidden">
                    <div class="absolute inset-0 bg-gradient-to-br from-primary-500/10 to-purple-600/10 opacity-50">
                    </div>
                    <div class="relative z-10 flex flex-col items-center">
                        <div
                            class="w-24 h-24 bg-primary-600/20 rounded-2xl flex items-center justify-center text-primary-400 mb-10 shadow-[0_0_50px_rgba(99,102,241,0.3)]">
                            <svg class="w-12 h-12 stroke-[2.5]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                                </path>
                            </svg>
                        </div>
                         <h2 class="text-3xl font-bold text-white tracking-tighter mb-4">Automation Hub</h2>
                        <p class="text-slate-400 font-bold uppercase tracking-widest text-[10px] mb-10">Advanced agency features coming soon</p>
                         <button
                            class="px-12 py-5 bg-white text-slate-950 rounded-2xl text-[10px] font-bold uppercase tracking-[0.2em] hover:bg-[#0167AC]/5 transition-all shadow-xl">Notify Me</button>
                    </div>
                </div>
            </div>

        </div>

        <!-- THE ARCHITECT EDITOR (Slide-over Modal) -->
        <div x-show="editingQuestion" style="display: none;" class="fixed inset-0 z-[100] overflow-hidden"
            @keydown.escape.window="editingQuestion = null">
            <div class="absolute inset-0 overflow-hidden">
                <div class="absolute inset-0 bg-slate-950/60 backdrop-blur-md transition-opacity"
                    @click="editingQuestion = null"></div>
                <div class="fixed inset-y-0 right-0 pl-10 max-w-full flex">
                    <div x-show="editingQuestion" x-transition:enter="transform transition ease-out duration-500"
                        x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
                        x-transition:leave="transform transition ease-in duration-500"
                        x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
                        class="w-screen max-w-2xl">
                        <div
                            class="h-full flex flex-col bg-white shadow-2xl rounded-l-[4rem] overflow-hidden border-l border-white/20">
                            <div
                                class="px-12 py-12 bg-slate-50 border-b border-slate-200 flex justify-between items-center relative overflow-hidden">
                                <div
                                    class="absolute top-0 right-0 w-64 h-64 bg-primary-500/5 rounded-full -mr-32 -mt-32">
                                </div>
                                 <div class="relative z-10">
                                    <h2 class="text-2xl font-bold text-slate-900 tracking-tighter">Question Designer</h2>
                                    <p class="text-[10px] font-bold text-primary-600 uppercase tracking-[0.2em] mt-2">Design your question flow</p>
                                </div>
                                <button @click="editingQuestion = null"
                                    class="relative z-10 w-14 h-14 flex items-center justify-center rounded-[1.25rem] bg-white border border-slate-200 text-slate-300 hover:text-red-500 hover:border-red-100 transition-all shadow-soft active:scale-95">
                                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                            d="M6 18L18 6M6 6l12 12"></path>
                                    </svg>
                                </button>
                            </div>

                            <div class="flex-1 overflow-y-auto px-12 py-12 space-y-12 custom-scrollbar bg-white">
                                <!-- Question Text -->
                                <div>
                                    <div class="flex items-center justify-between mb-4">
                                        <label
                                            class="text-[10px] font-black text-slate-400 uppercase tracking-[0.25em]">Question
                                            Text</label>
                                        <span class="text-[9px] font-bold text-slate-300 uppercase italic">User
                                            View</span>
                                    </div>
                                    <textarea x-model="editPayload.question_text"
                                        class="w-full px-8 py-7 bg-slate-50 border-2 border-slate-100 rounded-2xl focus:border-primary-600 focus:bg-white transition-all outline-none font-bold text-slate-900 h-40 shadow-inner"
                                        placeholder="Define the AI response..."></textarea>
                                </div>

                                <!-- Question Type -->
                                <div>
                                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-[0.25em] mb-4 block">Input Architecture</label>
                                     <div class="grid grid-cols-2 gap-4">
                                        <button @click="editPayload.question_type = 'choice'" 
                                            :class="editPayload.question_type === 'choice' ? 'border-primary-600 bg-primary-50 text-primary-600' : 'border-slate-100 bg-slate-50 text-slate-400'"
                                            class="p-6 border-2 rounded-2xl transition-all flex flex-col items-center text-center">
                                            <svg class="w-6 h-6 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M4 6h16M4 12h16m-7 6h7"></path></svg>
                                            <span class="text-[10px] font-bold uppercase tracking-widest">Selectable Chips</span>
                                        </button>
                                        <button @click="editPayload.question_type = 'text'" 
                                            :class="editPayload.question_type === 'text' ? 'border-primary-600 bg-primary-50 text-primary-600' : 'border-slate-100 bg-slate-50 text-slate-400'"
                                            class="p-6 border-2 rounded-2xl transition-all flex flex-col items-center text-center">
                                            <svg class="w-6 h-6 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                            <span class="text-[10px] font-bold uppercase tracking-widest">Free Text Input</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="space-y-8" x-show="editPayload.question_type === 'choice'">
                                    <div class="flex items-center justify-between">
                                        <label
                                            class="text-[10px] font-black text-slate-400 uppercase tracking-[0.25em]">Response
                                            Choices</label>
                                        <button @click="addOption"
                                            class="px-5 py-2.5 bg-primary-50 text-primary-600 rounded-lg text-[10px] font-black uppercase tracking-[0.15em] hover:bg-primary-100 border border-primary-200/50 transition-all">+
                                            Add Choice</button>
                                    </div>

                                    <div class="space-y-6">
                                        <template x-for="(opt, index) in editPayload.options_json" :key="index">
                                            <div
                                                class="relative p-8 bg-white border-2 border-slate-100 rounded-2xl shadow-soft group hover:border-primary-200 transition-all duration-500">
                                                <div class="flex flex-col space-y-6">
                                                    <div class="flex gap-4">
                                                        <div class="flex-1">
                                                            <div class="flex items-center space-x-2 mb-2">
                                                                <span
                                                                    class="text-[9px] font-black text-primary-500 bg-primary-50 px-2 py-0.5 rounded italic">Choice:</span>
                                                                <label
                                                                    class="text-[9px] font-black text-slate-300 uppercase tracking-widest block">Label</label>
                                                            </div>
                                                            <input type="text" x-model="opt.text"
                                                                class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-lg text-sm font-bold focus:border-primary-600 focus:bg-white outline-none transition-all">
                                                        </div>
                                                        <div class="w-28">
                                                            <label
                                                                class="text-[9px] font-black text-slate-300 uppercase tracking-widest mb-2 block">Score</label>
                                                            <div class="relative">
                                                                <input type="number" x-model.number="opt.score"
                                                                    class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-lg text-sm font-bold focus:border-primary-600 focus:bg-white outline-none transition-all pr-12">
                                                                <span
                                                                    class="absolute right-4 top-1/2 -translate-y-1/2 text-[10px] font-black text-primary-300">pts</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div class="pt-4 border-t border-slate-50 flex items-center gap-4">
                                                        <div class="flex-1 flex flex-col">
                                                            <span
                                                                class="text-[9px] font-black text-primary-500 mb-2 italic">Next
                                                                Step:</span>
                                                            <div
                                                                class="flex items-center bg-slate-50 rounded-xl px-5 border border-slate-100">
                                                                <svg class="w-4 h-4 text-primary-400 mr-3 opacity-50"
                                                                    fill="none" stroke="currentColor"
                                                                    viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                                        stroke-width="2.5"
                                                                        d="M13 5l7 7-7 7M5 5l7 7-7 7"></path>
                                                                </svg>
                                                                <select x-model="opt.next_id"
                                                                    class="flex-1 bg-transparent py-4 text-[10px] font-black uppercase tracking-widest outline-none border-none cursor-pointer text-slate-600">
                                                                    <option value="">Continue normally</option>
                                                                    <option value="disqualified" class="text-red-500">
                                                                        Stop (Disquality)</option>
                                                                    <option value="results" class="text-green-600">
                                                                        Finish (Results)</option>
                                                                    <template
                                                                        x-for="targetQ in <?php echo htmlspecialchars(json_encode($questions)); ?>">
                                                                        <option :value="targetQ.id"
                                                                            x-text="'Jump to Q' + targetQ.order_index + ': ' + targetQ.question_text.substring(0,25) + '...'">
                                                                        </option>
                                                                    </template>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <button @click="removeOption(index)"
                                                            class="mt-6 p-4 text-slate-200 hover:text-red-500 bg-slate-50 rounded-xl border border-slate-100 hover:border-red-100 transition-all">
                                                            <svg class="w-5 h-5" fill="none" stroke="currentColor"
                                                                viewBox="0 0 24 24">
                                                                <path stroke-linecap="round" stroke-linejoin="round"
                                                                    stroke-width="3"
                                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16">
                                                                </path>
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                             <div class="px-12 py-10 bg-slate-50 border-t border-slate-200 flex space-x-6">
                                <button @click="saveQuestion"
                                    class="flex-1 px-10 py-6 bg-primary-600 text-white rounded-2xl text-[10px] font-bold uppercase tracking-[0.2em] shadow-lg shadow-primary-500/20 hover:bg-primary-700 active:scale-[0.98] transition-all">Save Changes</button>
                                <button @click="editingQuestion = null"
                                    class="px-12 py-6 bg-white text-slate-400 border border-slate-200 rounded-2xl text-[10px] font-bold uppercase tracking-[0.2em] hover:text-slate-900 transition-all shadow-sm">Cancel</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </main>

    <!-- Custom Scrollbar & Utility Styles -->
    <style>
        .shadow-soft {
            box-shadow: 0 10px 40px -10px rgba(0, 0, 0, 0.05);
        }

        .shadow-hover {
            box-shadow: 0 30px 70px -15px rgba(0, 0, 0, 0.12);
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 8px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f8fafc;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 20px;
            border: 2px solid #f8fafc;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #cbd5e1;
        }

        [x-cloak] {
            display: none !important;
        }

        .border-3 {
            border-width: 3px;
        }
    </style>

    <script>
        async function fetchWebsiteContext() {
            const urlInput  = document.getElementById('ai-website-url');
            const textarea  = document.getElementById('ai-context-textarea');
            const btn       = document.getElementById('btn-fetch-website');
            const icon      = document.getElementById('fetch-icon');
            const spinner   = document.getElementById('fetch-spinner');
            const btnText   = document.getElementById('fetch-btn-text');
            const status    = document.getElementById('fetch-status');

            const url = urlInput.value.trim();
            if (!url) { urlInput.focus(); return; }

            // Loading state
            btn.disabled = true;
            icon.classList.add('hidden');
            spinner.classList.remove('hidden');
            btnText.textContent = 'Fetching...';
            status.className = 'mt-2 text-[10px] font-bold text-slate-400';
            status.textContent = 'Reading website and analyzing with Gemini...';
            status.classList.remove('hidden');

            try {
                const res  = await fetch('../api/scrape_website.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ url })
                });
                const data = await res.json();

                if (data.success && data.context) {
                    textarea.value = data.context;
                    status.className = 'mt-2 text-[10px] font-bold text-emerald-600';
                    status.textContent = '✓ Business context extracted. Review and save below.';
                } else {
                    status.className = 'mt-2 text-[10px] font-bold text-red-500';
                    status.textContent = '✗ ' + (data.error || 'Could not fetch the website.');
                }
            } catch (e) {
                status.className = 'mt-2 text-[10px] font-bold text-red-500';
                status.textContent = '✗ Network error. Please try again.';
            } finally {
                btn.disabled = false;
                icon.classList.remove('hidden');
                spinner.classList.add('hidden');
                btnText.textContent = 'Fetch from Website';
            }
        }

        // Sortable logic with visual order persistence
        document.addEventListener('DOMContentLoaded', function () {
            var el = document.getElementById('sortable-tree');
            if (el) {
                var sortable = Sortable.create(el, {
                    animation: 300,
                    ghostClass: 'bg-primary-50/50',
                    dragClass: 'opacity-0',
                    handle: '.cursor-grab',
                    onEnd: function (evt) {
                        let items = el.querySelectorAll('.sortable-node');
                        let newOrder = [];
                        items.forEach((item, index) => {
                            item.querySelector('.order-badge').innerText = index + 1;
                            newOrder.push(item.getAttribute('data-id'));
                        });

                        // Update the 'Add New' order index
                        document.getElementById('new_order_index').value = items.length + 1;

                        fetch('../api/update_order.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ order: newOrder })
                        });
                    },
                });
            }
        });
    </script>
</body>

</html>