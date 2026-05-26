<?php
require_once 'auth.php';
require_once '../api/db.php';
require_once '../api/whatsapp_service_api.php';

$client_id = $_GET['client_id'] ?? ($_SESSION['client_id'] ?? 1);
$waApi = new WhatsAppServiceAPI();

$stmt = $pdo->prepare("SELECT company_name, brand_color FROM clients WHERE id = ?");
$stmt->execute([$client_id]);
$client = $stmt->fetch();
if (!$client) {
    header("Location: index.php");
    exit;
}
$brandColor = $client->brand_color ?? '#2563eb';

$stmtStats = $pdo->prepare("
    SELECT 
        (SELECT COUNT(*) FROM wa_nurture_queue WHERE client_id = ? AND status = 'COMPLETED') as total_sent,
        (SELECT COUNT(*) FROM wa_nurture_queue WHERE client_id = ? AND status = 'PENDING') as pending,
        (SELECT COUNT(*) FROM wa_sequences WHERE client_id = ? AND is_active = 1) as active_seq
");
$stmtStats->execute([$client_id, $client_id, $client_id]);
$stats = $stmtStats->fetch();

$stmtSeq = $pdo->prepare("SELECT s.*, (SELECT COUNT(*) FROM wa_steps WHERE sequence_id = s.id) as step_count FROM wa_sequences s WHERE s.client_id = ? ORDER BY s.id DESC");
$stmtSeq->execute([$client_id]);
$sequences = $stmtSeq->fetchAll();

$stmtQueue = $pdo->prepare("SELECT q.*, s.message_template as msg_preview, l.name as full_name FROM wa_nurture_queue q LEFT JOIN wa_steps s ON q.current_step_id = s.id LEFT JOIN leads l ON q.lead_id = l.id WHERE q.client_id = ? ORDER BY q.next_run_at DESC LIMIT 10");
$stmtQueue->execute([$client_id]);
$recentActivity = $stmtQueue->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>WhatsApp Command Center | <?php echo htmlspecialchars($client->company_name); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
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

        document.addEventListener('alpine:init', () => {
            Alpine.data('waManager', () => ({
                openScanner: false,
                status: 'INITIALIZING',
                qr: null,
                tenantId: <?php echo json_encode($client_id); ?>,
                scanLoading: true,
                logs: [],
                fileData: null,
                webhookUrl: '',
                stats: { sent: 0, received: 0, errors: 0 },
                activeLang: 'node',
                init() {
                    this.fetchStatus();
                    setInterval(() => this.fetchStatus(), 3000);
                },
                async fetchStatus() {
                    try {
                        const res = await fetch('../api/whatsapp_service_api_bridge.php?client_id=' + this.tenantId);
                        const data = await res.json();
                        this.status = data.status || 'INITIALIZING';
                        this.qr = data.qr || null;
                        this.logs = data.logs || [];
                        this.webhookUrl = data.webhookUrl || '';
                        this.stats = data.stats || { sent: 0, received: 0, errors: 0 };
                        this.scanLoading = !this.qr && this.status !== 'CONNECTED';
                    } catch (e) {
                        console.error('Bridge connection failed');
                    }
                },
                async saveWebhook() {
                    try {
                        const res = await fetch('../api/whatsapp_service_api_bridge.php?action=webhook&client_id=' + this.tenantId, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ url: this.webhookUrl })
                        });
                        const data = await res.json();
                        if(data.success) alert('Webhook Updated!');
                    } catch(e) { alert('Save Failed'); }
                },
                async logout() {
                    if (!confirm('Abort active uplink?')) return;
                    await fetch('../api/whatsapp_service_api_bridge.php?action=logout&client_id=' + this.tenantId, { method: 'POST' });
                    location.reload();
                },
                handleFile(event) {
                    const file = event.target.files[0];
                    if (!file) return;
                    const reader = new FileReader();
                    reader.onload = (e) => {
                        this.fileData = {
                            mimetype: file.type,
                            data: e.target.result.split(',')[1],
                            filename: file.name
                        };
                    };
                    reader.readAsDataURL(file);
                }
            }));
        });
    </script>
    <style>
        .glass { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.4); }
        .glass-dark { background: rgba(15, 23, 42, 0.82); backdrop-filter: blur(24px); border: 1px solid rgba(255, 255, 255, 0.1); }
        .blob { width: 800px; height: 800px; background: radial-gradient(circle, <?php echo $brandColor; ?>15 0%, transparent 70%); filter: blur(100px); position: absolute; z-index: -1; }
        .custom-scrollbar::-webkit-scrollbar { width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
    </style>
</head>
<body class="flex h-screen overflow-hidden bg-[#f8fafc] text-slate-900 font-sans" x-data="waManager">

    <!-- Premium Workspace Sidebar (Light Theme) -->
    <aside class="w-72 flex flex-col bg-white text-slate-600 border-r border-slate-200 relative z-20 shadow-[4px_0_24px_rgba(0,0,0,0.02)]">
        <div class="h-20 flex items-center px-8 border-b border-slate-100">
            <div class="w-10 h-10 bg-gradient-to-tr from-primary-500 to-purple-600 rounded-lg flex items-center justify-center text-white font-bold shadow-lg mr-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-bold tracking-[0.2em] text-primary-600 uppercase leading-none">WA-API</span>
                <span class="text-[10px] font-semibold text-slate-400 uppercase mt-1 tracking-wider">Command Center</span>
            </div>
        </div>
        <nav class="flex-1 px-6 py-10 space-y-1 overflow-y-auto custom-scrollbar">
            <div class="pb-6">
                <h3 class="px-2 text-[10px] font-bold text-slate-400 uppercase tracking-[0.15em] mb-4">Core Panel</h3>
                <a href="index.php" class="group flex items-center px-4 py-3 text-sm font-medium rounded-lg text-slate-500 hover:text-primary-600 hover:bg-slate-50 transition-all">
                    <svg class="w-5 h-5 mr-3 opacity-70 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a2 2 0 002 2h10a2 2 0 002-2V10M9 21V9a2 2 0 012-2h2a2 2 0 012 2v12"></path></svg>
                    Back to Fleet
                </a>
                <a href="whatsapp_tool.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-4 py-3 text-sm font-semibold rounded-lg bg-primary-50 text-primary-600 border border-primary-100/50 transition-all mt-1">
                    <svg class="w-5 h-5 mr-3 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                    WhatsApp Sync
                </a>
                <a href="nurture.php?client_id=<?php echo $client_id; ?>" class="group flex items-center px-4 py-3 text-sm font-medium rounded-lg text-slate-500 hover:text-primary-600 hover:bg-slate-50 transition-all mt-1">
                    <svg class="w-5 h-5 mr-3 opacity-70 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path></svg>
                    Nurture Hub
                </a>
            </div>
        </nav>
        <div class="p-6 border-t border-slate-100 bg-white">
            <button @click="logout" class="flex items-center justify-center w-full px-4 py-3 text-[10px] font-bold uppercase tracking-widest text-slate-400 bg-white border border-slate-200 rounded-lg hover:text-red-500 hover:bg-red-50 hover:border-red-200 transition-all shadow-sm active:scale-95">
                Secure Logout
            </button>
        </div>
    </aside>

    <!-- Main Workspace -->
    <main class="flex-1 flex flex-col overflow-hidden relative">
        <div class="blob -top-40 -left-20"></div>
        <div class="blob -bottom-40 -right-20"></div>

        <header class="h-20 flex items-center justify-between px-10 bg-white/70 backdrop-blur-xl border-b border-slate-200">
            <div>
                <h1 class="text-xl font-black text-slate-950 tracking-tight leading-none"><?php echo htmlspecialchars($client->company_name); ?></h1>
                <div class="flex items-center gap-2 mt-2">
                    <span class="w-2 h-2 rounded-full" :class="status === 'CONNECTED' ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'"></span>
                    <span class="text-[10px] font-black uppercase tracking-widest text-slate-400" x-text="status === 'CONNECTED' ? 'Link Active' : 'Awaiting Sync'"></span>
                </div>
            </div>
            <button @click="openScanner = true" x-show="status !== 'CONNECTED'" class="px-6 py-2.5 bg-slate-900 text-white rounded-lg text-[10px] font-black uppercase tracking-widest shadow-xl active:scale-95">
                LINK NEW DEVICE
            </button>
        </header>

        <div class="flex-1 overflow-auto p-10 custom-scrollbar relative">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-10">
                <div class="glass p-6 rounded-2xl border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Connectivity</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight" x-text="status === 'CONNECTED' ? 'Secure Uplink' : 'Awaiting Bridge'">...</h3>
                </div>
                <div class="glass p-6 rounded-2xl border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Total Sent</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight"><?php echo number_format($stats->total_sent); ?></h3>
                </div>
                <div class="glass p-6 rounded-2xl border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Pending</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight"><?php echo number_format($stats->pending); ?></h3>
                </div>
                <div class="glass p-6 rounded-2xl border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Active Sequences</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight"><?php echo number_format($stats->active_seq); ?></h3>
                </div>
            </div>

            <!-- Fleet Performance Grid -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-8 mb-10" x-show="status === 'CONNECTED'">
                <div class="glass rounded-2xl p-8 shadow-lg">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Signals Dispatched</p>
                    <h3 class="text-4xl font-black text-slate-900" x-text="stats.sent">0</h3>
                </div>
                <div class="glass rounded-2xl p-8 shadow-lg">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Signals Received</p>
                    <h3 class="text-4xl font-black text-emerald-600" x-text="stats.received">0</h3>
                </div>
                <div class="glass rounded-2xl p-8 shadow-lg">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">System Faults</p>
                    <h3 class="text-4xl font-black text-red-500" x-text="stats.errors">0</h3>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 pb-10">
                <div class="lg:col-span-2 space-y-8">
                    <!-- Webhook Settings -->
                    <div class="glass rounded-2xl p-10 shadow-xl" x-show="status === 'CONNECTED'">
                         <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-6">Uplink Integrations</h2>
                         <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-8">Route incoming signals to external systems</p>
                         
                         <div class="flex gap-4">
                            <input type="text" x-model="webhookUrl" placeholder="https://your-webhook.com/handler" class="flex-1 px-6 py-4 bg-white/50 border border-slate-200 rounded-xl outline-none focus:border-primary-500 font-bold">
                            <button @click="saveWebhook" class="px-8 py-4 bg-emerald-600 text-white rounded-xl font-black uppercase tracking-widest text-[10px] shadow-lg hover:bg-emerald-700 transition-all">
                                Update Webhook
                            </button>
                         </div>
                         <p class="text-[10px] font-bold text-slate-400 mt-4 italic">Current active webhook: <span class="text-primary-600" x-text="webhookUrl || 'None'"></span></p>
                    </div>

                    <!-- Direct Messenger -->
                    <div class="glass rounded-2xl p-10 shadow-xl" x-data="{ number: '', message: '', sending: false, result: null }">
                         <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-6">Direct Messenger</h2>
                         <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-8">Send a manual message to any contact</p>
                         
                         <div class="space-y-4">
                            <input type="text" x-model="number" placeholder="Phone Number (e.g. 919998887777)" class="w-full px-6 py-4 bg-white/50 border border-slate-200 rounded-xl outline-none focus:border-primary-500 font-bold">
                            <textarea x-model="message" rows="3" placeholder="Type your message here..." class="w-full px-6 py-4 bg-white/50 border border-slate-200 rounded-xl outline-none focus:border-primary-500 font-bold"></textarea>
                            
                            <!-- File Upload -->
                            <div class="relative">
                                <input type="file" @change="handleFile" class="hidden" id="file-upload">
                                <label for="file-upload" class="flex items-center justify-between px-6 py-4 bg-white border border-dashed border-slate-300 rounded-xl cursor-pointer hover:border-primary-500 transition-all">
                                    <span class="text-xs font-bold text-slate-400" x-text="fileData ? fileData.filename : 'Attach a file (Image, PDF, Doc)...'"></span>
                                    <svg class="w-5 h-5 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                </label>
                            </div>

                            <button @click="async () => {
                                if(!number || (!message && !fileData)) return alert('Fill all fields');
                                sending = true; result = null;
                                try {
                                    const res = await fetch('../api/whatsapp_service_api_bridge.php?action=send&client_id=' + tenantId, {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json' },
                                        body: JSON.stringify({ number, message, media: fileData })
                                    });
                                    const data = await res.json();
                                    result = data.success ? 'Message Dispatched!' : 'Error: ' + data.error;
                                    if(data.success) { fileData = null; document.getElementById('file-upload').value = ''; }
                                } catch(e) { result = 'Connection Error'; }
                                sending = false;
                            }" :disabled="sending || status !== 'CONNECTED'" class="w-full py-4 bg-primary-600 text-white rounded-xl font-black uppercase tracking-widest text-[10px] shadow-lg hover:bg-primary-700 transition-all disabled:opacity-50">
                                <span x-text="sending ? 'Dispatching...' : 'Send Message + Attachment'"></span>
                            </button>
                            <p x-show="result" x-text="result" :class="result.includes('Dispatched') ? 'text-emerald-500' : 'text-red-500'" class="text-center text-xs font-bold mt-2"></p>
                         </div>
                    </div>

                    <!-- Broadcast Engine -->
                    <div class="glass rounded-2xl p-10 shadow-xl" x-data="{ contacts: '', message: '', sending: false, result: null }">
                         <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-6">Broadcast Engine</h2>
                         <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mb-8">Bulk message your lead base</p>
                         
                         <div class="space-y-4">
                            <textarea x-model="contacts" rows="2" placeholder="Phone numbers separated by commas..." class="w-full px-6 py-4 bg-white/50 border border-slate-200 rounded-xl outline-none focus:border-primary-500 font-bold"></textarea>
                            <textarea x-model="message" rows="3" placeholder="Broadcast message..." class="w-full px-6 py-4 bg-white/50 border border-slate-200 rounded-xl outline-none focus:border-primary-500 font-bold"></textarea>
                            <button @click="async () => {
                                if(!contacts || (!message && !fileData)) return alert('Fill all fields');
                                sending = true; result = null;
                                const contactArray = contacts.split(',').map(c => c.trim());
                                try {
                                    const res = await fetch('../api/whatsapp_service_api_bridge.php?action=broadcast&client_id=' + tenantId, {
                                        method: 'POST',
                                        headers: { 'Content-Type': 'application/json' },
                                        body: JSON.stringify({ contacts: contactArray, message, media: fileData })
                                    });
                                    const data = await res.json();
                                    result = data.success ? 'Broadcast Started!' : 'Error: ' + data.error;
                                    if(data.success) { fileData = null; document.getElementById('file-upload').value = ''; }
                                } catch(e) { result = 'Connection Error'; }
                                sending = false;
                            }" :disabled="sending || status !== 'CONNECTED'" class="w-full py-4 bg-slate-950 text-white rounded-xl font-black uppercase tracking-widest text-[10px] shadow-lg hover:bg-slate-900 transition-all disabled:opacity-50">
                                <span x-text="sending ? 'Launching...' : 'Start Broadcast + Attachment'"></span>
                            </button>
                            <p x-show="result" x-text="result" class="text-center text-xs font-bold mt-2 text-primary-500"></p>
                         </div>
                    </div>

                    <!-- Signal Pipelines -->
                    <div class="glass rounded-2xl p-10 shadow-xl">
                         <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-10">Signal Pipelines</h2>
                         <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <?php foreach ($sequences as $seq): ?>
                            <div class="p-8 bg-white/40 border border-white/80 rounded-2xl">
                                <h4 class="text-lg font-black text-slate-900 mb-2"><?php echo htmlspecialchars($seq->name); ?></h4>
                                <span class="text-xs font-black text-slate-400 uppercase tracking-widest"><?php echo $seq->step_count; ?> Steps in Pipeline</span>
                            </div>
                            <?php endforeach; ?>
                         </div>
                    </div>

                    <!-- Developer Hub -->
                    <div class="glass rounded-2xl p-10 shadow-xl bg-slate-950 text-slate-300">
                         <div class="flex items-center justify-between mb-10">
                            <h2 class="text-2xl font-black text-white tracking-tight leading-none">Developer Hub</h2>
                            <div class="flex gap-2">
                                <template x-for="lang in ['node', 'python', 'php']">
                                    <button @click="activeLang = lang" :class="activeLang === lang ? 'bg-primary-600 text-white' : 'bg-white/5 text-slate-500'" class="px-4 py-2 text-[10px] font-black uppercase tracking-widest rounded-lg transition-all" x-text="lang"></button>
                                </template>
                            </div>
                         </div>

                         <div class="space-y-8">
                            <!-- Endpoints -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                                <div>
                                    <h4 class="text-xs font-black text-primary-400 uppercase tracking-widest mb-4">Send Endpoint</h4>
                                    <code class="block p-4 bg-white/5 border border-white/10 rounded-xl text-emerald-400 font-mono text-[11px] break-all">
                                        POST http://<?php echo $_SERVER['HTTP_HOST']; ?>:3001/api/<?php echo $client_id; ?>/send
                                    </code>
                                </div>
                                <div>
                                    <h4 class="text-xs font-black text-primary-400 uppercase tracking-widest mb-4">Broadcast Endpoint</h4>
                                    <code class="block p-4 bg-white/5 border border-white/10 rounded-xl text-primary-400 font-mono text-[11px] break-all">
                                        POST http://<?php echo $_SERVER['HTTP_HOST']; ?>:3001/api/<?php echo $client_id; ?>/broadcast
                                    </code>
                                </div>
                            </div>

                            <!-- Code Examples -->
                            <div class="space-y-4">
                                <div x-show="activeLang === 'node'">
                                    <h4 class="text-xs font-black text-slate-500 uppercase tracking-widest mb-4">Integration: Node.js (Axios)</h4>
                                    <pre class="p-6 bg-black/40 border border-white/5 rounded-xl text-[10px] font-mono text-primary-300 overflow-x-auto leading-relaxed">
const axios = require('axios');
axios.post('http://<?php echo $_SERVER['HTTP_HOST']; ?>:3001/api/<?php echo $client_id; ?>/send', {
  number: '91xxxxxxxxx',
  message: 'Hello Signal! 🚀'
}).then(res => console.log(res.data));</pre>
                                </div>
                                <div x-show="activeLang === 'python'">
                                    <h4 class="text-xs font-black text-slate-500 uppercase tracking-widest mb-4">Integration: Python (Requests)</h4>
                                    <pre class="p-6 bg-black/40 border border-white/5 rounded-xl text-[10px] font-mono text-emerald-300/80 overflow-x-auto leading-relaxed">
import requests
url = "http://<?php echo $_SERVER['HTTP_HOST']; ?>:3001/api/<?php echo $client_id; ?>/send"
payload = {"number": "91xxxxxxxxx", "message": "Hello Signal! 🐍"}
response = requests.post(url, json=payload)
print(response.json())</pre>
                                </div>
                                <div x-show="activeLang === 'php'">
                                    <h4 class="text-xs font-black text-slate-500 uppercase tracking-widest mb-4">Integration: PHP (cURL)</h4>
                                    <pre class="p-6 bg-black/40 border border-white/5 rounded-xl text-[10px] font-mono text-amber-300/80 overflow-x-auto leading-relaxed">
$url = "http://<?php echo $_SERVER['HTTP_HOST']; ?>:3001/api/<?php echo $client_id; ?>/send";
$data = ["number" => "91xxxxxxxxx", "message" => "Hello Signal! 🐘"];
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type:application/json']);
$res = curl_exec($ch);</pre>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-8 pt-4 border-t border-white/5">
                                <div>
                                    <h4 class="text-xs font-black text-slate-500 uppercase tracking-widest mb-4">Incoming Webhook Schema</h4>
                                    <pre class="p-6 bg-black/40 border border-white/5 rounded-xl text-[10px] font-mono text-emerald-300/80 overflow-x-auto">
{
  "event": "message.created",
  "message": {
    "from": "91xxxxxxxxx@c.us",
    "body": "Incoming data",
    "hasMedia": true
  }
}</pre>
                                </div>
                                <div class="flex flex-col justify-center p-8 bg-primary-600/10 border border-primary-500/20 rounded-3xl text-center">
                                    <p class="text-[10px] font-black text-primary-400 uppercase tracking-widest mb-2">Need Help?</p>
                                    <p class="text-xs font-bold text-slate-400 leading-relaxed">Refer to the <a href="../api/API_DOCUMENTATION.md" class="text-white underline">full documentation</a> for advanced media sending and broadcast scheduling.</p>
                                </div>
                            </div>
                         </div>
                    </div>
                </div>
                
                <div class="glass rounded-2xl p-10 shadow-xl overflow-hidden flex flex-col h-[800px]">
                    <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-10">Live Signal Log</h2>
                    <div class="flex-1 overflow-y-auto space-y-4 custom-scrollbar pr-2">
                        <template x-for="log in logs" :key="log.timestamp">
                            <div class="p-4 rounded-xl border border-slate-100 transition-all" :class="log.type === 'INCOMING' ? 'bg-primary-50 border-primary-100' : 'bg-white'">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-[9px] font-black uppercase tracking-widest" :class="log.type === 'INCOMING' ? 'text-primary-600' : 'text-slate-400'" x-text="log.type"></span>
                                    <span class="text-[9px] font-bold text-slate-400" x-text="new Date(log.timestamp).toLocaleTimeString()"></span>
                                </div>
                                <p class="text-[11px] font-bold text-slate-700 leading-relaxed" x-text="log.body || log.message"></p>
                                <p class="text-[9px] font-black text-slate-400 uppercase mt-2" x-text="log.from || log.to"></p>
                            </div>
                        </template>
                        <div x-show="logs.length === 0" class="h-full flex flex-col items-center justify-center text-center p-10">
                            <p class="text-xs font-bold text-slate-300 uppercase tracking-widest">No live signals detected</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Scanner Modal -->
    <div x-show="openScanner" style="display: none;" class="fixed inset-0 z-[9999] flex items-center justify-center p-6 bg-slate-950/90 backdrop-blur-2xl">
        <div class="max-w-md w-full glass-dark p-12 rounded-3xl shadow-2xl relative text-center" @click.away="openScanner = false">
            <button @click="openScanner = false" class="absolute top-10 right-10 text-slate-500 hover:text-white">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h2 class="text-3xl font-black text-white tracking-tight mb-4">Command Sync</h2>
            <p class="text-[10px] font-black text-primary-400 uppercase tracking-[0.3em] mb-12">Authorizing Hardware Bridge</p>

            <div x-show="scanLoading" class="py-20 flex flex-col items-center">
                <div class="w-16 h-16 border-4 border-slate-800 border-t-primary-500 rounded-full animate-spin mb-6"></div>
                <p class="text-[10px] font-black text-slate-500 uppercase tracking-widest">Calibrating Signal...</p>
            </div>

            <div x-show="!scanLoading && qr" class="relative">
                <div class="inline-block p-8 bg-white rounded-3xl shadow-2xl">
                    <img :src="qr" class="w-64 h-64 rounded-xl">
                </div>
                <p class="text-slate-400 font-bold text-sm mt-10">Scan with WhatsApp to link device.</p>
            </div>

            <div x-show="!scanLoading && !qr && status === 'CONNECTED'" class="py-10">
                <div class="w-24 h-24 bg-emerald-500 text-white rounded-2xl flex items-center justify-center mx-auto mb-8 shadow-xl">
                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <h3 class="text-2xl font-black text-white">Bridge Active</h3>
                <button @click="openScanner = false" class="mt-8 px-12 py-5 bg-white text-slate-950 rounded-xl font-black uppercase text-[11px]">Return</button>
            </div>
        </div>
    </div>

</body>
</html>
