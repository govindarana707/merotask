<!doctype html>
<html lang="en">
<?php
$pageTitle = 'Loyalty Points · MeroTask';
$pageScripts = [];
$transactions = $loyaltyData['transactions'];
include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'document-head.php';
?>
<body>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'top-navigation.php'; ?>

    <main class="page-shell loyalty-page" id="main-content">
        <section class="greeting-row" aria-labelledby="page-title">
            <h1 class="page-title" id="page-title">Loyalty Points</h1>
        </section>

        <p class="loyalty-data-note" role="note">
            Earn points by completing tasks on time. Penalties are settled once per task and cannot reduce your balance below -100 LP. A 0 LP penalty is already settled.
        </p>

        <section class="loyalty-overview" aria-label="Loyalty Points totals">
            <article class="loyalty-overview__item">
                <h2>Current balance</h2>
                <p class="loyalty-overview__value"><?= e(number_format($loyaltyData['balance'])) ?> LP</p>
                <p class="loyalty-overview__note">Your saved balance</p>
            </article>
            <article class="loyalty-overview__item">
                <h2>Total points earned</h2>
                <p class="loyalty-overview__value"><?= e(number_format($loyaltyData['earned'])) ?> LP</p>
                <p class="loyalty-overview__note">Completion rewards</p>
            </article>
            <article class="loyalty-overview__item">
                <h2>Total points deducted</h2>
                <p class="loyalty-overview__value"><?= e(number_format($loyaltyData['deducted'])) ?> LP</p>
                <p class="loyalty-overview__note">Penalties and spending</p>
            </article>
        </section>

        <section class="task-panel loyalty-history" aria-labelledby="loyalty-history-heading" data-loyalty-history-count="<?= e($loyaltyData['count']) ?>">
            <header class="task-panel__heading">
                <h2 class="section-title" id="loyalty-history-heading">Transaction history</h2>
            </header>
            <div class="loyalty-table-wrap">
                <table class="task-table loyalty-table" aria-label="Loyalty points transactions">
                    <colgroup>
                        <col class="loyalty-table__column-date">
                        <col class="loyalty-table__column-task">
                        <col class="loyalty-table__column-type">
                        <col class="loyalty-table__column-points">
                        <col class="loyalty-table__column-balance">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Date and time</th>
                            <th scope="col">Task / reward</th>
                            <th scope="col">Transaction type</th>
                            <th scope="col">Points</th>
                            <th scope="col">Balance after transaction</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $transaction): ?>
                            <?php
                            $transactionType = $transaction['type'];

                            if (!in_array($transactionType,['earned','deducted','adjustment'],true)) {
                                throw new UnexpectedValueException('Unknown loyalty transaction type.');
                            }
                            ?>
                            <tr>
                                <td><?= e(format_kathmandu_timestamp($transaction['created_at'], 'M j, Y · g:i A')) ?></td>
                                <td><?= e($transaction['task_name']) ?></td>
                                <td><?= e(ucfirst($transactionType)) ?></td>
                                <td class="loyalty-table__points--<?= e($transactionType) ?>"><?= e(number_format((int) $transaction['points'])) ?> LP</td>
                                <td><?= e(number_format((int) $transaction['balance_after'])) ?> LP</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($transactions === []): ?>
                <div class="empty-state">
                    <p class="empty-state__title">No transaction history</p>
                    <p class="empty-state__message">Complete a task to record its reward. Overdue penalties appear when you use the app.</p>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'app-footer.php'; ?>
</body>
</html>
