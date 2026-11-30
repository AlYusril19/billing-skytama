/**
 * Grafik sederhana (ApexCharts lokal) yang ikut diperbarui oleh pemantauan langsung.
 *
 * <div data-chart="bar|area|donut" data-chart-money="1">
 *   <div data-live-region="nama-data" hidden>
 *     <script type="application/json" data-chart-data>{"labels": [...], "series": [{"name": "...", "data": [...]}]}</script>
 *   </div>
 *   <div data-chart-canvas class="chart-placeholder"></div>
 * </div>
 *
 * Hanya data JSON yang berada di region live (kanvas SVG di luar region, jadi tidak berkedip):
 * saat datanya berubah (event live:updated) seri grafik diperbarui.
 */
(function () {
  'use strict';
  if (typeof window.ApexCharts === 'undefined') return;

  const rupiah = (v) => 'Rp ' + Math.round(v).toLocaleString('id-ID');
  const short = (v) => (v >= 1e6 ? (v / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt'
    : v >= 1e3 ? Math.round(v / 1e3).toLocaleString('id-ID') + ' rb' : String(Math.round(v)));

  function render(box) {
    const dataEl = box.querySelector('[data-chart-data]');
    const canvas = box.querySelector('[data-chart-canvas]');
    if (!dataEl || !canvas) return;
    let data;
    try { data = JSON.parse(dataEl.textContent); } catch (e) { return; }

    const type = box.dataset.chart || 'bar';
    const money = box.dataset.chartMoney === '1';
    const options = {
      chart: { type, height: parseInt(box.dataset.chartHeight || '240', 10), toolbar: { show: false }, animations: { enabled: !window.matchMedia('(prefers-reduced-motion: reduce)').matches }, fontFamily: 'inherit' },
      series: type === 'donut' ? data.series : data.series,
      labels: type === 'donut' ? data.labels : undefined,
      xaxis: type === 'donut' ? undefined : { categories: data.labels, labels: { rotate: 0, hideOverlappingLabels: true } },
      yaxis: type === 'donut' ? undefined : { labels: { formatter: money ? short : (v) => Math.round(v) } },
      dataLabels: { enabled: false },
      colors: data.colors || ['#696cff', '#71dd37', '#ffab00', '#ff3e1d', '#03c3ec'],
      plotOptions: { bar: { borderRadius: 4, columnWidth: '55%' } },
      stroke: { width: type === 'area' ? 2 : 0, curve: 'smooth' },
      grid: { borderColor: '#eceef1', strokeDashArray: 4 },
      legend: { position: 'bottom' },
      tooltip: { y: { formatter: money ? rupiah : (v) => v } },
      noData: { text: 'Belum ada data' },
    };

    if (box._chart) {
      box._chart.updateOptions({ xaxis: options.xaxis, labels: options.labels }, false, false);
      box._chart.updateSeries(options.series, true);
      return;
    }
    canvas.innerHTML = '';
    box._chart = new window.ApexCharts(canvas, options);
    box._chart.render();
  }

  document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-chart]').forEach(render));
  document.addEventListener('live:updated', (event) => {
    // Pola utama: region live hanya berisi data JSON di dalam [data-chart] → grafik diperbarui halus.
    const owner = event.target.closest('[data-chart]');
    if (owner) { render(owner); return; }
    // Region berisi grafik utuh: kanvas baru, gambar ulang.
    event.target.querySelectorAll('[data-chart]').forEach((box) => { box._chart = null; render(box); });
  });
})();
