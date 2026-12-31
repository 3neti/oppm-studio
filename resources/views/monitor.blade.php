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
</style></head>
<body>
<header>OPPM STUDIO &nbsp; / &nbsp; PRIVATE STAGING &nbsp; / &nbsp; SINGAPORE</header>
<h1>Operations dashboard</h1>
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
</section>
@endforeach
<footer><strong>Operator checklist</strong>
<p>First confirm availability. Repeat a slow check to rule out a cold start. Compare Cloud CPU and memory charts with request times before scaling. Check billing separately. Warnings begin at 80% of the budget and turn critical at 100%.</p>
<p>Probes measure elapsed time from this computer. The p95 cards show the server time within which 95% of sampled successful requests finished. Traffic counts measure responses per second, not concurrent users.</p>
<p>Run <code>php artisan oppm:monitor</code> with the Cloud CLI signed in and enter the staging password. Open the new file printed by the command. Each check can wake staging and uses one PDF request.</p>
</footer></body></html>
