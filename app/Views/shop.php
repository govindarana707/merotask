<?php

$pageTitle = 'Reward Shop · MeroTask';
$rewardShopScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/reward-shop.js');
$actionLoadingScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/action-loading.js');
$actionLoadingStyleVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/css/action-loading.css');
$pageScripts = ["js/action-loading.js?v={$actionLoadingScriptVersion}", 'js/reward-shop.js?v=' . $rewardShopScriptVersion];
$pageStyles = ["css/action-loading.css?v={$actionLoadingStyleVersion}"];
$shopBalance = $loyaltyData['balance'];
$availableRewards = $shopData['rewards'];
$myRewards = $shopData['redemptions'];
$redemptionHistory = $shopData['redemptions'];
$rewardCategories = [
    'Food and Drinks',
    'Entertainment',
    'Gaming',
    'Shopping',
    'Personal Time',
    'Experiences',
    'Other',
];

?>
<!doctype html>
<html lang="en">
<?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'document-head.php'; ?>
<body>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'top-navigation.php'; ?>

    <main class="page-shell reward-shop-page" id="main-content" data-points-balance="<?= $shopBalance === null ? '' : e($shopBalance) ?>">
        <section class="shop-heading" aria-labelledby="page-title">
            <h1 class="page-title" id="page-title">Reward Shop</h1>
            <div class="shop-heading__actions">
                <p class="shop-balance">
                    <span>Current balance</span>
                    <strong><?= $shopBalance === null ? '— LP' : e(number_format($shopBalance)) . ' LP' ?></strong>
                </p>
                <button class="button button--primary" type="button" data-open-reward-editor>
                    <?= svg_icon('plus') ?><span>Add Reward</span>
                </button>
            </div>
        </section>

        <p class="shop-data-note" role="note">Rewards and redemptions are saved to your account. Redemption deducts points immediately.</p>

        <div class="shop-tabs" role="tablist" aria-label="Reward Shop sections">
            <button class="shop-tabs__tab is-active" id="available-tab" type="button" role="tab" aria-selected="true" aria-controls="available-panel" data-shop-tab="available">Available Rewards</button>
            <button class="shop-tabs__tab" id="my-rewards-tab" type="button" role="tab" aria-selected="false" aria-controls="my-rewards-panel" tabindex="-1" data-shop-tab="my-rewards">My Rewards</button>
            <button class="shop-tabs__tab" id="history-tab" type="button" role="tab" aria-selected="false" aria-controls="history-panel" tabindex="-1" data-shop-tab="history">Redemption History</button>
        </div>

        <section class="shop-tab-panel" id="available-panel" role="tabpanel" aria-labelledby="available-tab" data-shop-panel="available">
            <div class="shop-toolbar">
                <label class="shop-search">
                    <span class="visually-hidden">Search rewards</span>
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 5 5"></path>
                    </svg>
                    <input type="search" id="reward-search" placeholder="Search rewards" autocomplete="off" data-reward-search>
                </label>
                <label class="shop-category-filter">
                    <span class="visually-hidden">Filter by category</span>
                    <select id="reward-category-filter" data-reward-category>
                        <option value="">All categories</option>
                        <?php foreach ($rewardCategories as $category): ?>
                            <option value="<?= e($category) ?>"><?= e($category) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="reward-grid" data-reward-grid>
                <?php foreach ($availableRewards as $reward): ?>
                    <?php
                    $rewardId = (string) $reward['id'];
                    $rewardName = (string) $reward['name'];
                    $rewardDescription = (string) ($reward['description'] ?? '');
                    $rewardCategory = (string) $reward['category'];
                    $rewardPrice = (int) $reward['price'];
                    $rewardImage = (string) ($reward['image_url'] ?? '');
                    $insufficientBalance = $shopBalance !== null && $shopBalance < $rewardPrice;
                    ?>
                    <article
                        class="reward-card"
                        data-reward-card
                        data-reward-id="<?= e($rewardId) ?>"
                        data-reward-revision="<?= e($reward['revision']) ?>"
                        data-reward-name="<?= e($rewardName) ?>"
                        data-reward-description="<?= e($rewardDescription) ?>"
                        data-reward-category="<?= e($rewardCategory) ?>"
                        data-reward-price="<?= e($rewardPrice) ?>"
                        data-reward-image="<?= e($rewardImage) ?>"
                        data-reward-status="<?= e($reward['status'] ?? 'available') ?>"
                    >
                        <div class="reward-card__media">
                            <?php if ($rewardImage !== ''): ?>
                                <img class="reward-card__image" src="<?= e($rewardImage) ?>" alt="<?= e($rewardName) ?>" loading="lazy" data-fallback-image>
                                <div class="reward-image-fallback" hidden aria-hidden="true">Image unavailable</div>
                            <?php else: ?>
                                <div class="reward-image-placeholder" role="img" aria-label="No image for <?= e($rewardName) ?>">
                                    <span>No image</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="reward-card__content">
                            <div class="reward-card__topline">
                                <span class="reward-category"><?= e($rewardCategory) ?></span>
                                <div class="reward-menu">
                                    <button class="reward-menu__trigger" type="button" aria-label="More actions for <?= e($rewardName) ?>" aria-expanded="false" aria-controls="reward-menu-<?= e($rewardId) ?>" data-reward-menu>
                                        <?= svg_icon('more') ?>
                                    </button>
                                    <div class="reward-menu__panel" id="reward-menu-<?= e($rewardId) ?>" hidden>
                                        <button type="button" data-reward-action="edit">Edit</button>
                                        <button type="button" data-reward-action="archive">Archive</button>
                                    </div>
                                </div>
                            </div>
                            <h2 class="reward-card__title"><?= e($rewardName) ?></h2>
                            <p class="reward-card__description"><?= e($rewardDescription) ?></p>
                            <div class="reward-card__footer">
                                <p class="reward-card__price"><?= e(number_format($rewardPrice)) ?> <span>LP</span></p>
                                <button
                                    class="button <?= $insufficientBalance ? 'button--neutral' : 'button--primary' ?> reward-card__redeem"
                                    type="button"
                                    data-redeem-reward
                                    <?= $reward['status']==='archived' ? 'disabled' : '' ?>
                                    <?= $shopBalance === null ? 'disabled title="Points balance is unavailable"' : '' ?>
                                    <?= $insufficientBalance ? 'aria-label="View ' . e($rewardName) . ': not enough Loyalty Points"' : '' ?>
                                ><?= $reward['status']==='archived' ? 'Archived' : ($insufficientBalance ? 'Insufficient points' : 'Redeem') ?></button>
                            </div>
                            <?php if ($shopBalance === null): ?>
                                <p class="reward-card__availability">Points balance unavailable</p>
                            <?php elseif ($insufficientBalance): ?>
                                <p class="reward-card__availability">Need <?= e(number_format($rewardPrice - $shopBalance)) ?> more LP</p>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="shop-filter-empty" data-filter-empty hidden>No rewards match your search.</p>
            <?php if ($availableRewards === []): ?>
                <div class="empty-state shop-empty-state" data-catalog-empty>
                    <p class="empty-state__title">No rewards available</p>
                    <p class="empty-state__message">Add a reward to start building your personal catalog.</p>
                </div>
            <?php endif; ?>
        </section>

        <section class="shop-tab-panel" id="my-rewards-panel" role="tabpanel" aria-labelledby="my-rewards-tab" data-shop-panel="my-rewards" hidden>
            <?php if ($myRewards === []): ?>
                <div class="empty-state shop-empty-state">
                    <p class="empty-state__title">No redeemed rewards</p>
                    <p class="empty-state__message">Rewards you redeem will appear here when redemption is connected.</p>
                </div>
            <?php else: ?>
                <div class="my-rewards-list">
                    <?php foreach ($myRewards as $myReward): ?>
                        <?php $myRewardImage = (string) ($myReward['image_url'] ?? ''); ?>
                        <article class="my-reward" data-fallback-card data-redemption-id="<?= e($myReward['id']) ?>">
                            <div class="my-reward__image">
                                <?php if ($myRewardImage !== ''): ?>
                                    <img src="<?= e($myRewardImage) ?>" alt="<?= e($myReward['name']) ?>" loading="lazy" data-fallback-image>
                                    <div class="reward-image-fallback" hidden aria-hidden="true">Image unavailable</div>
                                <?php else: ?>
                                    <div class="reward-image-placeholder" role="img" aria-label="No image for <?= e($myReward['name']) ?>"><span>No image</span></div>
                                <?php endif; ?>
                            </div>
                            <div class="my-reward__details">
                                <h2><?= e($myReward['name']) ?></h2>
                                <p>Redeemed <?= e(format_kathmandu_timestamp($myReward['redeemed_at'] ?? null, 'M j, Y · g:i A')) ?> · <?= e(number_format((int) $myReward['points_spent'])) ?> LP</p>
                                <span class="usage-status"><?= ($myReward['usage_status'] ?? '') === 'used' ? 'Used' : 'Available to use' ?></span>
                            </div>
                            <button class="button button--neutral" type="button" data-mark-used <?= ($myReward['usage_status'] ?? '') === 'used' ? 'disabled' : '' ?>>Mark as Used</button>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="shop-tab-panel" id="history-panel" role="tabpanel" aria-labelledby="history-tab" data-shop-panel="history" hidden>
            <?php if ($redemptionHistory === []): ?>
                <div class="empty-state shop-empty-state">
                    <p class="empty-state__title">No redemption history</p>
                    <p class="empty-state__message">Completed redemptions will appear here when they are saved.</p>
                </div>
            <?php else: ?>
                <div class="shop-history-wrap">
                    <table class="shop-history-table">
                        <thead>
                            <tr>
                                <th scope="col">Date and time</th>
                                <th scope="col">Reward</th>
                                <th scope="col">Points spent</th>
                                <th scope="col">Redemption status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($redemptionHistory as $historyItem): ?>
                                <?php $historyImage = (string) ($historyItem['image_url'] ?? ''); ?>
                                <tr>
                                    <td><?= e(format_kathmandu_timestamp($historyItem['redeemed_at'] ?? null, 'M j, Y · g:i A')) ?></td>
                                    <td>
                                        <span class="shop-history-reward">
                                            <?php if ($historyImage !== ''): ?>
                                                <img src="<?= e($historyImage) ?>" alt="" loading="lazy" data-fallback-image>
                                                <span class="reward-image-fallback" hidden aria-hidden="true">—</span>
                                            <?php else: ?>
                                                <span class="reward-image-placeholder" aria-hidden="true">—</span>
                                            <?php endif; ?>
                                            <?= e($historyItem['reward_name']) ?>
                                        </span>
                                    </td>
                                    <td><?= e(number_format((int) $historyItem['points_spent'])) ?> LP</td>
                                    <td><?= e($historyItem['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <p class="shop-feedback" role="status" aria-live="polite" data-shop-feedback hidden></p>
    </main>

    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'app-footer.php'; ?>

    <dialog class="task-dialog reward-dialog" id="reward-editor-dialog" aria-labelledby="reward-editor-title">
        <div class="task-dialog__header">
            <h2 class="task-dialog__title" id="reward-editor-title">Add Reward</h2>
            <button class="button button--neutral" type="button" data-close-reward-dialog>Cancel</button>
        </div>
        <form class="task-dialog__body reward-form" id="reward-form" method="dialog" novalidate>
            <input type="hidden" name="reward_id" value="">
            <input type="hidden" name="revision" value="0">
            <input type="hidden" name="remove_image" value="0" data-remove-image-flag>
            <div class="reward-form__field">
                <label for="reward-name">Reward name</label>
                <input class="reward-form__control" id="reward-name" name="name" type="text" maxlength="120" required>
            </div>
            <div class="reward-form__field">
                <label for="reward-description">Description <span>(optional)</span></label>
                <textarea class="reward-form__control" id="reward-description" name="description" rows="3" maxlength="300"></textarea>
            </div>
            <div class="reward-form__field">
                <label for="reward-price">Loyalty Points price</label>
                <input class="reward-form__control" id="reward-price" name="price" type="number" min="1" step="1" inputmode="numeric" required aria-describedby="reward-price-hint">
                <small class="reward-form__hint" id="reward-price-hint">Enter a positive whole number.</small>
            </div>
            <div class="reward-form__field reward-form__field--image">
                <span class="reward-form__label">Reward image <span>(optional)</span></span>
                <label class="reward-image-picker" for="reward-image-input" data-image-drop aria-describedby="reward-image-help reward-image-error">
                    <input class="visually-hidden" id="reward-image-input" name="image" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-reward-image-input>
                    <img class="reward-image-picker__preview" alt="Selected reward image preview" hidden data-reward-image-preview>
                    <div class="reward-image-placeholder" data-reward-image-placeholder>
                        <span class="reward-image-placeholder__mark" aria-hidden="true">+</span>
                        <span>Choose or drop an image</span>
                    </div>
                </label>
                <p class="reward-form__hint" id="reward-image-help">JPG, PNG, or WebP · maximum 5 MB</p>
                <div class="reward-image-actions">
                    <span class="reward-image-filename" data-reward-image-filename>No image selected</span>
                    <button class="button button--neutral" type="button" data-replace-image>Replace</button>
                    <button class="button button--neutral" type="button" data-remove-image>Remove</button>
                </div>
                <p class="reward-form__error" id="reward-image-error" role="alert" data-image-error hidden></p>
            </div>
            <div class="reward-form__field">
                <label for="reward-category">Category</label>
                <select class="reward-form__control" id="reward-category" name="category" required>
                    <?php foreach ($rewardCategories as $category): ?>
                        <option value="<?= e($category) ?>"<?= $category === 'Other' ? ' selected' : '' ?>><?= e($category) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="reward-form__field">
                <label for="reward-status">Availability</label>
                <select class="reward-form__control" id="reward-status" name="status">
                    <option value="available">Available</option>
                    <option value="archived">Archived</option>
                </select>
            </div>
            <p class="reward-form__notice" role="status" aria-live="polite" data-reward-form-notice hidden></p>
            <div class="reward-form__actions">
                <button class="button button--primary" type="submit" data-reward-submit>Add Reward</button>
            </div>
        </form>
    </dialog>

    <dialog class="task-dialog reward-dialog reward-confirmation" id="redemption-dialog" aria-labelledby="redemption-title">
        <div class="task-dialog__header">
            <h2 class="task-dialog__title" id="redemption-title">Confirm Redemption</h2>
            <button class="button button--neutral" type="button" data-close-redemption>Cancel</button>
        </div>
        <div class="task-dialog__body">
            <div class="redemption-reward">
                <img class="redemption-reward__image" alt="" hidden data-redemption-image>
                <div class="reward-image-placeholder" data-redemption-placeholder aria-hidden="true">No image</div>
                <div>
                    <h3 data-redemption-name></h3>
                    <p data-redemption-price></p>
                </div>
            </div>
            <dl class="redemption-summary">
                <div><dt>Current balance</dt><dd data-redemption-balance>— LP</dd></div>
                <div><dt>Expected remaining balance</dt><dd data-redemption-remaining>— LP</dd></div>
            </dl>
            <p class="redemption-message" role="status" aria-live="polite" data-redemption-message></p>
            <div class="reward-form__actions">
                <button class="button button--primary" type="button" data-confirm-redemption disabled>Confirm Redemption</button>
            </div>
        </div>
    </dialog>
</body>
</html>
