<div class="modal-dialog modal-lg" role="document">
    <div class="modal-content">
        <div class="modal-header">
            <h4 class="modal-title">Location Payment History &mdash; <?php echo e($location->name, false); ?></h4>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
            <?php if($payments->isEmpty()): ?>
                <p class="text-muted">No activation or renewal payments recorded for this location yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Payment Date</th>
                                <th>Valid Period</th>
                                <th>Notes</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__currentLoopData = $payments; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $p): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <tr>
                                    <td><?php echo e($p->invoice_number ?? '-', false); ?></td>
                                    <td><?php echo e(ucfirst($p->action_type), false); ?></td>
                                    <td>
                                        <?php if($p->status === 'approved'): ?>
                                            <span class="label bg-green">Approved</span>
                                        <?php elseif($p->status === 'pending'): ?>
                                            <span class="label bg-yellow">Pending</span>
                                        <?php elseif($p->status === 'revoked'): ?>
                                            <span class="label bg-red">Revoked</span>
                                        <?php else: ?>
                                            <span class="label bg-red">Rejected</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo e($p->amount ?? '-', false); ?></td>
                                    <td><?php echo e($p->payment_method ?? '-', false); ?></td>
                                    <td><?php echo e($p->payment_date ?? '-', false); ?></td>
                                    <td>
                                        <?php if(!empty($p->granted_start_date) && !empty($p->granted_end_date)): ?>
                                            <?php echo e($p->granted_start_date, false); ?> to <?php echo e($p->granted_end_date, false); ?>

                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo e($p->notes ?? '-', false); ?></td>
                                    <td>
                                        <?php if($p->status === 'approved'): ?>
                                            <a href="<?php echo e(route('superadmin.location.payment.invoice', [$p->id]), false); ?>" target="_blank" class="btn btn-xs btn-info">
                                                <i class="fa fa-print"></i> Print Invoice
                                            </a>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-default" data-bs-dismiss="modal">Close</button>
        </div>
    </div>
</div>
