<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<style>
@page { margin: 32px; }
body { font: 10pt 'DejaVu Sans', sans-serif; color: #15294b; }
header { border-bottom: 3px solid #153c76; padding-bottom: 15px; }
img { float: right; width: 52px; }
h1 { font-size: 18pt; margin: 18px 0 2px; }
small { color: #526580; }
table { width: 100%; border-collapse: collapse; margin-top: 18px; table-layout: fixed; }
td { padding: 8px 0; border-bottom: 1px solid #dae1eb; word-wrap: break-word; }
td + td { text-align: right; width: 60%; }
.total { font-size: 13pt; font-weight: bold; color: #056849; }
</style></head><body>
<header><img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('img/branding/barangayChainPH-logo.png'))) }}" alt="">
<strong>Barangay San Luis</strong><br>Antipolo City<br><small>BarangayChain PH</small></header>
<h1>Payment receipt</h1>
<small>{{ $payment->receipt_number }}</small>
<table>
<tr><td>Request</td><td>{{ $application->reference_number }}</td></tr>
<tr><td>Applicant</td><td>{{ $application->applicant_name }}</td></tr>
<tr><td>Payment confirmed</td><td>{{ $payment->confirmedAt() }}</td></tr>
<tr><td>Method</td><td>{{ $payment->methodLabel() }}</td></tr>
@if ($payment->reference)<tr><td>Reference</td><td>{{ $payment->reference }}</td></tr>@endif
<tr><td>Service</td><td>{{ $application->serviceTitle() }}</td></tr>
<tr><td>Original fee</td><td>PHP {{ number_format($application->original_fee/100,2) }}</td></tr>
<tr><td>Discount @if ($application->discount_name)<br><small>{{ $application->discount_name }}</small>@endif</td><td>PHP {{ number_format($application->discount_amount/100,2) }}</td></tr>
<tr class="total"><td>Total paid</td><td>PHP {{ number_format($payment->amount/100,2) }}</td></tr>
</table>
<p><small>Payment confirmation only. This does not replace an official government receipt. Times shown in Manila time.</small></p>
</body></html>
