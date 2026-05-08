<?php
require_once 'auth.php';
checkAuth(true); // Super Admin Only
require_once '../api/db.php';

// Fetch Clients
$stmt = $pdo->query("
    SELECT c.*, (SELECT COUNT(*) FROM leads l WHERE l.client_id = c.id) as lead_count 
    FROM clients c ORDER BY id DESC
");
$clients = $stmt->fetchAll();

// Handle New Client creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'new_client') {
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $_POST['slug'] ?? '')));

    // Hash the plain text password provided for the client
    $client_username = trim($_POST['client_username'] ?? '');
    $client_password_plain = $_POST['client_password'] ?? '';
    $client_password_hash = password_hash($client_password_plain, PASSWORD_DEFAULT);
    $allow_designer = isset($_POST['allow_designer']) ? 1 : 0;

    $stmt = $pdo->prepare("INSERT INTO clients (company_name, slug, whatsapp_number, brand_color, client_username, client_password_hash, client_password_plain, allow_designer) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$_POST['company_name'] ?? '', $slug, $_POST['whatsapp_number'] ?? '', $_POST['brand_color'] ?? '#2563eb', $client_username, $client_password_hash, $client_password_plain, $allow_designer]);

    $new_client_id = $pdo->lastInsertId();
    $default_q1 = '[{"text": "Working professional seeking change", "score": 5}, {"text": "Just exploring", "score": 1}]';
    $default_q2 = '[{"text": "Get a high-paying job", "score": 5}, {"text": "Learn a specific skill", "score": 4}]';
    $stmtQ = $pdo->prepare("INSERT INTO questions (client_id, question_text, options_json, order_index) VALUES (?, ?, ?, ?)");
    $stmtQ->execute([$new_client_id, "Before we begin, what is your current background?", $default_q1, 1]);
    $stmtQ->execute([$new_client_id, "What is the main goal you are trying to achieve right now?", $default_q2, 2]);

    header("Location: index.php");
    exit;
}

// Handle Client Deletion
if (isset($_GET['delete_client'])) {
    $client_id = intval($_GET['delete_client']);
    $stmt = $pdo->prepare("DELETE FROM clients WHERE id = ?");
    $stmt->execute([$client_id]);
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" class="bg-slate-50 antialiased">

<head>
    <meta charset="UTF-8">
    <title>Agency Panel | Client List</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&display=swap"
        rel="stylesheet">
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

<body class="flex h-screen overflow-hidden bg-[#f8fafc] text-slate-900 font-['Inter']">

    <!-- Premium Workspace Sidebar -->
    <aside class="w-72 flex flex-col bg-slate-950 text-slate-300 border-r border-slate-800 relative z-20 shadow-2xl">
        <div class="h-20 flex items-center px-8 border-b border-slate-800/50">
            <div
                class="w-10 h-10 bg-gradient-to-tr from-indigo-500 to-purple-600 rounded-xl flex items-center justify-center text-white font-black shadow-[0_0_20px_rgba(99,102,241,0.3)] mr-4">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                        d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                </svg>
            </div>
            <div class="flex flex-col">
                <span class="text-xs font-black tracking-[0.2em] text-indigo-400 uppercase leading-none">AgencyOS</span>
                <span class="text-[10px] font-bold text-slate-500 uppercase mt-1 tracking-wider">Agency Panel</span>
            </div>
        </div>

        <nav class="flex-1 px-6 py-10 space-y-2 overflow-y-auto custom-scrollbar">
            <div class="pb-4">
                <h3 class="px-2 text-[10px] font-bold text-slate-500 uppercase tracking-[0.15em] mb-4">Core Panel</h3>
                <a href="index.php"
                    class="group flex items-center px-4 py-3.5 text-sm font-semibold rounded-xl bg-indigo-600/10 text-indigo-400 border border-indigo-500/20 shadow-lg shadow-indigo-500/5 transition-all">
                    <svg class="w-5 h-5 mr-3 group-hover:scale-110 transition-transform" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 12l2-2m0 0l7-7 7 7M5 10v10a2 2 0 002 2h10a2 2 0 002-2V10M9 21V9a2 2 0 012-2h2a2 2 0 012 2v12">
                        </path>
                    </svg>
                    Client List
                </a>
            </div>

            <div class="pt-6 border-t border-slate-800/50">
                <h3 class="px-2 text-[10px] font-bold text-slate-500 uppercase tracking-[0.15em] mb-4">Insights</h3>
                <a href="leads.php" class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all">
                    <svg class="w-5 h-5 mr-3 opacity-50 group-hover:opacity-100 group-hover:text-indigo-400 transition-all" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path>
                    </svg>
                    Overall Analytics
                </a>
                <a href="tracking.php"
                    class="group flex items-center px-4 py-3 text-sm font-medium rounded-xl text-slate-400 hover:text-white hover:bg-slate-900 transition-all mt-1">
                    <svg class="w-5 h-5 mr-3 opacity-50 group-hover:opacity-100 group-hover:text-indigo-400 transition-all"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                    Activity Live Feed
                </a>
                <a href="../api/simulate.php" target="_blank" class="group flex items-center px-4 py-3.5 text-sm font-medium rounded-xl text-slate-500 hover:text-amber-400 hover:bg-slate-900 transition-all mt-8 border-t border-slate-900 pt-8">
                    🛠️ Debug Simulation
                </a>
            </div>
        </nav>

        <div class="p-6 border-t border-slate-800/50 bg-slate-950/50 backdrop-blur-md">
            <div class="flex items-center p-3 rounded-2xl bg-slate-900 border border-slate-800 mb-4 shadow-inner">
                <div
                    class="w-10 h-10 rounded-xl bg-slate-800 flex items-center justify-center text-indigo-400 font-bold shadow-soft">
                    AD</div>
                <div class="ml-3 overflow-hidden">
                    <p class="text-xs font-bold text-white truncate">Agency Admin</p>
                    <p class="text-[10px] text-slate-500 font-medium truncate">Master License</p>
                </div>
            </div>
            <a href="login.php?logout=1" onclick="return confirm('Disconnect from Command Center?')"
                class="flex items-center justify-center w-full px-4 py-3 text-xs font-black uppercase tracking-widest text-slate-400 bg-slate-900 border border-slate-800 rounded-xl hover:text-red-400 hover:bg-red-900/20 hover:border-red-500/30 transition-all shadow-lg active:scale-95">
                Secure Logout
            </a>
        </div>
    </aside>

    <!-- Main Command View -->
    <main class="flex-1 flex flex-col overflow-hidden relative" x-data="{ newClientModal: false }">

        <!-- Premium Header Area -->
        <header
            class="h-20 flex items-center justify-between px-10 bg-white/70 backdrop-blur-xl border-b border-slate-200 sticky top-0 z-10 shadow-[0_1px_2px_rgba(0,0,0,0.02)]">
            <div class="flex flex-col">
                <h1 class="text-xl font-black text-slate-900 tracking-tight">Tenant Fleet</h1>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-widest mt-1">Directing
                    <?php echo count($clients); ?> active funnel clusters
                </p>
            </div>

            <button @click="newClientModal = true"
                class="group relative px-6 py-3 bg-indigo-600 rounded-xl text-white font-bold text-sm shadow-[0_10px_30px_rgba(99,102,241,0.3)] hover:shadow-[0_15px_40px_rgba(99,102,241,0.4)] hover:-translate-y-0.5 active:translate-y-0 transition-all">
                <div class="flex items-center">
                    <svg class="w-4 h-4 mr-2 stroke-[3]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"></path>
                    </svg>
                    Provision New Client
                </div>
            </button>
        </header>

        <!-- Command Dashboard Content -->
        <div class="flex-1 overflow-auto p-12 custom-scrollbar">

            <!-- Quick Insights Grid -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-8 mb-12">
                <div
                    class="bg-white p-7 rounded-[2rem] border border-slate-200 shadow-soft hover:shadow-hover hover:-translate-y-1 transition-all">
                    <div
                        class="w-12 h-12 bg-indigo-50 rounded-2xl flex items-center justify-center text-indigo-600 mb-5 shadow-inner">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                        </svg>
                    </div>
                    <p class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em] mb-1">Total Funnels</p>
                    <h4 class="text-4xl font-black text-slate-900 tracking-tighter"><?php echo count($clients); ?></h4>
                </div>
                <!-- Add similar cards for Total Leads, Active Today, Conversion Rate as you scale -->
            </div>

            <!-- Tenant Cards Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-8">
                <?php foreach ($clients as $c): ?>
                    <div
                        class="group relative bg-white rounded-[2.5rem] p-8 border border-slate-200 shadow-soft hover:shadow-2xl hover:border-indigo-200 transition-all duration-500 overflow-hidden">
                        <!-- Accent Bloom -->
                        <div class="absolute -right-10 -top-10 w-40 h-40 opacity-[0.03] group-hover:opacity-[0.08] transition-opacity rounded-full"
                            style="background-color: <?php echo htmlspecialchars($c->brand_color); ?>"></div>

                        <div class="flex items-start justify-between relative z-10">
                            <div class="flex items-center space-x-6">
                                <div class="w-20 h-20 flex items-center justify-center rounded-[1.75rem] text-white font-black text-3xl shadow-lg ring-8 ring-slate-50 transition-all duration-500 group-hover:scale-105 group-hover:rotate-3"
                                    style="background-color: <?php echo htmlspecialchars($c->brand_color); ?>; box-shadow: 0 15px 35px -10px <?php echo htmlspecialchars($c->brand_color); ?>66;">
                                    <?php echo strtoupper(substr($c->company_name, 0, 1)); ?>
                                </div>
                                <div>
                                    <h3
                                        class="text-2xl font-black text-slate-900 tracking-tight group-hover:text-indigo-600 transition-colors leading-none">
                                        <?php echo htmlspecialchars($c->company_name); ?>
                                    </h3>
                                    <p class="text-sm font-bold text-slate-400 mt-2 font-mono flex items-center">
                                        <span
                                            class="w-2 h-2 rounded-full bg-slate-300 mr-2 group-hover:bg-indigo-400 animate-pulse"></span>
                                        id: <?php echo htmlspecialchars($c->slug); ?>
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-col items-end">
                                <a href="?delete_client=<?php echo $c->id; ?>" 
                                   onclick="return confirm('CRITICAL: Destroy this entire funnel, all leads, and data?')"
                                   class="p-3 bg-red-50 text-red-500 rounded-xl hover:bg-red-600 hover:text-white transition-all mb-4">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                </a>
                                <span
                                    class="text-[10px] font-black text-slate-400 uppercase tracking-widest leading-none">Intelligence
                                    Hub</span>
                                <div class="text-2xl font-black text-slate-900 mt-1 leading-none">
                                    <?php echo $c->lead_count; ?> <span
                                        class="text-xs font-bold text-slate-400">Leads</span>
                                </div>
                            </div>
                        </div>

                        <div class="mt-10 grid grid-cols-2 gap-4">
                            <a href="funnels.php?client_id=<?php echo $c->id; ?>"
                                class="flex items-center justify-center px-6 py-4 bg-slate-50 border border-slate-200 rounded-2xl text-sm font-black text-slate-700 hover:bg-slate-900 hover:text-white transition-all active:scale-95 shadow-sm">
                                Manage Funnels
                            </a>
                            <a href="client.php?id=<?php echo $c->id; ?>&default=1"
                                class="flex items-center justify-center px-6 py-4 bg-slate-900 border border-slate-900 rounded-2xl text-sm font-black text-white hover:bg-slate-800 transition-all shadow-soft active:scale-95">
                                Client Settings
                            </a>
                            <!-- 
                            <a href="whatsapp_tool.php?client_id=<?php echo $c->id; ?>"
                                class="col-span-2 flex items-center justify-center px-6 py-4 bg-emerald-50 border border-emerald-100 rounded-2xl text-sm font-black text-emerald-600 hover:bg-emerald-600 hover:text-white transition-all active:scale-95 shadow-soft">
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path></svg>
                                WhatsApp Tool
                            </a>
                            -->
                        </div>

                        <div class="mt-6 pt-6 border-t border-slate-100 flex items-center justify-between">
                            <div
                                class="flex items-center text-xs text-slate-500 font-bold group-hover:text-indigo-500 transition-colors">
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1">
                                    </path>
                                </svg>
                                Live at: /?c=<?php echo htmlspecialchars($c->slug); ?>
                            </div>
                            <div class="flex -space-x-3">
                                <div
                                    class="w-8 h-8 rounded-full border-4 border-white bg-slate-100 flex items-center justify-center text-[10px] font-bold text-slate-400">
                                    PIX</div>
                                <div
                                    class="w-8 h-8 rounded-full border-4 border-white bg-slate-100 flex items-center justify-center text-[10px] font-bold text-slate-400">
                                    CAP</div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- Glassmorphism Modal Overlay System -->
        <style>
            .shadow-soft {
                box-shadow: 0 10px 40px -10px rgba(0, 0, 0, 0.05);
            }

            .shadow-hover {
                box-shadow: 0 20px 60px -15px rgba(0, 0, 0, 0.08);
            }

            .custom-scrollbar::-webkit-scrollbar {
                width: 6px;
            }

            .custom-scrollbar::-webkit-scrollbar-track {
                background: transparent;
            }

            .custom-scrollbar::-webkit-scrollbar-thumb {
                background: #e2e8f0;
                border-radius: 10px;
            }

            .custom-scrollbar::-webkit-scrollbar-thumb:hover {
                background: #cbd5e1;
            }
        </style>
        <!-- Create Modal using Alpine -->
        <div x-show="newClientModal" style="display: none;" class="fixed inset-0 z-50 overflow-y-auto"
            aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                <div x-show="newClientModal" x-transition.opacity
                    class="fixed inset-0 bg-slate-900/60 transition-opacity backdrop-blur-sm"
                    @click="newClientModal = false" aria-hidden="true"></div>
                <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                <div x-show="newClientModal" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    class="inline-block align-bottom bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-xl sm:w-full border border-slate-100">

                    <form method="POST">
                        <input type="hidden" name="action" value="new_client">
                        <div class="bg-white px-8 pt-8 pb-6">
                            <h3 class="text-xl leading-6 font-semibold text-slate-900 mb-6" id="modal-title">Provision
                                New Tenant Server</h3>
                            <div class="grid grid-cols-2 gap-6">
                                <div class="col-span-2">
                                    <label class="block text-sm font-medium text-slate-700 mb-1">Company / Brand
                                        Name</label>
                                    <input type="text" name="company_name" placeholder="E.g., Acme Cloud"
                                        class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                        required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1">URL Slug</label>
                                    <input type="text" name="slug" placeholder="acme"
                                        class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all font-mono text-sm"
                                        required>
                                </div>
                                <!-- 
                                <div>
                                    <label class="block text-sm font-medium text-slate-700 mb-1">WhatsApp Routing
                                        Number</label>
                                    <input type="text" name="whatsapp_number" placeholder="+123456789"
                                        class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all"
                                        required>
                                </div>
                                -->
                                <div class="col-span-2">
                                    <label class="block text-sm font-medium text-slate-700 mb-1">Brand Accent
                                        Color</label>
                                    <div class="flex items-center gap-3">
                                        <input type="color" name="brand_color" value="#0f172a"
                                            class="h-10 w-12 rounded border border-slate-200 cursor-pointer p-0">
                                        <span class="text-sm text-slate-500">This color will theme the chat
                                            workflow.</span>
                                    </div>
                                    <div class="col-span-2 mt-4 pt-4 border-t border-slate-100">
                                        <h4 class="text-sm font-semibold text-slate-900 mb-4">Designer & Permissions</h4>
                                        <div class="flex items-center gap-3 mb-6">
                                            <label class="relative inline-flex items-center cursor-pointer">
                                                <input type="checkbox" name="allow_designer" class="sr-only peer">
                                                <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-blue-600"></div>
                                                <span class="ml-3 text-sm font-medium text-slate-700">Allow Client to access Flow Designer</span>
                                            </label>
                                        </div>
                                        <h4 class="text-sm font-semibold text-slate-900 mb-4">Sub-Account Credentials</h4>
                                        <div class="grid grid-cols-2 gap-6">
                                            <div>
                                                <label class="block text-sm font-medium text-slate-700 mb-1">Client
                                                    Login Username</label>
                                                <input type="text" name="client_username" placeholder="e.g. acme_admin"
                                                    class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all font-mono text-sm"
                                                    required>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-medium text-slate-700 mb-1">Client
                                                    Portal Password</label>
                                                <input type="password" name="client_password"
                                                    placeholder="Secure password"
                                                    class="w-full px-4 py-2 bg-slate-50 border border-slate-200 rounded-lg focus:outline-none focus:ring-2 focus:ring-primary/20 focus:border-primary transition-all font-mono text-sm"
                                                    required>
                                            </div>
                                        </div>
                                        <p class="text-xs text-slate-500 mt-3">Provide these exact credentials to your
                                            client. They will only be able to view their own leads, not the overall
                                            agency workspace.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="bg-slate-50 px-8 py-4 sm:flex sm:flex-row-reverse border-t border-slate-100">
                                <button type="submit"
                                    class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-5 py-2.5 bg-primary text-base font-medium text-white hover:bg-blue-700 focus:outline-none sm:ml-3 sm:w-auto sm:text-sm">Provision
                                    Client</button>
                                <button type="button" @click="newClientModal = false"
                                    class="mt-3 w-full inline-flex justify-center rounded-lg border border-slate-300 shadow-sm px-5 py-2.5 bg-white text-base font-medium text-slate-700 hover:bg-slate-50 focus:outline-none sm:mt-0 sm:ml-3 sm:w-auto sm:text-sm">Cancel</button>
                            </div>
                    </form>
                </div>
            </div>
        </div>

    </main>
</body>

</html>