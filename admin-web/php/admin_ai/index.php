<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin_paths.php';

require_admin();

$pageTitle = 'Admin AI assistant — Aqua Car Wash Admin';
$activeNav = 'admin_ai';
$topbarTitle = 'Admin AI assistant';
$searchPlaceholder = 'Ask about bookings, sales, slots...';
$adminExtraCss = [admin_php_href_prefix() . 'assets/admin_ai.css'];
$adminScriptSrcs = [admin_php_href_prefix() . 'assets/admin_ai.js'];
$csrf = admin_csrf_token();

require_once __DIR__ . '/../includes/admin_layout.php';
?>
      <div class="admin-ai-page" data-chat-endpoint="<?= htmlspecialchars(admin_php_href_prefix() . 'admin_ai/chat.php', ENT_QUOTES, 'UTF-8') ?>" data-csrf="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <div class="admin-ai-widget">
          <div class="admin-ai-widget-head">
            <div class="admin-ai-brand">
              <div class="admin-ai-avatar">AI</div>
              <div>
                <div class="admin-ai-title">Admin Support Agent</div>
                <div class="admin-ai-subtitle">I can help with bookings, slots, and revenue insights.</div>
              </div>
            </div>
            <div class="admin-ai-head-actions" aria-hidden="true">
              <span>○</span>
              <span>×</span>
            </div>
          </div>

          <div id="adminAiMessages" class="admin-ai-messages" aria-live="polite">
            <div class="admin-ai-intro">
              <div class="admin-ai-avatar admin-ai-avatar-large">AI</div>
              <div class="admin-ai-intro-title">Admin Support Agent</div>
              <div class="admin-ai-intro-text">Ask your questions about operations, demand, and daily priorities.</div>
            </div>
            <div class="admin-ai-msg admin-ai-msg-bot">
              Try:
              <br />- Summarize today's booking health.
              <br />- Which slots are high risk this evening?
              <br />- Give 3 actions to increase revenue.
            </div>
          </div>

          <form id="adminAiForm" class="admin-ai-form">
            <div class="admin-ai-input-row">
              <textarea id="adminAiInput" placeholder="Type your message..." rows="2" maxlength="1500" required></textarea>
            </div>
            <div class="admin-ai-actions">
              <span class="admin-ai-tip">by local Ollama</span>
              <button type="submit" class="btn">Ask AI</button>
            </div>
          </form>
        </div>
      </div>
<?php
require_once __DIR__ . '/../includes/admin_layout_end.php';
