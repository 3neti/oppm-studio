<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Adoption history · OPPM Studio</title>
<style>
*{box-sizing:border-box}body{max-width:1200px;margin:auto;padding:3%;background:#eff5f4;color:#173e42;font:15px/1.45 system-ui;font-variant-numeric:tabular-nums}
header,.line{display:flex;justify-content:space-between;align-items:center;gap:9px;flex-wrap:wrap}header{font-weight:bold;font-size:13px}a{color:#08675c}h1{font-size:clamp(32px,4vw,46px);margin:20px 0 0;letter-spacing:-.05em}p{margin:6px 0 14px;color:#425e64}
input{position:absolute;opacity:0}label,button{display:inline-block;background:white;color:#143d40;font:600 14px system-ui;padding:10px 13px;border:1px solid #c1d4d0;border-radius:9px;cursor:pointer}
input:focus-visible+label{outline:3px solid #328ada}input:checked+label{background:#144944;color:white}button{float:right}
section{display:none}#live:checked~#live-report,#example:checked~#example-report{display:block}
article{margin-top:18px;padding:21px;border-radius:16px;background:white;break-inside:avoid}
h2{font-size:20px;margin:0}.tag{background:#ffedcd;padding:4px 9px;border-radius:5px;color:#713c05;font-weight:700}
.chart{display:flex;gap:6px;text-align:center;font-size:12px;margin:14px 0}.column{flex:1;min-width:0}.track{height:85px;background:#f1f5f5;display:flex;align-items:end;justify-content:center;margin:3px 0}.bar{width:70%;background:#087f73;border-radius:5px 5px 0 0}.column:last-child .bar{background:#ab6818}.empty{background:repeating-linear-gradient(135deg,#fff,#fff 5px,#e5eded 5px,#e5eded 7px)}
.scroll{overflow:auto}table{width:100%;font-size:14px;border-collapse:collapse;white-space:nowrap}td,th{text-align:right;padding:7px;border-bottom:1px solid #d9e5e3}th:first-child{text-align:left}tbody tr:first-child{background:#fff2de}small{font-size:13px;color:#425e64}
@media(max-width:740px){article{padding:13px}.chart{min-width:660px}button{float:none}label,button{padding:8px;font-size:13px}}
@page{size:A4 landscape;margin:10mm}
@media print{label,button,a{display:none}body{background:white;padding:0;font-size:12px;print-color-adjust:exact}h1{font-size:21px;margin:0}article{padding:0;margin:12px 0}article+article{break-before:page}td,th{padding:5px}.track{height:62px}.scroll{overflow:visible}}
</style>
</head>
<body>
<header>OPPM STUDIO / PRIVATE REPORT <a href="beta-adoption.html">Weekly dashboard ↗</a></header>
<h1>Adoption history</h1>

<p>{{ $checked }} · UTC calendar periods · Weeks start on Monday</p>
<input type="radio" id="live" name="mode" checked><label for="live">Recorded totals</label>
<input type="radio" id="example" name="mode"><label for="example">Example history</label>
<button onclick="window.print()">Print / PDF</button>
@foreach ($reports as $mode=>$periods)
<section id="{{ $mode }}-report">
@foreach ($periods as $label=>$period)
<article>
<div class="line"><h2>{{ $label }} adoption · {{ $checked }}</h2>
@if ($mode === 'example')<span class="tag">Simulated data only</span>@else<strong>Recorded totals</strong>@endif</div>
<p>Gallery sessions by {{ $label === 'Weekly' ? 'week starting' : 'month' }}. Amber marks the current partial period. Stripes mark missing observations.</p>
@php($peak=max(1, max(array_column(array_column($period,'totals'),'visit'))))
<div class="scroll" role="region" tabindex="0" aria-label="{{ $label }} results">
<div class="chart" aria-hidden="true">
@foreach (array_reverse($period) as $row)
<div class="column">{{ $row['totals']['visit'] ?? '—' }}<div class="track {{ $row['totals']['visit'] === null ? 'empty' : '' }}"><div class="bar" style="height:{{ 100*($row['totals']['visit']??0)/$peak }}%"></div></div>{{ explode(',',$row['label'])[0] }}</div>
@endforeach
</div>
<table>
<thead><tr><th>{{ $label === 'Weekly' ? 'Week of' : 'Month' }}</th><th>Days seen</th><th>Visits</th><th>Explore</th><th>Create</th><th>PDF</th><th>Resume</th><th>Create / visits</th><th>PDF / visits</th></tr></thead>
<tbody>
@foreach ($period as $row)
<tr><th>{{ $row['label'] }}</th><td>{{ $row['coverage'] }}</td>
@foreach ($row['totals'] as $count)<td>{{ $count ?? '—' }}</td>@endforeach
<td>{{ $row['ratios']['create'] }}</td><td>{{ $row['ratios']['export'] }}</td></tr>
@endforeach
</tbody>
</table></div>
<p>Each action counts once per session per UTC day. Days seen counts dates with recorded totals, including partial days. Compare periods with similar coverage. Missing days are excluded. The database keeps this UTC month and the preceding 12 months. Ratios divide period totals by visits and can exceed 100%.</p>
</article>
@endforeach
</section>
@endforeach
</body></html>
