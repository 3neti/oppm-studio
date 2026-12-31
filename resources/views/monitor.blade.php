<!doctype html>
<html lang="en"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>OPPM Studio · Operations</title>
<style>
*{box-sizing:border-box}body{margin:auto;max-width:1180px;padding:32px 4%;background:#f1f5f6;color:#15343e;font:15px/1.5 system-ui}
h1{font-size:clamp(28px,5vw,46px);letter-spacing:-.05em;line-height:1.1;margin:12px 0}
h2{font-size:19px;margin:6px 0}small{color:#385d68;font-size:13px}header{font-size:13px;font-weight:700;letter-spacing:.11em;color:#08695d}
label{display:inline-block;cursor:pointer;border-radius:8px;padding:10px 12px;margin:18px 6px 8px 0;background:white;font-weight:650}
input{position:absolute;opacity:0}input:focus-visible+label{outline:3px solid #2086bf}input:checked+label{background:#114845;color:white}
section{display:none}#real:checked~#snapshot,#demo:checked~#rehearsal{display:block}
aside{padding:13px 16px;border-left:4px solid #16847d;background:#e0f1ed;margin:10px 0 16px}
#rehearsal aside{background:#fff1d8;border-color:#ac5800}
main{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(275px,100%),1fr));gap:12px}
article,footer{background:white;padding:18px;border-radius:14px}
article p,footer p{font-size:14px;color:#435e68;margin:8px 0 0}
b{display:inline-block;padding:3px 9px;border-radius:5px;font-size:12px;background:#ebeff4;color:#425467}
.OK{color:#095a49;background:#d8f5e7}.Critical{color:#932033;background:#ffe3e6}.Warning{color:#824404;background:#ffedca}
strong{font-size:17px}footer{margin-top:16px}code{overflow-wrap:anywhere}
table{border-collapse:collapse;font-size:13px;white-space:nowrap}th,td{padding:9px;text-align:left;border-bottom:1px solid #dde6ea}.Review{background:#ffedca;color:#824404}</style></head>
<body>
<header>OPPM STUDIO &nbsp; / &nbsp; {{ $production ? 'PUBLIC BETA' : 'PRIVATE STAGING' }} &nbsp; / &nbsp; SINGAPORE</header>
<h1>Operations dashboard</h1>
@if ($production)
<a href="beta-adoption.html">View adoption trends and weekly report →</a> · <a href="beta-history.html">Compare weeks and months →</a><br>
@endif
<small>Checked {{ $checked }} · One Flex 512 MiB instance · On demand only</small><br>
<input type="radio" name="mode" id="real" checked><label for="real">Latest check</label>
<input type="radio" name="mode" id="demo"><label for="demo">Alert rehearsal</label>
@foreach (['snapshot' => $rows, 'rehearsal' => $simulation] as $id => $signals)
<section id="{{ $id }}">
<aside>
@if ($id === 'snapshot')
<strong>Snapshot · {{ $logCount }} log entries returned for the last 15 minutes</strong><br>
The Cloud response can be truncated. Billing updated {{ $billing }}. No automatic refresh or notifications.
@else
<strong>Simulation only · No incident created</strong><br>
Practice responding to a failed health check, slow requests, traffic pressure and a project budget overrun. No messages are sent.
@endif
</aside>
<main>
@foreach ($signals as [$label, $state, $reading, $action])
<article><b class="{{ $state }}">{{ $state }}</b><h2>{{ $label }}</h2><strong>{{ $reading }}</strong><p>{{ $action }}</p></article>
@endforeach
</main>
@if ($production)
@php
    $sampleActivity = $id === 'snapshot' ? $activity : ['Example only' => ['visit'=>60,'explore'=>35,'create'=>18,'export'=>12,'resume'=>7]];
@endphp
<footer>
<strong>Product activity · Sessions per UTC day{{ $id === 'snapshot' ? '' : ' · Simulation only' }}</strong>
<p>Each session counts once per action each day. A visitor can have multiple sessions. These actions can occur independently and do not form a conversion funnel.</p>
@if ($sampleActivity)
<div style="overflow:auto" tabindex="0" role="region" aria-label="Product activity">
<table><thead><tr><th>UTC date</th><th>Gallery visits</th><th>Explore demo</th><th>Created plan</th><th>PDF downloads</th><th>Resumed work</th></tr></thead>
<tbody>
@foreach ($sampleActivity as $date => $counts)
<tr><th>{{ $date }}</th>
@foreach (App\Services\BetaActivity::ACTIONS as $action)
<td>{{ $counts[$action] ?? '—' }}</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
@else
<p>Activity unavailable. Check the deployed version and Cloud connection.</p>
@endif
<p>Creation includes Make it mine and blank plans. PDF counts attachment responses, including example and blank PDFs. Resume counts Continue working or a successful draft restore, even on the same day. Dashes mean no sample. Deployments or cache resets can erase counts. Bots and test sessions can affect totals.</p>
</footer>
@endif
@if ($production && $id === 'snapshot')
<footer>
<strong>Seven-day observation log · UTC</strong>
<p>On-demand samples only. Gaps are unobserved. The last 15 minutes may include test traffic. Studio compute covers staging and production in the current billing period.</p>
<div style="overflow:auto" tabindex="0" role="region" aria-label="Observation history">
<table><thead><tr><th>Checked</th>
@foreach (array_keys($history[0]['values']) as $label)
<th>{{ $label }}</th>
@endforeach
</tr></thead><tbody>
@foreach ($history as $sample)
<tr><th>{{ gmdate('M d H:i:s', $sample['time']) }}</th>
@foreach (array_keys($history[0]['values']) as $label)
<td><b class="{{ $sample['states'][$label] ?? '' }}">{{ $sample['states'][$label] ?? 'Unknown' }}</b> {{ $sample['values'][$label] ?? '—' }}</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
<p>Review morning and evening. Repeat failures immediately. At day seven, compare slow samples with resource peaks, billing timestamps and unresolved reports. A single check cannot measure weekly uptime.</p>
</footer>
@endif
</section>
@endforeach
<footer><strong>Operator checklist</strong>
<p>First confirm availability. Repeat a slow check to rule out a cold start. Compare Cloud CPU and memory charts with request times before scaling. Check billing separately. Warnings begin at 80% of the budget and turn critical at 100%.</p>
<p>Probes measure elapsed time from this computer. The p95 cards show the server time within which 95% of sampled successful requests finished. Traffic counts measure responses per second, not concurrent users.</p>
@if ($production)
<p>Run <code>php artisan oppm:monitor --production</code> with Cloud signed in. After reviewing the inbox, append <code>--feedback-open=N</code> with the unresolved count. Refresh this file. Each run can wake production and uses one PDF request.</p>
@else
<p>Run <code>php artisan oppm:monitor</code> with the Cloud CLI signed in and enter the staging password. Open the new file printed by the command. Each check can wake staging and uses one PDF request.</p>
@endif
</footer></body></html>
