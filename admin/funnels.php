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
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">
<head>
    <meta charset="UTF-8">
    <title>Manage Funnels | <?php echo htmlspecialchars($client->company_name); ?></title>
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
<body class="flex h-screen overflow-hidden bg-[#f8fafc] text-slate-900" x-data="{ newFunnelModal: false, editFunnelModal: false, editFid: null, editName: '', editSlug: '' }">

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

                <a href="funnels.php?client_id=<?php echo $client->id; ?>" class="group flex items-center px-4 py-3 text-sm font-semibold rounded-xl bg-indigo-600/10 text-indigo-400 border border-indigo-500/20 shadow-lg transition-all">
                    <svg class="w-5 h-5 mr-3 group-hover:scale-110 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    Funnels & Forms
                </a>

                <a href="leads.php?client_id=<?php echo $client->id; ?>" class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all mt-1">
                    <svg class="w-5 h-5 mr-3 opacity-50 group-hover:opacity-100 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    Lead Analytics
                </a>

                <a href="client.php?id=<?php echo $client->id; ?>" class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all mt-1">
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

    <main class="flex-1 flex flex-col overflow-hidden">
        <header class="h-20 flex items-center justify-between px-10 bg-white border-b border-slate-200">
            <div class="flex flex-col">
                <nav class="flex items-center text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">
                    <a href="index.php" class="hover:text-indigo-600 transition-colors">Fleet</a>
                    <span class="mx-2 opacity-50">/</span>
                    <span class="text-slate-900"><?php echo htmlspecialchars($client->company_name); ?></span>
                </nav>
                <h1 class="text-xl font-black text-slate-900 tracking-tight">Funnels & Marketing Forms</h1>
            </div>
            <div class="flex items-center gap-4">
                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest"><?php echo count($funnels); ?> Assets</p>
                <button @click="newFunnelModal = true" class="px-6 py-3 bg-indigo-600 rounded-xl text-white font-bold text-sm shadow-lg hover:-translate-y-0.5 transition-all">
                    + Create New Funnel
                </button>
            </div>
        </header>

        <div class="flex-1 overflow-auto p-12">
            <?php if(isset($error)): ?>
                <div class="mb-8 p-4 bg-red-50 text-red-600 border border-red-100 rounded-xl font-bold text-sm">
                    <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-8">
                <?php foreach($funnels as $f): ?>
                    <div class="bg-white rounded-[2.5rem] p-8 border border-slate-200 shadow-sm hover:shadow-xl transition-all duration-300">
                        <div class="flex justify-between items-start mb-6">
                            <div class="w-12 h-12 bg-indigo-50 rounded-2xl flex items-center justify-center text-indigo-600">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            </div>
                            <div class="flex items-center gap-2">
                                <button @click="editFunnelModal = true; editFid = <?php echo $f->id; ?>; editName = '<?php echo addslashes($f->funnel_name); ?>'; editSlug = '<?php echo addslashes($f->funnel_slug); ?>'" title="Rename Funnel" class="text-slate-300 hover:text-amber-500 transition-colors">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                </button>
                                <a href="?client_id=<?php echo $client_id; ?>&duplicate_funnel=<?php echo $f->id; ?>" title="Duplicate Funnel" class="text-slate-300 hover:text-indigo-600 transition-colors">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7v8a2 2 0 002 2h6M8 7V5a2 2 0 012-2h4.586a1 1 0 01.707.293l4.414 4.414a1 1 0 01.293.707V15a2 2 0 01-2 2h-2M8 7H6a2 2 0 00-2 2v10a2 2 0 002 2h8a2 2 0 002-2v-2"></path></svg>
                                </a>
                                <a href="?client_id=<?php echo $client_id; ?>&delete_funnel=<?php echo $f->id; ?>" onclick="return confirm('Delete this funnel and all its questions/leads?')" class="text-slate-300 hover:text-red-500 transition-colors">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                </a>
                            </div>
                        </div>
                        
                        <h3 class="text-xl font-black text-slate-900 mb-1"><?php echo htmlspecialchars($f->funnel_name); ?></h3>
                        <p class="text-xs font-mono text-slate-400 mb-6">slug: <?php echo htmlspecialchars($f->funnel_slug); ?></p>
                        
                        <div class="flex items-center gap-6 mb-8">
                            <div>
                                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest leading-none mb-1">Nodes</p>
                                <p class="text-lg font-black text-slate-900"><?php echo $f->question_count; ?></p>
                            </div>
                            <div class="h-8 w-px bg-slate-100"></div>
                            <div>
                                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest leading-none mb-1">Total Leads</p>
                                <p class="text-lg font-black text-slate-900"><?php echo $f->lead_count; ?></p>
                            </div>
                        </div>

                        <div class="space-y-3">
                            <a href="client.php?id=<?php echo $client_id; ?>&funnel_id=<?php echo $f->id; ?>" class="flex items-center justify-center w-full py-4 bg-slate-900 text-white rounded-2xl text-xs font-black uppercase tracking-widest hover:bg-slate-800 transition-all">
                                Flow Designer
                            </a>
                            <a href="leads.php?client_id=<?php echo $client_id; ?>&funnel_id=<?php echo $f->id; ?>" class="flex items-center justify-center w-full py-4 bg-slate-50 border border-slate-200 text-slate-700 rounded-2xl text-xs font-black uppercase tracking-widest hover:bg-white transition-all">
                                View Analytics
                            </a>
                            <div class="pt-4 text-center">
                                <a href="../?c=<?php echo $client->slug; ?>&f=<?php echo $f->funnel_slug; ?>" target="_blank" class="text-[10px] font-bold text-indigo-500 hover:underline">
                                    Live at: /?c=<?php echo $client->slug; ?>&f=<?php echo $f->funnel_slug; ?> 🚀
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Edit Funnel Modal -->
        <div x-show="editFunnelModal" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center p-6 bg-slate-900/60 backdrop-blur-sm">
            <div class="bg-white rounded-3xl w-full max-w-md p-10 shadow-2xl overflow-hidden relative">
                <h3 class="text-2xl font-black text-slate-900 mb-8">Edit Funnel</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="edit_funnel">
                    <input type="hidden" name="funnel_id" :value="editFid">
                    <div class="space-y-6">
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Funnel Name</label>
                            <input type="text" name="funnel_name" x-model="editName" placeholder="e.g. Summer Promotion 2024" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-amber-500 transition-all" required>
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">URL Slug</label>
                            <input type="text" name="funnel_slug" x-model="editSlug" placeholder="e.g. promo-24" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-mono text-sm focus:border-amber-500 transition-all" required>
                        </div>
                        <div class="pt-4 flex gap-4">
                            <button type="submit" class="flex-1 py-4 bg-amber-500 text-white rounded-xl font-black text-xs uppercase tracking-widest hover:bg-amber-600 transition-all">Update Funnel</button>
                            <button type="button" @click="editFunnelModal = false" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-black text-xs uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Create Funnel Modal -->
        <div x-show="newFunnelModal" style="display: none;" class="fixed inset-0 z-50 flex items-center justify-center p-6 bg-slate-900/60 backdrop-blur-sm">
            <div class="bg-white rounded-3xl w-full max-w-md p-10 shadow-2xl overflow-hidden relative">
                <h3 class="text-2xl font-black text-slate-900 mb-8">New Project Funnel</h3>
                <form method="POST">
                    <input type="hidden" name="action" value="new_funnel">
                    <div class="space-y-6">
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">Funnel Name</label>
                            <input type="text" name="funnel_name" placeholder="e.g. Summer Promotion 2024" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-bold focus:border-indigo-500 transition-all" required>
                        </div>
                        <div>
                            <label class="block text-[10px] font-black text-slate-400 uppercase tracking-widest mb-2">URL Slug</label>
                            <input type="text" name="funnel_slug" placeholder="e.g. promo-24" class="w-full px-5 py-4 bg-slate-50 border border-slate-200 rounded-xl outline-none font-mono text-sm focus:border-indigo-500 transition-all" required>
                        </div>
                        <div class="pt-4 flex gap-4">
                            <button type="submit" class="flex-1 py-4 bg-indigo-600 text-white rounded-xl font-black text-xs uppercase tracking-widest hover:bg-indigo-700 transition-all">Provision Funnel</button>
                            <button type="button" @click="newFunnelModal = false" class="px-6 py-4 bg-slate-100 text-slate-500 rounded-xl font-black text-xs uppercase tracking-widest hover:bg-slate-200 transition-all">Cancel</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </main>
</body>
</html>
