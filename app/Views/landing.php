<?php
$features = [
    ['check-circle', 'Task Management'], ['repeat', 'Recurring Tasks'], ['coins', 'Loyalty Points'],
    ['shopping-bag', 'Reward Shop'], ['chart', 'Reports'],
];
$steps = [
    ['tasks', 'Plan Your Tasks', 'Add daily, weekly or recurring tasks.'],
    ['check-circle', 'Complete Tasks', 'Stay consistent and build discipline.'],
    ['coins', 'Earn Loyalty Points', 'Get rewarded for your efforts.'],
    ['shopping-bag', 'Redeem Rewards', 'Use your points in the reward shop.'],
];
// Fictional public showcase, independent of all application fixtures and accounts.
$sampleTasks = [
    ['Read a chapter', 'Study', false, 20], ['Morning walk', 'Health & Fitness', true, 10],
    ['Review expenses', 'Finance', false, 10], ['Practice a skill', 'Study', true, 30],
    ['Plan tomorrow', 'Personal', true, 20], ['Organize notes', 'Study', true, 25],
    ['Review a project', 'Work & Projects', true, 35], ['Tidy workspace', 'Household', false, 10],
];
$completed = array_filter($sampleTasks, static fn ($task) => $task[2]);
$earned = array_sum(array_column($completed, 3));
$progress = count($completed) / count($sampleTasks) * 100;
$summary = [['tasks', 'Today’s Tasks', count($sampleTasks)], ['check-circle', 'Completed', count($completed)], ['coins', 'LP Earned', '+' . $earned], ['chart', 'Progress', $progress . '%']];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Organize your tasks, build consistent routines, and turn everyday achievements into meaningful rewards.">
    <title>MeroTask - Build discipline. Reward your progress.</title>
    <link rel="icon" href="<?= e(asset_url('images/favicon.ico')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/landing.css')) ?>">

</head>
<body class="landing-page">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <?php include __DIR__ . '/partials/public-header.php'; ?>
    <main id="main-content">
        <section class="landing-hero landing-container" aria-labelledby="landing-title">
            <div class="landing-intro">
                <p class="landing-eyebrow"><?= svg_icon('sprout') ?>Your personal productivity system</p>
                <h1 id="landing-title">Build discipline.<br><span>Reward your progress.</span></h1>
                <p class="landing-description">Organize your tasks, build consistent routines, and turn everyday achievements into meaningful rewards.</p>
                <div class="landing-actions"><a class="button button--primary" href="<?= e(app_url('index.php?page=register')) ?>">Get started <?= svg_icon('arrow-right') ?></a><a class="button button--outline" href="#how-it-works"><?= svg_icon('play') ?>How it works</a></div>
                <p class="landing-access-note" id="preview-access">UI preview: authentication is not connected. <a href="<?= e(app_url('index.php?page=dashboard')) ?>">Explore the dashboard demo</a>.</p>
                <ul class="landing-features" id="features" aria-label="Features"><?php foreach ($features as [$icon,$label]): ?><li><?= svg_icon($icon) ?><span><?= e($label) ?></span></li><?php endforeach; ?></ul>
            </div>
            <figure class="landing-dashboard" aria-labelledby="preview-caption">
                <div class="landing-demo-header"><div class="wordmark"><img class="wordmark__icon" src="<?= e(asset_url('images/logo-icon.png')) ?>" width="20" height="20" alt=""><span class="wordmark__text"><span>Mero</span>Task</span></div><div class="landing-demo-nav" aria-hidden="true"><span class="landing-demo-active"><?= svg_icon('dashboard') ?>Dashboard</span><span>Tasks</span><span>Recurring</span><span>Categories</span><span>Shop</span><span>Reports</span></div><span class="landing-demo-points"><?= svg_icon('coins') ?><?= e($earned) ?> LP</span></div>
                <div class="landing-demo-body">
                    <div class="landing-demo-heading"><div><h2>Good morning!</h2><p>Make today count.</p></div><span class="landing-demo-date"><?= svg_icon('calendar') ?>Sample day</span></div>
                    <div class="landing-demo-stats"><?php foreach ($summary as [$icon,$label,$value]): ?><div class="landing-demo-stat"><span class="landing-preview-icon"><?= svg_icon($icon) ?></span><div><small><?= e($label) ?></small><strong><?= e((string) $value) ?></strong></div></div><?php endforeach; ?></div>
                    <div class="landing-demo-content">
                        <section class="landing-demo-panel" aria-label="Example tasks"><div class="landing-demo-panel-header"><h3>Today's Tasks</h3><small>Sample list</small></div><ul class="landing-demo-tasks"><?php foreach (array_slice($sampleTasks,0,3) as [$title,$category,$done,$reward]): ?><li><span class="landing-demo-task-status <?= $done ? 'is-completed' : '' ?>" aria-label="<?= $done ? 'Completed' : 'Pending' ?>"><?= svg_icon($done ? 'check-circle' : 'clock') ?></span><div><strong><?= e($title) ?></strong><small><?= svg_icon('tag') ?><?= e($category) ?></small></div><span class="landing-demo-reward">+<?= e($reward) ?> LP</span></li><?php endforeach; ?></ul></section>
                        <section class="landing-demo-panel landing-demo-progress" aria-label="Example progress"><div class="landing-demo-panel-header"><h3>Daily Progress</h3><strong><?= e((string) $progress) ?>%</strong></div><progress value="<?= e((string) $progress) ?>" max="100" aria-label="Sample daily task completion"><?= e((string) $progress) ?>%</progress><svg class="landing-chart" viewBox="0 0 238 93" role="img" aria-label="Illustrative weekly activity: Monday low, Tuesday moderate, Wednesday moderate, Thursday moderate, Friday moderate, Saturday highest, Sunday moderate"><g class="landing-chart-grid"><path d="M2 20H236M2 45H236M2 70H236"/></g><g class="landing-chart-bars"><rect x="9" y="48" width="19" height="29" rx="3"/><rect x="42" y="31" width="19" height="46" rx="3"/><rect x="75" y="37" width="19" height="40" rx="3"/><rect x="108" y="31" width="19" height="46" rx="3"/><rect x="141" y="31" width="19" height="46" rx="3"/><rect class="landing-chart-highlight" x="174" y="8" width="19" height="69" rx="3"/><rect x="207" y="31" width="19" height="46" rx="3"/></g><g class="landing-chart-labels" text-anchor="middle"><text x="18.5" y="90">Mon</text><text x="51.5" y="90">Tue</text><text x="84.5" y="90">Wed</text><text x="117.5" y="90">Thu</text><text x="150.5" y="90">Fri</text><text x="183.5" y="90">Sat</text><text x="216.5" y="90">Sun</text></g></svg></section>
                    </div>
                </div>
                <figcaption id="preview-caption">Dashboard preview · Fictional sample data only</figcaption>
            </figure>
        </section>
        <section class="landing-workflow" id="how-it-works" aria-labelledby="workflow-title"><div class="landing-container"><div class="landing-workflow-heading"><h2 id="workflow-title">How It Works?</h2><p>A simple loop to build better habits and stay consistent.</p></div><ol class="landing-steps"><?php foreach ($steps as $index=>[$icon,$label,$description]): ?><li><span class="landing-step-icon"><?= svg_icon($icon) ?></span><div><h3><?= e($label) ?></h3><p><?= e($description) ?></p></div><?php if ($index < count($steps)-1): ?><?= svg_icon('arrow-right', 'icon landing-step-arrow') ?><?php endif; ?></li><?php endforeach; ?></ol></div></section>
    </main>
    <div id="about" class="landing-about"><div class="landing-container landing-about-inner"><span>About MeroTask</span><p>Built for personal productivity, consistent routines and meaningful rewards.</p></div><?php include __DIR__ . '/partials/app-footer.php'; ?></div>
</body>
</html>
