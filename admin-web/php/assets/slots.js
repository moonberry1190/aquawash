(function () {
  const overlay = document.getElementById("slotsModalOverlay");
  const form = document.getElementById("slotForm");
  if (!overlay || !form) return;

  function openModal(mode) {
    overlay.classList.add("show");
    overlay.setAttribute("aria-hidden", "false");
    var title = document.getElementById("slotsModalTitle");
    if (title) title.textContent = mode === "edit" ? "Edit Slot" : "Add Slot";
    document.getElementById("slotAction").value = mode === "edit" ? "update" : "create";
    if (mode === "add") {
      document.getElementById("slotId").value = "";
      var dateIn = document.getElementById("slotDate");
      if (dateIn && !dateIn.dataset.userSet) {
        /* keep current filter date */
      }
      document.getElementById("slotStart").value = "";
      document.getElementById("slotEnd").value = "";
      document.getElementById("slotMax").value = "4";
      document.getElementById("slotTemplate").value = "";
    }
  }

  function closeModal() {
    overlay.classList.remove("show");
    overlay.setAttribute("aria-hidden", "true");
  }

  document.querySelectorAll("[data-open-modal]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      openModal(btn.getAttribute("data-mode") || "add");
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

  document.querySelectorAll("[data-edit-slot]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var raw = btn.getAttribute("data-edit-slot");
      if (!raw) return;
      var d;
      try {
        d = JSON.parse(raw);
      } catch (e) {
        return;
      }
      openModal("edit");
      document.getElementById("slotId").value = d.id || "";
      document.getElementById("slotDate").value = d.slot_date || "";
      document.getElementById("slotStart").value = d.start_time || "";
      document.getElementById("slotEnd").value = d.end_time || "";
      document.getElementById("slotMax").value = d.max_capacity != null ? String(d.max_capacity) : "";
      document.getElementById("slotTemplate").value = d.slot_template_id || "";
    });
  });

  var delForm = document.getElementById("deleteSlotForm");
  var delId = document.getElementById("deleteSlotId");
  var SLOT_IMPACT_LABELS = {
    bookings: "booking(s) in this slot",
    invoices: "invoice(s) attached to those bookings",
    status_history: "booking-history row(s)",
    ai_recommendations: "AI recommendation(s)",
    discount_offers: "discount offer(s) for this slot",
  };
  function slotImpactMessage(label, raw) {
    var data = {};
    try {
      data = raw ? JSON.parse(raw) : {};
    } catch (_) {
      data = {};
    }
    var lines = [];
    Object.keys(SLOT_IMPACT_LABELS).forEach(function (k) {
      var n = parseInt(data[k] || 0, 10) || 0;
      if (n > 0) lines.push("  - " + n + " " + SLOT_IMPACT_LABELS[k]);
    });
    if (lines.length === 0) {
      return (
        "Delete slot " +
        label +
        "?\n\nNo other records reference this slot.\n\nThis cannot be undone."
      );
    }
    return (
      "Delete slot " +
      label +
      "?\n\n" +
      "The following related records will ALSO be deleted:\n" +
      lines.join("\n") +
      "\n\nThis cannot be undone."
    );
  }
  document.querySelectorAll("[data-delete-slot]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var id = btn.getAttribute("data-delete-slot");
      var label = btn.getAttribute("data-delete-label") || "this slot";
      if (!id || !delForm || !delId) return;
      if (!confirm(slotImpactMessage(label, btn.getAttribute("data-delete-impact")))) return;
      delId.value = id;
      delForm.submit();
    });
  });
})();
