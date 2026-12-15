<!doctype html>
<html lang="en">
<?php

$pageTitle = 'Categories · MeroTask';
$categoryScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/categories.js');
$actionLoadingScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/action-loading.js');
$actionLoadingStyleVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/css/action-loading.css');
$pageScripts = ["js/action-loading.js?v={$actionLoadingScriptVersion}", 'js/categories.js?v=' . $categoryScriptVersion, 'js/subcategories.js'];
$pageStyles = ['css/categories.css', "css/action-loading.css?v={$actionLoadingStyleVersion}"];
$categoryIconLabels = [
    'book-open' => 'Book',
    'dumbbell' => 'Dumbbell',
    'sprout' => 'Sprout',
    'briefcase' => 'Briefcase',
    'wallet' => 'Wallet',
    'home' => 'Home',
    'user' => 'User',
    'layers' => 'Layers',
];
$categoryIcons = array_keys($categoryIconLabels);

include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'document-head.php';
?>
<body>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'top-navigation.php'; ?>

    <main class="page-shell categories-page" id="main-content">
        <section class="categories-heading" aria-labelledby="page-title">
            <div class="categories-heading__copy">
                <h1 class="page-title" id="page-title">Categories</h1>
                <p class="categories-heading__description">Manage categories and their subcategories.</p>
            </div>
            <button class="button button--primary categories-add-button" type="button" data-open-category-dialog>
                <?= svg_icon('plus') ?><span>Add Category</span>
            </button>
        </section>

        <p class="categories-preview-note" role="note">
            <?= svg_icon('info') ?>
            <span>Your categories are saved to your account.</span>
        </p>
        <p class="categories-feedback" role="status" aria-live="polite" data-category-feedback></p>

    <?php
    $subcategories=[];$subcategoriesUnavailable=false;
    if ($applicationDataEnabled) {
        require_once dirname(__DIR__).'/Support/Subcategories.php';
        try {$subcategories=(new \MeroTask\Support\Subcategories($supabaseClient,$currentUser))->all();}
        catch (Throwable) {$subcategoriesUnavailable=true;}
    }
    ?>
    <?php if ($subcategoriesUnavailable): ?><p class="categories-preview-note" role="status">Subcategories are unavailable. The database migration may still be pending. Reload after it is applied.</p><?php endif; ?>
        <section class="categories-panel" aria-labelledby="category-list-heading">
            <h2 class="visually-hidden" id="category-list-heading">Task categories</h2>
            <div class="categories-table-wrap">
                <table class="categories-table">
                    <caption class="visually-hidden">Task categories and available actions.</caption>
                    <colgroup>
                        <col class="categories-table__category-column">
                        <col class="categories-table__actions-column">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Category</th>
                            <th scope="col" class="categories-table__actions-heading">Actions</th>
                        </tr>
                    </thead>
                    <tbody data-category-list aria-live="polite" aria-relevant="additions removals text">
                        <?php foreach ($demoCategories as $index => $category): ?>
                            <tr data-category-row data-category-index="<?= e($index) ?>">
                                <td>
                                    <div class="category-name-cell">
                                        <span class="category-icon-tile"><?= svg_icon($category['icon']) ?></span>
                                        <span class="category-name"><?= e($category['name']) ?></span>
                                    </div>
                                </td>
                                <td>
                                    <div class="category-row-actions">
                                        <button class="category-icon-button" type="button" data-category-action="edit" aria-label="Edit <?= e($category['name']) ?>">
                                            <?= svg_icon('edit') ?>
                                        </button>
                                        <button class="category-icon-button category-icon-button--danger" type="button" data-category-action="delete" aria-label="Delete <?= e($category['name']) ?>">
                                            <?= svg_icon('trash') ?>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="categories-empty" data-category-empty hidden>No categories yet. Add a category to organize your tasks.</p>
                <p class="categories-count" aria-live="polite">Showing <span data-category-count><?= e(count($demoCategories)) ?></span> categories</p>
            </div>
        </section>
    </main>

    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'app-footer.php'; ?>

    <dialog class="task-dialog category-dialog" id="category-dialog" aria-labelledby="category-dialog-title">
        <div class="task-dialog__header">
            <h2 class="task-dialog__title" id="category-dialog-title">Add Category</h2>
            <button class="button button--neutral" type="button" data-cancel-category-dialog>Cancel</button>
        </div>
        <form class="task-dialog__body category-form" id="category-form" novalidate>
            <div class="add-task-form__field">
                <label for="category-name">Category name</label>
                <input class="add-task-form__control" id="category-name" name="category_name" type="text" maxlength="60" placeholder="e.g. Study" required aria-describedby="category-name-error">
                <p class="category-field-error" id="category-name-error" role="alert" hidden></p>
            </div>

            <fieldset class="category-icon-field">
                <legend>Category icon</legend>
                <div class="category-icon-grid" role="radiogroup" aria-label="Choose a category icon" data-icon-picker>
                    <?php foreach ($categoryIcons as $iconIndex => $iconName): ?>
                        <?php $isSelected = $iconIndex === 0; ?>
                        <button
                            class="category-icon-choice<?= $isSelected ? ' is-selected' : '' ?>"
                            type="button"
                            role="radio"
                            aria-checked="<?= $isSelected ? 'true' : 'false' ?>"
                            aria-label="<?= e($categoryIconLabels[$iconName]) ?> icon"
                            title="<?= e($categoryIconLabels[$iconName]) ?>"
                            tabindex="<?= $isSelected ? '0' : '-1' ?>"
                            data-icon-choice="<?= e($iconName) ?>"
                        >
                            <?= svg_icon($iconName) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div class="category-live-preview" aria-label="Category preview">
                <span class="category-icon-tile" data-category-preview-icon><?= svg_icon($categoryIcons[0]) ?></span>
                <span class="category-live-preview__name" data-category-preview-name>Category name</span>
            </div>

            <div class="category-form-actions">
                <button class="button button--primary" type="submit" data-category-submit>Add Category</button>
            </div>
        </form>
    </dialog>

    <dialog class="task-dialog category-delete-dialog" id="category-delete-dialog" aria-labelledby="category-delete-title">
        <div class="task-dialog__header">
            <h2 class="task-dialog__title" id="category-delete-title">Delete category?</h2>
        </div>
        <div class="task-dialog__body category-delete-body">
            <p data-delete-category-copy>Delete this category? Its tasks will become uncategorized.</p>
            <div class="category-form-actions">
                <button class="button button--neutral" type="button" data-cancel-delete-category>Cancel</button>
                <button class="button button--danger" type="button" data-confirm-delete-category>Delete Category</button>
            </div>
        </div>
    </dialog>

    <div class="visually-hidden" aria-hidden="true">
        <?php foreach ($categoryIcons as $iconName): ?>
            <template data-category-icon-template="<?= e($iconName) ?>"><?= svg_icon($iconName) ?></template>
        <?php endforeach; ?>
        <template data-category-icon-template="edit"><?= svg_icon('edit') ?></template>
        <template data-category-icon-template="trash"><?= svg_icon('trash') ?></template>
    </div>
    <script type="application/json" data-category-seed><?= json_encode($demoCategories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <dialog class="task-dialog category-dialog" id="subcategory-dialog" aria-labelledby="subcategory-dialog-title">
        <header class="task-dialog__header"><h2 class="task-dialog__title" id="subcategory-dialog-title">Add Subcategory</h2><button class="button button--neutral" type="button" data-subcategory-cancel>Cancel</button></header>
        <form class="task-dialog__body" id="subcategory-form">
            <p class="subcategory-parent" id="subcategory-parent"></p>
            <div class="add-task-form__field"><label for="subcategory-name">Subcategory name</label><input class="add-task-form__control" id="subcategory-name" name="name" required maxlength="60" aria-describedby="subcategory-error"><p class="category-field-error" id="subcategory-error" role="alert" hidden></p></div>
            <div class="category-form-actions"><button class="button button--primary" type="submit">Save Changes</button></div>
        </form>
    </dialog>
    <dialog class="task-dialog category-delete-dialog" id="subcategory-delete-dialog" aria-labelledby="subcategory-delete-title">
        <header class="task-dialog__header"><h2 class="task-dialog__title" id="subcategory-delete-title">Delete subcategory?</h2></header>
        <div class="task-dialog__body"><p id="subcategory-delete-copy"></p><div class="category-form-actions"><button class="button button--neutral" type="button" data-subcategory-cancel>Cancel</button><button class="button button--danger" type="button" id="subcategory-delete-confirm">Delete Subcategory</button></div></div>
    </dialog>
    <script type="application/json" data-subcategory-seed><?= json_encode(['available'=>!$subcategoriesUnavailable && $applicationDataEnabled,'items'=>$subcategories],JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
