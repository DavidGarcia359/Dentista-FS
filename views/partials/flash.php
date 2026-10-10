<?php /** @var string|null $status array{type: string, message: string}|null */ ?>
<?php if (!empty($status)): ?>
    <div class="<?= ($status['type'] ?? '') === 'error'
        ? 'mb-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-500/15 dark:text-red-300'
        : 'mb-4 rounded-lg bg-gold/15 px-3 py-2 text-sm text-navy dark:bg-gold/10 dark:text-gold-light' ?>">
        <?= htmlspecialchars($status['message'] ?? '', ENT_QUOTES) ?>
    </div>
<?php endif; ?>
