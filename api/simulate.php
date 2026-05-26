<?php
require_once 'db.php';
// Simulation Suite for Quiz Funnel SaaS
// This allows the user to trigger test events to verify the Activity Feed and Lead Capture.
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Simulation Suite | QualifiedFlow</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;600;800;900&display=swap" rel="stylesheet">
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
        .glass { background: rgba(255, 255, 255, 0.7); backdrop-filter: blur(10px); }
    </style>
</head>
<body class="bg-[#f8fafc] min-h-screen flex items-center justify-center p-6 text-slate-900">
    <div class="max-w-2xl w-full bg-white rounded-[3rem] shadow-2xl overflow-hidden border border-slate-100">
        <!-- Header -->
        <div class="bg-primary p-12 text-center text-white relative overflow-hidden">
            <div class="absolute -top-24 -right-24 w-64 h-64 bg-white/10 rounded-full opacity-50 blur-3xl"></div>
            <div class="absolute -bottom-24 -left-24 w-64 h-64 bg-primary-600 rounded-full opacity-50 blur-3xl"></div>
            
            <div class="relative z-10">
                <div class="w-16 h-16 bg-white/20 backdrop-blur-xl rounded-2xl flex items-center justify-center mx-auto mb-6 shadow-xl border border-white/20">
                    <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                </div>
                <h1 class="text-3xl font-black tracking-tight uppercase tracking-[0.1em]">Simulation Suite</h1>
                <p class="text-white/80 font-bold mt-2 uppercase text-[10px] tracking-widest">Verify Activity Tracking & Conversion Logic</p>
            </div>
        </div>

        <!-- Body -->
        <div class="p-12 space-y-10">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Action 1: Page View -->
                <button onclick="simulatePageView()" class="group flex flex-col p-8 bg-slate-50 border-2 border-slate-100 rounded-[2.5rem] hover:border-primary-600 hover:bg-white transition-all text-left shadow-sm hover:shadow-xl active:scale-95">
                    <div class="w-12 h-12 bg-white rounded-[1.2rem] flex items-center justify-center text-primary-600 mb-6 shadow-md transition-transform group-hover:rotate-12">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    </div>
                    <span class="text-xs font-black text-slate-400 uppercase tracking-widest mb-1">Step 1</span>
                    <span class="text-lg font-black text-slate-900 group-hover:text-primary-600 transition-colors">Log Page View</span>
                    <p class="text-[10px] font-medium text-slate-400 mt-2 uppercase tracking-wide">Creates a new session record</p>
                </button>

                <!-- Action 2: Question Answered -->
                <button onclick="simulateEngagement()" class="group flex flex-col p-8 bg-slate-50 border-2 border-slate-100 rounded-[2.5rem] hover:border-amber-500 hover:bg-white transition-all text-left shadow-sm hover:shadow-xl active:scale-95">
                    <div class="w-12 h-12 bg-white rounded-[1.2rem] flex items-center justify-center text-amber-500 mb-6 shadow-md transition-transform group-hover:rotate-12">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"></path></svg>
                    </div>
                    <span class="text-xs font-black text-slate-400 uppercase tracking-widest mb-1">Step 2</span>
                    <span class="text-lg font-black text-slate-900 group-hover:text-amber-500 transition-colors">Fake Engagement</span>
                    <p class="text-[10px] font-medium text-slate-400 mt-2 uppercase tracking-wide">Logs 3 random question answers</p>
                </button>

                <!-- Action 3: Lead Submitted -->
                <button onclick="simulateConversion()" class="group md:col-span-2 flex items-center p-8 bg-emerald-600 border-2 border-emerald-500 rounded-[2.5rem] hover:bg-emerald-700 transition-all text-left shadow-lg hover:shadow-emerald-500/20 active:scale-95 text-white">
                    <div class="w-16 h-16 bg-white/20 rounded-[1.5rem] flex items-center justify-center text-white mr-8 shadow-inner backdrop-blur-md">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                    </div>
                    <div class="flex-1">
                        <span class="text-xs font-black text-emerald-200 uppercase tracking-[0.2em] mb-1 block">Step 3 (Final)</span>
                        <span class="text-2xl font-black tracking-tight">Generate High-Intent Lead</span>
                        <p class="text-xs font-bold text-emerald-100/70 mt-1">Triggers Database record + Email Alert + Dashboard Sync</p>
                    </div>
                    <svg class="w-8 h-8 text-emerald-300 opacity-50" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10.293 3.293a1 1 0 011.414 0l6 6a1 1 0 010 1.414l-6 6a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-4.293-4.293a1 1 0 010-1.414z" clip-rule="evenodd"></path></svg>
                </button>
            </div>

            <!-- Output Log -->
            <div class="bg-slate-950 rounded-[2rem] p-8 shadow-inner min-h-[150px] relative overflow-hidden group">
                <div class="flex items-center justify-between mb-4 border-b border-slate-800 pb-4">
                    <span class="text-[10px] font-black text-slate-500 uppercase tracking-widest">Real-time Simulation Log</span>
                    <div class="flex space-x-1.5">
                        <div class="w-2 h-2 rounded-full bg-red-500/50"></div>
                        <div class="w-2 h-2 rounded-full bg-amber-500/50"></div>
                        <div class="w-2 h-2 rounded-full bg-emerald-500/20 group-hover:bg-emerald-500 transition-colors animate-pulse"></div>
                    </div>
                </div>
                <div id="sim-log" class="text-emerald-500 font-mono text-[11px] space-y-2 leading-relaxed max-h-[200px] overflow-y-auto">
                    <p class="opacity-50 tracking-wider">SYSTEM READY. WAITING FOR TRIGGER...</p>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="px-12 py-8 bg-slate-50 border-t border-slate-100 flex items-center justify-between">
            <p class="text-[10px] font-bold text-slate-400 uppercase tracking-widest">QualifiedFlow Diagnostic Engine v1.0</p>
            <a href="../admin/tracking.php" class="text-xs font-black text-primary-600 hover:text-primary-800 transition-all uppercase tracking-widest flex items-center">
                Go to Live Feed
                <svg class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M17 8l4 4m0 0l-4 4m4-4H3"></path></svg>
            </a>
        </div>
    </div>

    <script>
        const LOG = document.getElementById('sim-log');
        let currentSessionKey = 'test_sim_' + Math.floor(Math.random() * 900000 + 100000);
        let clientId = <?php echo json_encode($clientData->id); ?>;

        function log(msg, type = 'info') {
            const time = new Date().toLocaleTimeString();
            const color = type === 'error' ? 'text-red-400' : (type === 'success' ? 'text-emerald-400' : 'text-primary-300');
            const newLine = document.createElement('p');
            newLine.className = color + ' tracking-tight';
            newLine.innerHTML = `<span class="opacity-30 mr-2">[${time}]</span> <span class="uppercase font-black text-[9px] mr-2">${type}:</span> ${msg}`;
            LOG.appendChild(newLine);
            LOG.scrollTop = LOG.scrollHeight;
        }

        async function simulatePageView() {
            log(`Initializing session: ${currentSessionKey}...`);
            try {
                const res = await fetch('track.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        sessionKey: currentSessionKey,
                        clientId: clientId,
                        eventName: 'page_view',
                        eventData: {
                            referrer: 'https://facebook.com/ads',
                            utm_source: 'fb_ad_campaign',
                            utm_medium: 'cpc',
                            utm_campaign: 'simulation_test'
                        }
                    })
                });
                const data = await res.json();
                if (data.success) log("Page view recorded! Check Activity Feed.", "success");
                else log("Server rejected tracking: " + data.message, "error");
            } catch (err) {
                log("Network failed connecting to track.php", "error");
            }
        }

        async function simulateEngagement() {
            // 1. Log Quiz Start
            log("Logging 'quiz_start' event...");
            await fetch('track.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sessionKey: currentSessionKey,
                    clientId: clientId,
                    eventName: 'quiz_start',
                    eventData: {}
                })
            });

            // 2. Log Questions (using dummy IDs q_1, q_2, q_3)
            const questions = [
                { id: 'q_1', text: 'Before we begin, what is your current background?' },
                { id: 'q_2', text: 'Understood. Based on that, what is the main goal you are trying to achieve right now?' },
                { id: 'q_3', text: 'Got it. When are you looking to realistically start seeing results?' }
            ];
            const answers = ['Manager', '₹10,000+', 'Immediately'];
            
            for (let i = 0; i < questions.length; i++) {
                log(`Reporting answer: ${questions[i].text} -> ${answers[i]}...`);
                await fetch('track.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        sessionKey: currentSessionKey,
                        clientId: clientId,
                        eventName: 'question_answered',
                        eventData: {
                            question_id: questions[i].id,
                            question_text: questions[i].text,
                            answer: answers[i],
                            score: 5
                        }
                    })
                });
                await new Promise(r => setTimeout(r, 600));
            }

            // 3. Log Lead Form View
            log("Logging 'lead_form_view' event...");
            await fetch('track.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sessionKey: currentSessionKey,
                    clientId: clientId,
                    eventName: 'lead_form_view',
                    eventData: { tier: 'HIGH' }
                })
            });

            log("Engagement sequence complete.", "success");
        }

        async function simulateConversion() {
            log("Constructing lead payload...");
            const leadData = {
                clientId: clientId,
                fname: "Simulated Lead (" + currentSessionKey.substr(-4) + ")",
                email: "simulated_lead@example.com",
                whatsapp: "+91 999 888 7777",
                tier: "HIGH",
                score: 35,
                answers: { 
                    "q_1": "Manager",
                    "q_2": "₹10,000+" 
                },
                urlData: { utm_source: "test_suite" }
            };

            try {
                const res = await fetch('submit.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(leadData)
                });
                const data = await res.json();
                if (data.status === 'success') {
                    log("Lead saved in database. Now logging conversion event...", "info");
                    
                    // Log Conversion Activity
                    await fetch('track.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            sessionKey: currentSessionKey,
                            clientId: clientId,
                            eventName: 'lead_submitted',
                            eventData: { 
                                name: leadData.fname,
                                email: leadData.email 
                            }
                        })
                    });

                    log("CONVERSION LOGGED! Pipeline verified.", "success");
                } else {
                    log("Submission failed: " + data.error, "error");
                }
            } catch (err) {
                log("Network failed connecting to submit.php", "error");
            }
        }
    </script>
</body>
</html>
