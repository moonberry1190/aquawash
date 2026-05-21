(function () {
  const overlay = document.getElementById("bookingsModalOverlay");
  const form = document.getElementById("bookingEditForm");
  if (!overlay || !form) return;

  function openModal() {
    overlay.classList.add("show");
    overlay.setAttribute("aria-hidden", "false");
  }
  function closeModal() {
    overlay.classList.remove("show");
    overlay.setAttribute("aria-hidden", "true");
  }

  document.querySelectorAll("[data-close-modal]").forEach(function (btn) {
    btn.addEventListener("click", closeModal);
  });
  overlay.addEventListener("click", function (e) {
    if (e.target === overlay) closeModal();
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") closeModal();
  });

  document.querySelectorAll("[data-edit-booking]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      const raw = btn.getAttribute("data-edit-booking");
      if (!raw) return;
      let d;
      try {
        d = JSON.parse(raw);
      } catch (err) {
        return;
      }
      document.getElementById("bkId").value = d.id || "";
      document.getElementById("bkStatus").value = d.booking_status || "pending";
      document.getElementById("bkPrice").value =
        d.final_price != null && d.final_price !== "" ? String(d.final_price) : "";
      document.getElementById("bkPackage").value = d.package_id || "";
      document.getElementById("bkSlot").value = d.service_slot_id || "";
      document.getElementById("bkVehicle").value = d.vehicle_id || "";
      var cust = document.getElementById("bkCustomerDisplay");
      if (cust) cust.textContent = d.customer_label || "—";
      openModal();
    });
  });

  const delForm = document.getElementById("deleteBookingForm");
  const delId = document.getElementById("deleteBookingId");
  var BOOKING_IMPACT_LABELS = {
    invoices: "invoice(s) attached to this booking",
    status_history: "booking-history row(s)",
  };
  function bookingImpactMessage(name, raw) {
    var data = {};
    try {
      data = raw ? JSON.parse(raw) : {};
    } catch (_) {
      data = {};
    }
    var lines = [];
    Object.keys(BOOKING_IMPACT_LABELS).forEach(function (k) {
      var n = parseInt(data[k] || 0, 10) || 0;
      if (n > 0) lines.push("  - " + n + " " + BOOKING_IMPACT_LABELS[k]);
    });
    if (lines.length === 0) {
      return (
        "Delete booking " +
        name +
        "?\n\nNo other records reference this booking.\n\nThis cannot be undone."
      );
    }
    return (
      "Delete booking " +
      name +
      "?\n\n" +
      "The following related records will ALSO be deleted:\n" +
      lines.join("\n") +
      "\n\nThis cannot be undone."
    );
  }
  document.querySelectorAll("[data-delete-booking]").forEach(function (btn) {
    btn.addEventListener("click", function () {
      var id = btn.getAttribute("data-delete-booking");
      var name = btn.getAttribute("data-delete-label") || "this booking";
      if (!id || !delForm || !delId) return;
      if (!confirm(bookingImpactMessage(name, btn.getAttribute("data-delete-impact")))) return;
      delId.value = id;
      delForm.submit();
    });
  });

  // Keep wash-progress timeline fresh without manual reloads.
  const AUTO_REFRESH_MS = 15000;
  setInterval(function () {
    if (document.visibilityState !== "visible") return;
    if (overlay.classList.contains("show")) return;
    window.location.reload();
  }, AUTO_REFRESH_MS);
})();
