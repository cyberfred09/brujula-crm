// Dashboard: gráficos (Chart.js). Datos del servidor en el bloque JSON #dashboard-charts.
(function () {
    'use strict';
    var D = CRM.data('dashboard-charts', {});

// ── Tema global Chart.js ─────────────────────────────────────
Chart.defaults.color          = '#7a8fae';
Chart.defaults.borderColor    = 'rgba(99,152,255,0.1)';
Chart.defaults.font.family    = "'Plus Jakarta Sans', system-ui, sans-serif";
Chart.defaults.font.size      = 11;

// ── Evolución mensual (barras apiladas + línea) ──────────────
const ctxMens = document.getElementById('chartMensual').getContext('2d');

const gradOfertado = ctxMens.createLinearGradient(0,0,0,260);
gradOfertado.addColorStop(0,'rgba(79,142,255,0.5)');
gradOfertado.addColorStop(1,'rgba(79,142,255,0.02)');

const gradAprobado = ctxMens.createLinearGradient(0,0,0,260);
gradAprobado.addColorStop(0,'rgba(34,197,94,0.55)');
gradAprobado.addColorStop(1,'rgba(34,197,94,0.02)');

new Chart(ctxMens, {
    data: {
        labels: D.chartMeses,
        datasets: [
            {
                type:'bar', label:'Ofertado',
                data: D.chartOfertado,
                backgroundColor: 'rgba(79,142,255,0.25)',
                borderColor:     '#4f8eff',
                borderWidth: 1, borderRadius: 4,
                yAxisID:'y'
            },
            {
                type:'bar', label:'Aprobado',
                data: D.chartAprobado,
                backgroundColor: 'rgba(34,197,94,0.3)',
                borderColor:     '#22c55e',
                borderWidth: 1, borderRadius: 4,
                yAxisID:'y'
            },
            {
                type:'line', label:'Nº Ops.',
                data: D.chartTotal,
                borderColor:'#f59e0b', backgroundColor:'rgba(245,158,11,0.1)',
                pointBackgroundColor:'#f59e0b', pointRadius:4,
                tension:0.35, fill:false,
                yAxisID:'y2'
            }
        ]
    },
    options: {
        responsive:true, maintainAspectRatio:false,
        interaction:{ mode:'index', intersect:false },
        plugins:{
            legend:{ position:'bottom', labels:{ boxWidth:10, padding:16, usePointStyle:true } },
            tooltip:{
                callbacks:{
                    label: ctx => {
                        if (ctx.dataset.yAxisID==='y2') return ` ${ctx.raw} oportunidades`;
                        return ` €${ctx.raw.toLocaleString('es-ES')}`;
                    }
                }
            }
        },
        scales:{
            y:  { position:'left',  ticks:{ callback: v=>'€'+v.toLocaleString('es-ES') } },
            y2: { position:'right', grid:{drawOnChartArea:false}, ticks:{ stepSize:1 } }
        }
    }
});

// ── Estado de ofertas (donut) ────────────────────────────────
new Chart(document.getElementById('chartStatus'), {
    type:'doughnut',
    data:{
        labels:  D.chartStatusNombres,
        datasets:[{
            data:            D.chartStatusTotales,
            backgroundColor: D.chartStatusColores,
            borderColor:     'transparent',
            hoverOffset:     6
        }]
    },
    options:{
        responsive:true, maintainAspectRatio:false, cutout:'72%',
        plugins:{
            legend:{ display:false },
            tooltip:{ callbacks:{ label: ctx=>`${ctx.label}: ${ctx.raw}` } }
        }
    }
});

// ── Pipeline por etapa (barras horizontales) ─────────────────
new Chart(document.getElementById('chartProceso'), {
    type:'bar',
    data:{
        labels:  D.chartProcNombres,
        datasets:[{
            label:'Oportunidades',
            data:            D.chartProcTotales,
            backgroundColor: D.chartProcColores,
            borderRadius: 5,
            borderSkipped: false
        }]
    },
    options:{
        indexAxis:'y',
        responsive:true, maintainAspectRatio:false,
        plugins:{ legend:{ display:false }, tooltip:{ callbacks:{ label: ctx=>`${ctx.raw} oportunidades` } } },
        scales:{
            x:{ ticks:{ stepSize:1 } },
            y:{ grid:{ display:false } }
        }
    }
});

})();

// v1.1 · Costes y márgenes por periodo (EUR). Solo existe si el usuario puede ver costes.
(function () {
    'use strict';
    var el = document.getElementById('chartMargenPeriodo');
    var M = CRM.data('dashboard-margenes', null);
    if (!el || !M) return;
    var eur = function (v) { return Number(v).toLocaleString('es-ES', { maximumFractionDigits: 0 }) + ' €'; };
    new Chart(el, {
        data: {
            labels: M.labels,
            datasets: [
                { type: 'bar', label: 'Precio', data: M.precio, backgroundColor: 'rgba(79,142,255,0.25)', borderColor: '#4f8eff', borderWidth: 1, borderRadius: 4 },
                { type: 'bar', label: 'Coste', data: M.coste, backgroundColor: 'rgba(168,85,247,0.25)', borderColor: '#a855f7', borderWidth: 1, borderRadius: 4 },
                { type: 'line', label: 'Margen', data: M.margen, borderColor: '#22c55e', backgroundColor: 'rgba(34,197,94,0.1)', pointBackgroundColor: '#22c55e', pointRadius: 4, tension: 0.3, fill: false }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 10, padding: 16, usePointStyle: true } },
                tooltip: { callbacks: { label: function (ctx) { return ' ' + ctx.dataset.label + ': ' + eur(ctx.raw); } } }
            },
            scales: { y: { ticks: { callback: function (v) { return eur(v); } } } }
        }
    });
})();
