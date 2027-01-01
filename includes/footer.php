<!-- =========================================================
     GLOBAL SITE FOOTER
     ========================================================= -->
<?php
$chat_in_pages = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false);
$chat_api_url  = $chat_in_pages ? 'chatbot_api.php' : 'pages/chatbot_api.php';
$chat_link_pfx = $chat_in_pages ? '' : 'pages/';
$home_link     = $chat_in_pages ? '../index.php' : 'index.php';
?>
<footer class="footer">
    <div class="container footer-content">
        <div class="footer-brand">
            <h3>🚆 KTM <strong>GO</strong></h3>
            <p>Next-generation digital railway ticketing platform designed for your travel convenience.</p>
        </div>
        <div class="footer-links">
            <h4>Quick Links</h4>
            <ul>
                <li><a href="<?php echo $home_link; ?>">Home</a></li>
                <li><a href="<?php echo $chat_link_pfx; ?>booking.php">Schedules &amp; Tickets</a></li>
                <?php if (isset($_SESSION['users_id'])): ?>
                    <li><a href="<?php echo $chat_link_pfx; ?>my_bookings.php">My Bookings</a></li>
                    <li><a href="<?php echo $chat_link_pfx; ?>profile.php">Account Profile</a></li>
                <?php else: ?>
                    <li><a href="<?php echo $chat_link_pfx; ?>login.php">User Login</a></li>
                <?php endif; ?>
                <li><a href="<?php echo $chat_link_pfx; ?>rewards.php">Rewards Program</a></li>
            </ul>
        </div>
    </div>
    <div class="footer-bottom">
        <p>&copy; <?php echo date('Y'); ?> KTM GO System. All Rights Reserved.</p>
    </div>
</footer>

<!-- =========================================================
     KTM GO BUDDY — FLOATING AI TRAVEL ASSISTANT WIDGET
     ========================================================= -->
<style>
    .ktm-buddy-launcher {
        position: fixed !important; bottom: 24px !important; right: 24px !important;
        z-index: 999998 !important; pointer-events: auto !important;
        background: linear-gradient(135deg, #1b2856 0%, #0f172a 100%);
        color: #ffffff; border: 2px solid #f59e0b;
        border-radius: 50px; padding: 12px 20px;
        display: flex; align-items: center; gap: 10px;
        font-family: 'Plus Jakarta Sans', sans-serif; font-weight: 800; font-size: 0.9rem;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.28); cursor: pointer;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .ktm-buddy-launcher:hover {
        transform: translateY(-3px);
        box-shadow: 0 16px 34px rgba(15, 23, 42, 0.36);
    }
    .ktm-buddy-dot {
        width: 10px; height: 10px; border-radius: 50%; background: #22c55e;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.25);
    }
    .ktm-buddy-window {
        position: fixed !important; bottom: 86px !important; right: 24px !important;
        z-index: 999999 !important; pointer-events: auto !important;
        width: 370px; max-width: calc(100vw - 32px);
        background: #ffffff; border-radius: 18px;
        border: 1px solid #cbd5e1;
        box-shadow: 0 24px 54px rgba(15, 23, 42, 0.26);
        display: none; flex-direction: column; overflow: hidden;
        font-family: 'Plus Jakarta Sans', sans-serif;
    }
    .ktm-buddy-window.open { display: flex !important; }
    .ktm-buddy-head {
        background: #1b2856; color: #ffffff;
        padding: 16px 18px; border-bottom: 3px solid #f59e0b;
        display: flex; justify-content: space-between; align-items: center;
    }
    .ktm-buddy-head strong { font-size: 0.98rem; display: block; }
    .ktm-buddy-head span { font-size: 0.74rem; color: #fde68a; font-weight: 600; }
    .ktm-buddy-close {
        background: rgba(255,255,255,0.12); border: none; color: #ffffff;
        width: 30px; height: 30px; border-radius: 8px; font-size: 1rem; cursor: pointer;
    }
    .ktm-buddy-messages {
        height: 330px; overflow-y: auto; padding: 16px;
        background: #f8fafc; display: flex; flex-direction: column; gap: 12px;
    }
    .kb-msg {
        max-width: 86%; padding: 11px 14px; border-radius: 14px;
        font-size: 0.85rem; line-height: 1.5; word-wrap: break-word;
    }
    .kb-msg.bot {
        align-self: flex-start; background: #ffffff; color: #1e293b;
        border: 1px solid #e2e8f0; border-bottom-left-radius: 4px;
    }
    .kb-msg.user {
        align-self: flex-end; background: #1b2856; color: #ffffff;
        border-bottom-right-radius: 4px;
    }
    .kb-msg a {
        color: #d97706; font-weight: 800; text-decoration: underline;
    }
    .ktm-buddy-chips {
        display: flex; gap: 6px; overflow-x: auto; padding: 8px 12px;
        background: #ffffff; border-top: 1px solid #f1f5f9;
    }
    .kb-chip {
        background: #f1f5f9; border: 1px solid #cbd5e1; color: #334155;
        border-radius: 50px; padding: 5px 11px; font-size: 0.74rem;
        font-weight: 700; white-space: nowrap; cursor: pointer;
    }
    .kb-chip:hover { background: #1b2856; color: #ffffff; border-color: #1b2856; }
    .ktm-buddy-form {
        display: flex; gap: 8px; padding: 10px 12px;
        background: #ffffff; border-top: 1px solid #e2e8f0;
    }
    .ktm-buddy-form input {
        flex: 1; padding: 10px 12px; border: 1.5px solid #cbd5e1;
        border-radius: 10px; font-size: 0.85rem; outline: none;
    }
    .ktm-buddy-form input:focus { border-color: #1b2856; }
    .ktm-buddy-form button {
        background: #f59e0b; color: #0f172a; border: none;
        border-radius: 10px; padding: 0 15px; font-weight: 800; font-size: 0.85rem; cursor: pointer;
    }
</style>

<button type="button" class="ktm-buddy-launcher" onclick="toggleKtmBuddy()" aria-label="Open KTM GO Buddy">
    <span class="ktm-buddy-dot"></span>
    <span>🚄 KTM GO Buddy</span>
</button>

<div class="ktm-buddy-window" id="ktmBuddyWindow">
    <div class="ktm-buddy-head">
        <div>
            <strong>🚄 KTM GO Buddy (AI Assistant)</strong>
            <span>● Online • Schedules &amp; Quick Help</span>
        </div>
        <button type="button" class="ktm-buddy-close" onclick="toggleKtmBuddy(false)">✕</button>
    </div>

    <div class="ktm-buddy-messages" id="ktmBuddyMessages">
        <div class="kb-msg bot">
            Welcome to <strong>KTM GO</strong>! 👋<br><br>
            I can help you check live train schedules, ticket fares, your booking status, or <em>Lost &amp; Found</em> info. How can I help you today?
        </div>
    </div>

    <div class="ktm-buddy-chips">
        <button type="button" class="kb-chip" onclick="sendQuickPrompt('Schedule KL Sentral to Butterworth')">🚄 Train Schedule</button>
        <button type="button" class="kb-chip" onclick="sendQuickPrompt('Check my tickets')">🎟️ My Tickets</button>
        <button type="button" class="kb-chip" onclick="sendQuickPrompt('Promo discount voucher')">🏷️ Promo</button>
        <button type="button" class="kb-chip" onclick="sendQuickPrompt('Refund policy')">💳 Refund</button>
        <button type="button" class="kb-chip" onclick="sendQuickPrompt('Lost and found item')">🧳 Lost &amp; Found</button>
    </div>

    <form class="ktm-buddy-form" onsubmit="submitKtmBuddy(event)">
        <input type="text" id="ktmBuddyInput" placeholder="Ask schedule, fare, tickets..." autocomplete="off" required>
        <button type="submit">Send</button>
    </form>
</div>

<script>
const KTM_BUDDY_API   = <?php echo json_encode($chat_api_url); ?>;
const KTM_BUDDY_PFX   = <?php echo json_encode($chat_link_pfx); ?>;

function toggleKtmBuddy(forceState) {
    const win = document.getElementById('ktmBuddyWindow');
    const inp = document.getElementById('ktmBuddyInput');
    if (!win) return;
    if (typeof forceState === 'boolean') {
        win.classList.toggle('open', forceState);
    } else {
        win.classList.toggle('open');
    }
    if (win.classList.contains('open') && inp) {
        inp.focus();
    }
}

function formatBotMarkdown(text) {
    let safe = text
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    safe = safe.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
    safe = safe.replace(/\*(.*?)\*/g, '<em>$1</em>');
    safe = safe.replace(/\[([^\]]+)\]\(pages\/([^)]+)\)/g, function(_, label, file) {
        return '<a href="' + KTM_BUDDY_PFX + file + '">' + label + '</a>';
    });
    safe = safe.replace(/\n/g, '<br>');
    return safe;
}

function appendKtmMessage(text, sender) {
    const msgBox = document.getElementById('ktmBuddyMessages');
    const div = document.createElement('div');
    div.className = 'kb-msg ' + sender;
    if (sender === 'bot') {
        div.innerHTML = formatBotMarkdown(text);
    } else {
        div.textContent = text;
    }
    msgBox.appendChild(div);
    msgBox.scrollTop = msgBox.scrollHeight;
    return div;
}

function sendQuickPrompt(promptText) {
    const inp = document.getElementById('ktmBuddyInput');
    if (inp) inp.value = promptText;
    submitKtmBuddy(null);
}

async function submitKtmBuddy(e) {
    if (e) e.preventDefault();
    const inp = document.getElementById('ktmBuddyInput');
    const msgBox = document.getElementById('ktmBuddyMessages');
    const text = inp.value.trim();
    if (!text) return;

    appendKtmMessage(text, 'user');
    inp.value = '';

    const typingDiv = appendKtmMessage('Checking database...', 'bot');

    try {
        const res = await fetch(KTM_BUDDY_API, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ message: text })
        });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const data = await res.json();
        typingDiv.innerHTML = formatBotMarkdown(data.reply || 'Sorry, no response received.');
    } catch (err) {
        typingDiv.textContent = 'Server connection error. Please try again shortly.';
    }
    msgBox.scrollTop = msgBox.scrollHeight;
}
</script>
