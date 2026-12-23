</main>
<?php if (empty($authPage) && empty($printPage)): ?>
<footer class="site-foot"><?= e(t('footer')) ?></footer>
<?php endif; ?>
<?php if (!empty($extraJs)): ?>
<script src="assets/js/app.js"></script>
<?php endif; ?>
</body>
</html>
