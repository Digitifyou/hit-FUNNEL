<?php require_once 'api/db.php'; ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($clientData->company_name); ?> Assessment</title>

    <!-- Google Fonts: Outfit -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800;900&display=swap"
        rel="stylesheet">

    <!-- Custom CSS -->
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo filemtime(__DIR__.'/assets/css/style.css'); ?>">

    <!-- Tailwind CSS (for Quiz/Traditional Modules) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: 'var(--primary-color)',
                        'primary-hover': 'var(--primary-hover)',
                    },
                    boxShadow: {
                        'primary-glow': '0 4px 14px var(--primary-glow)',
                    }
                }
            }
        }
    </script>

    <!-- Dynamically Overwrite CSS Theme using SaaS DB Settings -->
    <style>
        :root {
            --primary-color: <?php echo $clientData->brand_color; ?>;
            --primary-hover: <?php echo $clientData->brand_color; ?>cc;
            --primary-glow: <?php echo $clientData->brand_color; ?>40;
            --primary-soft: <?php echo $clientData->brand_color; ?>14;
            --primary-mid:  <?php echo $clientData->brand_color; ?>26;
            --user-bubble:  <?php echo $clientData->brand_color; ?>;
            --border-primary: <?php echo $clientData->brand_color; ?>4d;
        }
    </style>

    <!-- Meta Pixel Code (Dynamic per tenant) -->
    <?php if (!empty($clientData->meta_pixel_id)): ?>
        <script>
            !function (f, b, e, v, n, t, s) {
                if (f.fbq) return; n = f.fbq = function () {
                    n.callMethod ?
                        n.callMethod.apply(n, arguments) : n.queue.push(arguments)
                };
                if (!f._fbq) f._fbq = n; n.push = n; n.loaded = !0; n.version = '2.0';
                n.queue = []; t = b.createElement(e); t.async = !0;
                t.src = v; s = b.getElementsByTagName(e)[0];
                s.parentNode.insertBefore(t, s)
            }(window, document, 'script',
                'https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', '<?php echo htmlspecialchars($clientData->meta_pixel_id); ?>');
            fbq('track', 'PageView');
        </script>
    <?php endif; ?>

    <!-- Enhanced Tracking Architecture: DataLayer Initialization -->
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        window.dataLayer.push({
            'event': 'QuizLanding',
            'client_slug': '<?php echo htmlspecialchars($client_slug); ?>'
        });

        // Inject Server-Side Client Data into Global JS Object securely
        window.SAAS_CONFIG = {
            clientId: <?php echo json_encode($clientData->id); ?>,
            clientSlug: <?php echo json_encode($client_slug); ?>,
            funnelId: <?php echo json_encode($funnelData->id); ?>,
            funnelSlug: <?php echo json_encode($funnelData->funnel_slug); ?>,
            companyName: <?php echo json_encode($clientData->company_name); ?>,
            brandColor: <?php echo json_encode($clientData->brand_color); ?>,
            logoUrl: <?php echo json_encode($clientData->logo_url); ?>,
            pixelId: <?php echo json_encode($clientData->meta_pixel_id); ?>,
            waNumber: <?php echo json_encode($clientData->whatsapp_number); ?>,
            moduleType: <?php echo json_encode($clientData->module_type ?? 'chat'); ?>,
            aiEnabled: <?php echo intval($clientData->ai_enabled ?? 0); ?>
        };

        // --- SESSION AND TRACKING INITIALIZATION ---
        (function() {
            function generateSessionId() {
                return 'sess_' + Math.random().toString(36).substr(2, 9) + '_' + Date.now();
            }

            let sessionKey = localStorage.getItem('quiz_session_key');
            if (!sessionKey) {
                sessionKey = generateSessionId();
                localStorage.setItem('quiz_session_key', sessionKey);
            }
            window.SAAS_SESSION_KEY = sessionKey;

            const urlParams = new URLSearchParams(window.location.search);
            const trackData = {
                sessionKey: sessionKey,
                clientId: window.SAAS_CONFIG.clientId,
                eventName: 'page_view',
                eventData: {
                    referrer: document.referrer,
                    utm_source: urlParams.get('utm_source') || '',
                    utm_medium: urlParams.get('utm_medium') || '',
                    utm_campaign: urlParams.get('utm_campaign') || ''
                }
            };

            fetch(`api/track.php?c=${window.SAAS_CONFIG.clientSlug}&f=${window.SAAS_CONFIG.funnelSlug}`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(trackData)
            }).catch(err => console.error('Tracking Error:', err));
        })();
    </script>
    <!-- JS Libraries -->
    <script src="https://cdn.jsdelivr.net/npm/canvas-confetti@1.6.0/dist/confetti.browser.min.js"></script>
</head>

<body>
    <div class="bg-mesh">
        <div class="mesh-circle mesh-1"></div>
        <div class="mesh-circle mesh-2"></div>
        <div class="mesh-circle mesh-3"></div>
    </div>

    <!-- Dynamic Top Banner — brand-colored -->
    <?php if (!empty($clientData->offer_banner_text)): ?>
    <div class="w-full text-white text-[11px] font-black uppercase tracking-widest text-center py-2.5 flex items-center justify-center gap-2 relative z-50"
         style="background: linear-gradient(90deg, var(--primary-color), color-mix(in srgb, var(--primary-color) 70%, #014573)); box-shadow: 0 2px 16px var(--primary-glow);">
        <span class="relative flex h-2 w-2">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-white opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
        </span>
        <?php echo htmlspecialchars($clientData->offer_banner_text); ?>
    </div>
    <?php endif; ?>

    <!-- Main Wrapper with Module-Specific Class -->
    <main
        class="chat-wrapper <?php echo ($clientData->module_type ?? 'chat') === 'quiz' ? 'mode-quiz' : 'mode-chat'; ?> relative shadow-2xl">
        <header class="chat-header">
            <div class="ai-profile">
                <?php if (!empty($clientData->logo_url)): ?>
                    <img src="<?php echo htmlspecialchars($clientData->logo_url); ?>" alt="Logo" class="ai-avatar"
                        style="background:transparent; object-fit:contain;">
                <?php else: ?>
                    <div class="ai-avatar">Q</div>
                <?php endif; ?>
                <div class="ai-info">
                    <h1>
                        <?php echo htmlspecialchars($clientData->company_name); ?>
                    </h1>
                    <span class="status-indicator"><span class="dot"></span> Online</span>
                </div>
            </div>
            <!-- Progress indicator in header -->
            <div class="chat-progress">
                <span id="header-progress-text">Initializing...</span>
                <div class="progress-track-small">
                    <div id="header-progress-bar" class="progress-fill-small" style="width: 0%;"></div>
                </div>
            </div>
        </header>

        <!-- Scrollable Message Area -->
        <section id="chat-container" class="chat-container">

            <?php if (($clientData->module_type ?? 'chat') === 'chat'): ?>
                <!-- Conversational Landing / Intro Message -->
                <div id="msg-intro" class="message ai-message active">
                    <div class="avatar-sm">
                        <?php if (!empty($clientData->logo_url)): ?>
                            <img src="<?php echo htmlspecialchars($clientData->logo_url); ?>" alt="Avatar"
                                style="width:100%; height:100%; object-fit:contain; border-radius:inherit;">
                        <?php else: ?>
                            Q
                        <?php endif; ?>
                    </div>
                    <div class="msg-bubble">
                        <?php
                        $welcomeText = $clientData->welcome_text;
                        if (empty($welcomeText)) {
                            $welcomeText = "Hi there. 👋 I'm the " . $clientData->company_name . " Intelligence System.\n\nI analyze your background to determine exactly which pathway guarantees your ideal outcome.\n\nAre you ready to find out what you're capable of? It takes about 60 seconds.";
                        }
                        $lines = explode("\n", $welcomeText);
                        foreach ($lines as $line) {
                            if (trim($line) === "")
                                continue;
                            echo '<p style="margin-bottom:0.8rem; last:margin-bottom:0;">' . htmlspecialchars(trim($line)) . '</p>';
                        }
                        ?>
                    </div>
                </div>
            <?php else: ?>
                <!-- Traditional Quiz Landing / Launchpad -->
                <div id="quiz-landing" class="quiz-launchpad py-10">
                    <div class="text-center space-y-7 animate-quiz-enter">

                        <?php if (!empty($clientData->landing_banner_url)): ?>
                            <div class="w-full rounded-[1.5rem] overflow-hidden shadow-lg mb-8"
                                 style="border: 1.5px solid var(--border-color); box-shadow: 0 12px 32px var(--primary-soft);">
                                <img src="<?php echo htmlspecialchars($clientData->landing_banner_url); ?>" alt="Assessment Banner" class="w-full aspect-[16/9] object-cover block">
                            </div>
                        <?php else: ?>
                            <div class="flex items-center justify-center mb-6">
                                <div class="w-24 h-24 rounded-[2rem] flex items-center justify-center shadow-xl overflow-hidden"
                                     style="background: var(--primary-soft); border: 2.5px solid color-mix(in srgb, var(--primary-color) 20%, transparent); box-shadow: 0 16px 40px var(--primary-glow);">
                                    <?php if (!empty($clientData->logo_url)): ?>
                                        <img src="<?php echo htmlspecialchars($clientData->logo_url); ?>" alt="Logo" class="w-full h-full object-contain p-3">
                                    <?php else: ?>
                                        <span class="text-4xl font-black" style="color: var(--primary-color);">
                                            <?php echo strtoupper(substr($clientData->company_name, 0, 1)); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Brand accent line above title -->
                        <div class="flex items-center justify-center gap-2">
                            <div class="h-0.5 w-8 rounded-full" style="background: var(--primary-color);"></div>
                            <span class="text-[10px] font-black uppercase tracking-[0.2em]" style="color: var(--primary-color);">Assessment</span>
                            <div class="h-0.5 w-8 rounded-full" style="background: var(--primary-color);"></div>
                        </div>

                        <div class="space-y-3">
                            <h2 class="text-[2.2rem] font-black text-slate-900 leading-tight tracking-tight">
                                <?php echo htmlspecialchars($clientData->company_name); ?>
                            </h2>
                            <div class="text-slate-500 font-medium text-base leading-relaxed max-w-[380px] mx-auto">
                                <?php
                                $welcomeText = $clientData->welcome_text;
                                if (empty($welcomeText)) {
                                    echo "This assessment will identify the best path forward for your goals. Takes about 60 seconds.";
                                } else {
                                    echo nl2br(htmlspecialchars($welcomeText));
                                }
                                ?>
                            </div>
                        </div>

                        <div class="pt-2">
                            <button id="btn-start-quiz-traditional"
                                class="btn btn-primary btn-pulse group relative px-10 py-5 text-white font-black text-lg rounded-[2rem]">
                                Begin Assessment
                                <svg class="inline-block ml-2 w-5 h-5 transition-transform group-hover:translate-x-1"
                                    fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="3"
                                        d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                </svg>
                            </button>
                        </div>

                        <div class="flex items-center justify-center gap-6 pt-2">
                            <div class="flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20" style="color: var(--primary-color);"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                Takes 60s
                            </div>
                            <div class="flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20" style="color: var(--primary-color);"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                                No Credit Card
                            </div>
                            <div class="flex items-center gap-1.5 text-[10px] font-black uppercase tracking-widest text-slate-400">
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20" style="color: var(--primary-color);"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
                                Secure
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Dynamic Messages injected here via JS -->

            <!-- Typing Indicator (Hidden by default) -->
            <div id="typing-indicator" class="message ai-message hidden">
                <div class="avatar-sm">
                    <?php if (!empty($clientData->logo_url)): ?>
                        <img src="<?php echo htmlspecialchars($clientData->logo_url); ?>" alt="Avatar"
                            style="width:100%; height:100%; object-fit:contain; border-radius:inherit;">
                    <?php else: ?>
                        Q
                    <?php endif; ?>
                </div>
                <div class="msg-bubble typing-bubble">
                    <div class="typing-dot"></div>
                    <div class="typing-dot"></div>
                    <div class="typing-dot"></div>
                </div>
            </div>

            <!-- Traditional Quiz Mode Container -->
            <div id="quiz-module-container" class="hidden">
                <div id="quiz-track-header" class="mb-10">
                    <div class="flex items-center justify-between mb-4">
                        <span class="text-[10px] font-black text-slate-400 uppercase tracking-[0.2em]"
                            id="quiz-step-label">Assessment Progress</span>
                        <span class="text-[10px] font-black text-slate-900" id="quiz-step-count">0%</span>
                    </div>
                    <div class="h-1.5 w-full bg-slate-100 rounded-full overflow-hidden">
                        <div id="quiz-progress-bar" class="h-full bg-primary transition-all duration-500"
                            style="width: 0%"></div>
                    </div>
                </div>

                <div id="quiz-card-wrapper" class="space-y-8 min-h-[400px] flex flex-col justify-center">
                    <!-- Dynamic Question Content -->
                </div>
            </div>

        </section>

        <!-- Input Area (Fixed to bottom) -->
        <footer class="chat-input-area">

            <!-- Landing CTA -->
            <div id="input-landing">
                <button id="btn-start-quiz" class="btn btn-primary btn-pulse w-full">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                        style="margin-right:8px;">
                        <polygon points="5 3 19 12 5 21 5 3"></polygon>
                    </svg>
                    Start Assessment
                </button>
            </div>

            <!-- Quiz Options Container -->
            <div id="input-options" class="hidden">
                <!-- Option chips injected here by JS -->
            </div>

            <!-- Final Lead Form Container (High-Trust Offer Card) -->
            <div id="input-lead-form" class="hidden w-full animate-quiz-enter px-3 pb-2">
                <div class="bg-white rounded-[1.75rem] overflow-hidden" style="box-shadow: 0 24px 64px -16px rgba(0,0,0,0.22), 0 0 0 1px var(--border-color);">

                    <!-- Brand gradient top strip -->
                    <div class="h-1.5 w-full" style="background: linear-gradient(90deg, var(--primary-color), color-mix(in srgb, var(--primary-color) 60%, #a78bfa));"></div>

                    <div class="px-7 pt-6 pb-7 text-center">
                        <!-- Icon badge -->
                        <div class="mx-auto w-14 h-14 mb-4 rounded-2xl flex items-center justify-center"
                             style="background: linear-gradient(135deg, var(--primary-soft), color-mix(in srgb, var(--primary-color) 12%, transparent)); border: 1.5px solid color-mix(in srgb, var(--primary-color) 25%, transparent);">
                            <svg class="w-7 h-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" style="color: var(--primary-color);">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                        </div>

                        <h3 class="text-[1.35rem] font-black text-slate-900 tracking-tight leading-tight mb-1.5">
                            <?php echo htmlspecialchars($clientData->offer_headline ?? 'Try 2 Days Risk-Free'); ?>
                        </h3>
                        <p class="text-[0.8rem] font-medium text-slate-500 mb-5 leading-relaxed px-3">
                            <?php echo htmlspecialchars($clientData->offer_pitch ?? 'Attend live classes, meet mentors, and experience the full program — before you pay a rupee.'); ?>
                        </p>

                        <!-- Form fields -->
                        <form id="lead-form" class="space-y-2.5 mb-5 text-left">
                            <div class="relative">
                                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                <input type="text" id="fname" placeholder="Full Name"
                                    class="lead-input pl-10"
                                    style="padding-left: 2.5rem;" required>
                            </div>
                            <div class="relative">
                                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                <input type="email" id="email" placeholder="Email Address"
                                    class="lead-input"
                                    style="padding-left: 2.5rem;" required>
                            </div>
                            <div class="relative">
                                <svg class="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                                <input type="tel" id="whatsapp" placeholder="Phone Number"
                                    class="lead-input"
                                    style="padding-left: 2.5rem;" required>
                            </div>

                            <button type="submit" id="btn-submit-lead"
                                class="w-full mt-1 py-4 rounded-xl font-black text-sm uppercase tracking-widest text-white flex items-center justify-center gap-2 group transition-all btn btn-primary btn-pulse"
                                style="font-size: 0.82rem;">
                                <?php echo htmlspecialchars($clientData->offer_cta_text ?? 'Claim Free Access'); ?>
                                <svg class="w-4 h-4 transition-transform group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </form>

                        <!-- Benefits strip -->
                        <div class="grid grid-cols-3 gap-2 mb-5">
                            <div class="flex flex-col items-center gap-1 p-2 rounded-xl" style="background: var(--primary-soft);">
                                <span class="text-lg">🎓</span>
                                <span class="text-[9px] font-bold uppercase tracking-wider" style="color: var(--primary-color);"><?php echo htmlspecialchars($clientData->offer_benefit_1 ?? 'Live access'); ?></span>
                            </div>
                            <div class="flex flex-col items-center gap-1 p-2 rounded-xl" style="background: var(--primary-soft);">
                                <span class="text-lg">💬</span>
                                <span class="text-[9px] font-bold uppercase tracking-wider" style="color: var(--primary-color);"><?php echo htmlspecialchars($clientData->offer_benefit_2 ?? 'Meet mentors'); ?></span>
                            </div>
                            <div class="flex flex-col items-center gap-1 p-2 rounded-xl" style="background: var(--primary-soft);">
                                <span class="text-lg">💡</span>
                                <span class="text-[9px] font-bold uppercase tracking-wider" style="color: var(--primary-color);"><?php echo htmlspecialchars($clientData->offer_benefit_3 ?? 'Full materials'); ?></span>
                            </div>
                        </div>

                        <!-- Trust bar -->
                        <div class="pt-4 border-t border-slate-100 space-y-3">
                            <p class="text-[10.5px] font-black text-slate-800">Not satisfied? <span style="color: var(--primary-color);"><?php echo htmlspecialchars($clientData->offer_guarantee_text ?? '100% Money Back Guarantee'); ?></span></p>
                            <div class="flex flex-wrap justify-center gap-1.5">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-lg text-[9px] font-bold text-slate-500">🔒 Secure</span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-50 border border-slate-200 rounded-lg text-[9px] font-bold text-slate-500">💳 No Card</span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[9px] font-bold text-emerald-600" style="background: rgba(16,185,129,0.08); border: 1px solid rgba(16,185,129,0.2);">✅ Instant Access</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="input-thankyou" style="width: 100%;" class="hidden px-4 pb-4">
                <a href="#" id="wa-redirect-btn" class="btn btn-whatsapp w-full flex items-center justify-center gap-2 py-4 rounded-2xl shadow-lg hover:shadow-xl transition-all font-black uppercase tracking-widest text-xs" target="_blank"
                    rel="noopener noreferrer" style="background:#25D366; color:white;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                        fill="currentColor">
                        <path
                            d="M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 1.942 6.556L.067 24l5.602-1.468A11.972 11.972 0 0 0 11.944 24c6.627 0 12-5.373 12-12s-5.373-12-12-12zm.056 20.18c-1.802 0-3.565-.486-5.11-1.408l-.367-.218-3.791.993.999-3.7-.24-.38A8.17 8.17 0 0 1 3.82 12a8.18 8.18 0 0 1 8.18-8.18c4.512 0 8.182 3.67 8.182 8.18s-3.67 8.18-8.182 8.18zm4.49-6.13c-.246-.123-1.46-.72-1.687-.803-.227-.082-.392-.123-.556.123-.164.246-.637.803-.78.966-.143.164-.287.185-.533.062-.246-.123-1.04-.384-1.983-1.226-.734-.654-1.229-1.462-1.373-1.708-.144-.246-.015-.378.107-.501.111-.11.246-.287.37-.43.123-.144.164-.246.246-.41.082-.164.041-.308-.02-.43-.062-.123-.556-1.343-.762-1.838-.2-.486-.403-.42-.556-.428l-.472-.007c-.164 0-.43.062-.656.308s-.86.84-.86 2.05c0 1.21.88 2.378 1.004 2.542.123.164 1.734 2.646 4.197 3.71.586.253 1.042.404 1.397.518.587.186 1.121.16 1.543.097.472-.07 1.46-.596 1.665-1.17.205-.574.205-1.066.143-1.17-.061-.102-.225-.164-.471-.287z" />
                    </svg>
                    Continue on WhatsApp
                </a>
            </div>

        </footer>
    </main>

    <!-- App Logic -->
    <script src="assets/js/app.js?v=<?php echo time(); ?>"></script>
</body>

</html>