<?php /** @var string[] $pageScripts 화면별 스크립트 */ defined('APP_ROOT') || exit; ?>
<div id="toast-root" class="toast-root" aria-live="polite"></div>
<script src="/assets/js/common.js"></script>
<?php foreach ($pageScripts ?? [] as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
