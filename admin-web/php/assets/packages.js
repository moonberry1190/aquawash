(function () {
  const overlay = document.getElementById("packagesModalOverlay");
  const titleEl = document.getElementById("packagesModalTitle");
  const form = document.getElementById("packageForm");
  if (!overlay || !form) return;

  const actionInput = document.getElementById("pkgAction");
  const idInput = document.getElementById("pkgId");
  const nameInput = document.getElementById("pkgName");
  const priceInput = document.getElementById("pkgPrice");
  const durationInput = document.getElementById("pkgDuration");
  const taglineInput = document.getElementById("pkgTagline");
  const featureInput = document.getElementById("pkgFeatureInput");
  const chipsEl = document.getElementById("pkgChips");
  const featuresHidden = document.getElementById("pkgFeaturesHidden");

  function openModal(mode) {
    overlay.classList.add("show");
    overlay.setAttribute("aria-hidden", "false");
    if (titleEl) {
      titleEl.textContent = mode === "edit" ? "Edit Package" : "Add Package";
    }
    if (actionInput) actionInput.value = mode === "edit" ? "update" : "create";
    if (mode === "add") {
      if (idInput) idInput.value = "";
      if (nameInput) nameInput.value = "";
      if (priceInput) priceInput.value = "";
      if (durationInput) durationInput.value = "";
      if (taglineInput) taglineInput.value = "";
      clearChips();
      syncHiddenFromChips();
    }
  }

  function closeModal() {
    overlay.classList.remove("show");
    overlay.setAttribute("aria-hidden", "true");
  }

  function clearChips() {
    if (chipsEl) chipsEl.innerHTML = "";
  }

  function chipLabel(text) {
    const span = document.createElement("span");
    span.className = "chip";
    span.setAttribute("data-text", text);
    span.appendChild(document.createTextNode(text + " "));
    const btn = document.createElement("button");
    btn.type = "button";
    btn.setAttribute("aria-label", "remove");
    btn.appendChild(document.createTextNode("×"));
    btn.addEventListener("click", function () {
      span.remove();
      syncHiddenFromChips();
    });
    span.appendChild(btn);
    return span;
  }

  function addChip(text) {
    const t = text.trim();
    if (!t || !chipsEl) return;
    chipsEl.appendChild(chipLabel(t));
    syncHiddenFromChips();
  }

  function syncHiddenFromChips() {
    if (!featuresHidden || !chipsEl) return;
    const lines = Array.from(chipsEl.querySelectorAll(".chip"))
      .map(function (c) {
        return (c.getAttribute("data-text") || "").trim();
      })
      .filter(Boolean);
    featuresHidden.value = lines.join("\n");
  }

  function loadFeaturesFromLines(lines) {
    clearChips();
    lines.forEach(function (line) {
      if (line.trim()) addChip(line);
    });
    syncHiddenFromChips();
  }

  document.querySelectorAll("[data-open-modal]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      const mode = btn.getAttribute("data-mode") || "add";
      openModal(mode);
    });
  });

  document.querySelectorAll("[data-close-modal]").forEach(function (btn) {
    btn.addEventListener("click", closeModal);
  });

  overlay.addEventListener("click", function (e) {
    if (e.target === overlay) closeModal();
  });

  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") closeModal();
  });

  if (featureInput) {
    featureInput.addEventListener("keydown", function (e) {
      if (e.key === "Enter") {
        e.preventDefault();
        addChip(featureInput.value);
        featureInput.value = "";
      }
    });
  }

  document.querySelectorAll("[data-edit-package]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      const raw = btn.getAttribute("data-edit-package");
      if (!raw) return;
      let data;
      try {
        data = JSON.parse(raw);
      } catch (err) {
        return;
      }
      openModal("edit");
      if (idInput) idInput.value = data.id || "";
      if (nameInput) nameInput.value = data.name || "";
      if (priceInput) priceInput.value = data.base_price != null ? String(data.base_price) : "";
      if (durationInput) durationInput.value = data.estimated_duration_min != null ? String(data.estimated_duration_min) : "";
      if (taglineInput) taglineInput.value = data.tagline || "";
      loadFeaturesFromLines(Array.isArray(data.features) ? data.features : []);
      if (featureInput) featureInput.value = "";
    });
  });

  form.addEventListener("submit", function () {
    syncHiddenFromChips();
  });

  const delForm = document.getElementById("deletePackageForm");
  const delId = document.getElementById("deletePackageId");
  const IMPACT_LABELS = {
    bookings: "booking(s)",
    invoices: "invoice(s)",
    status_history: "booking-history row(s)",
    rewards: "reward catalog entry(ies) (pointer cleared, reward kept)",
  };
  function buildImpactMessage(label, raw) {
    let data = {};
    try {
      data = raw ? JSON.parse(raw) : {};
    } catch (_) {
      data = {};
    }
    const lines = [];
    Object.keys(IMPACT_LABELS).forEach(function (k) {
      const n = parseInt(data[k] || 0, 10) || 0;
      if (n > 0) lines.push("  - " + n + " " + IMPACT_LABELS[k]);
    });
    if (lines.length === 0) {
      return (
        "Delete " +
        label +
        "?\n\nNo other records reference this package.\n\nThis cannot be undone."
      );
    }
    return (
      "Delete " +
      label +
      "?\n\n" +
      "The following related records will ALSO be deleted:\n" +
      lines.join("\n") +
      "\n\nThis cannot be undone."
    );
  }
  document.querySelectorAll("[data-delete-package]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      const id = btn.getAttribute("data-delete-package");
      const label = btn.getAttribute("data-delete-name") || "this package";
      if (!id || !delForm || !delId) return;
      const msg = buildImpactMessage(label, btn.getAttribute("data-delete-impact"));
      if (!confirm(msg)) return;
      delId.value = id;
      delForm.submit();
    });
  });
})();
