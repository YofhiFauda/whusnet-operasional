<?php $__env->startSection('title', 'Dashboard'); ?>
<?php $__env->startSection('page_title', 'Dashboard Operasional'); ?>
<?php $__env->startSection('breadcrumb_parent', 'Dashboard'); ?>
<?php $__env->startSection('breadcrumb_parent_url', route('dashboard')); ?>
<?php $__env->startSection('meta_description', 'Ringkasan kondisi pelanggan, keuangan, gangguan internet, pekerjaan lapangan, dan stok gudang'); ?>



<?php $__env->startSection('content'); ?>
<?php
    $currency = fn ($value) => 'Rp ' . number_format((float) $value, 0, ',', '.');
    $pct = fn ($value) => $value === null ? '-' : number_format((float) $value, 1, ',', '.') . '%';
    // Kartu modul Fase 2 (ADHOC-313). Key yang gerbangnya tertutup memang
    // gak ada di array ini (DashboardController::moduleStats()), jadi view
    // cukup cek isset — jangan cek permission lagi di sini.
    $modules = $stats['modules'] ?? [];
    $revenue = $modules['revenue_quality'] ?? ['mrr' => 0, 'arpu' => null, 'churn_rate' => null];
    $packageChanges = $modules['package_changes'] ?? ['upgrade_count' => 0, 'downgrade_count' => 0, 'monthly_delta' => 0];

    $statusLabels = [
        'draft' => 'Draft',
        'perlu_dilengkapi' => 'Perlu Dilengkapi',
        'lengkap' => 'Lengkap',
        'siap_billing' => 'Siap Billing',
    ];

    $pulse = $stats['operational_pulse'] ?? [
        'finance' => ['status' => 'good', 'label' => 'Sehat'],
        'network' => ['status' => 'good', 'label' => 'Normal'],
        'field' => ['status' => 'good', 'label' => 'Lancar'],
        'warehouse' => ['status' => 'good', 'label' => 'Aman'],
        'overall' => ['status' => 'good', 'label' => 'Semua Aman'],
    ];
    $pulseVariant = fn (string $status) => match ($status) {
        'good' => 'success',
        'warning' => 'warning',
        'danger' => 'error',
        default => 'neutral',
    };

    $activeTicketsCount = ($stats['ticket_bucket_masuk'] ?? 0) + ($stats['ticket_bucket_diproses'] ?? 0);
    $overdueFieldCount = ($stats['fop_overdue_psb_count'] ?? 0) + ($stats['fop_overdue_survey_count'] ?? 0);
    $cashInField = ($stats['cash_at_office_amount'] ?? 0) + ($stats['cash_with_collector_amount'] ?? 0);
    $pendingVerifications = ($modules['registration_verification_pending'] ?? 0)
        + ($modules['business_verification_pending'] ?? 0)
        + ($modules['creq_billing_verification_pending'] ?? 0);

    $tabs = [
        'all' => 'Semua',
        'insight' => 'Rapor Cabang',
        'finance' => 'Keuangan',
        'ops' => 'Pemasangan & Gangguan',
        'crm_warehouse' => 'Pelanggan & Gudang',
    ];

    // Tabel ringkas: header lebih gelap dari panel di dua mode (Design.md §18.4).
    $thClass = 'px-5 py-2 text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted';
    $theadClass = 'bg-slate-100/70 dark:bg-slate-900/50';
?>

<div x-data="{ activeTab: 'all' }" class="space-y-6">

    
 <header class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
 <div class="flex flex-col gap-1">
 <h1 class="text-[22px] font-bold text-text-main leading-tight">Dashboard Operasional</h1>
 <p class="text-[13px] text-text-muted">
                Ringkasan cepat: bagian mana yang aman dan mana yang perlu segera ditindak
                &middot; <span class="font-mono"><?php echo e($filters['period_label']); ?></span>
 </p>
 </div>

        
 <div class="flex flex-col gap-2 lg:items-end">
 <div class="flex items-center gap-2">
 <span class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Kondisi Usaha Saat Ini</span>
                <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $pulseVariant($pulse['overall']['status'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pulseVariant($pulse['overall']['status']))]); ?><?php echo e($pulse['overall']['label']); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 </div>
 <div class="flex flex-wrap gap-1.5 lg:justify-end">
                <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $pulseVariant($pulse['finance']['status'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pulseVariant($pulse['finance']['status']))]); ?>Keuangan: <?php echo e($pulse['finance']['label']); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $pulseVariant($pulse['network']['status'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pulseVariant($pulse['network']['status']))]); ?>Jaringan: <?php echo e($pulse['network']['label']); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $pulseVariant($pulse['field']['status'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pulseVariant($pulse['field']['status']))]); ?>Lapangan: <?php echo e($pulse['field']['label']); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $pulseVariant($pulse['warehouse']['status'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pulseVariant($pulse['warehouse']['status']))]); ?>Gudang: <?php echo e($pulse['warehouse']['label']); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 </div>
 </div>
 </header>

    
 <div class="space-y-3">
 <form method="GET" action="<?php echo e(route('dashboard')); ?>" class="flex flex-wrap items-center gap-2.5">
 <label for="pop_id" class="sr-only">Cabang</label>
            <?php if (isset($component)) { $__componentOriginal231e2c645bf8af0c5c05a5dc5a94c862 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal231e2c645bf8af0c5c05a5dc5a94c862 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.select','data' => ['name' => 'pop_id','id' => 'pop_id','class' => 'w-full sm:w-64']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.select'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'pop_id','id' => 'pop_id','class' => 'w-full sm:w-64']); ?>
 <option value="">Semua cabang yang bisa Anda lihat</option>
 <?php $__currentLoopData = $pops; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pop): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
 <option value="<?php echo e($pop->id); ?>" <?php if((string) $filters['pop_id'] === (string) $pop->id): echo 'selected'; endif; ?>><?php echo e($pop->name); ?></option>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal231e2c645bf8af0c5c05a5dc5a94c862)): ?>
<?php $attributes = $__attributesOriginal231e2c645bf8af0c5c05a5dc5a94c862; ?>
<?php unset($__attributesOriginal231e2c645bf8af0c5c05a5dc5a94c862); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal231e2c645bf8af0c5c05a5dc5a94c862)): ?>
<?php $component = $__componentOriginal231e2c645bf8af0c5c05a5dc5a94c862; ?>
<?php unset($__componentOriginal231e2c645bf8af0c5c05a5dc5a94c862); ?>
<?php endif; ?>

 <div class="flex items-center gap-2">
 <label for="period_from" class="sr-only">Dari bulan</label>
                <?php if (isset($component)) { $__componentOriginal65bd7e7dbd93cec773ad6501ce127e46 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.input','data' => ['type' => 'month','name' => 'period_from','id' => 'period_from','value' => ''.e($filters['period_from']).'','class' => 'w-40']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.input'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'month','name' => 'period_from','id' => 'period_from','value' => ''.e($filters['period_from']).'','class' => 'w-40']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46)): ?>
<?php $attributes = $__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46; ?>
<?php unset($__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal65bd7e7dbd93cec773ad6501ce127e46)): ?>
<?php $component = $__componentOriginal65bd7e7dbd93cec773ad6501ce127e46; ?>
<?php unset($__componentOriginal65bd7e7dbd93cec773ad6501ce127e46); ?>
<?php endif; ?>
 <span class="text-xs text-text-muted">s/d</span>
 <label for="period_to" class="sr-only">Sampai bulan</label>
                <?php if (isset($component)) { $__componentOriginal65bd7e7dbd93cec773ad6501ce127e46 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.input','data' => ['type' => 'month','name' => 'period_to','id' => 'period_to','value' => ''.e($filters['period_to']).'','class' => 'w-40']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.input'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'month','name' => 'period_to','id' => 'period_to','value' => ''.e($filters['period_to']).'','class' => 'w-40']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46)): ?>
<?php $attributes = $__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46; ?>
<?php unset($__attributesOriginal65bd7e7dbd93cec773ad6501ce127e46); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal65bd7e7dbd93cec773ad6501ce127e46)): ?>
<?php $component = $__componentOriginal65bd7e7dbd93cec773ad6501ce127e46; ?>
<?php unset($__componentOriginal65bd7e7dbd93cec773ad6501ce127e46); ?>
<?php endif; ?>
 </div>

 <div class="flex items-center gap-2">
                <?php if (isset($component)) { $__componentOriginala8bb031a483a05f647cb99ed3a469847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala8bb031a483a05f647cb99ed3a469847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.button','data' => ['type' => 'submit','variant' => 'primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.button'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['type' => 'submit','variant' => 'primary']); ?>Tampilkan <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala8bb031a483a05f647cb99ed3a469847)): ?>
<?php $attributes = $__attributesOriginala8bb031a483a05f647cb99ed3a469847; ?>
<?php unset($__attributesOriginala8bb031a483a05f647cb99ed3a469847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala8bb031a483a05f647cb99ed3a469847)): ?>
<?php $component = $__componentOriginala8bb031a483a05f647cb99ed3a469847; ?>
<?php unset($__componentOriginala8bb031a483a05f647cb99ed3a469847); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginala8bb031a483a05f647cb99ed3a469847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala8bb031a483a05f647cb99ed3a469847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.button','data' => ['variant' => 'secondary','href' => ''.e(route('dashboard')).'']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.button'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => 'secondary','href' => ''.e(route('dashboard')).'']); ?>Reset <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala8bb031a483a05f647cb99ed3a469847)): ?>
<?php $attributes = $__attributesOriginala8bb031a483a05f647cb99ed3a469847; ?>
<?php unset($__attributesOriginala8bb031a483a05f647cb99ed3a469847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala8bb031a483a05f647cb99ed3a469847)): ?>
<?php $component = $__componentOriginala8bb031a483a05f647cb99ed3a469847; ?>
<?php unset($__componentOriginala8bb031a483a05f647cb99ed3a469847); ?>
<?php endif; ?>
 </div>
 </form>

 <nav class="flex gap-1 overflow-x-auto border-b border-border" aria-label="Bagian dashboard">
 <?php $__currentLoopData = $tabs; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
 <button type="button" @click="activeTab = '<?php echo e($key); ?>'"
 :class="activeTab === '<?php echo e($key); ?>' ? 'border-primary text-primary font-semibold' : 'border-transparent text-text-secondary hover:text-text-main'"
 :aria-current="activeTab === '<?php echo e($key); ?>' ? 'page' : null"
 class="shrink-0 -mb-px border-b-2 px-3 py-2 text-[13px] transition-colors cursor-pointer">
 <?php echo e($label); ?>

 </button>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 </nav>
 </div>

    
 <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4">
        <?php if (isset($component)) { $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.metric','data' => ['label' => 'Pelanggan Aktif','value' => number_format($stats['active_customers'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.metric'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pelanggan Aktif','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['active_customers']))]); ?>
 <?php $__env->slot('footer', null, []); ?> 
 <span>Terdaftar <span class="font-mono text-text-secondary"><?php echo e(number_format($stats['total_customers'])); ?></span></span>
 <span class="font-mono font-semibold <?php echo e($stats['net_customer_growth'] >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'); ?>">
 <?php echo e($stats['net_customer_growth'] >= 0 ? '+' : ''); ?><?php echo e(number_format($stats['net_customer_growth'])); ?> bersih
 </span>
 <?php $__env->endSlot(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $attributes = $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $component = $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.metric','data' => ['label' => 'Uang Masuk','value' => $currency($stats['total_payments_amount']),'valueTone' => 'good']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.metric'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Uang Masuk','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['total_payments_amount'])),'valueTone' => 'good']); ?>
 <?php $__env->slot('footer', null, []); ?> 
 <span>Ditagih <span class="font-mono text-text-secondary"><?php echo e($currency($stats['total_invoices_amount'])); ?></span></span>
 <span class="font-mono font-semibold text-text-main"><?php echo e($stats['collection_rate'] !== null ? $stats['collection_rate'].'% terbayar' : '-'); ?></span>
 <?php $__env->endSlot(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $attributes = $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $component = $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.metric','data' => ['label' => 'Tagihan Belum Dibayar','value' => $currency($stats['total_unpaid_amount']),'accent' => $stats['due_invoices_count'] > 0 ? 'error' : null,'valueTone' => $stats['due_invoices_count'] > 0 ? 'danger' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.metric'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Tagihan Belum Dibayar','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['total_unpaid_amount'])),'accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($stats['due_invoices_count'] > 0 ? 'error' : null),'valueTone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($stats['due_invoices_count'] > 0 ? 'danger' : 'default')]); ?>
 <?php $__env->slot('footer', null, []); ?> 
 <span><span class="font-mono"><?php echo e(number_format($stats['due_invoices_count'])); ?></span> tagihan</span>
 <span>bulan-bulan lalu</span>
 <?php $__env->endSlot(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $attributes = $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $component = $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.metric','data' => ['label' => 'Uang Tunai Belum Disetor','value' => $currency($cashInField),'accent' => $cashInField > 0 ? 'warning' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.metric'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Uang Tunai Belum Disetor','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($cashInField)),'accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($cashInField > 0 ? 'warning' : null)]); ?>
 <?php $__env->slot('footer', null, []); ?> 
 <span>Kasir <span class="font-mono text-text-secondary"><?php echo e($currency($stats['cash_at_office_amount'] ?? 0)); ?></span></span>
 <span>Kolektor <span class="font-mono text-text-secondary"><?php echo e($currency($stats['cash_with_collector_amount'] ?? 0)); ?></span></span>
 <?php $__env->endSlot(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $attributes = $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $component = $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.metric','data' => ['label' => 'Tiket Gangguan Belum Selesai','value' => number_format($activeTicketsCount),'accent' => ($stats['ticket_sla_breach_count'] ?? 0) > 0 ? 'error' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.metric'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Tiket Gangguan Belum Selesai','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($activeTicketsCount)),'accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($stats['ticket_sla_breach_count'] ?? 0) > 0 ? 'error' : null)]); ?>
 <?php $__env->slot('footer', null, []); ?> 
 <span>Tepat waktu <span class="font-mono text-text-secondary"><?php echo e($stats['ticket_sla_compliance_rate'] ?? 100); ?>%</span></span>
 <span class="font-mono <?php echo e(($stats['ticket_sla_breach_count'] ?? 0) > 0 ? 'font-semibold text-rose-700 dark:text-rose-300' : ''); ?>"><?php echo e(number_format($stats['ticket_sla_breach_count'] ?? 0)); ?> terlambat</span>
 <?php $__env->endSlot(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $attributes = $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $component = $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.metric','data' => ['label' => 'Pasang Baru Selesai','value' => number_format($stats['fop_psb_completed_count'] ?? 0),'accent' => $overdueFieldCount > 0 ? 'warning' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.metric'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pasang Baru Selesai','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['fop_psb_completed_count'] ?? 0)),'accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($overdueFieldCount > 0 ? 'warning' : null)]); ?>
 <?php $__env->slot('footer', null, []); ?> 
 <span>Rata-rata <span class="font-mono text-text-secondary"><?php echo e(is_null($stats['fop_psb_avg_lead_time_days'] ?? null) ? '-' : $stats['fop_psb_avg_lead_time_days'].' hari'); ?></span></span>
 <span class="font-mono <?php echo e($overdueFieldCount > 0 ? 'font-semibold text-amber-700 dark:text-amber-300' : ''); ?>"><?php echo e(number_format($overdueFieldCount)); ?> terlambat</span>
 <?php $__env->endSlot(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $attributes = $__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__attributesOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd)): ?>
<?php $component = $__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd; ?>
<?php unset($__componentOriginalfe7af4a9440ac9a602e7492c1e1a9ffd); ?>
<?php endif; ?>
 </div>

    
 <?php if(isset($stats['branch_insight'])): ?>
 <?php echo $__env->make('dashboard.partials.branch-insight', ['insight' => $stats['branch_insight']], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
 <?php endif; ?>

    
 <div x-show="activeTab === 'all' || activeTab === 'finance'" x-transition class="grid grid-cols-1 xl:grid-cols-3 gap-6">

 <div class="xl:col-span-2 space-y-6">
            <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Tagihan vs Uang Masuk per Bulan','subtitle' => 'Total tagihan yang dikirim ke pelanggan dibanding uang yang benar-benar diterima, 6 bulan terakhir.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Tagihan vs Uang Masuk per Bulan','subtitle' => 'Total tagihan yang dikirim ke pelanggan dibanding uang yang benar-benar diterima, 6 bulan terakhir.']); ?>
 <?php $__env->slot('actions', null, []); ?> 
 <span class="flex items-center gap-1.5 text-xs text-text-secondary"><span class="w-2.5 h-2.5 rounded-sm bg-primary"></span>Total Tagihan</span>
 <span class="flex items-center gap-1.5 text-xs text-text-secondary"><span class="w-2.5 h-2.5 rounded-sm bg-success"></span>Uang Masuk</span>
 <?php $__env->endSlot(); ?>
 <div class="h-68 relative">
 <canvas id="chart-financial-trend"></canvas>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 </div>

 <div class="space-y-6">
            
            <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Perlu Segera Ditindak']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Perlu Segera Ditindak']); ?>
 <div class="divide-y divide-border">
 <?php if($canViewCash): ?>
 <div class="py-3 first:pt-0 last:pb-0">
 <div class="flex items-center justify-between gap-2 mb-2">
 <span class="text-[13px] font-semibold text-text-main">Setoran Kas Perlu Dicek</span>
 <span class="font-mono text-xs font-semibold text-primary"><?php echo e($pendingCashDeposits->count()); ?> menunggu</span>
 </div>
 <div class="divide-y divide-border">
 <?php $__empty_1 = true; $__currentLoopData = $pendingCashDeposits; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $deposit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
 <a href="<?php echo e(route('cash-deposits.index')); ?>" class="flex items-center justify-between gap-3 py-2 text-xs hover:text-primary">
 <span class="min-w-0">
 <span class="block font-semibold text-text-main truncate"><?php echo e($deposit->pop?->name ?? 'Cabang'); ?></span>
 <span class="block text-text-muted"><?php echo e($deposit->depositor?->name ?? '-'); ?> &middot; <span class="font-mono"><?php echo e($deposit->submitted_at?->format('d/m H:i')); ?></span></span>
 </span>
 <span class="font-mono font-semibold text-text-main shrink-0"><?php echo e($currency($deposit->declared_amount)); ?></span>
 </a>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <p class="text-xs text-text-muted py-1">Semua setoran kas sudah terverifikasi.</p>
 <?php endif; ?>
 </div>
 </div>
 <?php endif; ?>

 <?php if($canViewTickets && ($stats['ticket_sla_breach_count'] ?? 0) > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'error','title' => $stats['ticket_sla_breach_count'].' Tiket Gangguan Terlambat Ditangani','href' => auth()->user()->hasPermission('noc_worksheet.view') ? route('noc.worksheet') : null,'linkLabel' => 'Tiket']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'error','title' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($stats['ticket_sla_breach_count'].' Tiket Gangguan Terlambat Ditangani'),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(auth()->user()->hasPermission('noc_worksheet.view') ? route('noc.worksheet') : null),'linkLabel' => 'Tiket']); ?>
                            Segera tindak lanjuti sebelum pelanggan komplain.
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(($modules['isolation']['failed'] ?? 0) > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'error','title' => number_format($modules['isolation']['failed']).' Isolir / Buka Isolir Gagal','href' => route('customers.isolir-queue.index'),'linkLabel' => 'Antrean']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'error','title' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['isolation']['failed']).' Isolir / Buka Isolir Gagal'),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('customers.isolir-queue.index')),'linkLabel' => 'Antrean']); ?>
                            Pelanggan nunggak masih jalan, atau sudah bayar tapi masih terputus.
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(($modules['modem_reconciliation']['anomaly'] ?? 0) > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'error','title' => number_format($modules['modem_reconciliation']['anomaly']).' Modem Terjual Tidak Tertagih','href' => route('reports.modem-sale-reconciliation.index'),'linkLabel' => 'Cek']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'error','title' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['modem_reconciliation']['anomaly']).' Modem Terjual Tidak Tertagih'),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('reports.modem-sale-reconciliation.index')),'linkLabel' => 'Cek']); ?>
                            Modem sudah keluar gudang tapi tagihannya tidak akan terbit sendiri.
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if($canViewWarehouse && ($stats['low_stock_count'] ?? 0) > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'warning','title' => $stats['low_stock_count'].' Barang Hampir Habis','href' => route('warehouse.index'),'linkLabel' => 'Gudang']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'warning','title' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($stats['low_stock_count'].' Barang Hampir Habis'),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('warehouse.index')),'linkLabel' => 'Gudang']); ?>
                            Segera kirim barang, atau minta kiriman dari cabang lain.
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(($modules['retrieval_reviews_pending'] ?? 0) > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'warning','title' => number_format($modules['retrieval_reviews_pending']).' Gagal Ambil Alat Perlu Diputuskan','href' => route('device-retrieval-reviews.index'),'linkLabel' => 'Review']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'warning','title' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['retrieval_reviews_pending']).' Gagal Ambil Alat Perlu Diputuskan'),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('device-retrieval-reviews.index')),'linkLabel' => 'Review']); ?>
                            Ulangi pengambilan atau bebaskan alatnya.
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if($canViewFopDelivery && $overdueFieldCount > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'warning','title' => 'Pekerjaan Lapangan Terlambat','href' => route('fop.dashboard'),'linkLabel' => 'Jadwal']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'warning','title' => 'Pekerjaan Lapangan Terlambat','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('fop.dashboard')),'linkLabel' => 'Jadwal']); ?>
 <?php echo e(number_format($stats['fop_overdue_survey_count'] ?? 0)); ?> survei lewat 1 hari &middot; <?php echo e(number_format($stats['fop_overdue_psb_count'] ?? 0)); ?> pasang baru lewat 3 hari
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if($pendingVerifications > 0): ?>
                        <?php if (isset($component)) { $__componentOriginala273d7a5b1633d7feca1a1963f9bc944 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.action-item','data' => ['tone' => 'neutral','title' => number_format($pendingVerifications).' Menunggu Verifikasi']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.action-item'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['tone' => 'neutral','title' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($pendingVerifications).' Menunggu Verifikasi')]); ?>
 <?php echo e(number_format($modules['registration_verification_pending'] ?? 0)); ?> pendaftaran &middot;
 <?php echo e(number_format($modules['business_verification_pending'] ?? 0)); ?> pelanggan bisnis &middot;
 <?php echo e(number_format($modules['creq_billing_verification_pending'] ?? 0)); ?> tagihan pekerjaan tambahan
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $attributes = $__attributesOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__attributesOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
<?php if (isset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944)): ?>
<?php $component = $__componentOriginala273d7a5b1633d7feca1a1963f9bc944; ?>
<?php unset($__componentOriginala273d7a5b1633d7feca1a1963f9bc944); ?>
<?php endif; ?>
 <?php endif; ?>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>

 <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('sales_omset_dashboard.view')): ?>
                <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Pendapatan per Sumber Pelanggan','href' => route('business-development.sales-omset.index')]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pendapatan per Sumber Pelanggan','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('business-development.sales-omset.index'))]); ?>
 <?php
                        $omsetRows = [
                            ['label' => 'Tim Sales', 'amount' => $stats['omset_sales_amount'] ?? 0, 'sub' => number_format($stats['omset_sales_count'] ?? 0).' pelanggan aktif'],
                            ['label' => 'Dari Teknisi', 'amount' => $stats['omset_teknisi_amount'] ?? 0, 'sub' => number_format($stats['omset_teknisi_count'] ?? 0).' pelanggan aktif'],
                            ['label' => 'Pelanggan Bisnis', 'amount' => $stats['omset_bisnis_amount'] ?? 0, 'sub' => number_format($stats['omset_bisnis_count'] ?? 0).' pelanggan perusahaan/usaha'],
                        ];
                    ?>
 <div class="space-y-4">
 <?php $__currentLoopData = $omsetRows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
 <div>
 <div class="flex justify-between gap-2 text-[13px] mb-1.5">
 <span class="text-text-secondary"><?php echo e($row['label']); ?></span>
 <span class="font-mono font-semibold tabular-nums text-text-main"><?php echo e($currency($row['amount'])); ?></span>
 </div>
                                
 <div class="h-1.5 rounded-full bg-surface-muted overflow-hidden">
 <div class="h-full bg-primary rounded-full" style="width: <?php echo e(min(100, max(2, ($row['amount'] / max(1, $stats['total_invoices_amount'])) * 100))); ?>%"></div>
 </div>
 <p class="text-[11px] text-text-muted mt-1"><?php echo e($row['sub']); ?></p>
 </div>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 <?php endif; ?>
 </div>
 </div>

    
 <div x-show="activeTab === 'all' || activeTab === 'finance'" x-transition class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Cara Pelanggan Membayar','subtitle' => 'Uang masuk menurut cara bayar, periode '.e($filters['period_label']).'.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Cara Pelanggan Membayar','subtitle' => 'Uang masuk menurut cara bayar, periode '.e($filters['period_label']).'.']); ?>
 <div class="h-52 relative flex items-center justify-center">
 <canvas id="chart-payment-channels"></canvas>
 </div>
 <dl class="mt-4 pt-2 border-t border-border divide-y divide-border text-[13px]">
 <?php $__currentLoopData = $stats['payment_channels'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $chan): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $chan['label'],'value' => $currency($chan['amount'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($chan['label']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($chan['amount']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 </dl>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Lama Tagihan Belum Dibayar','subtitle' => 'Makin lama telat dibayar, makin sulit ditagih. Kejar yang paling lama dulu.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Lama Tagihan Belum Dibayar','subtitle' => 'Makin lama telat dibayar, makin sulit ditagih. Kejar yang paling lama dulu.']); ?>
 <?php $__env->slot('actions', null, []); ?> 
                <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $stats['due_invoices_count'] > 0 ? 'error' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($stats['due_invoices_count'] > 0 ? 'error' : 'neutral')]); ?><?php echo e(number_format($stats['due_invoices_count'])); ?> belum lunas <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 <?php $__env->endSlot(); ?>
 <div class="h-52 relative">
 <canvas id="chart-aging-receivables"></canvas>
 </div>
 <dl class="mt-4 pt-2 border-t border-border divide-y divide-border text-[13px]">
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Belum jatuh tempo','value' => $currency($stats['aging_receivables']['lancar']['amount'] ?? 0),'tone' => 'good']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Belum jatuh tempo','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['aging_receivables']['lancar']['amount'] ?? 0)),'tone' => 'good']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Telat 1–30 hari','value' => $currency($stats['aging_receivables']['days_1_30']['amount'] ?? 0),'tone' => 'warning']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Telat 1–30 hari','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['aging_receivables']['days_1_30']['amount'] ?? 0)),'tone' => 'warning']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Telat 31–60 hari','value' => $currency($stats['aging_receivables']['days_31_60']['amount'] ?? 0),'tone' => 'warning']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Telat 31–60 hari','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['aging_receivables']['days_31_60']['amount'] ?? 0)),'tone' => 'warning']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Telat >60 hari (macet)','value' => $currency($stats['aging_receivables']['days_over_60']['amount'] ?? 0),'tone' => 'danger']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Telat >60 hari (macet)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['aging_receivables']['days_over_60']['amount'] ?? 0)),'tone' => 'danger']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 </dl>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 </div>

    
 <?php if($canViewCash): ?>
        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['xShow' => 'activeTab === \'all\' || activeTab === \'finance\'','xTransition' => true,'title' => 'Posisi Uang Tunai Saat Ini','subtitle' => 'Uang tunai dari pelanggan yang masih dipegang kasir cabang atau kolektor, belum masuk ke bank/pemilik.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['x-show' => 'activeTab === \'all\' || activeTab === \'finance\'','x-transition' => true,'title' => 'Posisi Uang Tunai Saat Ini','subtitle' => 'Uang tunai dari pelanggan yang masih dipegang kasir cabang atau kolektor, belum masuk ke bank/pemilik.']); ?>
 <?php $__env->slot('actions', null, []); ?> 
 <?php if(($stats['cash_deposit_open_difference_count'] ?? 0) > 0): ?>
                    <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => 'error']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => 'error']); ?><?php echo e($stats['cash_deposit_open_difference_count']); ?> setoran kasir tidak cocok <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php if(($stats['collector_shortfall_count'] ?? 0) > 0): ?>
                    <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => 'error']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => 'error']); ?><?php echo e($stats['collector_shortfall_count']); ?> kurang setor kolektor <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php $__env->endSlot(); ?>
            <?php if (isset($component)) { $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat-strip','data' => ['class' => '-mb-5 border-b-0']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat-strip'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['class' => '-mb-5 border-b-0']); ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Di Kasir Cabang','value' => $currency($stats['cash_at_office_amount']),'sub' => 'Belum disetor ke bank/pemilik']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Di Kasir Cabang','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['cash_at_office_amount'])),'sub' => 'Belum disetor ke bank/pemilik']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Di Tangan Kolektor','value' => $currency($stats['cash_with_collector_amount']),'sub' => 'Hasil penagihan belum disetor']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Di Tangan Kolektor','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['cash_with_collector_amount'])),'sub' => 'Hasil penagihan belum disetor']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Setoran Belum Dicek','value' => $currency($stats['cash_deposit_pending_amount']),'tone' => 'primary','sub' => number_format($stats['cash_deposit_pending_count']).' setoran menunggu dicek']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Setoran Belum Dicek','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['cash_deposit_pending_amount'])),'tone' => 'primary','sub' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['cash_deposit_pending_count']).' setoran menunggu dicek')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Kurang Setor Kolektor','value' => $currency($stats['collector_shortfall_amount'] ?? 0),'tone' => ($stats['collector_shortfall_count'] ?? 0) > 0 ? 'danger' : 'default','sub' => number_format($stats['collector_shortfall_count'] ?? 0).' kolektor setorannya kurang']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Kurang Setor Kolektor','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($stats['collector_shortfall_amount'] ?? 0)),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($stats['collector_shortfall_count'] ?? 0) > 0 ? 'danger' : 'default'),'sub' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['collector_shortfall_count'] ?? 0).' kolektor setorannya kurang')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $attributes = $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $component = $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 <?php endif; ?>

    
    
 <div x-show="activeTab === 'all' || activeTab === 'finance'" x-transition class="columns-1 md:columns-2 xl:columns-3 gap-6 *:mb-6 *:break-inside-avoid">
        <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Pendapatan Bulanan Tetap','subtitle' => 'Dari tagihan bulanan pelanggan aktif saat ini.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pendapatan Bulanan Tetap','subtitle' => 'Dari tagihan bulanan pelanggan aktif saat ini.']); ?>
            <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Pendapatan bulanan (MRR)','value' => $currency($revenue['mrr'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pendapatan bulanan (MRR)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($revenue['mrr']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
            <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Rata-rata per pelanggan (ARPU)','value' => $revenue['arpu'] === null ? '-' : $currency($revenue['arpu'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Rata-rata per pelanggan (ARPU)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($revenue['arpu'] === null ? '-' : $currency($revenue['arpu']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
            <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Pelanggan putus (churn)','value' => $pct($revenue['churn_rate']),'tone' => ($revenue['churn_rate'] ?? 0) >= 5 ? 'danger' : (($revenue['churn_rate'] ?? 0) >= 2 ? 'warning' : 'default')]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pelanggan putus (churn)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pct($revenue['churn_rate'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($revenue['churn_rate'] ?? 0) >= 5 ? 'danger' : (($revenue['churn_rate'] ?? 0) >= 2 ? 'warning' : 'default'))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Ganti Paket','subtitle' => 'Periode '.e($filters['period_label']).'.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Ganti Paket','subtitle' => 'Periode '.e($filters['period_label']).'.']); ?>
            <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Naik paket','value' => number_format($packageChanges['upgrade_count']),'tone' => 'good']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Naik paket','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($packageChanges['upgrade_count'])),'tone' => 'good']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
            <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Turun paket','value' => number_format($packageChanges['downgrade_count']),'tone' => $packageChanges['downgrade_count'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Turun paket','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($packageChanges['downgrade_count'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($packageChanges['downgrade_count'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
            <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Selisih tagihan bulanan','value' => ($packageChanges['monthly_delta'] < 0 ? '- ' : '+ ') . $currency(abs($packageChanges['monthly_delta'])),'tone' => $packageChanges['monthly_delta'] < 0 ? 'danger' : 'good']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Selisih tagihan bulanan','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($packageChanges['monthly_delta'] < 0 ? '- ' : '+ ') . $currency(abs($packageChanges['monthly_delta']))),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($packageChanges['monthly_delta'] < 0 ? 'danger' : 'good')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Pelanggan Baru per Agen','subtitle' => '5 agen teratas, periode '.e($filters['period_label']).'.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pelanggan Baru per Agen','subtitle' => '5 agen teratas, periode '.e($filters['period_label']).'.']); ?>
 <?php $__empty_1 = true; $__currentLoopData = $modules['top_agents'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $agent): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $agent['name'],'value' => number_format($agent['total'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($agent['name']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($agent['total']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <p class="py-2 text-text-muted">Belum ada pelanggan baru di periode ini.</p>
 <?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>

 <?php if(isset($modules['collector_performance'])): ?>
 <?php $collector = $modules['collector_performance']; ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Hasil Kunjungan Kolektor','subtitle' => 'Periode '.e($filters['period_label']).'.','href' => route('reports.collector-monthly.index'),'linkLabel' => 'Laporan','accent' => $collector['broken_promises'] > 0 ? 'error' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Hasil Kunjungan Kolektor','subtitle' => 'Periode '.e($filters['period_label']).'.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('reports.collector-monthly.index')),'linkLabel' => 'Laporan','accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($collector['broken_promises'] > 0 ? 'error' : null)]); ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Total kunjungan','value' => number_format($collector['total'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Total kunjungan','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($collector['total']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php $__currentLoopData = \App\Enums\VisitResult::cases(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $result): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $result->label(),'value' => number_format($collector['by_result'][$result->value] ?? 0)]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($result->label()),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($collector['by_result'][$result->value] ?? 0))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Kunjungan yang berujung bayar','value' => $pct($collector['conversion_rate'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Kunjungan yang berujung bayar','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pct($collector['conversion_rate']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Janji bayar sudah lewat','value' => number_format($collector['broken_promises']),'tone' => $collector['broken_promises'] > 0 ? 'danger' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Janji bayar sudah lewat','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($collector['broken_promises'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($collector['broken_promises'] > 0 ? 'danger' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['billing_waivers'])): ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Bulan yang Tidak Ditagih','subtitle' => 'Jumlah bulan dibebaskan, periode '.e($filters['period_label']).'.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Bulan yang Tidak Ditagih','subtitle' => 'Jumlah bulan dibebaskan, periode '.e($filters['period_label']).'.']); ?>
 <?php $__currentLoopData = \App\Enums\BillingWaiverSource::cases(); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $source): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $source->label(),'value' => number_format($modules['billing_waivers'][$source->value] ?? 0) . ' bulan']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($source->label()),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['billing_waivers'][$source->value] ?? 0) . ' bulan')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['modem_reconciliation'])): ?>
 <?php $modem = $modules['modem_reconciliation']; ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Modem Terjual Belum Ditagih','href' => route('reports.modem-sale-reconciliation.index'),'accent' => $modem['anomaly'] > 0 ? 'error' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Modem Terjual Belum Ditagih','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('reports.modem-sale-reconciliation.index')),'accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modem['anomaly'] > 0 ? 'error' : null)]); ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Menunggu proses tagihan','value' => number_format($modem['waiting'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Menunggu proses tagihan','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modem['waiting']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Bermasalah (perlu dicek)','value' => number_format($modem['anomaly']),'tone' => $modem['anomaly'] > 0 ? 'danger' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Bermasalah (perlu dicek)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modem['anomaly'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modem['anomaly'] > 0 ? 'danger' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Nilai belum ditagih','value' => $currency($modem['unbilled_amount']),'tone' => $modem['unbilled_amount'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Nilai belum ditagih','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($currency($modem['unbilled_amount'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modem['unbilled_amount'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>
 </div>

    
 <div x-show="activeTab === 'all' || activeTab === 'ops'" x-transition class="grid grid-cols-1 xl:grid-cols-2 gap-6">

        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Perjalanan Calon Pelanggan Sampai Aktif','subtitle' => 'Tiap tahap dari daftar, survei lokasi, pemasangan, sampai internet aktif dan siap ditagih.','href' => $canViewFopDelivery ? route('fop.dashboard') : null,'linkLabel' => 'Dashboard FOP']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Perjalanan Calon Pelanggan Sampai Aktif','subtitle' => 'Tiap tahap dari daftar, survei lokasi, pemasangan, sampai internet aktif dan siap ditagih.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($canViewFopDelivery ? route('fop.dashboard') : null),'linkLabel' => 'Dashboard FOP']); ?>
            <?php if (isset($component)) { $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat-strip','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat-strip'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => '1. Menunggu Survei','value' => number_format($stats['funnel_waiting_survey'] ?? 0),'sub' => ($stats['fop_overdue_survey_count'] ?? 0) > 0 ? $stats['fop_overdue_survey_count'].' terlambat' : 'Dijadwalkan FOP']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => '1. Menunggu Survei','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['funnel_waiting_survey'] ?? 0)),'sub' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($stats['fop_overdue_survey_count'] ?? 0) > 0 ? $stats['fop_overdue_survey_count'].' terlambat' : 'Dijadwalkan FOP')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => '2. Menunggu Persetujuan','value' => number_format($stats['funnel_waiting_acc'] ?? 0),'sub' => 'Dicek sales/admin']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => '2. Menunggu Persetujuan','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['funnel_waiting_acc'] ?? 0)),'sub' => 'Dicek sales/admin']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => '3. Menunggu Dipasang','value' => number_format($stats['funnel_waiting_installation'] ?? 0),'tone' => 'primary','sub' => ($stats['fop_overdue_psb_count'] ?? 0) > 0 ? $stats['fop_overdue_psb_count'].' terlambat' : 'Antre pasang']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => '3. Menunggu Dipasang','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['funnel_waiting_installation'] ?? 0)),'tone' => 'primary','sub' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($stats['fop_overdue_psb_count'] ?? 0) > 0 ? $stats['fop_overdue_psb_count'].' terlambat' : 'Antre pasang')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => '4. Pengecekan Akhir','value' => number_format($stats['funnel_verification_admin'] ?? 0),'sub' => 'Sebentar lagi aktif']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => '4. Pengecekan Akhir','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['funnel_verification_admin'] ?? 0)),'sub' => 'Sebentar lagi aktif']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $attributes = $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $component = $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
            <?php if (isset($component)) { $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat-strip','data' => ['cols' => '3','class' => 'border-t-0']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat-strip'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['cols' => '3','class' => 'border-t-0']); ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Survei Selesai','value' => number_format($stats['fop_survey_completed_count'] ?? 0),'sub' => 'Di periode terpilih']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Survei Selesai','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['fop_survey_completed_count'] ?? 0)),'sub' => 'Di periode terpilih']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Pasang Baru Selesai','value' => number_format($stats['fop_psb_completed_count'] ?? 0),'tone' => 'good','sub' => 'Sudah online']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pasang Baru Selesai','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['fop_psb_completed_count'] ?? 0)),'tone' => 'good','sub' => 'Sudah online']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Rata-rata Lama Pasang','value' => is_null($stats['fop_psb_avg_lead_time_days'] ?? null) ? '-' : $stats['fop_psb_avg_lead_time_days'].' hari','sub' => 'Target maks. 3 hari']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Rata-rata Lama Pasang','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(is_null($stats['fop_psb_avg_lead_time_days'] ?? null) ? '-' : $stats['fop_psb_avg_lead_time_days'].' hari'),'sub' => 'Target maks. 3 hari']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $attributes = $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $component = $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
 <div class="pt-4 flex flex-wrap items-center justify-between gap-2 text-xs text-text-muted">
 <span>Pendaftaran batal/ditolak <span class="font-mono font-semibold text-text-main"><?php echo e(number_format($stats['rejected_customers'] ?? 0)); ?></span></span>
 <span>Diputus sementara (isolir) <span class="font-mono font-semibold text-violet-700 dark:text-violet-300"><?php echo e(number_format($stats['suspended_customers'] ?? 0)); ?></span></span>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Penanganan Gangguan Internet','subtitle' => 'Laporan gangguan yang baru masuk, sedang ditangani, dan selesai, plus penyebab yang paling sering.','href' => auth()->user()->hasPermission('noc_dashboard.view') ? route('noc.dashboard') : null,'linkLabel' => 'Dashboard NOC']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Penanganan Gangguan Internet','subtitle' => 'Laporan gangguan yang baru masuk, sedang ditangani, dan selesai, plus penyebab yang paling sering.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(auth()->user()->hasPermission('noc_dashboard.view') ? route('noc.dashboard') : null),'linkLabel' => 'Dashboard NOC']); ?>
            <?php if (isset($component)) { $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat-strip','data' => []] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat-strip'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes([]); ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Baru Masuk','value' => number_format($stats['ticket_bucket_masuk'] ?? 0)]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Baru Masuk','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['ticket_bucket_masuk'] ?? 0))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Sedang Ditangani','value' => number_format($stats['ticket_bucket_diproses'] ?? 0),'tone' => 'primary']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Sedang Ditangani','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['ticket_bucket_diproses'] ?? 0)),'tone' => 'primary']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Selesai','value' => number_format($stats['ticket_bucket_selesai'] ?? 0),'tone' => 'good']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Selesai','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['ticket_bucket_selesai'] ?? 0)),'tone' => 'good']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Dibatalkan','value' => number_format($stats['ticket_bucket_dibatalkan'] ?? 0),'tone' => 'muted']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Dibatalkan','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['ticket_bucket_dibatalkan'] ?? 0)),'tone' => 'muted']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $attributes = $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $component = $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
 <div class="pt-4">
 <div class="flex items-center justify-between gap-2 mb-2">
 <span class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">5 Gangguan Paling Sering</span>
 <span class="text-[11px] font-mono text-text-muted"><?php echo e($filters['period_label']); ?></span>
 </div>
 <?php if($topIssueCategories->isEmpty()): ?>
                    
 <p class="py-6 text-center text-xs text-text-muted">Belum ada tiket gangguan di periode ini.</p>
 <?php else: ?>
 <div class="h-44 relative">
 <canvas id="chart-top-issues"></canvas>
 </div>
 <?php endif; ?>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 </div>

    
    
 <div x-show="activeTab === 'all' || activeTab === 'ops'" x-transition class="columns-1 md:columns-2 xl:columns-3 gap-6 *:mb-6 *:break-inside-avoid">

 <?php if(isset($modules['isolation'])): ?>
 <?php $isolation = $modules['isolation']; ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Pelanggan Diisolir','subtitle' => 'Kondisi saat ini.','href' => route('customers.isolir-queue.index'),'linkLabel' => 'Antrean','accent' => $isolation['failed'] > 0 ? 'error' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pelanggan Diisolir','subtitle' => 'Kondisi saat ini.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('customers.isolir-queue.index')),'linkLabel' => 'Antrean','accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($isolation['failed'] > 0 ? 'error' : null)]); ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Menunggu diisolir','value' => number_format($isolation['waiting'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Menunggu diisolir','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($isolation['waiting']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Siap / sedang diisolir','value' => number_format($isolation['ready'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Siap / sedang diisolir','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($isolation['ready']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Sedang terisolir','value' => number_format($isolation['suspended'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Sedang terisolir','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($isolation['suspended']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Proses dibuka kembali','value' => number_format($isolation['restoration'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Proses dibuka kembali','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($isolation['restoration']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Gagal isolir / gagal dibuka','value' => number_format($isolation['failed']),'tone' => $isolation['failed'] > 0 ? 'danger' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Gagal isolir / gagal dibuka','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($isolation['failed'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($isolation['failed'] > 0 ? 'danger' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['termination_reasons']) || isset($modules['deac_queue']) || isset($modules['retrieval_reviews_pending'])): ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Putus Langganan & Ambil Alat','subtitle' => 'Alasan putus, periode '.e($filters['period_label']).'.','href' => isset($modules['termination_reasons']) ? route('customers.terminated') : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Putus Langganan & Ambil Alat','subtitle' => 'Alasan putus, periode '.e($filters['period_label']).'.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(isset($modules['termination_reasons']) ? route('customers.terminated') : null)]); ?>
 <?php if(isset($modules['termination_reasons'])): ?>
 <?php $__empty_1 = true; $__currentLoopData = $modules['termination_reasons']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $reason): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $reason['name'],'value' => number_format($reason['total'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($reason['name']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($reason['total']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <p class="py-2 text-text-muted">Tidak ada pelanggan putus di periode ini.</p>
 <?php endif; ?>
 <?php endif; ?>
 <?php if(isset($modules['deac_queue'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Alat belum diambil (task DEAC)','value' => number_format($modules['deac_queue']),'tone' => $modules['deac_queue'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Alat belum diambil (task DEAC)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['deac_queue'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['deac_queue'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php if(isset($modules['retrieval_reviews_pending'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Gagal ambil alat, perlu diputuskan','value' => number_format($modules['retrieval_reviews_pending']),'href' => route('device-retrieval-reviews.index'),'tone' => $modules['retrieval_reviews_pending'] > 0 ? 'danger' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Gagal ambil alat, perlu diputuskan','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['retrieval_reviews_pending'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('device-retrieval-reviews.index')),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['retrieval_reviews_pending'] > 0 ? 'danger' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['registration_verification_pending']) || isset($modules['business_verification_pending']) || isset($modules['creq_billing_verification_pending'])): ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Menunggu Verifikasi','subtitle' => 'Kondisi saat ini.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Menunggu Verifikasi','subtitle' => 'Kondisi saat ini.']); ?>
 <?php if(isset($modules['registration_verification_pending'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Pendaftaran pelanggan baru','value' => number_format($modules['registration_verification_pending']),'href' => route('customer-registration-verifications.index'),'tone' => $modules['registration_verification_pending'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pendaftaran pelanggan baru','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['registration_verification_pending'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('customer-registration-verifications.index')),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['registration_verification_pending'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php if(isset($modules['business_verification_pending'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Pelanggan bisnis (BD)','value' => number_format($modules['business_verification_pending']),'href' => route('business-development-verifications.index'),'tone' => $modules['business_verification_pending'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pelanggan bisnis (BD)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['business_verification_pending'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('business-development-verifications.index')),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['business_verification_pending'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php if(isset($modules['creq_billing_verification_pending'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Tagihan pekerjaan tambahan (C-REQ/MTN)','value' => number_format($modules['creq_billing_verification_pending']),'href' => route('tasks.creq-billing.index'),'tone' => $modules['creq_billing_verification_pending'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Tagihan pekerjaan tambahan (C-REQ/MTN)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['creq_billing_verification_pending'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('tasks.creq-billing.index')),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['creq_billing_verification_pending'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['non_psb_tasks'])): ?>
 <?php $nonPsb = $modules['non_psb_tasks']; ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Pekerjaan Lapangan Lainnya','subtitle' => 'Selesai periode ini / masih antre.','href' => route('fop.dashboard'),'linkLabel' => 'Jadwal']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pekerjaan Lapangan Lainnya','subtitle' => 'Selesai periode ini / masih antre.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('fop.dashboard')),'linkLabel' => 'Jadwal']); ?>
 <?php $__currentLoopData = $nonPsb['by_type']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type => $count): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => \App\Enums\TaskType::from($type)->label(),'value' => number_format($count['completed']) . ' / ' . number_format($count['queued'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(\App\Enums\TaskType::from($type)->label()),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($count['completed']) . ' / ' . number_format($count['queued']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Tertunda (perlu dijadwal ulang)','value' => number_format($nonPsb['pending']),'tone' => $nonPsb['pending'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Tertunda (perlu dijadwal ulang)','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($nonPsb['pending'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($nonPsb['pending'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Laporan belum dikirim teknisi','value' => number_format($nonPsb['lapor_nanti']),'tone' => $nonPsb['lapor_nanti'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Laporan belum dikirim teknisi','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($nonPsb['lapor_nanti'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($nonPsb['lapor_nanti'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['port_occupancy'])): ?>
 <?php $ports = $modules['port_occupancy']; ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Kapasitas Port Jaringan','subtitle' => 'ODC/ODP yang dipantau kapasitasnya.','href' => route('network.nodes.index'),'accent' => $ports['red_zone_count'] > 0 ? 'warning' : null]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Kapasitas Port Jaringan','subtitle' => 'ODC/ODP yang dipantau kapasitasnya.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('network.nodes.index')),'accent' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($ports['red_zone_count'] > 0 ? 'warning' : null)]); ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Port terpakai','value' => number_format($ports['used_ports']) . ' / ' . number_format($ports['total_ports'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Port terpakai','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($ports['used_ports']) . ' / ' . number_format($ports['total_ports']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Tingkat keterisian','value' => $pct($ports['occupancy_rate']),'tone' => ($ports['occupancy_rate'] ?? 0) >= 85 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Tingkat keterisian','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($pct($ports['occupancy_rate'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($ports['occupancy_rate'] ?? 0) >= 85 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Titik hampir penuh','value' => number_format($ports['red_zone_count']) . ' dari ' . number_format($ports['total_nodes']),'tone' => $ports['red_zone_count'] > 0 ? 'danger' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Titik hampir penuh','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($ports['red_zone_count']) . ' dari ' . number_format($ports['total_nodes'])),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($ports['red_zone_count'] > 0 ? 'danger' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>

 <?php if(isset($modules['cable_crossings']) || isset($modules['material_inspections_pending'])): ?>
            <?php if (isset($component)) { $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-card','data' => ['title' => 'Kabel & Material Bongkaran','subtitle' => 'Kondisi saat ini.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Kabel & Material Bongkaran','subtitle' => 'Kondisi saat ini.']); ?>
 <?php if(isset($modules['cable_crossings'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Kabel jalan di pelanggan putus, belum ditarik','value' => number_format($modules['cable_crossings']['pending_removal']),'href' => route('customer-cable-crossings.index'),'tone' => $modules['cable_crossings']['pending_removal'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Kabel jalan di pelanggan putus, belum ditarik','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['cable_crossings']['pending_removal'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('customer-cable-crossings.index')),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['cable_crossings']['pending_removal'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Kabel tidak bisa ditarik','value' => number_format($modules['cable_crossings']['cannot_remove'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Kabel tidak bisa ditarik','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['cable_crossings']['cannot_remove']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php if(isset($modules['material_inspections_pending'])): ?>
                    <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => 'Material bongkaran belum dicek gudang','value' => number_format($modules['material_inspections_pending']),'href' => route('warehouse.infrastructure-recoveries.index'),'tone' => $modules['material_inspections_pending'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Material bongkaran belum dicek gudang','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['material_inspections_pending'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('warehouse.infrastructure-recoveries.index')),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['material_inspections_pending'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $attributes = $__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__attributesOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f)): ?>
<?php $component = $__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f; ?>
<?php unset($__componentOriginalcad749e134b9cd6f150c0ab91ee25c0f); ?>
<?php endif; ?>
 <?php endif; ?>
 </div>

    
 <div x-show="activeTab === 'all' || activeTab === 'crm_warehouse'" x-transition class="grid grid-cols-1 xl:grid-cols-3 gap-6">
 <div class="xl:col-span-2">
            <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Pertumbuhan Pelanggan per Bulan','subtitle' => 'Aktif baru vs putus, 6 bulan terakhir (seluruh cabang dalam filter cabang di atas).']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pertumbuhan Pelanggan per Bulan','subtitle' => 'Aktif baru vs putus, 6 bulan terakhir (seluruh cabang dalam filter cabang di atas).']); ?>
 <?php $__env->slot('actions', null, []); ?> 
 <span class="flex items-center gap-1.5 text-xs text-text-secondary"><span class="w-2.5 h-2.5 rounded-sm bg-success"></span>Aktif Baru</span>
 <span class="flex items-center gap-1.5 text-xs text-text-secondary"><span class="w-2.5 h-2.5 rounded-sm bg-error"></span>Putus</span>
 <?php $__env->endSlot(); ?>
 <div class="h-68 relative">
 <canvas id="chart-customer-growth-trend"></canvas>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 </div>

        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Cabang Penyumbang Terbanyak','subtitle' => 'Periode '.e($filters['period_label']).'.']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Cabang Penyumbang Terbanyak','subtitle' => 'Periode '.e($filters['period_label']).'.']); ?>
 <div>
 <p class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted mb-2">Pelanggan Baru Terbanyak</p>
 <div class="divide-y divide-border">
 <?php $__empty_1 = true; $__currentLoopData = $stats['top_growth_branches']['new_active'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $row['name'],'value' => number_format($row['total']),'tone' => 'good']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($row['name']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($row['total'])),'tone' => 'good']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <p class="text-xs text-text-muted py-1">Belum ada pelanggan baru di periode ini.</p>
 <?php endif; ?>
 </div>
 </div>
 <div class="mt-5 pt-3 border-t border-border">
 <p class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted mb-2">Pelanggan Putus Terbanyak</p>
 <div class="divide-y divide-border">
 <?php $__empty_1 = true; $__currentLoopData = $stats['top_growth_branches']['terminated'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <?php if (isset($component)) { $__componentOriginale75c1601fdd9c41d90203d8113e1254b = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginale75c1601fdd9c41d90203d8113e1254b = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.module-row','data' => ['label' => $row['name'],'value' => number_format($row['total']),'tone' => 'danger']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.module-row'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($row['name']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($row['total'])),'tone' => 'danger']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $attributes = $__attributesOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__attributesOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
<?php if (isset($__componentOriginale75c1601fdd9c41d90203d8113e1254b)): ?>
<?php $component = $__componentOriginale75c1601fdd9c41d90203d8113e1254b; ?>
<?php unset($__componentOriginale75c1601fdd9c41d90203d8113e1254b); ?>
<?php endif; ?>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <p class="text-xs text-text-muted py-1">Tidak ada pelanggan putus di periode ini.</p>
 <?php endif; ?>
 </div>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 </div>

    
 <div x-show="activeTab === 'all' || activeTab === 'crm_warehouse'" x-transition class="grid grid-cols-1 xl:grid-cols-2 gap-6">

        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Pelanggan per Cabang & Kelengkapan Data','subtitle' => 'Jumlah pelanggan di tiap cabang, dan berapa yang datanya sudah lengkap sehingga bisa ditagih.','href' => auth()->user()->hasPermission('customers.view') ? route('customers.index') : null,'linkLabel' => 'Kelola Data']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Pelanggan per Cabang & Kelengkapan Data','subtitle' => 'Jumlah pelanggan di tiap cabang, dan berapa yang datanya sudah lengkap sehingga bisa ditagih.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(auth()->user()->hasPermission('customers.view') ? route('customers.index') : null),'linkLabel' => 'Kelola Data']); ?>
 <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
 <div>
 <p class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted mb-2">Pelanggan per Cabang</p>
 <div class="h-52 relative">
 <canvas id="chart-pop-distribution"></canvas>
 </div>
 </div>
 <div>
 <p class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted mb-2">Status Kelengkapan Data</p>
 <div class="h-52 relative flex items-center justify-center">
 <canvas id="chart-customer-completeness"></canvas>
 </div>
 </div>
 </div>

 <div class="-mx-5 -mb-5 mt-5 border-t border-border">
 <div class="flex items-center justify-between px-5 py-3">
 <span class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Data Pelanggan yang Belum Lengkap</span>
 <?php if(auth()->user()->hasPermission('customers.view')): ?>
 <a href="<?php echo e(route('customers.index', ['completeness_status' => 'perlu_dilengkapi'])); ?>" class="text-[11px] font-semibold uppercase tracking-[0.04em] text-primary hover:underline">Lihat Semua &rarr;</a>
 <?php endif; ?>
 </div>
 <div class="overflow-x-auto">
 <table class="w-full text-left text-[13px]">
 <thead class="<?php echo e($theadClass); ?>">
 <tr>
 <th class="<?php echo e($thClass); ?>">ID / Nama</th>
 <th class="<?php echo e($thClass); ?>">Cabang</th>
 <th class="<?php echo e($thClass); ?>">Status</th>
 </tr>
 </thead>
 <tbody class="divide-y divide-border">
 <?php $__empty_1 = true; $__currentLoopData = $incompleteCustomers->take(5); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cust): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
 <tr class="hover:bg-surface-muted/50">
 <td class="px-5 py-2.5">
 <span class="font-mono font-semibold text-primary block"><?php echo e($cust->customer_code); ?></span>
 <span class="text-xs text-text-muted"><?php echo e($cust->full_name); ?></span>
 </td>
 <td class="px-5 py-2.5 text-text-secondary"><?php echo e($cust->pop?->name ?? '-'); ?></td>
 <td class="px-5 py-2.5">
                                        <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => 'warning']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => 'warning']); ?><?php echo e($statusLabels[$cust->data_completeness_status] ?? $cust->data_completeness_status); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 </td>
 </tr>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <tr><td colspan="3" class="px-5 py-4 text-center text-text-muted">Semua data pelanggan lengkap.</td></tr>
 <?php endif; ?>
 </tbody>
 </table>
 </div>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>

        <?php if (isset($component)) { $__componentOriginalf868fe28be572e81ef311c666230e847 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalf868fe28be572e81ef311c666230e847 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.panel','data' => ['title' => 'Stok Gudang & Tagihan Paling Lama','subtitle' => 'Barang yang sedang dikirim, dibawa teknisi, atau hampir habis, plus tagihan yang paling lama belum dibayar.','href' => $canViewWarehouse ? route('warehouse.index') : null,'linkLabel' => 'Gudang']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.panel'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['title' => 'Stok Gudang & Tagihan Paling Lama','subtitle' => 'Barang yang sedang dikirim, dibawa teknisi, atau hampir habis, plus tagihan yang paling lama belum dibayar.','href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($canViewWarehouse ? route('warehouse.index') : null),'linkLabel' => 'Gudang']); ?>

 <?php if($canViewWarehouse): ?>
                <?php if (isset($component)) { $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat-strip','data' => ['cols' => '3']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat-strip'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['cols' => '3']); ?>
                    <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Sedang Dikirim','value' => number_format($stats['warehouse_asset_overview']['in_transit_count'] ?? 0),'tone' => 'primary','sub' => 'Dalam perjalanan ke cabang']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Sedang Dikirim','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['warehouse_asset_overview']['in_transit_count'] ?? 0)),'tone' => 'primary','sub' => 'Dalam perjalanan ke cabang']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                    <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Dibawa Teknisi','value' => number_format($stats['warehouse_asset_overview']['custody_count'] ?? 0),'sub' => 'Barang di lapangan']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Dibawa Teknisi','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['warehouse_asset_overview']['custody_count'] ?? 0)),'sub' => 'Barang di lapangan']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
                    <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Kembali / Rusak','value' => number_format($stats['warehouse_asset_overview']['damaged_returned_count'] ?? 0),'tone' => ($stats['warehouse_asset_overview']['damaged_returned_count'] ?? 0) > 0 ? 'danger' : 'default','sub' => 'Perlu dicek']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Kembali / Rusak','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($stats['warehouse_asset_overview']['damaged_returned_count'] ?? 0)),'tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(($stats['warehouse_asset_overview']['damaged_returned_count'] ?? 0) > 0 ? 'danger' : 'default'),'sub' => 'Perlu dicek']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $attributes = $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $component = $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>

                
 <?php if(isset($modules['stock_requests_open']) || isset($modules['pengajuan_barang_pending'])): ?>
                    <?php if (isset($component)) { $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat-strip','data' => ['cols' => '2','class' => 'border-t-0']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat-strip'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['cols' => '2','class' => 'border-t-0']); ?>
 <?php if(isset($modules['stock_requests_open'])): ?>
                            <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Permintaan Stok Cabang','value' => number_format($modules['stock_requests_open']),'href' => route('warehouse.stock-requests.index'),'sub' => 'Belum terpenuhi','tone' => $modules['stock_requests_open'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Permintaan Stok Cabang','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['stock_requests_open'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('warehouse.stock-requests.index')),'sub' => 'Belum terpenuhi','tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['stock_requests_open'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php if(isset($modules['pengajuan_barang_pending'])): ?>
                            <?php if (isset($component)) { $__componentOriginal2b4fba06062a9e0039c4996627208e1c = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal2b4fba06062a9e0039c4996627208e1c = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.dashboard.stat','data' => ['label' => 'Pengajuan Barang','value' => number_format($modules['pengajuan_barang_pending']),'href' => route('warehouse.pengajuan-barang.index'),'sub' => 'Menunggu keputusan FOP','tone' => $modules['pengajuan_barang_pending'] > 0 ? 'warning' : 'default']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('dashboard.stat'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => 'Pengajuan Barang','value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(number_format($modules['pengajuan_barang_pending'])),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route('warehouse.pengajuan-barang.index')),'sub' => 'Menunggu keputusan FOP','tone' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($modules['pengajuan_barang_pending'] > 0 ? 'warning' : 'default')]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $attributes = $__attributesOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__attributesOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal2b4fba06062a9e0039c4996627208e1c)): ?>
<?php $component = $__componentOriginal2b4fba06062a9e0039c4996627208e1c; ?>
<?php unset($__componentOriginal2b4fba06062a9e0039c4996627208e1c); ?>
<?php endif; ?>
 <?php endif; ?>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $attributes = $__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__attributesOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8)): ?>
<?php $component = $__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8; ?>
<?php unset($__componentOriginalc87dbb5a3ef6a4b220d110a598acbfb8); ?>
<?php endif; ?>
 <?php endif; ?>

 <div class="-mx-5">
 <div class="flex items-center justify-between px-5 py-3">
 <span class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Barang Hampir Habis di Cabang</span>
                        <?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => $lowStockItems->count() > 0 ? 'error' : 'neutral']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($lowStockItems->count() > 0 ? 'error' : 'neutral')]); ?><?php echo e($lowStockItems->count()); ?> barang <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
 </div>
 <div class="overflow-x-auto">
 <table class="w-full text-left text-[13px]">
 <thead class="<?php echo e($theadClass); ?>">
 <tr>
 <th class="<?php echo e($thClass); ?>">Cabang</th>
 <th class="<?php echo e($thClass); ?>">Nama Barang</th>
 <th class="<?php echo e($thClass); ?> text-right">Sisa Stok</th>
 <th class="<?php echo e($thClass); ?> text-right">Batas Minimum</th>
 </tr>
 </thead>
 <tbody class="divide-y divide-border">
 <?php $__empty_1 = true; $__currentLoopData = $lowStockItems->take(5); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $bal): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
 <tr class="hover:bg-surface-muted/50">
 <td class="px-5 py-2.5 text-text-muted"><?php echo e($bal->pop?->name ?? '-'); ?></td>
 <td class="px-5 py-2.5 text-text-main"><?php echo e($bal->item?->name ?? '-'); ?></td>
 <td class="px-5 py-2.5 text-right font-mono font-semibold text-rose-700 dark:text-rose-300"><?php echo e(number_format($bal->qty, 0)); ?> <?php echo e($bal->item?->unit); ?></td>
 <td class="px-5 py-2.5 text-right font-mono text-text-muted"><?php echo e(number_format($bal->minimum_stock, 0)); ?> <?php echo e($bal->item?->unit); ?></td>
 </tr>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <tr><td colspan="4" class="px-5 py-4 text-center text-text-muted">Semua stok di atas batas minimum.</td></tr>
 <?php endif; ?>
 </tbody>
 </table>
 </div>
 </div>
 <?php endif; ?>

 <div class="-mx-5 -mb-5 <?php echo e($canViewWarehouse ? 'border-t border-border' : ''); ?>">
 <div class="flex items-center justify-between px-5 py-3">
 <span class="text-[10px] font-semibold uppercase tracking-[0.07em] text-text-muted">Tagihan Paling Lama Belum Lunas</span>
 <?php if(auth()->user()->hasPermission('invoices.view')): ?>
 <a href="<?php echo e(route('invoices.index')); ?>" class="text-[11px] font-semibold uppercase tracking-[0.04em] text-primary hover:underline">Buka Tagihan &rarr;</a>
 <?php endif; ?>
 </div>
 <div class="overflow-x-auto">
 <table class="w-full text-left text-[13px]">
 <thead class="<?php echo e($theadClass); ?>">
 <tr>
 <th class="<?php echo e($thClass); ?>">No. Tagihan / Pelanggan</th>
 <th class="<?php echo e($thClass); ?>">Periode</th>
 <th class="<?php echo e($thClass); ?> text-right">Sisa Tagihan</th>
 </tr>
 </thead>
 <tbody class="divide-y divide-border">
 <?php $__empty_1 = true; $__currentLoopData = $dueInvoices->take(5); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $inv): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
 <tr class="hover:bg-surface-muted/50">
 <td class="px-5 py-2.5">
 <span class="font-mono font-semibold text-primary block"><?php echo e($inv->invoice_number); ?></span>
 <span class="text-xs text-text-muted"><?php echo e($inv->customer?->full_name ?? '-'); ?> (<?php echo e($inv->pop?->name ?? '-'); ?>)</span>
 </td>
 <td class="px-5 py-2.5 font-mono font-semibold text-rose-700 dark:text-rose-300"><?php echo e($inv->billing_period); ?></td>
 <td class="px-5 py-2.5 text-right font-mono font-semibold text-text-main"><?php echo e($currency($inv->remaining_amount)); ?></td>
 </tr>
 <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
 <tr><td colspan="3" class="px-5 py-4 text-center text-text-muted">Tidak ada tagihan yang terlambat.</td></tr>
 <?php endif; ?>
 </tbody>
 </table>
 </div>
 </div>
 <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $attributes = $__attributesOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__attributesOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalf868fe28be572e81ef311c666230e847)): ?>
<?php $component = $__componentOriginalf868fe28be572e81ef311c666230e847; ?>
<?php unset($__componentOriginalf868fe28be572e81ef311c666230e847); ?>
<?php endif; ?>
 </div>

</div>


<script type="application/json" id="data-financial-trend"><?php echo json_encode($stats['financial_trend'] ?? ['labels' => [], 'invoices' => [], 'payments' => []]); ?></script>
<script type="application/json" id="data-payment-channels"><?php echo json_encode($stats['payment_channels'] ?? []); ?></script>
<script type="application/json" id="data-aging-receivables"><?php echo json_encode($stats['aging_receivables'] ?? []); ?></script>
<script type="application/json" id="data-top-issues"><?php echo json_encode($topIssueCategories->map(fn($row) => ['name' => $row->issueCategory?->name ?? 'Lainnya', 'total' => (int) $row->total])); ?></script>
<script type="application/json" id="data-pop-distribution"><?php echo json_encode($customersByPopChartData ?? ['labels' => [], 'data' => []]); ?></script>
<script type="application/json" id="data-customer-completeness"><?php echo json_encode($stats['customer_completeness'] ?? ['draft' => 0, 'perlu_dilengkapi' => 0, 'lengkap' => 0, 'siap_billing' => 0]); ?></script>
<script type="application/json" id="data-customer-growth-trend"><?php echo json_encode($stats['customer_growth_trend'] ?? ['labels' => [], 'new_active' => [], 'terminated' => []]); ?></script>

<?php $__env->stopSection(); ?>

<?php $__env->startSection('scripts'); ?>
<?php echo app('Illuminate\Foundation\Vite')(['resources/js/charts.js']); ?>
<script>
(function () {
    const isDarkMode = document.documentElement.classList.contains('dark');

    // Warna grafik dibaca dari token CSS (resources/css/app.css), bukan hex
    // hardcode — supaya ikut tema gelap/terang dan gak menyimpang dari
    // Design.md kalau token diganti. Fallback hex cuma jaga-jaga token kosong.
    const rootStyle = getComputedStyle(document.documentElement);
    const token = (name, fallback) => (rootStyle.getPropertyValue(name) || '').trim() || fallback;

    const color = {
        primary: token('--color-primary', '#0284C7'),
        info: token('--color-info', '#2563EB'),
        success: token('--color-success', '#10B981'),
        warning: token('--color-warning', '#B45309'),
        error: token('--color-error', '#EF4444'),
        neutral: token('--color-text-disabled', '#94A3B8'),
        surface: token('--color-surface', '#FFFFFF'),
        text: token('--color-text-secondary', '#334155'),
        textMuted: token('--color-text-muted', '#64748B'),
    };
    const gridColor = isDarkMode ? 'rgba(255, 255, 255, 0.06)' : 'rgba(15, 23, 42, 0.06)';
    const fontUi = { size: 11, family: 'Inter' };
    const fontData = { size: 10, family: 'JetBrains Mono' };
    const rupiah = (v) => 'Rp ' + new Intl.NumberFormat('id-ID').format(v);
    const rupiahShort = (v) => 'Rp ' + (v >= 1000000 ? (v / 1000000) + 'Jt' : (v / 1000) + 'Rb');

    function readJson(id) {
        const el = document.getElementById(id);
        if (!el) return null;
        try {
            return JSON.parse(el.textContent);
        } catch (e) {
            return null;
        }
    }

    function horizontalBarOptions(tooltipLabel, xTicks) {
        return {
            indexAxis: 'y',
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: tooltipLabel } },
            },
            scales: {
                x: { grid: { color: gridColor }, ticks: Object.assign({ color: color.textMuted, font: fontData }, xTicks) },
                y: { grid: { display: false }, ticks: { color: color.text, font: fontUi } },
            },
        };
    }

    function doughnutOptions(withMoneyTooltip) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 10, color: color.text, font: fontUi } },
                tooltip: withMoneyTooltip ? { callbacks: { label: (ctx) => ctx.label + ': ' + rupiah(ctx.raw) } } : {},
            },
        };
    }

    function renderDashboardCharts() {
        if (typeof window.Chart === 'undefined') {
            return;
        }

        // 1. Tren tagihan vs uang masuk
        const finTrendData = readJson('data-financial-trend');
        const finTrendCanvas = document.getElementById('chart-financial-trend');
        if (finTrendData && finTrendCanvas && finTrendData.labels.length > 0 && !finTrendCanvas._chartInstance) {
            finTrendCanvas._chartInstance = new window.Chart(finTrendCanvas, {
                type: 'bar',
                data: {
                    labels: finTrendData.labels,
                    datasets: [
                        { label: 'Total Tagihan', data: finTrendData.invoices, backgroundColor: color.primary, borderRadius: 4, maxBarThickness: 32 },
                        { label: 'Uang Masuk', data: finTrendData.payments, backgroundColor: color.success, borderRadius: 4, maxBarThickness: 32 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + rupiah(ctx.raw) } },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: color.textMuted, font: fontUi } },
                        y: { grid: { color: gridColor }, ticks: { color: color.textMuted, font: fontData, callback: rupiahShort } },
                    },
                },
            });
        }

        // 1b. Tren aktif baru vs putus
        const growthTrendData = readJson('data-customer-growth-trend');
        const growthTrendCanvas = document.getElementById('chart-customer-growth-trend');
        if (growthTrendData && growthTrendCanvas && growthTrendData.labels.length > 0 && !growthTrendCanvas._chartInstance) {
            growthTrendCanvas._chartInstance = new window.Chart(growthTrendCanvas, {
                type: 'bar',
                data: {
                    labels: growthTrendData.labels,
                    datasets: [
                        { label: 'Aktif Baru', data: growthTrendData.new_active, backgroundColor: color.success, borderRadius: 4, maxBarThickness: 32 },
                        { label: 'Putus', data: growthTrendData.terminated, backgroundColor: color.error, borderRadius: 4, maxBarThickness: 32 },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: { callbacks: { label: (ctx) => ctx.dataset.label + ': ' + ctx.raw + ' pelanggan' } },
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { color: color.textMuted, font: fontUi } },
                        y: { grid: { color: gridColor }, ticks: { color: color.textMuted, font: fontData, precision: 0 } },
                    },
                },
            });
        }

        // 2. Kanal pembayaran (donut) — palet token, tanpa indigo/violet (Design.md §21)
        const paymentChannelsData = readJson('data-payment-channels');
        const paymentChannelsCanvas = document.getElementById('chart-payment-channels');
        if (paymentChannelsData && paymentChannelsCanvas && !paymentChannelsCanvas._chartInstance) {
            const items = Object.values(paymentChannelsData);
            paymentChannelsCanvas._chartInstance = new window.Chart(paymentChannelsCanvas, {
                type: 'doughnut',
                data: {
                    labels: items.map((i) => i.label),
                    datasets: [{
                        data: items.map((i) => i.amount),
                        backgroundColor: [color.primary, color.info, color.success, color.warning, color.neutral],
                        borderWidth: 2,
                        borderColor: color.surface,
                    }],
                },
                options: doughnutOptions(true),
            });
        }

        // 3. Umur piutang — hijau → kuning → merah sesuai tingkat bahaya
        const agingData = readJson('data-aging-receivables');
        const agingCanvas = document.getElementById('chart-aging-receivables');
        if (agingData && agingCanvas && !agingCanvas._chartInstance) {
            agingCanvas._chartInstance = new window.Chart(agingCanvas, {
                type: 'bar',
                data: {
                    labels: ['Belum jatuh tempo', 'Telat 1–30 hari', 'Telat 31–60 hari', 'Telat >60 hari'],
                    datasets: [{
                        data: [
                            agingData.lancar?.amount ?? 0,
                            agingData.days_1_30?.amount ?? 0,
                            agingData.days_31_60?.amount ?? 0,
                            agingData.days_over_60?.amount ?? 0,
                        ],
                        backgroundColor: [color.success, color.warning, color.warning, color.error],
                        borderRadius: 4,
                        maxBarThickness: 20,
                    }],
                },
                options: horizontalBarOptions((ctx) => rupiah(ctx.raw), { callback: (v) => 'Rp ' + (v >= 1000000 ? (v / 1000000) + 'Jt' : v) }),
            });
        }

        // 4. Top kategori gangguan — jumlah tiket, bukan status error → warna primary
        const issuesData = readJson('data-top-issues');
        const issuesCanvas = document.getElementById('chart-top-issues');
        if (issuesData && issuesCanvas && issuesData.length > 0 && !issuesCanvas._chartInstance) {
            issuesCanvas._chartInstance = new window.Chart(issuesCanvas, {
                type: 'bar',
                data: {
                    labels: issuesData.map((i) => i.name),
                    datasets: [{ data: issuesData.map((i) => i.total), backgroundColor: color.primary, borderRadius: 4, maxBarThickness: 16 }],
                },
                options: horizontalBarOptions((ctx) => ctx.raw + ' Tiket', { precision: 0 }),
            });
        }

        // 5. Sebaran pelanggan per cabang
        const popData = readJson('data-pop-distribution');
        const popCanvas = document.getElementById('chart-pop-distribution');
        if (popData && popCanvas && popData.labels.length > 0 && !popCanvas._chartInstance) {
            popCanvas._chartInstance = new window.Chart(popCanvas, {
                type: 'bar',
                data: {
                    labels: popData.labels,
                    datasets: [{ data: popData.data, backgroundColor: color.primary, borderRadius: 4, maxBarThickness: 18 }],
                },
                options: horizontalBarOptions((ctx) => ctx.raw + ' Pelanggan', { precision: 0 }),
            });
        }

        // 6. Kelengkapan data pelanggan (donut)
        const compData = readJson('data-customer-completeness');
        const compCanvas = document.getElementById('chart-customer-completeness');
        if (compData && compCanvas && !compCanvas._chartInstance) {
            compCanvas._chartInstance = new window.Chart(compCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['Siap Billing', 'Lengkap', 'Perlu Dilengkapi', 'Draft'],
                    datasets: [{
                        data: [compData.siap_billing ?? 0, compData.lengkap ?? 0, compData.perlu_dilengkapi ?? 0, compData.draft ?? 0],
                        backgroundColor: [color.success, color.primary, color.warning, color.neutral],
                        borderWidth: 2,
                        borderColor: color.surface,
                    }],
                },
                options: doughnutOptions(false),
            });
        }

        // 7. Tren 6 bulan per cabang (small multiples, Rapor Cabang).
        // Satu seri berwarna (cabang ini) + pembanding abu putus-putus
        // (seluruh cabang) + garis target bertitik. Skala Y sama di semua
        // kartu — kalau tiap kartu auto-scale, garis 85% di satu cabang bisa
        // tampak setinggi 98% di cabang lain.
        const trendData = readJson('data-branch-trend');
        if (trendData && trendData.branches.length > 0) {
            // Abu netral khusus garis pembanding/target: token text-disabled
            // kontrasnya < 3:1 (gelap 1,9:1), text-muted terlalu mirip biru
            // primary. Nilai ini lolos dataviz validate_palette (kontras ≥ 3:1,
            // ΔE ≥ 15 vs primary) di dua tema.
            const reference = isDarkMode ? '#8A8A8A' : '#929292';
            const pct = (v, d) => v === null || v === undefined ? '-' : v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }) + '%';
            const allValues = (key) => trendData.branches.flatMap((b) => b[key]).concat(trendData.network[key]).filter((v) => v !== null);
            // Tertagih: sumbu TIDAK dari 0 — semua cabang biasanya di 80–100%,
            // di sumbu 0–100 turun 95→86 tampak datar. Garis (bukan batang)
            // sah dipotong; batas bawah tetap SAMA di semua kartu.
            const collectionMin = Math.max(0, Math.floor((Math.min(trendData.target.collection_rate, ...allValues('collection_rate')) - 5) / 10) * 10);
            const scale = {
                collection_rate: { min: collectionMin, max: 100, decimals: 1 },
                churn_rate: {
                    min: 0,
                    max: Math.max(trendData.target.churn_rate * 2, Math.ceil(Math.max(0, ...allValues('churn_rate')) + 0.5)),
                    decimals: 2,
                },
            };

            document.querySelectorAll('canvas[data-branch-trend]').forEach((canvas) => {
                if (canvas._chartInstance) return;
                const branch = trendData.branches[Number(canvas.dataset.branchTrend)];
                const key = canvas.dataset.metric;
                if (!branch || !scale[key]) return;

                canvas._chartInstance = new window.Chart(canvas, {
                    type: 'line',
                    data: {
                        labels: trendData.labels,
                        datasets: [
                            {
                                label: branch.name,
                                data: branch[key],
                                borderColor: color.primary,
                                backgroundColor: color.primary,
                                borderWidth: 2,
                                pointRadius: 3,
                                pointHoverRadius: 5,
                                pointBorderColor: color.surface,
                                pointBorderWidth: 2,
                                tension: 0,
                                spanGaps: false,
                            },
                            {
                                label: 'Seluruh Cabang',
                                data: trendData.network[key],
                                borderColor: reference,
                                borderWidth: 1.5,
                                borderDash: [5, 4],
                                pointRadius: 0,
                                pointHoverRadius: 3,
                                tension: 0,
                            },
                            {
                                label: 'Target',
                                data: trendData.labels.map(() => trendData.target[key]),
                                borderColor: reference,
                                borderWidth: 1,
                                borderDash: [1, 3],
                                pointRadius: 0,
                                pointHoverRadius: 0,
                            },
                        ],
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                filter: (item) => item.dataset.label !== 'Target',
                                callbacks: { label: (ctx) => ctx.dataset.label + ': ' + pct(ctx.raw, scale[key].decimals) },
                            },
                        },
                        scales: {
                            x: { grid: { display: false }, ticks: { color: color.textMuted, font: fontData, maxRotation: 0, autoSkip: true } },
                            y: {
                                min: scale[key].min,
                                max: scale[key].max,
                                grid: { color: gridColor },
                                ticks: { color: color.textMuted, font: fontData, maxTicksLimit: 3, callback: (v) => v + '%' },
                            },
                        },
                    },
                });
            });
        }
    }

    if (window.Chart) {
        renderDashboardCharts();
    } else {
        window.addEventListener('chart:ready', renderDashboardCharts, { once: true });
    }
    document.addEventListener('DOMContentLoaded', renderDashboardCharts);
})();
</script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH /home/yopi/whusnet/whusnet-operasional/resources/views/dashboard.blade.php ENDPATH**/ ?>