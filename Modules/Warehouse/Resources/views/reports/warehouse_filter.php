<?php if($warehouses->isEmpty()): ?>
    <div class="col-12"><div class="alert alert-warning"><?php echo app('translator')->get('warehouse::lang.no_accessible_warehouse'); ?></div></div>
<?php endif; ?>
<div class="col-md-3">
    <div class="form-group">
        <label for="warehouse_id"><?php echo app('translator')->get('warehouse::lang.warehouse'); ?></label>
        <select name="warehouse_id" id="warehouse_id" class="form-control select2">
            <option value=""><?php echo app('translator')->get('warehouse::lang.all_warehouses'); ?></option>
            <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $id => $name): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <option value="<?php echo e($id, false); ?>" <?php if(request('warehouse_id') == $id): echo 'selected'; endif; ?>><?php echo e($name, false); ?></option>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </select>
    </div>
</div>
