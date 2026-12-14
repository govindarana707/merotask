<a
    class="loyalty-balance"
    href="<?= e(app_url('index.php?page=loyalty-points')) ?>"
    aria-label="Loyalty Points"
    title="Loyalty Points"
>
    <svg class="loyalty-balance__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <circle cx="12" cy="12" r="9"></circle>
        <path d="M14.4 8.6c-.5-.8-1.3-1.1-2.5-1.1-1.4 0-2.4.6-2.4 1.6 0 2.5 4.9 1.2 4.9 3.7 0 1-1 1.7-2.4 1.7-1.1 0-2-.4-2.6-1.1M12 5.7v12.6"></path>
    </svg>
    <?php if (!empty($dashboardDataLoading)): ?>
        <span data-loyalty-balance aria-busy="true">— LP<span class="visually-hidden">, loading current balance</span></span>
    <?php else: ?>
        <span data-loyalty-balance><?= e(number_format($loyaltyData['balance'] ?? 0)) ?> LP</span>
    <?php endif; ?>
</a>
