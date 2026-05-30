/**
 * Panel dashboard: toasts y gráficos Chart.js.
 * Datos en <script type="application/json" id="dashboard-bootstrap">.
 */
(function () {
  function readBootstrap() {
    var el = document.getElementById("dashboard-bootstrap");
    if (!el || !String(el.textContent || "").trim()) {
      return {
        toastOk: "",
        toastWarn: "",
        labelsDia: [],
        dataDia: [],
        labelsTipo: [],
        dataTipo: [],
      };
    }
    try {
      var data = JSON.parse(el.textContent);
      el.remove();
      return data;
    } catch (e) {
      el.remove();
      return {
        toastOk: "",
        toastWarn: "",
        labelsDia: [],
        dataDia: [],
        labelsTipo: [],
        dataTipo: [],
      };
    }
  }

  function showToast(msg, type) {
    if (!msg) return;
    var c = document.getElementById("toast-container");
    if (!c) return;
    var el = document.createElement("div");
    el.className = "toast toast--" + (type || "ok");
    el.textContent = msg;
    c.appendChild(el);
    requestAnimationFrame(function () {
      el.classList.add("toast--show");
    });
    setTimeout(function () {
      el.classList.remove("toast--show");
      setTimeout(function () {
        el.remove();
      }, 300);
    }, 4500);
  }

  function initCharts(cfg) {
    if (typeof Chart === "undefined") return;

    var chartFont = "'Plus Jakarta Sans', system-ui, sans-serif";
    var tickColor = "#a1a1aa";
    var gridColor = "rgba(255,255,255,0.06)";
    var labelsDia = cfg.labelsDia || [];
    var dataDia = cfg.dataDia || [];
    var labelsTipo = cfg.labelsTipo || [];
    var dataTipo = cfg.dataTipo || [];

    var cd = document.getElementById("chartDias");
    var emptyDias = document.getElementById("emptyDias");
    if (cd && labelsDia.length) {
      var g = cd.getContext("2d");
      var grad = g.createLinearGradient(0, 0, 0, 220);
      grad.addColorStop(0, "rgba(139, 92, 246, 0.85)");
      grad.addColorStop(1, "rgba(99, 102, 241, 0.35)");
      new Chart(cd, {
        type: "bar",
        data: {
          labels: labelsDia,
          datasets: [
            {
              label: "Eventos",
              data: dataDia,
              backgroundColor: grad,
              borderRadius: 8,
              borderSkipped: false,
            },
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          plugins: {
            legend: { display: false },
            tooltip: {
              backgroundColor: "rgba(24, 24, 27, 0.95)",
              titleFont: { family: chartFont, size: 12 },
              bodyFont: { family: chartFont, size: 13 },
              padding: 10,
              cornerRadius: 8,
              borderColor: "rgba(139, 92, 246, 0.4)",
              borderWidth: 1,
            },
          },
          scales: {
            x: {
              ticks: { color: tickColor, font: { family: chartFont, size: 10 } },
              grid: { color: gridColor },
            },
            y: {
              beginAtZero: true,
              ticks: { stepSize: 1, color: tickColor, font: { family: chartFont, size: 10 } },
              grid: { color: gridColor },
            },
          },
        },
      });
    } else if (cd && emptyDias) {
      cd.setAttribute("hidden", "");
      emptyDias.removeAttribute("hidden");
    }

    var ct = document.getElementById("chartTipos");
    var emptyTipos = document.getElementById("emptyTipos");
    if (ct && labelsTipo.length) {
      var palette = [
        "#8b5cf6",
        "#34d399",
        "#fbbf24",
        "#f87171",
        "#818cf8",
        "#22d3ee",
        "#fb923c",
        "#e879f9",
      ];
      new Chart(ct, {
        type: "doughnut",
        data: {
          labels: labelsTipo,
          datasets: [
            {
              data: dataTipo,
              backgroundColor: labelsTipo.map(function (_, i) {
                return palette[i % palette.length];
              }),
              borderWidth: 2,
              borderColor: "#18181b",
            },
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          cutout: "58%",
          plugins: {
            legend: {
              position: "bottom",
              labels: {
                color: tickColor,
                font: { family: chartFont, size: 11 },
                padding: 14,
                usePointStyle: true,
                pointStyle: "circle",
              },
            },
            tooltip: {
              backgroundColor: "rgba(24, 24, 27, 0.95)",
              titleFont: { family: chartFont },
              bodyFont: { family: chartFont },
              padding: 10,
              cornerRadius: 8,
            },
          },
        },
      });
    } else if (ct && emptyTipos) {
      ct.setAttribute("hidden", "");
      emptyTipos.removeAttribute("hidden");
    }
  }

  document.addEventListener("DOMContentLoaded", function () {
    var cfg = readBootstrap();
    showToast(cfg.toastOk, "ok");
    showToast(cfg.toastWarn, "warn");
    initCharts(cfg);
  });
})();
