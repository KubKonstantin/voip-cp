<?php require_once(__DIR__."/load_d3.php"); ?>
<div class="users-chart"></div>
<script>
(() => {
  const values = <?=json_encode($_SESSION['pie_elements'], JSON_HEX_TAG)?>;
  const {total_subs: total, reg_subs: registered, reg_contacts: contacts} = values;
  const available = total > 0 && registered != null && registered >= 0 && +registered <= +total;
  const ratio = available ? registered / total : null;
  const label = available ? (ratio * 100).toFixed(1) + '%' : '—';
  const svg = d3.select(document.currentScript.previousElementSibling)
    .append('svg').attr('viewBox', '0 0 250 120').attr('width', 250).attr('height', 120)
    .attr('font-family', 'system-ui, sans-serif').attr('fill', '#263e50');
  const chart = svg.append('g').attr('transform', 'translate(50,60)');
  chart.append('circle').attr('r', 37).attr('fill', 'none')
    .attr('stroke', '#e8f0ee').attr('stroke-width', 11);
  if (available) {
    chart.append('path').attr('fill', '#11816d')
      .attr('d', d3.arc().innerRadius(31.5).outerRadius(42.5)
        .startAngle(0).endAngle(ratio * 2 * Math.PI)());
  }
  chart.append('text').attr('y', 5).attr('text-anchor', 'middle')
    .attr('font-size', 14).text(label);
  const rows = [['Total users', total], ['Reg. users', registered], ['Reg. contacts', contacts]];
  rows.forEach(([title, value], i) => {
    const y = 38 + i * 26;
    svg.append('text').attr('x', 103).attr('y', y).attr('font-size', 11)
      .attr('font-weight', 500).text(title);
    svg.append('text').attr('x', 243).attr('y', y).attr('text-anchor', 'end')
      .attr('font-size', 12).text(value ?? '—');
  });
})();
</script>
