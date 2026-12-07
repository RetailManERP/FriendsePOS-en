

<?php $__env->startSection('title', $is_renewal ? 'Renew Business Location' : 'Activate Business Location'); ?>

<?php $__env->startSection('content'); ?>
<section class="content-header">
    <h1>
        <?php echo e($is_renewal ? 'Renew Business Location' : 'Activate Business Location', false); ?>

        <small><?php echo e($location->name, false); ?></small>
    </h1>
</section>

<section class="content">
    <?php echo $__env->make('superadmin::layouts.partials.currency', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>

    <div class="box box-success">
        <div class="box-header with-border">
            <h3 class="box-title">
                <i class="fa fa-map-marker margin-r-5"></i>
                <?php echo e($location->name, false); ?> <?php if(!empty($location->location_id)): ?> (<?php echo e($location->location_id, false); ?>) <?php endif; ?>
            </h3>
            <div class="box-tools pull-right">
                <a href="<?php echo e(url('/business-location'), false); ?>" class="btn btn-default btn-sm">
                    <i class="fa fa-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <div class="box-body">
            <div class="row">
                <div class="col-md-8">
                    <h3>
                        Annual Location License
                        (<span class="display_currency" data-currency_symbol="true"><?php echo e($price, false); ?></span>
                        <small>/ 1 Year</small>)
                    </h3>
                    <ul>
                        <li>Location: <strong><?php echo e($location->name, false); ?></strong></li>
                        <li>Duration: <strong>1 Year (Fixed)</strong></li>
                        <li>Includes: <strong>+2 Additional Users</strong> (upon first activation)</li>
                    </ul>

                    <hr>
                    <h4>Choose Payment Method</h4>

                    <ul class="list-group">
                        <?php $__currentLoopData = $gateways; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $k => $v): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <li class="list-group-item">
                                <b><?php echo app('translator')->get('superadmin::lang.pay_via', ['method' => $v]); ?></b>
                                <div class="row" style="margin-top: 10px;">
                                    <?php if($k === 'offline'): ?>
                                        <div class="col-md-12">
                                            <form action="<?php echo e(route('location.pay-offline', [$location->id]), false); ?>" method="POST">
                                                <?php echo csrf_field(); ?>
                                                <button type="submit" class="btn btn-success">
                                                    <i class="fas fa-handshake"></i> <?php echo e($v, false); ?>

                                                </button>
                                            </form>
                                            <p class="help-block"><?php echo app('translator')->get('superadmin::lang.offline_pay_helptext'); ?></p>
                                            <?php if(!empty($offline_payment_details)): ?>
                                                <p class="help-block"><?php echo nl2br(e($offline_payment_details)); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif($k === 'stripe'): ?>
                                        <?php $code = strtolower($system_currency->code); ?>
                                        <div class="col-md-12">
                                            <form action="<?php echo e(route('location.confirm-online', [$location->id]), false); ?>" method="POST">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="gateway" value="stripe">
                                                <script
                                                    src="https://checkout.stripe.com/checkout.js" class="stripe-button"
                                                    data-key="<?php echo e(env('STRIPE_PUB_KEY'), false); ?>"
                                                    data-amount="<?php if(in_array($code, ['bif','clp','djf','gnf','jpy','kmf','krw','mga','pyg','rwf','ugx','vnd','vuv','xaf','xof','xpf'])): ?> <?php echo e($price, false); ?> <?php else: ?> <?php echo e($price * 100, false); ?> <?php endif; ?>"
                                                    data-name="<?php echo e(config('app.name'), false); ?>"
                                                    data-description="Location License: <?php echo e($location->name, false); ?>"
                                                    data-locale="auto"
                                                    data-currency="<?php echo e($code, false); ?>">
                                                </script>
                                            </form>
                                        </div>
                                    <?php elseif($k === 'razorpay'): ?>
                                        <div class="col-md-12">
                                            <form action="<?php echo e(route('location.confirm-online', [$location->id]), false); ?>" method="POST">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="gateway" value="razorpay">
                                                <script
                                                    src="https://checkout.razorpay.com/v1/checkout.js"
                                                    data-key="<?php echo e(env('RAZORPAY_KEY_ID'), false); ?>"
                                                    data-amount="<?php echo e((int) round($price * 100), false); ?>"
                                                    data-buttontext="Pay with Razorpay"
                                                    data-name="<?php echo e(config('app.name'), false); ?>"
                                                    data-description="Location License: <?php echo e($location->name, false); ?>"
                                                    data-theme.color="#3c8dbc">
                                                </script>
                                            </form>
                                        </div>
                                    <?php elseif($k === 'jazzcash'): ?>
                                        <div class="col-md-12">
                                            <form method="POST" action="<?php echo e(route('jazzcash.redirect'), false); ?>">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="location_activation_id" value="<?php echo e($location->id, false); ?>">
                                                <input type="hidden" name="package_id" value="0">
                                                <input type="hidden" name="price" value="<?php echo e($price, false); ?>">
                                                <button class="btn btn-sm text-white" type="submit" style="background: #e3002b; border-color: #e3002b;">
                                                    <i class="fas fa-mobile-alt text-white"></i> <?php echo e($v, false); ?>

                                                </button>
                                            </form>
                                        </div>
                                    <?php elseif($k === 'easypaisa'): ?>
                                        <div class="col-md-12">
                                            <form method="POST" action="<?php echo e(route('easypaisa.redirect'), false); ?>">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="location_activation_id" value="<?php echo e($location->id, false); ?>">
                                                <input type="hidden" name="package_id" value="0">
                                                <input type="hidden" name="price" value="<?php echo e($price, false); ?>">
                                                <button class="btn btn-sm text-white" type="submit" style="background: #00a652; border-color: #00a652;">
                                                    <i class="fas fa-wallet text-white"></i> <?php echo e($v, false); ?>

                                                </button>
                                            </form>
                                        </div>
                                    <?php elseif($k === 'meezan'): ?>
                                        <div class="col-md-12">
                                            <form method="POST" action="<?php echo e(route('meezan.redirect'), false); ?>">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="location_activation_id" value="<?php echo e($location->id, false); ?>">
                                                <input type="hidden" name="package_id" value="0">
                                                <input type="hidden" name="price" value="<?php echo e($price, false); ?>">
                                                <button class="btn btn-sm text-white" type="submit" style="background: #006a4e; border-color: #006a4e;">
                                                    <i class="fas fa-university text-white"></i> <?php echo e($v, false); ?>

                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </li>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path']))->render(); ?>