<?php
require_once 'auth.php';
require_once '../api/db.php';
require_once '../api/whatsapp_service_api.php';

$client_id = $_GET['client_id'] ?? ($_SESSION['client_id'] ?? 1); 
$waApi = new WhatsAppServiceAPI();

// Handle Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_sequence') {
        $stmt = $pdo->prepare("INSERT INTO wa_sequences (client_id, name, intent_trigger) VALUES (?, ?, ?)");
        $stmt->execute([$client_id, $_POST['name'], $_POST['intent_trigger'] ?? 'ALL']);
    }

    if ($action === 'add_step') {
        $stmt = $pdo->prepare("INSERT INTO wa_steps (sequence_id, message_template, delay_minutes, step_order) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $_POST['sequence_id'],
            $_POST['message_template'],
            $_POST['delay_minutes'],
            $_POST['step_order']
        ]);
    }

    if ($action === 'delete_step') {
        $stmt = $pdo->prepare("DELETE FROM wa_steps WHERE id = ?");
        $stmt->execute([$_POST['step_id']]);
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

// Fetch Sequences
$stmt = $pdo->prepare("SELECT * FROM wa_sequences WHERE client_id = ? ORDER BY id DESC");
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
$statusData = $waApi->getStatus($client_id);
$waStatus = $statusData['data']['status'] ?? 'UNKNOWN';
$waQR = $statusData['data']['qr'] ?? null;
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">
<head>
    <meta charset="UTF-8">
    <title>WhatsApp Nurturing | AgencyOS</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        body { font-family: 'Outfit', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden bg-[#fafafa]">

    <!-- Sidebar (Simplified from client.php) -->
    <aside class="w-72 flex flex-col bg-slate-950 text-slate-300 border-r border-slate-800 relative z-20 shadow-2xl">
        <div class="h-20 flex items-center px-8 border-b border-slate-800/50">
            <div class="w-10 h-10 bg-gradient-to-tr from-green-500 to-emerald-600 rounded-xl flex items-center justify-center text-white font-black shadow-lg mr-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path></svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-black tracking-[0.2em] text-emerald-400 uppercase leading-none">WA-API</span>
                <span class="text-[10px] font-bold text-slate-500 uppercase mt-1 tracking-wider">Nurture Hub</span>
            </div>
        </div>
        <nav class="flex-1 px-6 py-10 space-y-2">
            <a href="index.php" class="flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all">Overview</a>
            <a href="leads.php" class="flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all">Leads</a>
            <a href="nurture.php" class="flex items-center px-4 py-3 text-sm font-medium rounded-xl text-white bg-emerald-600/10 border border-emerald-500/20 shadow-lg">WhatsApp Nurture</a>
        </nav>
    </aside>

    <main class="flex-1 flex flex-col overflow-hidden relative" x-data="{ showQR: <?php echo ($waStatus === 'WAITING_FOR_QR' ? 'true' : 'false'); ?> }">
        <header class="h-20 flex items-center justify-between px-10 bg-white/70 backdrop-blur-xl border-b border-slate-200 sticky top-0 z-10">
            <h1 class="text-xl font-black text-slate-900 tracking-tight">WhatsApp Connectivity</h1>
            
            <div class="flex items-center space-x-4">
                <?php if ($waStatus === 'CONNECTED'): ?>
                    <div class="flex items-center px-4 py-2 bg-emerald-50 text-emerald-600 rounded-full text-[10px] font-black uppercase tracking-widest border border-emerald-100">
                        <span class="w-2 h-2 bg-emerald-500 rounded-full mr-2 animate-pulse"></span>
                        Device Connected
                    </div>
                    <form method="POST"><input type="hidden" name="action" value="logout"><button type="submit" class="text-[10px] font-black text-slate-400 uppercase hover:text-red-500 transition-all">Disconnect</button></form>
                <?php else: ?>
                    <button @click="showQR = true" class="px-6 py-2 bg-slate-900 text-white rounded-full text-[10px] font-black uppercase tracking-widest hover:bg-slate-800 transition-all shadow-lg">Connect Device</button>
                <?php endif; ?>
            </div>
        </header>

        <div class="flex-1 overflow-auto p-12 space-y-12 custom-scrollbar">
            
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-12">
                <!-- Left: Sequences -->
                <div class="lg:col-span-1 space-y-6">
                    <div class="flex items-center justify-between mb-2">
                        <h2 class="text-lg font-black text-slate-900 uppercase tracking-tighter">My Sequences</h2>
                        <button onclick="document.getElementById('new_seq_modal').showModal()" class="text-emerald-600 hover:text-emerald-700 font-bold text-xs uppercase">+ New</button>
                    </div>
                    <?php if (empty($sequences)): ?>
                        <div class="p-8 bg-white rounded-3xl border border-dashed border-slate-200 text-center">
                            <p class="text-xs font-bold text-slate-400">No sequences created yet.</p>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($sequences as $seq): ?>
                        <a href="?seq_id=<?php echo $seq->id; ?>" class="block p-6 rounded-3xl border transition-all <?php echo ($selected_seq_id == $seq->id) ? 'bg-white border-emerald-200 shadow-xl shadow-emerald-500/5' : 'bg-slate-50 border-transparent hover:bg-white hover:border-slate-200'; ?>">
                            <div class="flex items-center justify-between">
                                <div class="flex flex-col">
                                    <h3 class="font-black text-slate-900"><?php echo htmlspecialchars($seq->name); ?></h3>
                                    <span class="text-[9px] font-black uppercase tracking-widest px-2 py-1 bg-slate-200 text-slate-500 rounded-lg inline-block self-start mt-1"><?php echo htmlspecialchars($seq->intent_trigger ?? 'ALL'); ?></span>
                                </div>
                                <?php if ($seq->is_active): ?>
                                    <span class="w-2 h-2 bg-emerald-500 rounded-full"></span>
                                <?php endif; ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <!-- Right: Steps -->
                <div class="lg:col-span-2 space-y-8">
                    <?php if ($selected_seq_id): ?>
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-black text-slate-900 uppercase tracking-tighter">Automation Steps</h2>
                        <div class="flex items-center space-x-4">
                            <?php 
                                $current_seq = array_filter($sequences, fn($s) => $s->id == $selected_seq_id);
                                $current_seq = reset($current_seq);
                                $is_active = $current_seq ? $current_seq->is_active : 0;
                            ?>
                            <form method="POST">
                                <input type="hidden" name="action" value="toggle_active_sequence">
                                <input type="hidden" name="sequence_id" value="<?php echo $selected_seq_id; ?>">
                                <input type="hidden" name="is_active" value="<?php echo $is_active ? 0 : 1; ?>">
                                <button type="submit" class="px-4 py-2 rounded-xl text-[10px] font-black uppercase tracking-widest transition-all shadow-sm <?php echo $is_active ? 'bg-red-50 text-red-600 border border-red-200 hover:bg-red-100' : 'bg-emerald-50 text-emerald-600 border border-emerald-200 hover:bg-emerald-100'; ?>">
                                    <?php echo $is_active ? 'Deactivate Flow' : 'Activate Flow'; ?>
                                </button>
                            </form>
                            <button onclick="document.getElementById('new_step_modal').showModal()" class="px-6 py-3 bg-white border border-slate-200 rounded-2xl text-[10px] font-black uppercase tracking-widest text-slate-600 hover:bg-slate-50 transition-all shadow-sm">Add Step</button>
                        </div>
                    </div>

                    <div class="space-y-6 relative">
                        <div class="absolute left-8 top-10 bottom-10 w-1 bg-slate-100 -z-0"></div>
                        <?php foreach ($steps as $index => $step): ?>
                            <div class="relative group">
                                <div class="flex items-start space-x-8 bg-white p-8 rounded-[2.5rem] border border-slate-200 shadow-soft relative z-10 transition-all hover:shadow-hover hover:border-emerald-100">
                                    <div class="w-16 h-16 bg-slate-50 rounded-2xl flex items-center justify-center font-black text-xl text-slate-300 group-hover:bg-emerald-600 group-hover:text-white transition-all">
                                        <?php echo $index + 1; ?>
                                    </div>
                                    <div class="flex-1">
                                        <div class="flex items-center space-x-4 mb-4">
                                            <span class="text-[10px] font-black text-emerald-500 uppercase tracking-widest">
                                                Delay: <?php echo ($step->delay_minutes >= 60) ? round($step->delay_minutes/60, 1) . ' Hours' : $step->delay_minutes . ' Mins'; ?>
                                            </span>
                                        </div>
                                        <p class="text-sm font-bold text-slate-700 leading-relaxed"><?php echo nl2br(htmlspecialchars($step->message_template)); ?></p>
                                    </div>
                                    <form method="POST" class="opacity-0 group-hover:opacity-100 transition-opacity">
                                        <input type="hidden" name="action" value="delete_step">
                                        <input type="hidden" name="step_id" value="<?php echo $step->id; ?>">
                                        <button type="submit" onclick="return confirm('Remove this step?')" class="p-3 text-slate-300 hover:text-red-500 transition-colors">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        
                        <?php if (empty($steps)): ?>
                            <div class="p-20 bg-slate-50 border-2 border-dashed border-slate-200 rounded-[3rem] text-center">
                                <p class="text-slate-400 font-bold uppercase tracking-widest text-[10px]">No steps defined for this sequence</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                        <div class="h-full flex flex-col items-center justify-center text-center p-20">
                            <div class="w-24 h-24 bg-slate-100 rounded-[2.5rem] flex items-center justify-center text-slate-300 mb-8">
                                <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                            </div>
                            <h3 class="text-2xl font-black text-slate-900 tracking-tighter">No Sequence Selected</h3>
                            <p class="text-slate-400 font-bold uppercase tracking-widest text-[10px] mt-2">Select or create a sequence on the left to begin</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        </div>

        <!-- Connection Modal -->
        <div x-show="showQR" class="fixed inset-0 z-[100] flex items-center justify-center p-6 bg-slate-950/80 backdrop-blur-md" style="display: none;">
            <div class="bg-white rounded-[3rem] max-w-md w-full p-12 text-center relative overflow-hidden shadow-2xl">
                <button @click="showQR = false" class="absolute top-8 right-8 text-slate-300 hover:text-slate-900 transition-colors">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
                
                <h3 class="text-3xl font-black text-slate-900 tracking-tighter mb-4">Link Device</h3>
                <p class="text-slate-400 font-bold uppercase tracking-[0.15em] text-[10px] mb-10">Scan the QR code with your WhatsApp app</p>

                <?php if ($waQR): ?>
                    <div class="relative inline-block p-4 bg-white border-4 border-slate-50 rounded-[2rem] shadow-inner mb-10">
                        <img src="<?php echo $waQR; ?>" alt="Scan me" class="w-64 h-64 rounded-xl">
                    </div>
                    <p class="text-sm font-bold text-slate-600 mb-2">Instructions:</p>
                    <ul class="text-[10px] font-black text-slate-400 uppercase space-y-2 mb-10">
                        <li>1. Open WhatsApp on your phone</li>
                        <li>2. Linked Devices > Link a Device</li>
                        <li>3. Point your camera at this screen</li>
                    </ul>
                    <button onclick="location.reload()" class="w-full py-5 bg-emerald-600 text-white rounded-2xl font-black uppercase tracking-widest text-[10px] hover:bg-emerald-700 transition-all shadow-xl shadow-emerald-500/20">I've Scanned It</button>
                <?php else: ?>
                    <div class="h-64 flex flex-col items-center justify-center space-y-4">
                        <div class="w-12 h-12 border-4 border-emerald-500 border-t-transparent rounded-full animate-spin"></div>
                        <p class="text-xs font-black text-slate-400 uppercase tracking-widest">Generating secure bridge...</p>
                        <button onclick="location.reload()" class="mt-4 px-6 py-2 bg-slate-100 text-slate-600 rounded-full text-[10px] font-bold uppercase">Retry Connection</button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Dialogs -->
        <dialog id="new_seq_modal" class="bg-white rounded-[3rem] p-12 max-w-sm w-full shadow-2xl border-none">
            <h3 class="text-2xl font-black text-slate-900 mb-6 tracking-tighter">New Sequence</h3>
            <form method="POST">
                <input type="hidden" name="action" value="create_sequence">
                <input type="text" name="name" placeholder="Sequence Name (e.g. Free Strategy Session)" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-2xl outline-none focus:border-emerald-500 font-bold mb-4" required>
                <select name="intent_trigger" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-2xl outline-none focus:border-emerald-500 font-bold mb-6 text-slate-600" required>
                    <option value="ALL">ALL (Default Journey)</option>
                    <option value="HOT">HOT (High Score/Tier)</option>
                    <option value="RESEARCH">RESEARCH (Low Tier)</option>
                    <option value="PRICE">PRICE (Triggered on 'cost' reply)</option>
                </select>
                <div class="flex space-x-4">
                    <button type="button" onclick="this.closest('dialog').close()" class="flex-1 py-4 text-slate-400 font-black uppercase text-[10px]">Cancel</button>
                    <button type="submit" class="flex-1 py-4 bg-slate-900 text-white rounded-2xl font-black uppercase text-[10px] shadow-lg">Create</button>
                </div>
            </form>
        </dialog>

        <dialog id="new_step_modal" class="bg-white rounded-[4rem] p-16 max-w-xl w-full shadow-2xl border-none">
            <h3 class="text-3xl font-black text-slate-900 mb-2 tracking-tighter">Add Message Step</h3>
            <p class="text-[10px] font-black text-emerald-500 uppercase tracking-widest mb-10">Define your automated response</p>
            <form method="POST" class="space-y-8">
                <input type="hidden" name="action" value="add_step">
                <input type="hidden" name="sequence_id" value="<?php echo $selected_seq_id; ?>">
                
                <div>
                    <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 block">Message Content</label>
                    <textarea name="message_template" rows="4" class="w-full px-8 py-6 bg-slate-50 border border-slate-200 rounded-[2rem] outline-none focus:border-emerald-500 font-bold shadow-inner" placeholder="Hello {{name}}, I noticed you just finished the assessment..." required></textarea>
                    <p class="text-[9px] text-slate-400 mt-2 font-bold uppercase">Available Variables: {{name}}</p>
                </div>

                <div class="grid grid-cols-2 gap-8">
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 block">Wait Time (Minutes)</label>
                        <input type="number" name="delay_minutes" value="0" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-2xl outline-none focus:border-emerald-500 font-black" required>
                    </div>
                    <div>
                        <label class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-3 block">Step Order</label>
                        <input type="number" name="step_order" value="<?php echo count($steps) + 1; ?>" class="w-full px-6 py-4 bg-slate-50 border border-slate-200 rounded-2xl outline-none focus:border-emerald-500 font-black" required>
                    </div>
                </div>

                <div class="flex pt-6 space-x-6">
                    <button type="button" onclick="this.closest('dialog').close()" class="flex-1 py-5 text-slate-400 font-black uppercase text-[11px] tracking-widest">Cancel</button>
                    <button type="submit" class="flex-1 py-5 bg-emerald-600 text-white rounded-[2rem] font-black uppercase text-[11px] tracking-widest shadow-xl shadow-emerald-500/20 hover:bg-emerald-700 transition-all">Add to Pipeline</button>
                </div>
            </form>
        </dialog>

    </main>

</body>
</html>
