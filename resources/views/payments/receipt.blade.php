<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payment receipt</title>
    <style>
        body { font: 10pt "DejaVu Sans", sans-serif; color: #172554; margin: 18px; }
        header { border-top: 5px solid #172554; padding: 15px 0 10px; }
        h1 { font-size: 20pt; margin: 22px 0 12px; }
        .test { padding: 9px; background: #fef3c7; color: #854d0e; font-weight: bold; text-align: center; }
        table { border-collapse: collapse; width: 100%; font-size: 9pt; }
        td { padding: 10px 0; border-bottom: 1px solid #dbe4f1; }
        td + td { text-align: right; }
        .total { font-weight: bold; font-size: 13pt; }
        footer { font-size: 8pt; color: #475569; margin-top: 26px; }
    </style>
</head>
<body>
    <header><strong>Barangay San Luis</strong><br>Antipolo City, Rizal</header>
    @if ($payment->xendit_payment_id)
        <div class="test">TEST · Xendit simulation · No funds collected</div>
    @endif
    <h1>Payment receipt</h1>
    <table>
        <tr><td>Payment reference</td><td>{{ $payment->reference_number }}</td></tr>
        <tr><td>Application</td><td>{{ $payment->serviceRequest->reference_number }}</td></tr>
        <tr><td>Service</td><td>{{ $payment->serviceRequest->serviceTitle() }}</td></tr>
        <tr><td>Date paid (Manila)</td><td>{{ $payment->paidDate() }}</td></tr>
        <tr><td>Method</td><td>{{ $payment->method }}</td></tr>
        @if ($payment->method === 'cash')
            <tr><td>Received by</td><td>{{ $payment->collector?->name }}</td></tr>
            <tr><td>Cash received</td><td>PHP {{ $payment->amount_received }}</td></tr>
            <tr><td>Change</td><td>PHP {{ $payment->change }}</td></tr>
        @endif
        <tr class="total"><td>Amount paid</td><td>PHP {{ $payment->amount }}</td></tr>
    </table>
    <footer>BarangayChain PH · Keep this receipt for your records.</footer>
</body>
</html>
