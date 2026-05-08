// ==========================================
// AI CONVERSATIONAL QUIZ ENGINE (Multi-Tenant)
// ==========================================

// Global configuration securely injected by PHP in index.php
const config = window.SAAS_CONFIG || {
    clientId: 2,
    companyName: "Default",
    brandColor: "#2563eb",
    logoUrl: "",
    pixelId: "",
    waNumber: "919876543210"
};

// Start with empty questions, we will fetch them from the database
let QUESTIONS = [];

// App State
const state = {
    currentQuestionIndex: 0,
    totalScore: 0,
    maxPossibleScore: 0, // Calculated dynamically after fetch
    answers: {},
    isAutoDisqualified: false,
    finalTier: null,
    isTyping: false
};

// --- TRACKING UTILITY ---
async function trackActivity(eventName, eventData = {}) {
    const sessionKey = window.SAAS_SESSION_KEY || localStorage.getItem('quiz_session_key');
    if (!sessionKey) return;

    try {
        await fetch(`api/track.php?c=${config.clientSlug || ''}&f=${config.funnelSlug}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                sessionKey,
                clientId: config.clientId,
                eventName,
                eventData
            })
        });
    } catch (err) {
        console.error('Tracking Error:', err);
    }
}

// DOM Refs
const DOM = {
    chatContainer: document.getElementById('chat-container'),
    typingIndicator: document.getElementById('typing-indicator'),
    inputLanding: document.getElementById('input-landing'),
    inputOptions: document.getElementById('input-options'),
    inputLeadForm: document.getElementById('input-lead-form'),
    inputThankYou: document.getElementById('input-thankyou'),
    btnStart: document.getElementById('btn-start-quiz'),
    progressBar: document.getElementById('header-progress-bar'),
    progressText: document.getElementById('header-progress-text'),
    leadForm: document.getElementById('lead-form'),
    waBtn: document.getElementById('wa-redirect-btn'),
    // Quiz Module Specifics
    quizModuleContainer: document.getElementById('quiz-module-container'),
    quizCardWrapper: document.getElementById('quiz-card-wrapper'),
    quizProgressBar: document.getElementById('quiz-progress-bar'),
    quizStepCount: document.getElementById('quiz-step-count'),
    msgIntro: document.getElementById('msg-intro'),
    inputContainer: document.querySelector('.chat-input-area')
};

// ==========================================
// CHAT ENGINE
// ==========================================

function scrollToBottom() {
    DOM.chatContainer.scrollTop = DOM.chatContainer.scrollHeight;
}

function showTyping() {
    state.isTyping = true;
    DOM.chatContainer.appendChild(DOM.typingIndicator); // Move to bottom
    DOM.typingIndicator.classList.remove('hidden');
    scrollToBottom();
}

function hideTyping() {
    state.isTyping = false;
    DOM.typingIndicator.classList.add('hidden');
}

function recordAnswer(question, option) {
    state.answers[question.id] = option.text;
    state.totalScore += option.score;

    if (option.next_id === 'disqualified') {
        state.isAutoDisqualified = true;
    }

    trackActivity('question_answered', {
        question_id: question.id,
        question_text: question.text,
        answer: option.text,
        score: option.score,
        is_disqualified: option.next_id === 'disqualified'
    });
}

function getAIAvatarHTML() {
    if (config.logoUrl) {
        return `<img src="${config.logoUrl}" alt="Avatar" style="width:100%; height:100%; object-fit:contain; border-radius:inherit;">`;
    }
    return 'AI';
}

function appendAIMessage(text) {
    const msgDiv = document.createElement('div');
    msgDiv.className = 'message ai-message';
    msgDiv.innerHTML = `
        <div class="avatar-sm">${getAIAvatarHTML()}</div>
        <div class="msg-bubble"><p>${text}</p></div>
    `;
    DOM.chatContainer.insertBefore(msgDiv, DOM.typingIndicator);
    scrollToBottom();
}

function appendUserMessage(text) {
    const msgDiv = document.createElement('div');
    msgDiv.className = 'message user-message';
    msgDiv.innerHTML = `
        <div class="msg-bubble"><p>${text}</p></div>
    `;
    DOM.chatContainer.insertBefore(msgDiv, DOM.typingIndicator);
    scrollToBottom();
}

function updateProgress() {
    const progressPercent = ((state.currentQuestionIndex) / QUESTIONS.length) * 100;
    DOM.progressBar.style.width = `${progressPercent}%`;
    DOM.progressText.innerText = `Step ${state.currentQuestionIndex} of ${QUESTIONS.length}`;
}

// ==========================================
// FLOW CONTROL
// ==========================================

const startQuizAction = async () => {
    DOM.inputLanding?.classList.add('hidden');
    document.getElementById('quiz-landing')?.classList.add('hidden');

    // Add active state to wrapper for CSS
    document.querySelector('.chat-wrapper')?.classList.add('quiz-active');

    window.dataLayer.push({ event: 'QuizStarted' });
    trackActivity('quiz_start');

    try {
        const response = await fetch(`api/get_questions.php?client_id=${config.clientId}&c=${config.clientSlug}&f=${config.funnelSlug}`);
        const data = await response.json();

        if (data.success && data.questions && data.questions.length > 0) {
            QUESTIONS = data.questions;
            // Safe maxPossibleScore calculation — guards against questions with no options
            state.maxPossibleScore = QUESTIONS.reduce((acc, q) => {
                const opts = q.options || [];
                if (opts.length === 0) return acc;
                return acc + Math.max(...opts.map(o => o.score || 0));
            }, 0);
        } else {
            // Known issue: server returned success but empty questions - use fallback
            console.warn("API returned no questions for client_id:", config.clientId, ". Using fallback.");
            throw new Error("No questions found for this client.");
        }
    } catch (err) {
        console.error("Failed to load questions from DB, using fallback:", err.message);
        QUESTIONS = [
            { id: "q_f1", type: "choice", text: "What is your current background?", options: [{ text: "Working professional seeking a career change", score: 5 }, { text: "Recent graduate looking for a job", score: 4 }, { text: "Student exploring options", score: 3 }, { text: "Other", score: 1 }] },
            { id: "q_f2", type: "choice", text: "What is your main goal right now?", options: [{ text: "Get a high-paying tech job / salary hike", score: 5 }, { text: "Learn a specific skill", score: 4 }, { text: "Start a business or freelance", score: 4 }, { text: "Just exploring", score: 1 }] },
            { id: "q_f3", type: "choice", text: "When are you looking to see results?", options: [{ text: "Right now / This week", score: 5 }, { text: "Within 1-2 months", score: 4 }, { text: "Within 6 months", score: 3 }, { text: "No rush", score: 1 }] },
            { id: "q_f4", type: "choice", text: "How many hours per week can you commit?", options: [{ text: "15+ hours", score: 5 }, { text: "10-15 hours", score: 4 }, { text: "5-10 hours", score: 3 }, { text: "Under 5 hours", score: 1 }] },
            { id: "q_f5", type: "choice", text: "What is your biggest challenge right now?", options: [{ text: "Lack of right skills or guidance", score: 5 }, { text: "Applying to jobs but no response", score: 5 }, { text: "Stuck in a low-growth role", score: 4 }, { text: "Not sure which field to choose", score: 2 }] }
        ];
        state.maxPossibleScore = 25;
    }

    if (config.moduleType === 'quiz') {
        initQuizModule();
    } else {
        initChatModule();
    }
};

DOM.btnStart?.addEventListener('click', startQuizAction);
document.getElementById('btn-start-quiz-traditional')?.addEventListener('click', startQuizAction);

function initChatModule() {
    appendUserMessage("Start Assessment");
    showTyping();
    setTimeout(() => {
        hideTyping();
        askQuestion(0);
    }, 1200);
}

function initQuizModule() {
    // Hide UI elements not needed for Quiz Mode
    DOM.msgIntro?.classList.add('hidden');
    DOM.inputContainer?.classList.add('hidden');

    // Show Quiz Module
    DOM.quizModuleContainer?.classList.remove('hidden');
    renderQuizQuestion();
}

function getEngagementNudge(currentIndex, total) {
    const remaining = total - currentIndex;
    if (currentIndex === 0) return null; // No nudge on first question
    if (remaining === 1) return { icon: '🏁', text: 'Last question — your result is ready after this!' };
    if (remaining === 2) return { icon: '⚡', text: `Only ${remaining} questions left!` };
    if (remaining === 3) return { icon: '🔥', text: 'Almost there — keep going!' };
    const halfway = Math.floor(total / 2);
    if (currentIndex === halfway) return { icon: '💡', text: "Halfway there! We're building your profile." };
    return null;
}

function renderQuizQuestion() {
    const question = QUESTIONS[state.currentQuestionIndex];
    if (!question) return;

    // Progress updates
    const progress = (state.currentQuestionIndex / QUESTIONS.length) * 100;
    DOM.quizProgressBar.style.width = `${progress}%`;
    DOM.quizStepCount.textContent = `${Math.round(progress)}%`;

    // Build optional engagement nudge
    const nudge = getEngagementNudge(state.currentQuestionIndex, QUESTIONS.length);
    const nudgeHTML = nudge ? `
        <div class="quiz-nudge-bar animate-quiz-enter">
            <span class="quiz-nudge-icon">${nudge.icon}</span>
            <span class="quiz-nudge-text">${nudge.text}</span>
        </div>` : '';

    const stepNum = state.currentQuestionIndex + 1;
    const totalSteps = QUESTIONS.length;

    const questionCardHTML = `
        <div class="quiz-question-card animate-quiz-enter" style="display:flex;flex-direction:column;gap:0;">

            <!-- Step badge + nudge row -->
            <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;margin-bottom:1.25rem;">
                <span style="
                    display:inline-flex;align-items:center;gap:0.4rem;
                    font-size:0.7rem;font-weight:900;letter-spacing:0.08em;text-transform:uppercase;
                    color:var(--primary-color);
                    background:var(--primary-soft,rgba(37,99,235,0.08));
                    border:1.5px solid color-mix(in srgb,var(--primary-color) 25%,transparent);
                    border-radius:9999px;padding:0.35rem 0.9rem;">
                    <span style="width:6px;height:6px;border-radius:50%;background:var(--primary-color);display:inline-block;"></span>
                    Step ${stepNum} of ${totalSteps}
                </span>
                ${nudge ? `
                <div class="quiz-nudge-bar" style="display:inline-flex;align-items:center;gap:0.4rem;">
                    <span>${nudge.icon}</span>
                    <span style="font-size:0.78rem;font-weight:800;color:var(--primary-color);">${nudge.text}</span>
                </div>` : ''}
            </div>

            <h2 class="quiz-question-title">${question.text}</h2>

            <!-- Options -->
            <div style="display:flex;flex-direction:column;gap:0.65rem;margin-top:0.25rem;">
                ${question.type === 'text' ? `
                    <input type="text" id="quiz-text-input"
                        style="width:100%;padding:1.1rem 1.4rem;background:#f8fafc;border:2px solid #e2e8f0;border-radius:1.25rem;outline:none;font-weight:700;color:#0f172a;font-size:1rem;transition:border-color .2s,box-shadow .2s;font-family:inherit;"
                        placeholder="Type your answer here..."
                        onfocus="this.style.borderColor='var(--primary-color)';this.style.boxShadow='0 0 0 4px var(--primary-soft,rgba(37,99,235,0.08))'"
                        onblur="this.style.borderColor='#e2e8f0';this.style.boxShadow='none'">
                    <button onclick="handleQuizTextSubmit()"
                        class="btn btn-primary" style="width:100%;padding:1.1rem;border-radius:1.25rem;font-weight:900;font-size:1rem;margin-top:0.5rem;">
                        Continue →
                    </button>
                ` : question.options.map((opt, i) => `
                    <div class="quiz-option-card" onclick="handleQuizChoice(${i})"
                        style="display:flex;align-items:center;gap:0;animation-delay:${i * 0.07}s;">
                        <!-- Letter badge -->
                        <span style="
                            width:30px;height:30px;min-width:30px;
                            border-radius:0.55rem;
                            background:var(--primary-soft,rgba(37,99,235,0.08));
                            color:var(--primary-color);
                            font-size:0.72rem;font-weight:900;
                            display:flex;align-items:center;justify-content:center;
                            margin-right:0.9rem;
                            position:relative;z-index:1;
                            flex-shrink:0;">
                            ${String.fromCharCode(65 + i)}
                        </span>
                        <!-- Option text -->
                        <span style="position:relative;z-index:1;flex:1;font-size:0.95rem;font-weight:600;">${opt.text}</span>
                        <!-- Radio dot -->
                        <div class="quiz-option-dot" style="position:relative;z-index:1;flex-shrink:0;"></div>
                    </div>
                `).join('')}
            </div>
        </div>
    `;

    DOM.quizCardWrapper.innerHTML = questionCardHTML;

    if (question.type === 'text') {
        document.getElementById('quiz-text-input').focus();
    }
}

window.handleQuizChoice = (optionIndex) => {
    const question = QUESTIONS[state.currentQuestionIndex];
    const option = question.options[optionIndex];

    // Visual selection state
    const cards = DOM.quizCardWrapper.querySelectorAll('.quiz-option-card');
    cards[optionIndex].classList.add('selected');

    // Proceed after short delay
    setTimeout(() => {
        recordAnswer(question, option);
        proceedAfterAnswer(option.next_id);
    }, 400);
};

window.handleQuizTextSubmit = () => {
    const input = document.getElementById('quiz-text-input');
    const val = input.value.trim();
    if (!val) return;

    const question = QUESTIONS[state.currentQuestionIndex];
    state.answers[question.id] = val;
    trackActivity('question_answered', {
        question_id: question.id,
        question_text: question.text,
        answer: val,
        type: 'text'
    });
    // Score for text input is neutral/0 unless we implement keyword matching later
    proceedAfterAnswer();
};

function proceedAfterAnswer(nextId = null) {
    if (nextId === 'disqualified') {
        // Hide containers
        DOM.quizModuleContainer?.classList.add('hidden');
        DOM.inputContainer?.classList.remove('hidden');
        runAnalysis();
        return;
    }

    if (nextId && nextId.startsWith('q_')) {
        const targetId = nextId.replace('q_', '');
        const targetIndex = QUESTIONS.findIndex(q => q.id === 'q_' + targetId);
        if (targetIndex !== -1) {
            state.currentQuestionIndex = targetIndex;
            renderQuizQuestion();
            return;
        }
    }

    // Default linear flow
    state.currentQuestionIndex++;
    if (state.currentQuestionIndex < QUESTIONS.length) {
        renderQuizQuestion();
    } else {
        // Transitions to results/lead form
        DOM.quizModuleContainer.classList.add('hidden');
        DOM.inputContainer?.classList.remove('hidden');
        runAnalysis();
    }
}

function askQuestion(index) {
    updateProgress();
    const q = QUESTIONS[index];

    // Track Midpoint
    if (index === 3) window.dataLayer.push({ event: 'QuizMidpoint' });

    appendAIMessage(q.text);

    // Prepare input based on type
    DOM.inputOptions.innerHTML = '';
    
    if (q.type === 'text') {
        const wrapper = document.createElement('div');
        wrapper.className = 'flex flex-col w-full px-4 mb-4';
        wrapper.innerHTML = `
            <div class="flex gap-2">
                <input type="text" id="chat-text-input" class="flex-1 px-6 py-4 bg-white border-2 border-slate-100 rounded-2xl focus:border-primary outline-none font-bold text-slate-800 shadow-sm" placeholder="Type your answer...">
                <button id="chat-text-submit" class="p-4 bg-primary text-white rounded-2xl shadow-lg hover:bg-primary-hover active:scale-95 transition-all">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                </button>
            </div>
        `;
        DOM.inputOptions.appendChild(wrapper);
        
        const input = document.getElementById('chat-text-input');
        const btn = document.getElementById('chat-text-submit');
        
        const submitText = () => {
            const val = input.value.trim();
            if(!val) return;
            handleUserTextEntry(q, val);
        };
        
        btn.onclick = submitText;
        input.onkeypress = (e) => { if(e.key === 'Enter') submitText(); };
        input.focus();
    } else {
        q.options.forEach((opt) => {
            const btn = document.createElement('button');
            btn.className = 'btn chip-btn';
            btn.innerHTML = `<span>${opt.text}</span>`;
            btn.onclick = () => handleUserSelection(q, opt);
            DOM.inputOptions.appendChild(btn);
        });
    }

    DOM.inputOptions.classList.remove('hidden');
    scrollToBottom();
}

function handleUserTextEntry(question, text) {
    DOM.inputOptions.classList.add('hidden');
    appendUserMessage(text);
    state.answers[question.id] = text;
    state.currentQuestionIndex++;
    showTyping();
    
    let typingDelay = 1000 + (Math.random() * 800);
    setTimeout(() => {
        hideTyping();
        if (state.currentQuestionIndex < QUESTIONS.length) {
            askQuestion(state.currentQuestionIndex);
        } else {
            runAnalysis();
        }
    }, typingDelay);
}

function handleUserSelection(question, option) {
    // Hide chips
    DOM.inputOptions.classList.add('hidden');

    // Log user answer in chat
    appendUserMessage(option.text);

    // Save State
    recordAnswer(question, option);

    state.currentQuestionIndex++;

    showTyping();

    // Dynamic delay mapping to mimic real typing based on next question length
    let typingDelay = 1000 + (Math.random() * 800);

    setTimeout(() => {
        hideTyping();
        
        if (option.next_id === 'disqualified') {
            runAnalysis();
            return;
        }

        if (option.next_id && option.next_id.startsWith('q_')) {
            const targetId = option.next_id.replace('q_', '');
            const targetIndex = QUESTIONS.findIndex(q => q.id === 'q_' + targetId);
            if (targetIndex !== -1) {
                state.currentQuestionIndex = targetIndex;
                askQuestion(state.currentQuestionIndex);
                return;
            }
        }

        if (state.currentQuestionIndex < QUESTIONS.length) {
            askQuestion(state.currentQuestionIndex);
        } else {
            runAnalysis();
        }
    }, typingDelay);
}

function runAnalysis() {
    updateProgress();
    window.dataLayer.push({ event: 'QuizCompleted' });

    // Calculate 
    const percentage = (state.totalScore / state.maxPossibleScore) * 100;
    if (state.isAutoDisqualified || percentage < 45) {
        state.finalTier = 'LOW';
    } else if (percentage >= 45 && percentage < 70) {
        state.finalTier = 'MID';
    } else {
        state.finalTier = 'HIGH';
    }

    // Psychological 'Analyzing' Sequence via Chat
    showTyping();
    setTimeout(() => { hideTyping(); appendAIMessage("Analyzing your responses..."); showTyping(); }, 1000);
    setTimeout(() => { hideTyping(); appendAIMessage("Calculating Readiness Score..."); showTyping(); }, 2500);
    setTimeout(() => {
        hideTyping();
        // Dynamic feedback based on first answer
        const firstQId = QUESTIONS[0].id;
        const firstAnswer = state.answers[firstQId];
        appendAIMessage(`Target goal recognized: <strong>${firstAnswer}</strong>`);
        showTyping();
    }, 4000);

    setTimeout(() => {
        hideTyping();
        trackActivity('lead_form_view', { tier: state.finalTier, score: state.totalScore });
        showLeadCapture();
    }, 5500);
}

function showLeadCapture() {
    appendAIMessage("Analysis complete. I've compiled a personalized roadmap that addresses the bottleneck you mentioned earlier.");
    showTyping();

    setTimeout(() => {
        hideTyping();
        appendAIMessage("Where should I send your Final Result and Roadmap?");
        DOM.inputLeadForm.classList.remove('hidden');
        scrollToBottom();
    }, 1500);
}

// ==========================================
// FORM SUBMISSION & API
// ==========================================
DOM.leadForm.addEventListener('submit', async (e) => {
    e.preventDefault();

    const btn = document.getElementById('btn-submit-lead');
    btn.innerText = "Encrypting & Sending...";
    btn.disabled = true;

    // Get UTMs
    const urlParams = new URLSearchParams(window.location.search);

    const formData = {
        clientId: config.clientId,
        fname: document.getElementById('fname').value,
        whatsapp: document.getElementById('whatsapp').value,
        email: document.getElementById('email').value,
        tier: state.finalTier,
        score: state.totalScore,
        answers: state.answers,
        clientSlug: config.clientSlug,
        funnelSlug: config.funnelSlug,
        urlData: {
            utm_source: urlParams.get('utm_source') || '',
            utm_medium: urlParams.get('utm_medium') || '',
            utm_campaign: urlParams.get('utm_campaign') || '',
            fbp: getCookie('_fbp') || '',
            fbc: getCookie('_fbc') || '',
            landing_url: window.location.href,
            referrer: document.referrer || ''
        }
    };

    // Client-side CAPI Track
    window.dataLayer.push({ event: 'QuizLead', tier: state.finalTier });
    if (state.finalTier === 'HIGH') window.dataLayer.push({ event: 'HighIntentLead' });

    // Meta Pixel Lead Tracking
    if (typeof fbq === 'function') {
        fbq('track', 'Lead');
    }

    try {
        await fetch(`api/submit.php?c=${config.clientSlug}&f=${config.funnelSlug}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formData)
        });
        trackActivity('lead_submitted', { 
            name: formData.fname, 
            email: formData.email, 
            phone: formData.whatsapp,
            tier: state.finalTier
        });
        finishFunnel(formData.fname);
    } catch (err) {
        finishFunnel(formData.fname); // Proceed anyway
    }
});

function finishFunnel(name) {
    DOM.inputLeadForm.classList.add('hidden');
    appendUserMessage("My Details Submitted");
    showTyping();

    setTimeout(() => {
        hideTyping();
        let finalAI = `Perfect, ${name}. Your profile mapped to our <strong>${state.finalTier === 'HIGH' ? 'Top Tier' : 'Explorer'}</strong> cohort.`;

        if (state.finalTier === 'HIGH') {
            finalAI += `<br><br>Because of your high score, you qualify for an immediate Senior Counsellor review. They have been assigned your case.`;
        } else {
            finalAI += `<br><br>I've formulated your preliminary resources. Our team will review your profile shortly.`;
        }

        appendAIMessage(finalAI);

        if (state.finalTier === 'HIGH' && typeof confetti === 'function') {
            confetti({
                particleCount: 150,
                spread: 70,
                origin: { y: 0.6 },
                colors: [config.brandColor, '#ffffff', '#a78bfa']
            });
        }

        setTimeout(() => {
            if (DOM.inputThankYou) {
                DOM.inputThankYou.classList.remove('hidden');

                // Build WhatsApp Redirect
                const waNumber = config.waNumber.replace(/\D/g, '');
                let msg = `Hi ${config.companyName}! I'm ${name}. I just completed the AI Career Assessment.`;
                if (state.finalTier === 'HIGH') msg = `Hi! I'm ${name}. I completed the AI Assessment and scored in the HIGH tier. I'd like to book my Demo.`;

                if (DOM.waBtn) {
                    DOM.waBtn.href = `https://wa.me/${waNumber}?text=${encodeURIComponent(msg)}`;
                    DOM.waBtn.onclick = () => {
                        trackActivity('whatsapp_click', { tier: state.finalTier });
                    };
                }
                scrollToBottom();
            }
        }, 1200);

    }, 1500);
}

function getCookie(name) {
    let match = document.cookie.match(new RegExp('(^| )' + name + '=([^;]+)'));
    if (match) return match[2]; return null;
}
