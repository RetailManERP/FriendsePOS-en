<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Location Invoice <?php echo e($payment->invoice_number ?? ('#' . $payment->id), false); ?></title>
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #222; margin: 30px; }
        .invoice-box { max-width: 780px; margin: 0 auto; border: 1px solid #ddd; padding: 28px; border-radius: 6px; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #eee; padding-bottom: 16px; margin-bottom: 20px; }
        .title { font-size: 22px; font-weight: bold; margin: 0; }
        .meta { text-align: right; font-size: 13px; color: #555; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #ddd; padding: 10px 12px; text-align: left; font-size: 14px; }
        th { background: #f7f7f7; }
        .total-row td { font-weight: bold; background: #fafafa; }
        .actions { margin-top: 20px; text-align: right; }
        @media print { .no-print { display: none; } body { margin: 0; } .invoice-box { border: none; } }
    </style>
</head>
<body>
    <div class="invoice-box">
        <div class="header">
            <div>
                <p class="title"><?php echo e($appTitle, false); ?></p>
                <p style="margin: 4px 0 0; color: #555;">Location License Invoice</p>
            </div>
            <div class="meta">
                <div><strong>Invoice #:</strong> <?php echo e($payment->invoice_number ?? ('LOC-' . $payment->id), false); ?></div>
                <div><strong>Status:</strong> <?php echo e(ucfirst($payment->status), false); ?></div>
                <div><strong>Payment Date:</strong> <?php echo e($payment->payment_date ?? $payment->created_at, false); ?></div>
            </div>
        </div>

        <div style="margin-bottom: 18px; font-size: 14px;">
            <div><strong>Business:</strong> <?php echo e($payment->business?->name ?? '-', false); ?></div>
            <div><strong>Location:</strong> <?php echo e($payment->location?->name ?? '-', false); ?> <?php if(!empty($payment->location?->location_id)): ?> (<?php echo e($payment->location->location_id, false); ?>) <?php endif; ?></div>
            <div><strong>Payment Method:</strong> <?php echo e($payment->payment_method ?? '-', false); ?></div>
            <?php if(!empty($payment->payment_transaction_id)): ?>
                <div><strong>Transaction Ref:</strong> <?php echo e($payment->payment_transaction_id, false); ?></div>
            <?php endif; ?>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Description</th>
                    <th>Valid From</th>
                    <th>Valid Until</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><?php echo e(ucfirst($payment->action_type), false); ?> &mdash; Annual Business Location License (<?php echo e($payment->location?->name, false); ?>)</td>
                    <td><?php echo e($payment->granted_start_date ?? '-', false); ?></td>
                    <td><?php echo e($payment->granted_end_date ?? '-', false); ?></td>
                    <td><?php echo e($currency?->symbol ?? '', false); ?> <?php echo e(number_format((float) ($payment->amount ?? 0), 2), false); ?></td>
                </tr>
                <tr class="total-row">
                    <td colspan="3" style="text-align: right;">Total Paid</td>
                    <td><?php echo e($currency?->symbol ?? '', false); ?> <?php echo e(number_format((float) ($payment->amount ?? 0), 2), false); ?></td>
                </tr>
            </tbody>
        </table>

        <?php if(!empty($payment->notes)): ?>
            <p style="margin-top: 16px; font-size: 13px; color: #444;">
                <strong>Notes:</strong> <?php echo e($payment->notes, false); ?>

            </p>
        <?php endif; ?>

        <div class="actions no-print">
            <button onclick="window.print()" style="padding: 8px 16px; cursor: pointer;">Print Invoice</button>
        </div>
    </div>
</body>
</html>
