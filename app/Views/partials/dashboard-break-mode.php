<?php
$breakNow=new DateTimeImmutable('now',new DateTimeZone('UTC'));
$visibleBreaks=[];$hasUpcomingBreak=false;
foreach($dashboardBreaks??[] as $period){
    if($period['ends_at']!==null&&new DateTimeImmutable($period['ends_at'])<=$breakNow)continue;
    $isActive=new DateTimeImmutable($period['starts_at'])<=$breakNow;
    if(!$isActive&&$hasUpcomingBreak)continue;
    if(!$isActive)$hasUpcomingBreak=true;
    $visibleBreaks[]=[$period,$isActive];
}
?>
<?php if($visibleBreaks||!empty($dashboardBreakError)): ?>
<div id="dashboard-breaks" class="dashboard-breaks" data-server-now="<?= e($breakNow->format(DATE_ATOM)) ?>">
    <?php if(!empty($dashboardBreakError)): ?><p class="dashboard-break-notice" role="status">Break Mode status unavailable.</p><?php endif; ?>
    <?php foreach($visibleBreaks as [$period,$isActive]): ?>
    <section class="dashboard-break-notice" data-break-period data-break-start="<?= e($period['starts_at']) ?>" data-break-end="<?= e($period['ends_at']??'') ?>" data-break-active="<?= $isActive?'true':'false' ?>" aria-label="Break Mode">
        <div class="dashboard-break-copy">
            <strong data-break-heading><?= $isActive?'Break Mode is active':'Upcoming scheduled break' ?></strong>
            <?php if(!empty($period['reason'])): ?><p><?= e($period['reason']) ?></p><?php endif; ?>
            <p class="dashboard-break-dates">Starts <?= e((new DateTimeImmutable($period['starts_at']))->setTimezone(new DateTimeZone($userTimezone))->format('j M Y, g:i A')) ?> · <?= $period['ends_at']!==null?'Resumes '.e((new DateTimeImmutable($period['ends_at']))->setTimezone(new DateTimeZone($userTimezone))->format('j M Y, g:i A')):'Until manually resumed' ?> <span>(<?= e($userTimezone) ?>)</span></p>
        </div>
        <button type="button" class="button button--neutral" data-resume-system="<?= e($period['id']) ?>"<?= !$isActive?' hidden':'' ?>>Resume System</button>
    </section>
    <?php endforeach; ?>
</div>
<?php endif; ?>
