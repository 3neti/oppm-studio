<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Weekly adoption · OPPM Studio</title>
<style>
*{box-sizing:border-box}body{background:#f2f5f4;color:#153d40;max-width:1140px;margin:auto;padding:28px 4%;font:15px/1.45 system-ui;font-variant-numeric:tabular-nums}
header,.row{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
header{font-weight:700;letter-spacing:.1em;font-size:12px}a{color:#00685c;letter-spacing:normal}
h1{font-size:clamp(30px,5vw,46px);letter-spacing:-.05em;line-height:1.06;margin:24px 0 6px}
h2{font-size:19px;margin:0 0 6px}p{margin:5px 0 12px}small,p{color:#405e63;font-size:14px}
input{position:absolute;opacity:0}label,button{display:inline-block;cursor:pointer;font:600 14px system-ui;color:#154e4a;padding:10px 14px;background:white;border:1px solid #c4d6d2;border-radius:9px;margin:12px 0}
input:checked+label{background:#13574f;color:white}input:focus-visible+label{outline:3px solid #3575bc}button{float:right}
section{display:none}#live:checked~#live-report,#example:checked~#example-report{display:block}
article,aside{background:white;border-radius:15px;padding:20px;margin:12px 0;break-inside:avoid}
aside{background:#113f43;color:#fff}aside p{color:#d2e8e6;margin:4px 0}
.badge{color:#733f00;background:#ffedc8;border-radius:6px;padding:4px 9px;font-weight:700}
.grid{display:grid;grid-template-columns:1.25fr 1fr;gap:14px}.grid article{margin:0}
.metrics{display:grid;grid-template-columns:repeat(5,1fr);margin:17px 0 0;gap:10px}
.metrics strong{display:block;font-size:30px}.metrics span{font-size:13px;color:#d2e8e6}
.bars{display:grid;grid-template-columns:repeat(7,1fr);gap:6px;text-align:center;font-size:12px}
.track{height:78px;display:flex;align-items:end;justify-content:center;border-bottom:1px solid #bdd0cd;background:#f6f8f8}
.bar{background:#087d70;width:68%;border-radius:4px 4px 0 0}.missing{background:repeating-linear-gradient(135deg,#fff,#fff 5px,#edf2f2 5px,#edf2f2 7px)}
.rank{margin:14px 0 0}.rail{height:8px;background:#edf2f2;border-radius:6px;margin-top:5px}.rail div{height:100%;background:#177b72;border-radius:6px}
table{width:100%;border-collapse:collapse;white-space:nowrap}td,th{padding:6px 9px;text-align:right;border-bottom:1px solid #dbe6e4}th:first-child{text-align:left}
@media(max-width:760px){.grid{grid-template-columns:1fr}.metrics{grid-template-columns:repeat(2,1fr)}article,aside{padding:15px}button{float:none}label,button{padding:8px}}
@page{size:A4 portrait;margin:9mm}
@media print{body{padding:0;font-size:11px;background:white;print-color-adjust:exact}header a,label,input,button{display:none}h1{font-size:24px;margin:5px 0}h2{font-size:14px}small,p,.metrics span{font-size:11px}.grid{grid-template-columns:1fr 1fr}article,aside{margin:4px 0;padding:8px}.metrics{margin-top:6px;grid-template-columns:repeat(5,1fr)}.metrics strong{font-size:18px}.track{height:42px}.rank{margin:4px 0}.rail{height:5px;margin:1px 0}.bars{font-size:10px}td,th{padding:2px 5px}p{margin:3px 0}}
</style>
</head>
<body>
<header>OPPM STUDIO / PRIVATE REPORT <a href="beta-history.html">Compare weeks and months ↗</a><a href="beta-monitor.html">Operations dashboard ↗</a></header>
<h1>Weekly adoption</h1>
<small>Seven UTC days through {{ $checked }} · Today is incomplete</small><br>
<input id="live" type="radio" name="mode" checked><label for="live">Live snapshot</label>
<input id="example" type="radio" name="mode"><label for="example">Example week</label>
<button onclick="window.print()">Print / PDF</button>
@foreach ($reports as $mode => $report)
<section id="{{ $mode }}-report">
<aside>
<div class="row"><h2>{{ array_key_first($report['days']) }} — {{ array_key_last($report['days']) }}</h2>
@if ($mode === 'example')<span class="badge">Simulated data only</span>@else<strong>Live snapshot · {{ $report['coverage'] }} of 7 days with data</strong>@endif
</div>
@php($labels = ['visit'=>'Gallery visits','explore'=>'Demo starts','create'=>'Plan creations','export'=>'PDF downloads','resume'=>'Resumed work'])
<div class="metrics">
@foreach ($labels as $key=>$label)
<div><span>{{ $label }}</span><strong>{{ $report['totals'][$key] ?? '—' }}</strong></div>
@endforeach
</div>
</aside>
<div class="grid">
<article>
<h2>Daily activity</h2>
<p>Session counts on a shared scale. Stripes indicate missing data.</p>
@foreach (['visit'=>'Gallery visits','create'=>'Plan creations','export'=>'PDF downloads'] as $key=>$label)
<div class="row"><strong>{{ $label }}</strong>
@if ($key !== 'visit')<small>{{ $report['ratios'][$key] }} of gallery volume</small>@endif</div>
<div class="bars">
@foreach ($report['days'] as $date=>$day)
<div>{{ $day[$key] ?? '—' }}<div aria-hidden="true" class="track {{ $day === null ? 'missing' : '' }}"><div class="bar" style="height:{{ 100*($day[$key]??0)/$report['peak'] }}%"></div></div>{{ substr($date,5) }}</div>
@endforeach
</div>
@endforeach
</article>
<article>
<h2>Free resource downloads</h2>
<p>Successful PDF responses, counted once per resource per session each UTC day. These totals exclude plan exports.</p>
@foreach (['white_paper'=>'The One-Page Execution System','execution_map'=>'The One-Page Execution Map','worksheet'=>'Review agenda and worksheet'] as $key=>$label)
<div class="row"><span>{{ $label }}</span><strong>{{ array_sum(array_column(array_filter($report['days']), $key)) }}</strong></div>
@endforeach
</article>
<article>
<h2>Video engagement</h2>
<p>Sessions per UTC day, summed over the week. Reaching the end can include seeking.</p>
@foreach (['executive'=>'90-second overview','walkthrough'=>'Full walkthrough'] as $cut=>$label)
<div class="row"><strong>{{ $label }}</strong><span>{{ array_sum(array_column(array_filter($report['days']), $cut.'_start')) }} starts · {{ array_sum(array_column(array_filter($report['days']), $cut.'_finish')) }} finishes</span></div>
@endforeach
</article>
<article>
<h2>Demo popularity</h2>
<p>First demo explored per session each UTC day. {{ $report['known'] }} of {{ $report['totals']['explore'] ?? '—' }} demo starts have a known title.</p>
@if ($report['known'])
@foreach ($report['ranking'] as $title=>$count)
<div class="rank"><div class="row"><span>{{ $title }}</span><strong>{{ $count }} · {{ number_format(100*$count/$report['known'],1) }}%</strong></div>
<div class="rail"><div style="width:{{ 100*$count/$report['known'] }}%"></div></div></div>
@endforeach
@else
<p>No ranked starts yet. Older counters lack demo titles.</p>
@endif
</article>
</div>
<article>
<h2>Weekly report</h2>
@if ($report['coverage'] < 2)
<p>Too few observed days to establish a trend. Missing days are excluded from totals.</p>
@endif
<p>Creation ratio <strong>{{ $report['ratios']['create'] }}</strong> · Export ratio <strong>{{ $report['ratios']['export'] }}</strong>. Each divides the action total by gallery visits across observed days. Without visits the ratio is undefined. Sessions can skip the gallery, so ratios may exceed 100%.</p>
<div style="overflow:auto" role="region" tabindex="0" aria-label="Daily session counts">
<table><thead><tr><th>UTC date</th>@foreach ($labels as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach ($report['days'] as $date=>$day)
<tr><th>{{ $date }}</th>@foreach ($labels as $key=>$label)<td>{{ $day[$key] ?? '—' }}</td>@endforeach</tr>
@endforeach
</tbody></table>
</div>
<p>Each action counts once per session per UTC day. Totals can include repeat visitors. PDF downloads include blank and example sheets. Resumes include same-day restores. Privacy choices can reduce counts. A new session can count again after a deployment.</p>
</article>
</section>
@endforeach
</body></html>
