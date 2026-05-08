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
    <title>Command Center | <?php echo htmlspecialchars($client->company_name); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js" defer></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Outfit', 'sans-serif'] },
                    colors: { primary: '<?php echo $brandColor; ?>', 'slate-950': '#020617' }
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
                init() {
                    this.fetchStatus();
                    setInterval(() => this.fetchStatus(), 4000);
                },
                async fetchStatus() {
                    try {
                        const res = await fetch('../api/whatsapp_service_api_bridge.php?client_id=' + this.tenantId);
                        const data = await res.json();
                        this.status = data.status || 'INITIALIZING';
                        this.qr = data.qr || null;
                        this.scanLoading = !this.qr && this.status !== 'CONNECTED';
                    } catch (e) {
                        console.error('Bridge connection failed');
                    }
                },
                async logout() {
                    if (!confirm('Abort active uplink?')) return;
                    await fetch('../api/whatsapp_service_api_bridge.php?action=logout&client_id=' + this.tenantId, { method: 'POST' });
                    location.reload();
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

    <!-- Sidebar -->
    <aside class="w-72 flex flex-col bg-slate-950 text-slate-300 border-r border-slate-800 relative z-20 shadow-2xl">
        <div class="h-20 flex items-center px-8 border-b border-slate-800/50">
            <div class="w-10 h-10 bg-gradient-to-tr from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center text-white font-black shadow-lg mr-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-black tracking-[0.2em] text-indigo-400 uppercase leading-none">AgencyOS</span>
                <span class="text-[10px] font-bold text-slate-500 uppercase mt-1 tracking-wider">Command Center</span>
            </div>
        </div>
        <nav class="flex-1 px-6 py-10 space-y-2">
            <a href="index.php" class="flex items-center px-4 py-3 text-sm font-semibold rounded-xl hover:text-white hover:bg-slate-900 transition-all">Overview</a>
            <a href="whatsapp_tool.php?client_id=<?php echo $client_id; ?>" class="flex items-center px-4 py-3.5 text-sm font-semibold rounded-xl bg-indigo-600/10 text-indigo-400 border border-indigo-500/20 shadow-lg">WhatsApp Sync</a>
            <a href="nurture.php?client_id=<?php echo $client_id; ?>" class="flex items-center px-4 py-3 text-sm font-medium rounded-xl hover:text-white hover:bg-slate-900 transition-all">Sequence Builder</a>
        </nav>
        <div class="p-6">
            <button @click="logout" class="w-full px-4 py-3 bg-red-950/20 text-red-400 border border-red-500/20 rounded-xl text-[10px] font-black uppercase tracking-widest hover:bg-red-500 hover:text-white transition-all">Logout</button>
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
            <button @click="openScanner = true" x-show="status !== 'CONNECTED'" class="px-6 py-2.5 bg-slate-900 text-white rounded-xl text-[10px] font-black uppercase tracking-widest shadow-xl active:scale-95">
                LINK NEW DEVICE
            </button>
        </header>

        <div class="flex-1 overflow-auto p-10 custom-scrollbar relative">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-10">
                <div class="glass p-6 rounded-[2rem] border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Connectivity</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight" x-text="status === 'CONNECTED' ? 'Secure Uplink' : 'Awaiting Bridge'">...</h3>
                </div>
                <div class="glass p-6 rounded-[2rem] border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Total Sent</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight"><?php echo number_format($stats->total_sent); ?></h3>
                </div>
                <div class="glass p-6 rounded-[2rem] border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Pending</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight"><?php echo number_format($stats->pending); ?></h3>
                </div>
                <div class="glass p-6 rounded-[2rem] border border-white/50 shadow-soft">
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Active Sequences</p>
                    <h3 class="text-2xl font-black text-slate-900 tracking-tight"><?php echo number_format($stats->active_seq); ?></h3>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8 pb-10">
                <div class="lg:col-span-2 space-y-8">
                    <div class="glass rounded-[2.5rem] p-10 shadow-xl">
                         <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-10">Automation Monitor</h2>
                         <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <?php foreach ($sequences as $seq): ?>
                            <div class="p-8 bg-white/40 border border-white/80 rounded-[2.25rem]">
                                <h4 class="text-lg font-black text-slate-900 mb-2"><?php echo htmlspecialchars($seq->name); ?></h4>
                                <span class="text-xs font-black text-slate-400 uppercase tracking-widest"><?php echo $seq->step_count; ?> Steps in Pipeline</span>
                            </div>
                            <?php endforeach; ?>
                         </div>
                    </div>
                </div>
                
                <div class="glass rounded-[2.5rem] p-10 shadow-xl">
                    <h2 class="text-2xl font-black text-slate-950 tracking-tight leading-none mb-10">Live Signal Log</h2>
                    <div class="space-y-4">
                        <?php foreach ($recentActivity as $act): ?>
                        <div class="flex items-center gap-4 p-4 bg-white/30 rounded-2xl">
                            <div class="flex-1">
                                <span class="text-xs font-black text-slate-900"><?php echo htmlspecialchars($act->full_name ?? $act->phone); ?></span>
                                <p class="text-[10px] text-slate-500 uppercase tracking-tighter mt-1"><?php echo date('H:i', strtotime($act->next_run_at)); ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Scanner Modal -->
    <div x-show="openScanner" style="display: none;" class="fixed inset-0 z-[9999] flex items-center justify-center p-6 bg-slate-950/90 backdrop-blur-2xl">
        <div class="max-w-md w-full glass-dark p-12 rounded-[3.5rem] shadow-2xl relative text-center" @click.away="openScanner = false">
            <button @click="openScanner = false" class="absolute top-10 right-10 text-slate-500 hover:text-white">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h2 class="text-3xl font-black text-white tracking-tight mb-4">Command Sync</h2>
            <p class="text-[10px] font-black text-indigo-400 uppercase tracking-[0.3em] mb-12">Authorizing Hardware Bridge</p>

            <div x-show="scanLoading" class="py-20 flex flex-col items-center">
                <div class="w-16 h-16 border-4 border-slate-800 border-t-indigo-500 rounded-full animate-spin mb-6"></div>
                <p class="text-[10px] font-black text-slate-500 uppercase tracking-widest">Calibrating Signal...</p>
            </div>

            <div x-show="!scanLoading && qr" class="relative">
                <div class="inline-block p-8 bg-white rounded-[3rem] shadow-2xl">
                    <img :src="qr" class="w-64 h-64 rounded-2xl">
                </div>
                <p class="text-slate-400 font-bold text-sm mt-10">Scan with WhatsApp to link device.</p>
            </div>

            <div x-show="!scanLoading && !qr && status === 'CONNECTED'" class="py-10">
                <div class="w-24 h-24 bg-emerald-500 text-white rounded-[2.5rem] flex items-center justify-center mx-auto mb-8 shadow-xl">
                    <svg class="w-12 h-12" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                </div>
                <h3 class="text-2xl font-black text-white">Bridge Active</h3>
                <button @click="openScanner = false" class="mt-8 px-12 py-5 bg-white text-slate-950 rounded-2xl font-black uppercase text-[11px]">Return</button>
            </div>
        </div>
    </div>

</body>
</html>
