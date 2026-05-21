(function () {
  const page = document.querySelector(".admin-ai-page");
  const form = document.getElementById("adminAiForm");
  const input = document.getElementById("adminAiInput");
  const messages = document.getElementById("adminAiMessages");
  if (!page || !form || !input || !messages) return;

  const endpoint = page.getAttribute("data-chat-endpoint") || "";
  const csrf = page.getAttribute("data-csrf") || "";
  const submitBtn = form.querySelector('button[type="submit"]');

  function appendMessage(kind, text) {
    const el = document.createElement("div");
    el.className = "admin-ai-msg " + kind;
    el.textContent = text;
    messages.appendChild(el);
    messages.scrollTop = messages.scrollHeight;
  }

  form.addEventListener("submit", async function (e) {
    e.preventDefault();
    const message = (input.value || "").trim();
    if (!message || !endpoint) return;

    appendMessage("admin-ai-msg-user", message);
    input.value = "";

    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = "Thinking...";
    }

    try {
      const response = await fetch(endpoint, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ message: message, _csrf: csrf }),
      });
      const payload = await response.json();
      if (!response.ok || !payload.ok) {
        appendMessage("admin-ai-msg-error", payload.error || "AI request failed.");
      } else {
        appendMessage("admin-ai-msg-bot", payload.reply || "(No response)");
      }
    } catch (_) {
      appendMessage("admin-ai-msg-error", "Could not connect to AI server.");
    } finally {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = "Ask AI";
      }
      input.focus();
    }
  });
})();
