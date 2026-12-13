<article class="summary-card summary-card--<?= e($summaryCard['key']) ?>">
    <div class="summary-card__heading">
        <span class="summary-card__icon"><?= svg_icon($summaryCard['icon']) ?></span>
        <h2 class="summary-card__label"><?= e($summaryCard['label']) ?></h2>
    </div>
    <p class="summary-card__value"><?= e($summaryCard['value']) ?></p>
</article>
