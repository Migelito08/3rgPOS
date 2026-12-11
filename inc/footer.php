<?php if (user()): ?>
</main>
<?php endif; ?>
<div id="toasts"></div>
<?php foreach ($scripts ?? [] as $s): ?><script src="<?= e($s) ?>?v=<?= APP_VERSION ?>"></script><?php endforeach; ?>
</body>
</html>
