/**
 * Halaman Super Admin → System Monitoring.
 *
 * - Grafik tren memakai Chart.js (sudah menjadi dependency project) dan hanya
 *   dimuat di halaman ini, bukan di seluruh konsol admin.
 * - Tombol "Sinkronkan" memuat ulang halaman dengan `refresh=1` sehingga
 *   backend melewati cache Sentry (bukan sekadar animasi).
 * - Filter mengirim form saat berubah agar tidak ada kontrol dekoratif.
 */

import Chart from 'chart.js/auto';

const CHART_COLORS = {
    line: '#047857',
    fill: 'rgba(4, 120, 87, 0.12)',
    grid: 'rgba(148, 163, 184, 0.22)',
    text: '#64748b',
};

function readJson(id, fallback) {
    const element = document.getElementById(id);
    if (!element) return fallback;
    try {
        return JSON.parse(element.textContent || '') || fallback;
    } catch (error) {
        return fallback;
    }
}

function isDark() {
    return document.documentElement.classList.contains('dark');
}

function renderTrendChart() {
    const canvas = document.getElementById('monitoring-trend-chart');
    if (!canvas || typeof Chart === 'undefined') return;

    const payload = readJson('monitoring-trend-data', { labels: [], values: [] });
    if (!Array.isArray(payload.labels) || payload.labels.length === 0) return;

    if (Chart.getChart(canvas)) {
        Chart.getChart(canvas).destroy();
    }

    const dark = isDark();

    new Chart(canvas.getContext('2d'), {
        type: 'line',
        data: {
            labels: payload.labels,
            datasets: [
                {
                    label: payload.label || 'Error',
                    data: payload.values,
                    borderColor: CHART_COLORS.line,
                    backgroundColor: CHART_COLORS.fill,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    pointHoverBackgroundColor: CHART_COLORS.line,
                    pointHoverBorderColor: '#ffffff',
                    pointHoverBorderWidth: 2,
                    fill: true,
                    tension: 0.32,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 320 },
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: dark ? '#0f172a' : '#0f172a',
                    titleFont: { family: 'Inter, sans-serif', size: 11, weight: '600' },
                    bodyFont: { family: 'Inter, sans-serif', size: 12 },
                    padding: 10,
                    displayColors: false,
                    callbacks: {
                        label: (context) => `${context.parsed.y.toLocaleString('id-ID')} event`,
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: {
                        color: CHART_COLORS.text,
                        font: { family: 'Inter, sans-serif', size: 10 },
                        maxRotation: 0,
                        autoSkipPadding: 18,
                    },
                },
                y: {
                    beginAtZero: true,
                    grid: { color: CHART_COLORS.grid, drawTicks: false },
                    border: { display: false },
                    ticks: {
                        color: CHART_COLORS.text,
                        font: { family: 'Inter, sans-serif', size: 10 },
                        precision: 0,
                        padding: 6,
                    },
                },
            },
        },
    });
}

function bindRefreshButtons() {
    document.querySelectorAll('[data-monitoring-refresh]').forEach((button) => {
        button.addEventListener('click', () => {
            const url = new URL(window.location.href);
            url.searchParams.set('refresh', '1');
            button.setAttribute('aria-busy', 'true');
            button.classList.add('pointer-events-none', 'opacity-70');
            const icon = button.querySelector('.material-symbols-outlined');
            if (icon) icon.classList.add('animate-spin');
            window.location.assign(url.toString());
        });
    });
}

function bindFilters() {
    const form = document.querySelector('[data-monitoring-filters]');
    if (!form) return;

    form.querySelectorAll('select').forEach((select) => {
        select.addEventListener('change', () => form.submit());
    });
}

function init() {
    if (!document.querySelector('[data-monitoring-page]')) return;

    renderTrendChart();
    bindRefreshButtons();
    bindFilters();

    // Chart perlu warna baru saat tema berganti (tanpa reload).
    window.addEventListener('petheal:themechange', () => {
        renderTrendChart();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
