/* global Chart */
(function () {
  var el = document.getElementById("dashboard-chart-data");
  if (!el || !window.Chart) return;
  var raw = el.textContent || "null";
  var data;
  try {
    data = JSON.parse(raw);
  } catch (e) {
    return;
  }
  if (!data || !data.labels) return;

  var green = "rgba(22, 163, 74, 0.85)";
  var greenFill = "rgba(22, 163, 74, 0.12)";
  var blue = "rgba(37, 99, 235, 0.9)";
  var blueFill = "rgba(37, 99, 235, 0.1)";
  var grid = "rgba(100, 116, 139, 0.15)";

  var commonOpts = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: true, position: "bottom", labels: { boxWidth: 10, usePointStyle: true } },
    },
  };

  // Line: revenue
  var revCanvas = document.getElementById("chartRevenue");
  if (revCanvas && data.revenue) {
    new Chart(revCanvas, {
      type: "line",
      data: {
        labels: data.labels,
        datasets: [
          {
            label: "Paid revenue (PKR)",
            data: data.revenue,
            borderColor: green,
            backgroundColor: greenFill,
            fill: true,
            tension: 0.3,
            borderWidth: 2,
            pointRadius: 3,
          },
        ],
      },
      options: Object.assign({}, commonOpts, {
        scales: {
          y: {
            beginAtZero: true,
            grid: { color: grid },
            ticks: { callback: function (v) { return "Rs. " + v; } },
          },
          x: { grid: { display: false } },
        },
        plugins: { legend: { display: false } },
      }),
    });
  }

  // Bar: bookings
  var bkCanvas = document.getElementById("chartBookings");
  if (bkCanvas && data.bookings) {
    new Chart(bkCanvas, {
      type: "bar",
      data: {
        labels: data.labels,
        datasets: [
          {
            label: "Bookings created",
            data: data.bookings,
            backgroundColor: blueFill,
            borderColor: blue,
            borderWidth: 1.5,
            borderRadius: 6,
          },
        ],
      },
      options: Object.assign({}, commonOpts, {
        plugins: { legend: { display: false } },
        scales: {
          y: { beginAtZero: true, grid: { color: grid }, ticks: { stepSize: 1 } },
          x: { grid: { display: false } },
        },
      }),
    });
  }

  // Doughnut: status
  var stCanvas = document.getElementById("chartStatus");
  if (stCanvas && data.status && data.statusKeys) {
    new Chart(stCanvas, {
      type: "doughnut",
      data: {
        labels: data.statusKeys,
        datasets: [
          {
            data: data.statusValues,
            backgroundColor: data.statusColors,
            borderWidth: 0,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { position: "right", labels: { boxWidth: 10 } },
        },
      },
    });
  }

  // Horizontal bar: packages
  var pkgCanvas = document.getElementById("chartPackages");
  if (pkgCanvas && data.packages && data.packages.labels) {
    new Chart(pkgCanvas, {
      type: "bar",
      data: {
        labels: data.packages.labels,
        datasets: [
          {
            label: "Bookings",
            data: data.packages.data,
            backgroundColor: "rgba(22, 163, 74, 0.55)",
            borderColor: "rgba(22, 163, 74, 0.95)",
            borderWidth: 1,
            borderRadius: 4,
          },
        ],
      },
      options: {
        indexAxis: "y",
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          x: { beginAtZero: true, grid: { color: grid }, ticks: { stepSize: 1 } },
          y: { grid: { display: false } },
        },
      },
    });
  }
})();
