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
        handleQuizFollowupAndProceed(question, option.text, option.next_id);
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
    handleQuizFollowupAndProceed(question, val);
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

function handleQuizFollowupAndProceed(question, answerText, nextId = null) {
    if (config.aiEnabled === 1 && state.currentQuestionIndex === 0) {
        renderQuizLoadingCard();
        askContinuousAIQuiz(question, answerText);
        return;
    }

    const isLastQuestion = state.currentQuestionIndex >= QUESTIONS.length - 1;
    const isDisqualified = nextId === 'disqualified';
    const shouldFollowup = config.aiEnabled === 1 && !isLastQuestion && !isDisqualified;

    const proceed = () => {
        proceedAfterAnswer(nextId);
    };

    if (shouldFollowup) {
        renderQuizLoadingCard();
        askQuizAIFollowup(question, answerText, proceed);
    } else {
        proceed();
    }
}

function renderQuizLoadingCard() {
    DOM.quizCardWrapper.innerHTML = `
        <div class="flex flex-col items-center justify-center p-12 text-center space-y-6 min-h-[300px]">
            <div class="relative flex items-center justify-center">
                <div class="w-16 h-16 rounded-full border-4 border-dashed animate-spin" style="border-color: var(--primary-color) transparent var(--primary-color) transparent;"></div>
                <div class="absolute text-xl font-bold" style="color: var(--primary-color);">🤖</div>
            </div>
            <div class="space-y-2">
                <h4 class="text-sm font-bold text-slate-800">Processing Response</h4>
                <p class="text-[10px] font-black text-slate-400 uppercase tracking-widest leading-relaxed">Gemini is analyzing your input and generating a dynamic context follow-up...</p>
            </div>
        </div>
    `;
}

async function askQuizAIFollowup(question, answerText, onDone) {
    const history = Object.entries(state.answers)
        .filter(([k]) => !k.startsWith('ai_fu_'))
        .map(([qId, ans]) => {
            const q = QUESTIONS.find(q => q.id === qId);
            return q ? { question: q.text, answer: ans } : null;
        })
        .filter(Boolean);

    try {
        const res = await fetch(
            `api/ai_followup.php?c=${config.clientSlug}&f=${config.funnelSlug}`,
            {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    questionText: question.text,
                    userAnswer: answerText,
                    companyName: config.companyName,
                    conversationHistory: history
                })
            }
        );
        const data = await res.json();

        if (data.success && data.followup) {
            state.quizFUCallback = onDone;

            if (data.is_disqualified === true) {
                state.isAutoDisqualified = true;
            }
            if (data.score_delta) {
                state.totalScore += parseInt(data.score_delta);
            }
            if (data.analysis) {
                state.answers['ai_analysis'] = (state.answers['ai_analysis'] || '') + " | " + data.analysis;
            }

            const choicesHTML = (data.dynamic_choices && Array.isArray(data.dynamic_choices) && data.dynamic_choices.length > 0)
                ? data.dynamic_choices.map((choice, i) => `
                    <div class="quiz-option-card" onclick="window.submitQuizFUChoice('${choice.replace(/'/g, "\\'")}', '${question.id}')"
                        style="display:flex;align-items:center;gap:0;animation-delay:${i * 0.07}s;margin-bottom:0.65rem;">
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
                        <span style="position:relative;z-index:1;flex:1;font-size:0.95rem;font-weight:600;">${choice}</span>
                        <div class="quiz-option-dot" style="position:relative;z-index:1;flex-shrink:0;"></div>
                    </div>
                `).join('')
                : '';

            const dividerHTML = (data.dynamic_choices && data.dynamic_choices.length > 0)
                ? `
                <div style="display:flex;align-items:center;margin:1rem 0;opacity:0.6;">
                    <div style="flex:1;height:1px;background:#e2e8f0;"></div>
                    <span style="padding:0 10px;font-size:10px;font-weight:900;color:#94a3b8;text-transform:uppercase;letter-spacing:0.1em;">or write custom</span>
                    <div style="flex:1;height:1px;background:#e2e8f0;"></div>
                </div>`
                : '';

            const followupCardHTML = `
                <div class="quiz-question-card animate-quiz-enter" style="display:flex;flex-direction:column;gap:0;">
                    <!-- Step badge row -->
                    <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;margin-bottom:1.25rem;">
                        <span style="
                            display:inline-flex;align-items:center;gap:0.4rem;
                            font-size:0.7rem;font-weight:900;letter-spacing:0.08em;text-transform:uppercase;
                            color:var(--primary-color);
                            background:var(--primary-soft,rgba(37,99,235,0.08));
                            border:1.5px solid color-mix(in srgb,var(--primary-color) 25%,transparent);
                            border-radius:9999px;padding:0.35rem 0.9rem;">
                            <span style="width:6px;height:6px;border-radius:50%;background:var(--primary-color);display:inline-block;"></span>
                            AI Dynamic Follow-up
                        </span>
                    </div>

                    <h2 class="quiz-question-title">${data.followup}</h2>

                    <!-- Options / input area -->
                    <div style="display:flex;flex-direction:column;margin-top:0.25rem;">
                        ${choicesHTML}
                        ${dividerHTML}
                        <input type="text" id="quiz-fu-input"
                            style="width:100%;padding:1.1rem 1.4rem;background:#f8fafc;border:2px solid #e2e8f0;border-radius:1.25rem;outline:none;font-weight:700;color:#0f172a;font-size:1rem;transition:border-color .2s,box-shadow .2s;font-family:inherit;"
                            placeholder="Type your answer here..."
                            onfocus="this.style.borderColor='var(--primary-color)';this.style.boxShadow='0 0 0 4px var(--primary-soft,rgba(37,99,235,0.08))'"
                            onblur="this.style.borderColor='#e2e8f0';this.style.boxShadow='none'">
                        <button onclick="window.handleQuizFUSubmit('${question.id}')"
                            class="btn btn-primary" style="width:100%;padding:1.1rem;border-radius:1.25rem;font-weight:900;font-size:1rem;margin-top:0.75rem;">
                            Continue →
                        </button>
                    </div>
                </div>
            `;

            DOM.quizCardWrapper.innerHTML = followupCardHTML;

            const input = document.getElementById('quiz-fu-input');
            if (input) {
                input.focus();
                input.onkeypress = (e) => {
                    if (e.key === 'Enter') window.handleQuizFUSubmit(question.id);
                };
            }
            return;
        }
    } catch (_) {
        // Fall through silently
    }

    onDone();
}

window.submitQuizFUChoice = (choiceText, questionId) => {
    state.answers[`ai_fu_${questionId}`] = choiceText;
    trackActivity('question_answered', {
        question_id: `ai_fu_${questionId}`,
        question_text: "AI Follow-up Choice",
        answer: choiceText,
        type: 'choice'
    });
    
    // Add visual selected class
    const cards = DOM.quizCardWrapper.querySelectorAll('.quiz-option-card');
    const cardsArr = Array.from(cards);
    const selectedIdx = cardsArr.findIndex(card => card.innerText.includes(choiceText));
    if (selectedIdx !== -1) {
        cards[selectedIdx].classList.add('selected');
    }

    setTimeout(() => {
        if (typeof state.quizFUCallback === 'function') {
            state.quizFUCallback();
        }
    }, 450);
};

window.handleQuizFUSubmit = (questionId) => {
    const input = document.getElementById('quiz-fu-input');
    const val = input.value.trim();
    if (!val) return;

    state.answers[`ai_fu_${questionId}`] = val;
    trackActivity('question_answered', {
        question_id: `ai_fu_${questionId}`,
        question_text: "AI Follow-up",
        answer: val,
        type: 'text'
    });

    if (typeof state.quizFUCallback === 'function') {
        state.quizFUCallback();
    }
};

async function askContinuousAIQuiz(question, answerText) {
    state.currentQuestionIndex++;
    
    // Update progress bar
    const progress = Math.min((state.currentQuestionIndex / QUESTIONS.length) * 100, 100);
    DOM.quizProgressBar.style.width = `${progress}%`;
    DOM.quizStepCount.textContent = `${Math.round(progress)}%`;

    // Prior conversation context
    const history = [];
    const firstQ = QUESTIONS[0];
    const firstQAnswer = state.answers[firstQ.id];
    const questionText = (typeof question === 'object' && question !== null) ? question.text : question;

    if (questionText !== firstQ.text && firstQAnswer) {
        history.push({ question: firstQ.text, answer: firstQAnswer });
    }

    for (let i = 1; i < state.currentQuestionIndex - 1; i++) {
        const turnId = `ai_q_${i}`;
        const ans = state.answers[turnId];
        const qText = state.answers[`ai_q_text_${i}`];
        if (qText && ans) {
            history.push({ question: qText, answer: ans });
        }
    }

    try {
        const res = await fetch(
            `api/ai_followup.php?c=${config.clientSlug}&f=${config.funnelSlug}`,
            {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    questionText: questionText,
                    userAnswer: answerText,
                    companyName: config.companyName,
                    conversationHistory: history
                })
            }
        );
        const data = await res.json();

        if (data.success && data.followup) {
            let responseText = data.followup;
            state.answers[`ai_q_text_${state.currentQuestionIndex}`] = responseText;

            const isComplete = data.complete === true || data.is_disqualified === true || state.currentQuestionIndex >= QUESTIONS.length;

            if (data.is_disqualified === true) {
                state.isAutoDisqualified = true;
            }

            if (data.score_delta) {
                state.totalScore += parseInt(data.score_delta);
            }

            if (data.analysis) {
                state.answers['ai_analysis'] = (state.answers['ai_analysis'] || '') + " | " + data.analysis;
            }

            if (isComplete) {
                // Transition to results/lead form
                DOM.quizModuleContainer.classList.add('hidden');
                DOM.inputContainer?.classList.remove('hidden');
                runAnalysis();
                return;
            }

            // Render dynamic choice options (chips) matching predefined multiple-choice elements, and a custom text fallback below it
            const choicesHTML = (data.dynamic_choices && Array.isArray(data.dynamic_choices) && data.dynamic_choices.length > 0)
                ? data.dynamic_choices.map((choice, i) => `
                    <div class="quiz-option-card" onclick="window.submitContinuousQuizChoice('${choice.replace(/'/g, "\\'")}', '${responseText.replace(/'/g, "\\'")}')"
                        style="display:flex;align-items:center;gap:0;animation-delay:${i * 0.07}s;margin-bottom:0.65rem;">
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
                        <span style="position:relative;z-index:1;flex:1;font-size:0.95rem;font-weight:600;">${choice}</span>
                        <!-- Radio dot -->
                        <div class="quiz-option-dot" style="position:relative;z-index:1;flex-shrink:0;"></div>
                    </div>
                `).join('')
                : '';

            const dividerHTML = (data.dynamic_choices && data.dynamic_choices.length > 0)
                ? `
                <div style="display:flex;align-items:center;margin:1rem 0;opacity:0.6;">
                    <div style="flex:1;height:1px;background:#e2e8f0;"></div>
                    <span style="padding:0 10px;font-size:10px;font-weight:900;color:#94a3b8;text-transform:uppercase;letter-spacing:0.1em;">or write custom</span>
                    <div style="flex:1;height:1px;background:#e2e8f0;"></div>
                </div>`
                : '';

            const stepNum = state.currentQuestionIndex + 1;
            const totalSteps = QUESTIONS.length;

            const nudge = getEngagementNudge(state.currentQuestionIndex, QUESTIONS.length);

            const takeoverCardHTML = `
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

                    <h2 class="quiz-question-title">${responseText}</h2>

                    <!-- Options / input area -->
                    <div style="display:flex;flex-direction:column;margin-top:0.25rem;">
                        ${choicesHTML}
                        ${dividerHTML}
                        <input type="text" id="quiz-continuous-input"
                            style="width:100%;padding:1.1rem 1.4rem;background:#f8fafc;border:2px solid #e2e8f0;border-radius:1.25rem;outline:none;font-weight:700;color:#0f172a;font-size:1rem;transition:border-color .2s,box-shadow .2s;font-family:inherit;"
                            placeholder="Type your answer here..."
                            onfocus="this.style.borderColor='var(--primary-color)';this.style.boxShadow='0 0 0 4px var(--primary-soft,rgba(37,99,235,0.08))'"
                            onblur="this.style.borderColor='#e2e8f0';this.style.boxShadow='none'">
                        <button onclick="window.submitContinuousQuizText('${responseText.replace(/'/g, "\\'")}')"
                            class="btn btn-primary" style="width:100%;padding:1.1rem;border-radius:1.25rem;font-weight:900;font-size:1rem;margin-top:0.75rem;">
                            Continue →
                        </button>
                    </div>
                </div>
            `;

            DOM.quizCardWrapper.innerHTML = takeoverCardHTML;

            const input = document.getElementById('quiz-continuous-input');
            if (input) {
                input.focus();
                input.onkeypress = (e) => {
                    if (e.key === 'Enter') window.submitContinuousQuizText(responseText);
                };
            }
            return;
        }
    } catch (err) {
        console.error("Continuous quiz takeover fetch error:", err);
    }

    // Fallback: transition or proceed
    DOM.quizModuleContainer.classList.add('hidden');
    DOM.inputContainer?.classList.remove('hidden');
    runAnalysis();
}

window.submitContinuousQuizChoice = (choiceText, questionText) => {
    const turnId = `ai_q_${state.currentQuestionIndex}`;
    state.answers[turnId] = choiceText;
    trackActivity('question_answered', {
        question_id: turnId,
        question_text: questionText,
        answer: choiceText,
        type: 'choice'
    });

    // Visual selection state
    const cards = DOM.quizCardWrapper.querySelectorAll('.quiz-option-card');
    const cardsArr = Array.from(cards);
    const selectedIdx = cardsArr.findIndex(card => card.innerText.includes(choiceText));
    if (selectedIdx !== -1) {
        cards[selectedIdx].classList.add('selected');
    }

    setTimeout(() => {
        renderQuizLoadingCard();
        askContinuousAIQuiz(questionText, choiceText);
    }, 400);
};

window.submitContinuousQuizText = (questionText) => {
    const input = document.getElementById('quiz-continuous-input');
    const val = input.value.trim();
    if (!val) return;

    const turnId = `ai_q_${state.currentQuestionIndex}`;
    state.answers[turnId] = val;
    trackActivity('question_answered', {
        question_id: turnId,
        question_text: questionText,
        answer: val,
        type: 'text'
    });

    renderQuizLoadingCard();
    askContinuousAIQuiz(questionText, val);
};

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

// ==========================================
// AI FOLLOW-UP ENGINE (Gemini-powered)
// ==========================================

async function askAIFollowup(question, answerText, onDone) {
    const history = Object.entries(state.answers)
        .filter(([k]) => !k.startsWith('ai_fu_'))
        .map(([qId, ans]) => {
            const q = QUESTIONS.find(q => q.id === qId);
            return q ? { question: q.text, answer: ans } : null;
        })
        .filter(Boolean);

    try {
        const res = await fetch(
            `api/ai_followup.php?c=${config.clientSlug}&f=${config.funnelSlug}`,
            {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    questionText: question.text,
                    userAnswer: answerText,
                    companyName: config.companyName,
                    conversationHistory: history
                })
            }
        );
        const data = await res.json();

        if (data.success && data.followup) {
            hideTyping();
            appendAIMessage(data.followup);

            // Render text input for the follow-up answer
            DOM.inputOptions.innerHTML = '';
            const wrapper = document.createElement('div');
            wrapper.className = 'flex flex-col w-full px-4 mb-4';
            wrapper.innerHTML = `
                <div class="flex gap-2">
                    <input type="text" id="chat-fu-input"
                        class="flex-1 px-6 py-4 bg-white border-2 border-slate-100 rounded-2xl focus:border-primary outline-none font-bold text-slate-800 shadow-sm"
                        placeholder="Type your answer...">
                    <button id="chat-fu-submit"
                        class="p-4 text-white rounded-2xl shadow-lg active:scale-95 transition-all"
                        style="background: var(--primary-color);">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                    </button>
                </div>
            `;
            DOM.inputOptions.appendChild(wrapper);
            DOM.inputOptions.classList.remove('hidden');
            scrollToBottom();

            const input = document.getElementById('chat-fu-input');
            const btn   = document.getElementById('chat-fu-submit');
            input.focus();

            const submit = () => {
                const val = input.value.trim();
                if (!val) return;
                DOM.inputOptions.classList.add('hidden');
                appendUserMessage(val);
                state.answers[`ai_fu_${question.id}`] = val;
                onDone();
            };

            btn.onclick = submit;
            input.onkeypress = (e) => { if (e.key === 'Enter') submit(); };
            return; // wait for user to answer follow-up
        }
    } catch (_) {
        // Gemini unavailable — fall through silently
    }

    hideTyping();
    onDone();
}

async function askContinuousAIChat(question, answerText) {
    state.currentQuestionIndex++;
    updateProgress();

    // Prior conversation context
    const history = Object.entries(state.answers)
        .filter(([k]) => !k.startsWith('ai_fu_') && k !== 'q_f1')
        .map(([qId, ans]) => {
            const q = QUESTIONS.find(q => q.id === qId) || { text: qId };
            return { question: q.text, answer: ans };
        });

    try {
        const res = await fetch(
            `api/ai_followup.php?c=${config.clientSlug}&f=${config.funnelSlug}`,
            {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    questionText: question.text,
                    userAnswer: answerText,
                    companyName: config.companyName,
                    conversationHistory: history
                })
            }
        );
        const data = await res.json();

        if (data.success && data.followup) {
            hideTyping();

            let responseText = data.followup;
            state.answers[`ai_q_text_${state.currentQuestionIndex}`] = responseText;
            const isComplete = data.complete === true || data.is_disqualified === true || state.currentQuestionIndex >= 6;

            if (data.is_disqualified === true) {
                state.isAutoDisqualified = true;
            }

            if (data.score_delta) {
                state.totalScore += parseInt(data.score_delta);
            }

            if (data.analysis) {
                state.answers['ai_analysis'] = (state.answers['ai_analysis'] || '') + " | " + data.analysis;
            }

            appendAIMessage(responseText);

            if (isComplete) {
                runAnalysis();
                return;
            }

            // Render text input and dynamic chips for continuous conversation
            DOM.inputOptions.innerHTML = '';

            // 1. Render dynamic multiple-choice chips if returned by Gemini
            if (data.dynamic_choices && Array.isArray(data.dynamic_choices) && data.dynamic_choices.length > 0) {
                const chipsContainer = document.createElement('div');
                chipsContainer.className = 'flex flex-wrap gap-2 justify-center px-4 mb-3 animate-quiz-enter';
                
                data.dynamic_choices.forEach((choice, i) => {
                    const btn = document.createElement('button');
                    btn.className = 'btn chip-btn flex items-center gap-2';
                    btn.innerHTML = `
                        <span class="w-4 h-4 rounded-md bg-primary-soft text-primary font-black text-[9px] flex items-center justify-center">${String.fromCharCode(65 + i)}</span>
                        <span>${choice}</span>
                    `;
                    btn.onclick = () => {
                        DOM.inputOptions.classList.add('hidden');
                        appendUserMessage(choice);
                        
                        const turnId = `ai_q_${state.currentQuestionIndex}`;
                        state.answers[turnId] = choice;

                        trackActivity('question_answered', {
                            question_id: turnId,
                            question_text: responseText,
                            answer: choice,
                            type: 'choice'
                        });

                        showTyping();
                        askContinuousAIChat({ text: responseText, id: turnId }, choice);
                    };
                    chipsContainer.appendChild(btn);
                });
                DOM.inputOptions.appendChild(chipsContainer);
            }

            // 2. Render text input wrapper below it
            const wrapper = document.createElement('div');
            wrapper.className = 'flex flex-col w-full px-4 mb-4';
            wrapper.innerHTML = `
                <div class="flex gap-2">
                    <input type="text" id="chat-continuous-input"
                        class="flex-1 px-6 py-4 bg-white border-2 border-slate-100 rounded-2xl focus:border-primary outline-none font-bold text-slate-800 shadow-sm text-sm"
                        placeholder="Type your answer...">
                    <button id="chat-continuous-submit"
                        class="p-4 text-white rounded-2xl shadow-lg active:scale-95 transition-all"
                        style="background: var(--primary-color);">
                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                        </svg>
                    </button>
                </div>
            `;
            DOM.inputOptions.appendChild(wrapper);
            DOM.inputOptions.classList.remove('hidden');
            scrollToBottom();

            const input = document.getElementById('chat-continuous-input');
            const btn   = document.getElementById('chat-continuous-submit');
            input.focus();

            const submit = () => {
                const val = input.value.trim();
                if (!val) return;
                DOM.inputOptions.classList.add('hidden');
                appendUserMessage(val);
                
                const turnId = `ai_q_${state.currentQuestionIndex}`;
                state.answers[turnId] = val;

                trackActivity('question_answered', {
                    question_id: turnId,
                    question_text: responseText,
                    answer: val,
                    type: 'text'
                });

                showTyping();
                askContinuousAIChat({ text: responseText, id: turnId }, val);
            };

            btn.onclick = submit;
            input.onkeypress = (e) => { if (e.key === 'Enter') submit(); };
            return;
        }
    } catch (_) {
        // Fall through silently
    }

    hideTyping();
    runAnalysis();
}

function handleUserTextEntry(question, text) {
    DOM.inputOptions.classList.add('hidden');
    appendUserMessage(text);
    state.answers[question.id] = text;

    // Start continuous AI conversation after the first question
    if (config.aiEnabled === 1 && state.currentQuestionIndex === 0) {
        showTyping();
        askContinuousAIChat(question, text);
        return;
    }

    const isLastQuestion = state.currentQuestionIndex >= QUESTIONS.length - 1;

    const advanceFlow = () => {
        state.currentQuestionIndex++;
        showTyping();
        setTimeout(() => {
            hideTyping();
            if (state.currentQuestionIndex < QUESTIONS.length) {
                askQuestion(state.currentQuestionIndex);
            } else {
                runAnalysis();
            }
        }, 1000 + Math.random() * 800);
    };

    if (config.aiEnabled === 1 && !isLastQuestion) {
        showTyping();
        askAIFollowup(question, text, advanceFlow);
    } else {
        advanceFlow();
    }
}

function handleUserSelection(question, option) {
    DOM.inputOptions.classList.add('hidden');
    appendUserMessage(option.text);
    recordAnswer(question, option);

    // Start continuous AI conversation after the first question
    if (config.aiEnabled === 1 && state.currentQuestionIndex === 0) {
        showTyping();
        askContinuousAIChat(question, option.text);
        return;
    }

    const isLastQuestion   = state.currentQuestionIndex >= QUESTIONS.length - 1;
    const isDisqualified   = option.next_id === 'disqualified';
    const shouldFollowup   = config.aiEnabled === 1 && !isLastQuestion && !isDisqualified;

    const advanceFlow = () => {
        state.currentQuestionIndex++;
        showTyping();
        setTimeout(() => {
            hideTyping();

            if (isDisqualified) { runAnalysis(); return; }

            if (option.next_id && option.next_id.startsWith('q_')) {
                const targetIndex = QUESTIONS.findIndex(q => q.id === option.next_id);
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
        }, 1000 + Math.random() * 800);
    };

    if (shouldFollowup) {
        showTyping();
        askAIFollowup(question, option.text, advanceFlow);
    } else {
        advanceFlow();
    }
}

function runAnalysis() {
    updateProgress();
    window.dataLayer.push({ event: 'QuizCompleted' });

    if (config.aiEnabled === 1) {
        const firstQOpts = (QUESTIONS[0] && QUESTIONS[0].options) ? QUESTIONS[0].options : [];
        const firstQMax = firstQOpts.length > 0 ? Math.max(...firstQOpts.map(o => o.score || 0)) : 5;
        state.maxPossibleScore = firstQMax + 20;
    }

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

    // 1. If AI is enabled, fetch the custom Gemini assessment diagnostic!
    if (config.aiEnabled === 1) {
        const history = Object.entries(state.answers)
            .filter(([k]) => !k.startsWith('ai_fu_') && k !== 'ai_analysis' && k !== 'ai_diagnostic_steps')
            .map(([qId, ans]) => {
                const q = QUESTIONS.find(q => q.id === qId) || { text: qId };
                return { question: q.text, answer: ans };
            });

        fetch(`api/ai_results.php?c=${config.clientSlug}&f=${config.funnelSlug}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                conversationHistory: history,
                userName: name,
                companyName: config.companyName
            })
        })
        .then(res => res.json())
        .then(data => {
            hideTyping();
            if (data.success) {
                // Save results in state for CRM
                state.answers['ai_diagnostic_cohort'] = data.cohort;
                state.answers['ai_diagnostic_bottleneck'] = data.bottleneck;
                state.answers['ai_diagnostic_steps'] = JSON.stringify(data.action_steps);
                
                // Show stunning dynamic premium audit report bubble
                const diagnosticHTML = `
                    <div style="background: linear-gradient(135deg, #1e293b, #0f172a); border: 2.5px solid var(--primary-color); border-radius: 1.75rem; padding: 1.75rem; color: #f8fafc; box-shadow: 0 20px 50px var(--primary-glow); margin-top: 1rem;" class="animate-quiz-enter text-left">
                        <div style="display:flex; align-items:center; gap:0.75rem; margin-bottom: 1.25rem; text-align: left;">
                            <span style="font-size:1.6rem;">🤖</span>
                            <div style="text-align: left;">
                                <h4 style="margin:0; font-size:1.1rem; font-weight:900; letter-spacing:-0.02em; color:#fff; text-align: left;">AI Diagnostic Audit</h4>
                                <p style="margin:0; font-size:0.68rem; font-weight:800; text-transform:uppercase; letter-spacing:0.1em; color:var(--primary-color); text-align: left;">${data.cohort}</p>
                            </div>
                        </div>
                        
                        <div style="margin-bottom:1.25rem; text-align: left;">
                            <p style="font-size:0.68rem; font-weight:800; text-transform:uppercase; letter-spacing:0.1em; color:#94a3b8; margin:0 0 0.35rem 0; text-align: left;">Primary Bottleneck</p>
                            <p style="font-size:0.88rem; font-weight:500; color:#cbd5e1; line-height:1.5; margin:0; text-align: left;">${data.bottleneck}</p>
                        </div>
                        
                        <div style="margin-bottom:1.25rem; text-align: left;">
                            <p style="font-size:0.68rem; font-weight:800; text-transform:uppercase; letter-spacing:0.1em; color:#94a3b8; margin:0 0 0.5rem 0; text-align: left;">Custom Action Roadmap</p>
                            <ul style="list-style:none; padding:0; margin:0; display:flex; flex-direction:column; gap:0.5rem; text-align: left;">
                                ${data.action_steps.map((step, idx) => `
                                    <li style="display:flex; align-items:start; gap:0.6rem; font-size:0.84rem; color:#e2e8f0; font-weight:500; line-height:1.4; text-align: left;">
                                        <span style="display:inline-flex; align-items:center; justify-content:center; width:20px; height:20px; min-width:20px; border-radius:50%; background:var(--primary-color); color:#fff; font-size:0.65rem; font-weight:900; margin-top:1px;">${idx + 1}</span>
                                        <span>${step}</span>
                                    </li>
                                `).join('')}
                            </ul>
                        </div>
                        
                        <div style="border-top:1px solid #334155; padding-top:1.25rem; text-align: left;">
                            <p style="font-size:0.85rem; font-style:italic; font-weight:500; color:#94a3b8; line-height:1.5; margin:0; text-align: left;">${data.custom_pitch}</p>
                        </div>
                    </div>
                `;
                appendAIMessage(diagnosticHTML);
                
                // Fire fireworks/confetti
                if (typeof confetti === 'function') {
                    confetti({
                        particleCount: 150,
                        spread: 70,
                        origin: { y: 0.6 },
                        colors: [config.brandColor, '#ffffff', '#cbd5e1']
                    });
                }

                // WhatsApp redirection with AI custom message!
                setTimeout(() => {
                    if (DOM.inputThankYou) {
                        DOM.inputThankYou.classList.remove('hidden');
                        
                        const waNumber = config.waNumber.replace(/\D/g, '');
                        const customMsg = data.wa_message || `Hi! I completed the AI Assessment and got ${data.cohort}.`;
                        
                        if (DOM.waBtn) {
                            DOM.waBtn.href = `https://wa.me/${waNumber}?text=${encodeURIComponent(customMsg)}`;
                            DOM.waBtn.onclick = () => {
                                trackActivity('whatsapp_click', { tier: state.finalTier, cohort: data.cohort });
                            };
                        }
                        scrollToBottom();
                    }
                }, 1500);
            } else {
                fallbackFinishFunnel(name);
            }
        })
        .catch(() => {
            hideTyping();
            fallbackFinishFunnel(name);
        });
        return;
    }

    fallbackFinishFunnel(name);
}

function fallbackFinishFunnel(name) {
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
}

function getCookie(name) {
    let match = document.cookie.match(new RegExp('(^| )' + name + '=([^;]+)'));
    if (match) return match[2]; return null;
}
