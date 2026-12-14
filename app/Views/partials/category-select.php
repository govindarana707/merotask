<?php

$categorySelectId = $categorySelectId ?? 'task-category';
$categorySelectName = $categorySelectName ?? 'category';
$categorySelectValue = $categorySelectValue ?? '';
$selectedCategoryIcon = '';
$selectCategories = array_merge([['name'=>'Uncategorized','icon'=>'layers']],$demoCategories);

foreach ($selectCategories as $demoCategory) {
    if ($demoCategory['name'] === $categorySelectValue) {
        $selectedCategoryIcon = $demoCategory['icon'];
        break;
    }
}
?>
<div class="add-task-form__field category-select" id="<?= e($categorySelectId) ?>-selector" data-category-select>
    <label id="<?= e($categorySelectId) ?>-label" for="<?= e($categorySelectId) ?>-trigger">Category</label>
    <input
        type="hidden"
        id="<?= e($categorySelectId) ?>-value"
        name="<?= e($categorySelectName) ?>"
        value="<?= e($categorySelectValue) ?>"
        data-category-value
    >
    <button
        class="add-task-form__control category-select__trigger"
        id="<?= e($categorySelectId) ?>-trigger"
        type="button"
        role="combobox"
        aria-labelledby="<?= e($categorySelectId) ?>-label <?= e($categorySelectId) ?>-selected-label"
        aria-haspopup="listbox"
        aria-expanded="false"
        aria-controls="<?= e($categorySelectId) ?>-options"
        aria-required="true"
        aria-invalid="false"
        aria-describedby="<?= e($categorySelectId) ?>-error"
        data-category-trigger
    >
        <span class="category-select__selected-icon" aria-hidden="true" data-category-selected-icon>
            <?php if ($selectedCategoryIcon !== ''): ?>
                <?= svg_icon($selectedCategoryIcon) ?>
            <?php endif; ?>
        </span>
        <span class="category-select__selected-label<?= $categorySelectValue === '' ? ' is-placeholder' : '' ?>" id="<?= e($categorySelectId) ?>-selected-label" data-category-selected-label>
            <?= $categorySelectValue === '' ? 'Select category' : e($categorySelectValue) ?>
        </span>
        <?= svg_icon('chevron-down', 'icon category-select__chevron') ?>
    </button>
    <div
        class="category-select__popup"
        id="<?= e($categorySelectId) ?>-options"
        role="listbox"
        aria-labelledby="<?= e($categorySelectId) ?>-label"
        data-category-listbox
        hidden
    >
        <?php foreach ($selectCategories as $optionIndex => $demoCategory): ?>
            <?php $isSelected = $demoCategory['name'] === $categorySelectValue; ?>
            <div
                class="category-select__option<?= $isSelected ? ' is-selected' : '' ?>"
                id="<?= e($categorySelectId) ?>-option-<?= e($optionIndex) ?>"
                role="option"
                tabindex="-1"
                aria-selected="<?= $isSelected ? 'true' : 'false' ?>"
                data-category-option
                data-value="<?= e($demoCategory['name']) ?>"
                data-icon="<?= e($demoCategory['icon']) ?>"
            >
                <span class="category-select__option-icon" aria-hidden="true"><?= svg_icon($demoCategory['icon']) ?></span>
                <span><?= e($demoCategory['name']) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="category-select__error" id="<?= e($categorySelectId) ?>-error" role="alert" hidden>Please select a category.</p>
</div>
